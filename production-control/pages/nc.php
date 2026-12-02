<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_can('nc.manage');
    $id = (int)post('id');
    $status = array_key_exists(post('status'), NC_STATUS) ? post('status') : 'open';
    $data = [
        'corrective_action' => post('corrective_action'), 'responsible' => post('responsible'),
        'due_date' => nullable(post('due_date')), 'status' => $status,
        'severity' => post('severity') === 'critical' ? 'critical' : 'normal',
    ];
    if ($id) {
        $old = row('SELECT * FROM nonconformities WHERE id = ?', [$id]);
        if ($status === 'closed' && $old['status'] !== 'closed') {
            if (trim((string)post('corrective_action')) === '') { flash('Bağlamaq üçün düzəldici tədbir yazılmalıdır.', 'err'); redirect(url('nc')); }
            $data += ['closed_by' => user()['id'], 'closed_at' => now()];
        }
        if ($status !== 'closed') $data += ['closed_by' => null, 'closed_at' => null];
        update('nonconformities', $id, $data);
        audit('nc.update', "id=$id status=$status");
        flash('Uyğunsuzluq yeniləndi.');
    } else {
        if (!post('title')) { flash('Başlıq mütləqdir.', 'err'); redirect(url('nc')); }
        $id = insert('nonconformities', $data + ['source' => 'manual', 'title' => post('title'), 'description' => post('description'), 'area_id' => nullable(post('area_id')), 'created_by' => user()['id'], 'created_at' => now()]);
        audit('nc.create', "id=$id");
        flash('Uyğunsuzluq qeydə alındı.');
    }
    redirect(url('nc'));
}

$where = []; $p = [];
$st = get('status', 'active');
if ($st === 'active') $where[] = "n.status <> 'closed'";
elseif ($st !== 'all') { $where[] = 'n.status = ?'; $p[] = $st; }
if ($src = get('source')) { $where[] = 'n.source = ?'; $p[] = $src; }
if ($a = (int)get('area')) { $where[] = 'n.area_id = ?'; $p[] = $a; }
$list = rows('SELECT n.*, a.name area_name, u.full_name creator FROM nonconformities n LEFT JOIN areas a ON a.id = n.area_id LEFT JOIN users u ON u.id = n.created_by'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY (n.status = \'closed\'), n.created_at DESC LIMIT 300', $p);
$srcPage = ['cleaning' => 'reviews', 'hygiene' => 'hygiene', 'area' => 'areacheck', 'env' => 'env'];
?>
<div class="page-head">
  <div><h1>Uyğunsuzluqlar</h1><p>Yoxlamalarda aşkarlanan uyğunsuzluqlar, düzəldici tədbirlər və onların bağlanması</p></div>
  <?php if (can('nc.manage')): ?><button class="btn btn-primary" data-dialog="ncNew"><?= icon('plus') ?>Yeni uyğunsuzluq</button><?php endif; ?>
</div>

<form class="card filters" method="get">
  <input type="hidden" name="p" value="nc">
  <select name="status" onchange="this.form.submit()"><?= options(['active' => 'Açıq və icrada', 'all' => 'Hamısı'] + NC_STATUS, $st) ?></select>
  <select name="source" onchange="this.form.submit()"><?= options(NC_SOURCES, get('source'), 'id', 'name', 'Bütün mənbələr') ?></select>
  <select name="area" onchange="this.form.submit()"><?= options(areas_list(), get('area'), 'id', 'name', 'Bütün sahələr') ?></select>
</form>

<div class="nc-list">
<?php if (!$list): ?><div class="card empty-card"><?= icon('check-circle', 'ic ic-xl') ?><p>Uyğunsuzluq yoxdur.</p></div><?php endif; ?>
<?php foreach ($list as $n): $overdue = $n['status'] !== 'closed' && $n['due_date'] && $n['due_date'] < date('Y-m-d'); ?>
  <article class="card nc-card sev-<?= h($n['severity']) ?> st-<?= h($n['status']) ?>">
    <div class="nc-main">
      <div class="nc-top">
        <span class="tag tag-muted"><?= h(NC_SOURCES[$n['source']] ?? $n['source']) ?></span>
        <?php if ($n['severity'] === 'critical'): ?><span class="tag tag-red">Kritik</span><?php endif; ?>
        <span class="mono muted small">#<?= $n['id'] ?> · <?= fmt_dt($n['created_at']) ?></span>
      </div>
      <h3><?= h($n['title']) ?></h3>
      <?php if ($n['description']): ?><p><?= nl2br(h($n['description'])) ?></p><?php endif; ?>
      <div class="meta"><?= h($n['area_name'] ?: '—') ?> <i>·</i> Qeyd edən: <?= h($n['creator'] ?: '—') ?>
        <?php if ($n['responsible']): ?> <i>·</i> Məsul: <?= h($n['responsible']) ?><?php endif; ?>
        <?php if ($n['due_date']): ?> <i>·</i> <span class="<?= $overdue ? 't-red' : '' ?>">Son tarix: <?= fmt_d($n['due_date']) ?></span><?php endif; ?>
        <?php if (isset($srcPage[$n['source']]) && $n['source'] !== 'cleaning' && $n['source_id']): ?> <i>·</i> <a class="link" href="<?= url($srcPage[$n['source']], $n['source'] === 'env' ? [] : ['view' => $n['source_id']]) ?>">Mənbəyə bax</a><?php endif; ?>
      </div>
      <?php if ($n['corrective_action']): ?><div class="box"><strong>Düzəldici tədbir:</strong> <?= nl2br(h($n['corrective_action'])) ?></div><?php endif; ?>
    </div>
    <div class="nc-side">
      <span class="pill <?= ['open' => 'pill-red', 'in_progress' => 'pill-amber', 'closed' => 'pill-green'][$n['status']] ?>"><?= h(NC_STATUS[$n['status']]) ?></span>
      <?php if ($n['closed_at']): ?><small class="muted mono"><?= fmt_dt($n['closed_at']) ?></small><?php endif; ?>
      <?php if (can('nc.manage')): ?><button class="btn btn-soft btn-sm" data-dialog="ncEdit" data-fill='<?= h(json_encode(['id' => $n['id'], 'title' => $n['title'], 'corrective_action' => $n['corrective_action'], 'responsible' => $n['responsible'], 'due_date' => $n['due_date'], 'status' => $n['status'], 'severity' => $n['severity']])) ?>'><?= icon('edit') ?>Tədbir / status</button><?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>

<dialog id="ncEdit" class="dlg">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="id">
    <header><h3>Düzəldici tədbir</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <p class="muted" data-text="title"></p>
    <div class="grid-2">
      <label class="field span-2"><span>Düzəldici tədbir</span><textarea name="corrective_action" rows="3"></textarea></label>
      <label class="field"><span>Məsul şəxs</span><input name="responsible"></label>
      <label class="field"><span>Son tarix</span><input type="date" name="due_date"></label>
      <label class="field"><span>Status</span><select name="status"><?= options(NC_STATUS, null) ?></select></label>
      <label class="field"><span>Ciddilik</span><select name="severity"><option value="normal">Normal</option><option value="critical">Kritik</option></select></label>
    </div>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Yadda saxla</button></footer>
  </form>
</dialog>

<dialog id="ncNew" class="dlg">
  <form method="post">
    <?= csrf_field() ?>
    <header><h3>Yeni uyğunsuzluq</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <div class="grid-2">
      <label class="field span-2"><span>Başlıq *</span><input name="title" required></label>
      <label class="field span-2"><span>Təsvir</span><textarea name="description" rows="3"></textarea></label>
      <label class="field"><span>Sahə</span><select name="area_id"><?= options(areas_list(), null, 'id', 'name', '— Seçin —') ?></select></label>
      <label class="field"><span>Ciddilik</span><select name="severity"><option value="normal">Normal</option><option value="critical">Kritik</option></select></label>
      <label class="field"><span>Məsul şəxs</span><input name="responsible"></label>
      <label class="field"><span>Son tarix</span><input type="date" name="due_date"></label>
      <input type="hidden" name="status" value="open">
    </div>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Qeyd et</button></footer>
  </form>
</dialog>
