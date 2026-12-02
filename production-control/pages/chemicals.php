<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_can('chem.manage');
    $act = post('action');
    $id = (int)post('id');
    if ($act === 'delete') {
        update('chemicals', $id, ['active' => 0]);
        audit('chem.delete', "id=$id");
        flash('Kimyəvi vasitə arxivə göndərildi.');
    } elseif ($act === 'stock') {
        q('UPDATE chemicals SET stock = stock + ? WHERE id = ?', [(float)str_replace(',', '.', (string)post('qty')), $id]);
        audit('chem.stock', "id=$id qty=" . post('qty'));
        flash('Anbar qalığı yeniləndi.');
    } else {
        $data = [
            'name' => post('name'), 'type' => post('type'), 'concentration' => post('concentration'), 'unit' => post('unit') ?: 'L',
            'stock' => (float)str_replace(',', '.', (string)post('stock')), 'min_stock' => (float)str_replace(',', '.', (string)post('min_stock')),
            'expiry_date' => nullable(post('expiry_date')), 'notes' => post('notes'),
        ];
        if (!$data['name']) { flash('Ad mütləqdir.', 'err'); redirect(url('chemicals')); }
        if ($id) { update('chemicals', $id, $data); flash('Yeniləndi.'); }
        else { $id = insert('chemicals', $data + ['active' => 1]); flash('Kimyəvi vasitə əlavə edildi.'); }
        audit('chem.save', "id=$id");
    }
    redirect(url('chemicals'));
}

$list = rows('SELECT c.*, (SELECT COUNT(*) FROM tasks t WHERE t.chemical_id = c.id) used_in FROM chemicals c WHERE c.active = 1 ORDER BY c.name');
$soon = date('Y-m-d', strtotime('+30 days'));
$blank = ['id' => '', 'name' => '', 'type' => '', 'concentration' => '', 'unit' => 'L', 'stock' => '', 'min_stock' => '', 'expiry_date' => '', 'notes' => ''];
?>
<div class="page-head">
  <div><h1>Kimyəvi Vasitələr</h1><p>Təmizləyici və dezinfeksiyaedici vasitələrin reyestri, qatılıq, anbar qalığı və istifadə müddəti</p></div>
  <?php if (can('chem.manage')): ?><button class="btn btn-primary" data-dialog="chemDlg" data-fill='<?= h(json_encode($blank)) ?>'><?= icon('plus') ?>Yeni vasitə</button><?php endif; ?>
</div>

<div class="card table-card">
  <table class="table">
    <thead><tr><th>Ad</th><th>Növ</th><th>İşçi qatılıq</th><th>Anbar qalığı</th><th>İstifadə müddəti</th><th>Planda</th><?php if (can('chem.manage')): ?><th class="r">Əməliyyat</th><?php endif; ?></tr></thead>
    <tbody>
    <?php if (!$list): ?><tr><td colspan="7" class="empty">Kimyəvi vasitə əlavə edilməyib.</td></tr><?php endif; ?>
    <?php foreach ($list as $c):
        $low = $c['min_stock'] > 0 && $c['stock'] <= $c['min_stock'];
        $expired = $c['expiry_date'] && $c['expiry_date'] < date('Y-m-d');
        $expSoon = !$expired && $c['expiry_date'] && $c['expiry_date'] <= $soon; ?>
      <tr>
        <td><strong><?= h($c['name']) ?></strong><small><?= h($c['notes']) ?></small></td>
        <td><?= h($c['type'] ?: '—') ?></td>
        <td><?= h($c['concentration'] ?: '—') ?></td>
        <td class="mono"><?= h(rtrim(rtrim(number_format((float)$c['stock'], 2, '.', ''), '0'), '.')) ?> <?= h($c['unit']) ?> <?= $low ? '<span class="tag tag-red">Az qalıb</span>' : '' ?></td>
        <td class="mono"><?= fmt_d($c['expiry_date']) ?> <?= $expired ? '<span class="tag tag-red">Vaxtı keçib</span>' : ($expSoon ? '<span class="tag tag-amber">Yaxınlaşır</span>' : '') ?></td>
        <td><?= (int)$c['used_in'] ?> iş</td>
        <?php if (can('chem.manage')): ?>
        <td class="r nowrap">
          <button class="icon-btn" title="Mədaxil / məxaric" data-dialog="stockDlg" data-fill='<?= h(json_encode(['id' => $c['id'], 'title' => $c['name']])) ?>'><?= icon('box') ?></button>
          <button class="icon-btn" title="Redaktə" data-dialog="chemDlg" data-fill='<?= h(json_encode(array_intersect_key($c, $blank))) ?>'><?= icon('edit') ?></button>
          <form method="post" class="inline" onsubmit="return confirm('Arxivə göndərilsin?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="icon-btn danger" title="Sil"><?= icon('trash') ?></button></form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<dialog id="chemDlg" class="dlg">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
    <header><h3>Kimyəvi vasitə</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <div class="grid-2">
      <label class="field span-2"><span>Ad *</span><input name="name" required></label>
      <label class="field"><span>Növ</span><input name="type" list="chemTypes" placeholder="məs. Dezinfektant"></label>
      <label class="field"><span>İşçi qatılıq</span><input name="concentration" placeholder="məs. 2% (20 ml / 1 L)"></label>
      <label class="field"><span>Anbar qalığı</span><input name="stock" inputmode="decimal"></label>
      <label class="field"><span>Ölçü vahidi</span><input name="unit" placeholder="L / kq / əd"></label>
      <label class="field"><span>Minimum qalıq (xəbərdarlıq)</span><input name="min_stock" inputmode="decimal"></label>
      <label class="field"><span>İstifadə müddəti</span><input type="date" name="expiry_date"></label>
      <label class="field span-2"><span>Qeyd (təhlükəsizlik, istifadə qaydası)</span><textarea name="notes" rows="2"></textarea></label>
    </div>
    <datalist id="chemTypes"><option>Dezinfektant</option><option>Qələvi təmizləyici</option><option>Turşu təmizləyici</option><option>Neytral yuyucu</option><option>Əl dezinfektantı</option></datalist>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Yadda saxla</button></footer>
  </form>
</dialog>

<dialog id="stockDlg" class="dlg dlg-sm">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="stock"><input type="hidden" name="id">
    <header><h3>Anbar hərəkəti</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <p class="muted" data-text="title"></p>
    <label class="field"><span>Miqdar (mədaxil +, məxaric −)</span><input name="qty" required inputmode="decimal" placeholder="məs. 10 və ya -2.5"></label>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary">Təsdiqlə</button></footer>
  </form>
</dialog>
