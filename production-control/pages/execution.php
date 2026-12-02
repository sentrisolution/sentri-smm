<?php
$me = user();
$ownOnly = role() === 'worker';
$myWorker = (int)($me['worker_id'] ?? 0);

function exec_task_or_fail(int $id, bool $ownOnly, int $myWorker): array
{
    $t = row('SELECT * FROM tasks WHERE id = ?', [$id]);
    if (!$t || ($ownOnly && (int)$t['worker_id'] !== $myWorker)) { flash('Tapşırıq tapılmadı və ya sizə aid deyil.', 'err'); redirect(url('execution')); }
    return $t;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_can('task.execute');
    $t = exec_task_or_fail((int)post('id'), $ownOnly, $myWorker);
    $act = post('action');
    if ($act === 'start' && in_array($t['status'], ['pending', 'rejected'], true)) {
        update('tasks', (int)$t['id'], ['status' => 'in_progress', 'started_at' => now()]);
        audit('task.start', 'id=' . $t['id']);
        flash('İcraya başlandı.');
    } elseif ($act === 'record' && in_array($t['status'], ['pending', 'in_progress', 'rejected'], true)) {
        $start = from_input_dt(post('actual_start')); $end = from_input_dt(post('actual_end'));
        if (!$start || !$end || strtotime($end) < strtotime($start)) {
            flash('Başlama və bitmə vaxtını düzgün daxil edin.', 'err');
        } else {
            update('tasks', (int)$t['id'], [
                'status' => 'awaiting_review', 'actual_start' => $start, 'actual_end' => $end,
                'method' => post('method'), 'used_chemical_id' => nullable(post('used_chemical_id')),
                'exec_note' => post('exec_note'), 'executed_by' => $me['id'],
                'reviewed_by' => null, 'reviewed_at' => null,
            ]);
            // kimyəvi vasitə sərfiyyatı (istəyə görə)
            if (($qty = (float)str_replace(',', '.', (string)post('chem_qty'))) > 0 && post('used_chemical_id')) {
                q('UPDATE chemicals SET stock = stock - ? WHERE id = ?', [$qty, (int)post('used_chemical_id')]);
            }
            audit('task.record', 'id=' . $t['id']);
            flash('İcra qeyd edildi və nəzarətçinin təsdiqinə göndərildi.');
        }
    }
    redirect(url('execution', ['tab' => get('tab', 'todo')]));
}

$tab = get('tab', 'todo');
$tabs = ['todo' => 'İcra ediləcək', 'review' => 'Yoxlama gözləyən', 'approved' => 'Təsdiqlənmiş', 'all' => 'Hamısı'];
$statusSql = ['todo' => "t.status IN ('pending','in_progress','rejected')", 'review' => "t.status = 'awaiting_review'", 'approved' => "t.status = 'approved'", 'all' => '1=1'][$tab] ?? '1=1';
$p = [];
if ($ownOnly) { $statusSql .= ' AND t.worker_id = ?'; $p[] = $myWorker; }
$order = $tab === 'todo' ? 't.planned_at ASC' : 't.planned_at DESC';

$tasks = rows("SELECT t.*, a.name area_name, w.full_name worker_name, c.name chem_name FROM tasks t
    LEFT JOIN areas a ON a.id = t.area_id LEFT JOIN workers w ON w.id = t.worker_id LEFT JOIN chemicals c ON c.id = t.chemical_id
    WHERE $statusSql ORDER BY $order LIMIT 200", $p);
$chems = chemicals_list();
?>
<div class="page-head">
  <div><h1>Təmizlik İcrası</h1><p>İşçilər tərəfindən tapşırıqların icrası. Tamamlanmış işlər nəzarətçi təsdiqini gözləyir.</p></div>
  <nav class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= url('execution', ['tab' => $k]) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= h($l) ?></a><?php endforeach; ?></nav>
</div>

<?php if ($ownOnly && !$myWorker): ?><div class="alert alert-err">Hesabınız heç bir işçi profilinə bağlanmayıb. Administratora müraciət edin.</div><?php endif; ?>

<div class="cards-2">
<?php if (!$tasks): ?><div class="card empty-card"><?= icon('check-circle', 'ic ic-xl') ?><p>Bu bölmədə tapşırıq yoxdur.</p></div><?php endif; ?>
<?php foreach ($tasks as $t): $over = task_is_overdue($t); ?>
  <article class="card task-card<?= $over ? ' is-overdue' : '' ?>">
    <header>
      <h3><?= h($t['title']) ?></h3>
      <?= status_pill($t['status'], $over) ?>
    </header>
    <div class="meta"><?= h($t['area_name'] ?: '—') ?><?php if ($t['equipment']): ?> <i>·</i> <?= h($t['equipment']) ?><?php endif; ?> <i>·</i> Məsul: <?= h($t['worker_name'] ?: '—') ?></div>
    <div class="meta mono">Plan: <?= fmt_dt($t['planned_at']) ?> <i>·</i> <?= h($t['frequency']) ?></div>
    <?php if ($t['procedure_text']): ?><div class="box"><strong>Prosedur:</strong> <?= nl2br(h($t['procedure_text'])) ?></div><?php endif; ?>
    <?php if ($t['status'] === 'rejected' && $t['review_note']): ?><div class="box box-red"><strong>Rədd səbəbi:</strong> <?= h($t['review_note']) ?></div><?php endif; ?>
    <?php if (in_array($t['status'], ['awaiting_review', 'approved'], true)): ?>
      <dl class="kv">
        <dt>Faktiki icra vaxtı</dt><dd class="mono"><?= fmt_t($t['actual_start']) ?> – <?= fmt_t($t['actual_end']) ?></dd>
        <dt>Üsul</dt><dd><?= h($t['method'] ?: '—') ?></dd>
        <?php if ($t['review_note']): ?><dt>Nəzarətçi qeydi</dt><dd><?= h($t['review_note']) ?></dd><?php endif; ?>
      </dl>
    <?php endif; ?>
    <footer>
      <span class="muted small">Vasitə: <?= h($t['chem_name'] ?: 'İstifadə edilmir') ?></span>
      <?php if (can('task.execute') && in_array($t['status'], ['pending', 'in_progress', 'rejected'], true)): ?>
      <div class="btn-row">
        <?php if ($t['status'] !== 'in_progress'): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="start"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-soft"><?= icon('play') ?>Başla</button></form>
        <?php endif; ?>
        <button class="btn btn-primary" data-dialog="recordDlg" data-fill='<?= h(json_encode(['id' => $t['id'], 'title' => $t['title'], 'actual_start' => input_dt($t['started_at'] ?: date('Y-m-d H:i:s', time() - 1800)), 'actual_end' => input_dt(now()), 'used_chemical_id' => $t['chemical_id']])) ?>'><?= icon('check') ?>İcranı qeyd et</button>
      </div>
      <?php endif; ?>
    </footer>
  </article>
<?php endforeach; ?>
</div>

<dialog id="recordDlg" class="dlg">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="record"><input type="hidden" name="id">
    <header><h3>İcranı qeyd et</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <p class="muted" data-text="title"></p>
    <div class="grid-2">
      <label class="field"><span>Başlama vaxtı</span><input type="datetime-local" name="actual_start" required></label>
      <label class="field"><span>Bitmə vaxtı</span><input type="datetime-local" name="actual_end" required></label>
      <label class="field span-2"><span>Üsul</span><input name="method" placeholder="məs. Tozsoran və nəm döşəmə yuma"></label>
      <label class="field"><span>İstifadə edilən kimyəvi vasitə</span><select name="used_chemical_id"><?= options($chems, null, 'id', 'name', 'İstifadə edilmir') ?></select></label>
      <label class="field"><span>Sərfiyyat (anbardan çıxılır)</span><input name="chem_qty" inputmode="decimal" placeholder="məs. 0.5"></label>
      <label class="field span-2"><span>Qeyd</span><textarea name="exec_note" rows="2" placeholder="məs. Yoxlama üçün hazırdır."></textarea></label>
    </div>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Təsdiqə göndər</button></footer>
  </form>
</dialog>
