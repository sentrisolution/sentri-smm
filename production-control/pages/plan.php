<?php
// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_can('plan.manage');
    $act = post('action');
    if ($act === 'delete') {
        q('DELETE FROM tasks WHERE id = ?', [(int)post('id')]);
        audit('task.delete', 'id=' . (int)post('id'));
        flash('Tapşırıq silindi.');
        redirect(url('plan'));
    }
    if ($act === 'save') {
        $data = [
            'title'          => post('title'),
            'area_id'        => nullable(post('area_id')),
            'equipment'      => post('equipment'),
            'cleaning_type'  => post('cleaning_type'),
            'frequency'      => post('frequency'),
            'planned_at'     => from_input_dt(post('planned_at')),
            'worker_id'      => nullable(post('worker_id')),
            'priority'       => array_key_exists(post('priority'), PRIORITIES) ? post('priority') : 'normal',
            'chemical_id'    => nullable(post('chemical_id')),
            'procedure_text' => post('procedure_text'),
        ];
        if (!$data['title'] || !$data['planned_at']) {
            flash('Ad və planlaşdırılmış vaxt mütləqdir.', 'err');
            redirect(url('plan', ['edit' => post('id') ?: 'new']));
        }
        if ($id = (int)post('id')) {
            update('tasks', $id, $data);
            audit('task.update', "id=$id");
            flash('Tapşırıq yeniləndi.');
        } else {
            $id = insert('tasks', $data + ['status' => 'pending', 'created_by' => user()['id'], 'created_at' => now()]);
            audit('task.create', "id=$id");
            flash('Yeni təmizlik işi əlavə edildi.');
        }
        redirect(url('plan'));
    }
}

// ---------- Form ----------
$edit = get('edit');
if ($edit !== null && can('plan.manage')) {
    $t = $edit === 'new' ? ['id' => '', 'title' => '', 'area_id' => '', 'equipment' => '', 'cleaning_type' => '', 'frequency' => 'Gündəlik', 'planned_at' => date('Y-m-d H:00:00', strtotime('+1 hour')), 'worker_id' => '', 'priority' => 'normal', 'chemical_id' => '', 'procedure_text' => '']
        : row('SELECT * FROM tasks WHERE id = ?', [(int)$edit]);
    if (!$t) redirect(url('plan')); ?>
    <div class="page-head">
      <div><h1><?= $t['id'] ? 'Təmizlik işini redaktə et' : 'Yeni təmizlik işi' ?></h1><p>Tapşırığın sahəsi, məsul işçisi, tezliyi və proseduru</p></div>
      <a class="btn btn-ghost" href="<?= url('plan') ?>"><?= icon('x') ?>Ləğv et</a>
    </div>
    <form method="post" class="card form-card">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= h($t['id']) ?>">
      <div class="grid-2">
        <label class="field span-2"><span>Təmizlik işinin adı *</span><input name="title" required value="<?= h($t['title']) ?>" placeholder="məs. Lazer çeşidləmə konveyerinin quru təmizliyi"></label>
        <label class="field"><span>Sahə</span><select name="area_id"><?= options(areas_list(), $t['area_id'], 'id', 'name', '— Seçin —') ?></select></label>
        <label class="field"><span>Avadanlıq / obyekt</span><input name="equipment" value="<?= h($t['equipment']) ?>" placeholder="məs. Optik çeşidləmə xətti №1"></label>
        <label class="field"><span>Təmizlik növü</span><select name="cleaning_type"><?= list_options(CLEANING_TYPES, $t['cleaning_type'], '— Seçin —') ?></select></label>
        <label class="field"><span>Tezlik</span><select name="frequency"><?= list_options(array_keys(FREQUENCIES), $t['frequency']) ?></select></label>
        <label class="field"><span>Planlaşdırılmış vaxt *</span><input type="datetime-local" name="planned_at" required value="<?= input_dt($t['planned_at']) ?>"></label>
        <label class="field"><span>Məsul işçi</span><select name="worker_id"><?= options(workers_list(), $t['worker_id'], 'id', 'full_name', '— Seçin —') ?></select></label>
        <label class="field"><span>Prioritet</span><select name="priority"><?= options(PRIORITIES, $t['priority']) ?></select></label>
        <label class="field"><span>Kimyəvi vasitə</span><select name="chemical_id"><?= options(chemicals_list(), $t['chemical_id'], 'id', 'name', 'İstifadə edilmir') ?></select></label>
        <label class="field span-2"><span>Prosedur</span><textarea name="procedure_text" rows="3" placeholder="Addım-addım təmizlik qaydası"><?= h($t['procedure_text']) ?></textarea></label>
      </div>
      <p class="hint"><?= icon('clock') ?>Gündəlik, həftəlik, aylıq və “hər növbə” tapşırıqları təsdiqləndikdən sonra növbəti tapşırıq avtomatik yaradılır.</p>
      <div class="form-actions"><button class="btn btn-primary"><?= icon('check') ?>Yadda saxla</button></div>
    </form>
    <?php return;
}

// ---------- Siyahı ----------
$where = []; $p = [];
if ($s = get('s'))      { $where[] = '(t.title LIKE ? OR t.equipment LIKE ? OR w.full_name LIKE ?)'; array_push($p, "%$s%", "%$s%", "%$s%"); }
if ($a = get('area'))   { $where[] = 't.area_id = ?'; $p[] = $a; }
if ($w = get('worker')) { $where[] = 't.worker_id = ?'; $p[] = $w; }
if ($st = get('status')) {
    if ($st === 'overdue') { $where[] = "t.status IN ('pending','rejected') AND t.planned_at < ?"; $p[] = now(); }
    else { $where[] = 't.status = ?'; $p[] = $st; }
}
if ($d = get('date'))   { $where[] = 'substr(t.planned_at,1,10) = ?'; $p[] = $d; }

$tasks = rows('SELECT t.*, a.name area_name, w.full_name worker_name, c.name chem_name FROM tasks t
    LEFT JOIN areas a ON a.id = t.area_id LEFT JOIN workers w ON w.id = t.worker_id LEFT JOIN chemicals c ON c.id = t.chemical_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.planned_at DESC LIMIT 500', $p);
?>
<div class="page-head">
  <div><h1>Təmizlik Planı</h1><p>Planlaşdırılmış təmizlik işləri, məsul işçilər və tezlik cədvəli</p></div>
  <?php if (can('plan.manage')): ?>
  <div class="head-actions">
    <?php if (can('master.manage')): ?><a class="btn btn-ghost" href="<?= url('master') ?>"><?= icon('users') ?>İşçilər və Sahələr</a><?php endif; ?>
    <a class="btn btn-primary" href="<?= url('plan', ['edit' => 'new']) ?>"><?= icon('plus') ?>Yeni təmizlik işi</a>
  </div>
  <?php endif; ?>
</div>

<form class="card filters" method="get">
  <input type="hidden" name="p" value="plan">
  <label class="search"><?= icon('search') ?><input name="s" value="<?= h(get('s', '')) ?>" placeholder="İş, avadanlıq və ya işçi axtar..."></label>
  <select name="area" onchange="this.form.submit()"><?= options(areas_list(), get('area'), 'id', 'name', 'Bütün sahələr') ?></select>
  <select name="worker" onchange="this.form.submit()"><?= options(workers_list(), get('worker'), 'id', 'full_name', 'Bütün işçilər') ?></select>
  <select name="status" onchange="this.form.submit()"><?= options(TASK_STATUS + ['overdue' => 'Gecikmiş'], get('status'), 'id', 'name', 'Bütün statuslar') ?></select>
  <input type="date" name="date" value="<?= h(get('date', '')) ?>" onchange="this.form.submit()">
</form>

<div class="card table-card">
  <table class="table">
    <thead><tr><th>Təmizlik işinin adı</th><th>Sahə və avadanlıq</th><th>Növ / Tezlik</th><th>Planlaşdırılmış vaxt</th><th>Məsul</th><th>Prioritet</th><th>Status</th><?php if (can('plan.manage')): ?><th class="r">Əməliyyat</th><?php endif; ?></tr></thead>
    <tbody>
    <?php if (!$tasks): ?><tr><td colspan="8" class="empty">Heç bir tapşırıq tapılmadı.</td></tr><?php endif; ?>
    <?php foreach ($tasks as $t): ?>
      <tr>
        <td><strong><?= h($t['title']) ?></strong><small>Kimyəvi vasitə: <?= h($t['chem_name'] ?: 'İstifadə edilmir') ?></small></td>
        <td><?= h($t['area_name'] ?: '—') ?><small><?= h($t['equipment']) ?></small></td>
        <td><?= h($t['cleaning_type'] ?: '—') ?><small><?= h($t['frequency']) ?></small></td>
        <td class="mono"><?= fmt_dt($t['planned_at']) ?></td>
        <td><?= h($t['worker_name'] ?: '—') ?></td>
        <td><?= priority_pill($t['priority']) ?></td>
        <td><?= status_pill($t['status'], task_is_overdue($t)) ?></td>
        <?php if (can('plan.manage')): ?>
        <td class="r nowrap">
          <a class="icon-btn" title="Redaktə" href="<?= url('plan', ['edit' => $t['id']]) ?>"><?= icon('edit') ?></a>
          <form method="post" class="inline" onsubmit="return confirm('Bu tapşırıq silinsin?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="icon-btn danger" title="Sil"><?= icon('trash') ?></button></form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
