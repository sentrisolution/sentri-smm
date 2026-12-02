<?php
require_can('master.manage');

$num = fn($v) => ($v === '' || $v === null) ? null : (float)str_replace(',', '.', (string)$v);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = post('type'); $id = (int)post('id');
    if ($type === 'area') {
        if (post('action') === 'delete') { update('areas', $id, ['active' => 0]); flash('Sahə arxivə göndərildi.'); }
        else {
            $d = ['name' => post('name'), 'description' => post('description'), 'responsible_id' => nullable(post('responsible_id')),
                  't_min' => $num(post('t_min')), 't_max' => $num(post('t_max')), 'h_min' => $num(post('h_min')), 'h_max' => $num(post('h_max'))];
            if (!$d['name']) { flash('Sahənin adı mütləqdir.', 'err'); redirect(url('master')); }
            $id ? update('areas', $id, $d) : insert('areas', $d + ['active' => 1]);
            flash('Sahə yadda saxlanıldı.');
        }
        audit('area.save', "id=$id");
    } elseif ($type === 'worker') {
        if (post('action') === 'delete') { update('workers', $id, ['active' => 0]); flash('İşçi arxivə göndərildi.'); }
        else {
            $d = ['full_name' => post('full_name'), 'position' => post('position'), 'area_id' => nullable(post('area_id')), 'phone' => post('phone')];
            if (!$d['full_name']) { flash('İşçinin adı mütləqdir.', 'err'); redirect(url('master', ['tab' => 'workers'])); }
            $id ? update('workers', $id, $d) : insert('workers', $d + ['active' => 1]);
            flash('İşçi yadda saxlanıldı.');
        }
        audit('worker.save', "id=$id");
        redirect(url('master', ['tab' => 'workers']));
    }
    redirect(url('master'));
}

$tab = get('tab', 'areas');
$areas = rows('SELECT a.*, w.full_name resp, (SELECT COUNT(*) FROM workers x WHERE x.area_id = a.id AND x.active = 1) wc FROM areas a LEFT JOIN workers w ON w.id = a.responsible_id WHERE a.active = 1 ORDER BY a.name');
$workers = rows('SELECT w.*, a.name area_name, (SELECT username FROM users u WHERE u.worker_id = w.id LIMIT 1) login FROM workers w LEFT JOIN areas a ON a.id = w.area_id WHERE w.active = 1 ORDER BY w.full_name');
$blankA = ['id' => '', 'name' => '', 'description' => '', 'responsible_id' => '', 't_min' => '', 't_max' => '', 'h_min' => '', 'h_max' => ''];
$blankW = ['id' => '', 'full_name' => '', 'position' => '', 'area_id' => '', 'phone' => ''];
?>
<div class="page-head">
  <div><h1>İşçilər və Sahələr</h1><p>İstehsalat sahələri, mikroiqlim limitləri və işçi heyəti</p></div>
  <nav class="tabs">
    <a href="<?= url('master') ?>" class="<?= $tab === 'areas' ? 'on' : '' ?>">Sahələr (<?= count($areas) ?>)</a>
    <a href="<?= url('master', ['tab' => 'workers']) ?>" class="<?= $tab === 'workers' ? 'on' : '' ?>">İşçilər (<?= count($workers) ?>)</a>
  </nav>
</div>

<?php if ($tab === 'workers'): ?>
<div class="toolbar"><button class="btn btn-primary" data-dialog="wDlg" data-fill='<?= h(json_encode($blankW)) ?>'><?= icon('plus') ?>Yeni işçi</button></div>
<div class="card table-card">
  <table class="table">
    <thead><tr><th>Ad, soyad</th><th>Vəzifə</th><th>Sahə</th><th>Telefon</th><th>Sistem girişi</th><th class="r">Əməliyyat</th></tr></thead>
    <tbody>
    <?php if (!$workers): ?><tr><td colspan="6" class="empty">İşçi əlavə edilməyib.</td></tr><?php endif; ?>
    <?php foreach ($workers as $w): ?>
      <tr><td><strong><?= h($w['full_name']) ?></strong></td><td><?= h($w['position'] ?: '—') ?></td><td><?= h($w['area_name'] ?: '—') ?></td><td class="mono"><?= h($w['phone'] ?: '—') ?></td>
        <td><?= $w['login'] ? '<span class="tag tag-muted">' . h($w['login']) . '</span>' : '<span class="muted">yoxdur</span>' ?></td>
        <td class="r nowrap">
          <button class="icon-btn" data-dialog="wDlg" data-fill='<?= h(json_encode(array_intersect_key($w, $blankW))) ?>'><?= icon('edit') ?></button>
          <form method="post" class="inline" onsubmit="return confirm('İşçi arxivə göndərilsin?')"><?= csrf_field() ?><input type="hidden" name="type" value="worker"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $w['id'] ?>"><button class="icon-btn danger"><?= icon('trash') ?></button></form>
        </td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
<div class="toolbar"><button class="btn btn-primary" data-dialog="aDlg" data-fill='<?= h(json_encode($blankA)) ?>'><?= icon('plus') ?>Yeni sahə</button></div>
<div class="card table-card">
  <table class="table">
    <thead><tr><th>Sahə</th><th>Məsul</th><th>İşçi sayı</th><th>Temperatur limiti</th><th>Rütubət limiti</th><th class="r">Əməliyyat</th></tr></thead>
    <tbody>
    <?php if (!$areas): ?><tr><td colspan="6" class="empty">Sahə əlavə edilməyib.</td></tr><?php endif; ?>
    <?php foreach ($areas as $a): ?>
      <tr><td><strong><?= h($a['name']) ?></strong><small><?= h($a['description']) ?></small></td><td><?= h($a['resp'] ?: '—') ?></td><td><?= (int)$a['wc'] ?></td>
        <td class="mono"><?= $a['t_min'] === null && $a['t_max'] === null ? '—' : h(($a['t_min'] ?? '…') . ' – ' . ($a['t_max'] ?? '…')) . ' °C' ?></td>
        <td class="mono"><?= $a['h_min'] === null && $a['h_max'] === null ? '—' : h(($a['h_min'] ?? '…') . ' – ' . ($a['h_max'] ?? '…')) . ' %' ?></td>
        <td class="r nowrap">
          <button class="icon-btn" data-dialog="aDlg" data-fill='<?= h(json_encode(array_intersect_key($a, $blankA))) ?>'><?= icon('edit') ?></button>
          <form method="post" class="inline" onsubmit="return confirm('Sahə arxivə göndərilsin?')"><?= csrf_field() ?><input type="hidden" name="type" value="area"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="icon-btn danger"><?= icon('trash') ?></button></form>
        </td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<dialog id="aDlg" class="dlg">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="type" value="area"><input type="hidden" name="id">
    <header><h3>Sahə</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <div class="grid-2">
      <label class="field span-2"><span>Ad *</span><input name="name" required placeholder="məs. Fındıq çeşidləmə sahəsi"></label>
      <label class="field span-2"><span>Təsvir</span><input name="description"></label>
      <label class="field span-2"><span>Sahə məsulu</span><select name="responsible_id"><?= options(workers_list(), null, 'id', 'full_name', '— Seçin —') ?></select></label>
      <label class="field"><span>Temperatur min (°C)</span><input name="t_min" inputmode="decimal"></label>
      <label class="field"><span>Temperatur maks (°C)</span><input name="t_max" inputmode="decimal"></label>
      <label class="field"><span>Rütubət min (%)</span><input name="h_min" inputmode="decimal"></label>
      <label class="field"><span>Rütubət maks (%)</span><input name="h_max" inputmode="decimal"></label>
    </div>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Yadda saxla</button></footer>
  </form>
</dialog>

<dialog id="wDlg" class="dlg">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="type" value="worker"><input type="hidden" name="id">
    <header><h3>İşçi</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <div class="grid-2">
      <label class="field span-2"><span>Ad, soyad *</span><input name="full_name" required></label>
      <label class="field"><span>Vəzifə</span><input name="position" placeholder="məs. Operator"></label>
      <label class="field"><span>Telefon</span><input name="phone"></label>
      <label class="field span-2"><span>Sahə</span><select name="area_id"><?= options(areas_list(), null, 'id', 'name', '— Seçin —') ?></select></label>
    </div>
    <p class="hint">İşçinin sistemə girişi lazımdırsa, “İstifadəçilər” bölməsində “İşçi” rolu ilə hesab yaradıb bu profilə bağlayın.</p>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Yadda saxla</button></footer>
  </form>
</dialog>
