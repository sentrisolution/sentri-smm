<?php
require_can('task.review');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = row("SELECT * FROM tasks WHERE id = ? AND status = 'awaiting_review'", [(int)post('id')]);
    if (!$t) { flash('Tapşırıq artıq yoxlanılıb və ya tapılmadı.', 'err'); redirect(url('reviews')); }
    $note = (string)post('review_note');
    $base = ['reviewed_by' => user()['id'], 'reviewed_at' => now(), 'review_note' => $note];

    if (post('decision') === 'approve') {
        update('tasks', (int)$t['id'], $base + ['status' => 'approved']);
        $msg = 'İcra təsdiqləndi.';
        // təkrarlanan tapşırıq üçün növbətisini yarat
        $interval = FREQUENCIES[$t['frequency']] ?? null;
        if ($interval) {
            $next = date('Y-m-d H:i:s', strtotime($interval, strtotime($t['planned_at'])));
            while (strtotime($next) < time() - 3600) $next = date('Y-m-d H:i:s', strtotime($interval, strtotime($next)));
            $exists = val("SELECT COUNT(*) FROM tasks WHERE parent_id = ?", [$t['id']]);
            if (!$exists) {
                insert('tasks', [
                    'title' => $t['title'], 'area_id' => $t['area_id'], 'equipment' => $t['equipment'], 'cleaning_type' => $t['cleaning_type'],
                    'frequency' => $t['frequency'], 'planned_at' => $next, 'worker_id' => $t['worker_id'], 'priority' => $t['priority'],
                    'chemical_id' => $t['chemical_id'], 'procedure_text' => $t['procedure_text'], 'status' => 'pending',
                    'parent_id' => $t['id'], 'created_by' => user()['id'], 'created_at' => now(),
                ]);
                $msg .= ' Növbəti tapşırıq yaradıldı: ' . fmt_dt($next) . '.';
            }
        }
        audit('task.approve', 'id=' . $t['id']);
        flash($msg);
    } else {
        if (trim($note) === '') { flash('Rədd edərkən səbəb mütləq yazılmalıdır.', 'err'); redirect(url('reviews')); }
        update('tasks', (int)$t['id'], $base + ['status' => 'rejected']);
        if (post('create_nc')) {
            create_nc('cleaning', (int)$t['id'], 'Təmizlik qəbul edilmədi: ' . $t['title'], $note, $t['area_id'] ? (int)$t['area_id'] : null, $t['priority'] === 'critical' ? 'critical' : 'normal');
        }
        audit('task.reject', 'id=' . $t['id']);
        flash('İcra rədd edildi, tapşırıq yenidən icraya qaytarıldı.', 'err');
    }
    redirect(url('reviews'));
}

$tab = get('tab', 'pending');
$pendingCount = (int)val("SELECT COUNT(*) FROM tasks WHERE status = 'awaiting_review'");
$historyCount = (int)val("SELECT COUNT(*) FROM tasks WHERE reviewed_at IS NOT NULL");
$sql = 'SELECT t.*, a.name area_name, w.full_name worker_name, c.name chem_name, r.full_name reviewer FROM tasks t
    LEFT JOIN areas a ON a.id = t.area_id LEFT JOIN workers w ON w.id = t.worker_id LEFT JOIN chemicals c ON c.id = COALESCE(t.used_chemical_id, t.chemical_id)
    LEFT JOIN users r ON r.id = t.reviewed_by ';
$tasks = $tab === 'history'
    ? rows($sql . 'WHERE t.reviewed_at IS NOT NULL ORDER BY t.reviewed_at DESC LIMIT 200')
    : rows($sql . "WHERE t.status = 'awaiting_review' ORDER BY t.actual_end ASC");
?>
<div class="page-head">
  <div><h1>Təmizlik Yoxlamaları</h1><p>İcra edilmiş təmizlik işlərinin nəzarətçi tərəfindən yoxlanılması və təsdiqi</p></div>
  <nav class="tabs">
    <a href="<?= url('reviews') ?>" class="<?= $tab !== 'history' ? 'on' : '' ?>">Yoxlama gözləyənlər (<?= $pendingCount ?>)</a>
    <a href="<?= url('reviews', ['tab' => 'history']) ?>" class="<?= $tab === 'history' ? 'on' : '' ?>">Yoxlama tarixçəsi (<?= $historyCount ?>)</a>
  </nav>
</div>

<?php if ($tab === 'history'): ?>
<div class="card table-card">
  <table class="table">
    <thead><tr><th>Təmizlik işi</th><th>İcraçı</th><th>Faktiki icra</th><th>Yoxlayan</th><th>Yoxlama vaxtı</th><th>Qərar</th><th>Qeyd</th></tr></thead>
    <tbody>
    <?php if (!$tasks): ?><tr><td colspan="7" class="empty">Hələ yoxlama aparılmayıb.</td></tr><?php endif; ?>
    <?php foreach ($tasks as $t): ?>
      <tr>
        <td><strong><?= h($t['title']) ?></strong><small><?= h($t['area_name']) ?></small></td>
        <td><?= h($t['worker_name'] ?: '—') ?></td>
        <td class="mono"><?= fmt_d($t['actual_start']) ?> · <?= fmt_t($t['actual_start']) ?>–<?= fmt_t($t['actual_end']) ?></td>
        <td><?= h($t['reviewer'] ?: '—') ?></td>
        <td class="mono"><?= fmt_dt($t['reviewed_at']) ?></td>
        <td><?= $t['status'] === 'rejected' ? '<span class="pill pill-red">' . icon('x-circle') . 'Rədd edildi</span>' : '<span class="pill pill-green">' . icon('check-circle') . 'Təsdiqləndi</span>' ?></td>
        <td class="muted"><?= h($t['review_note'] ?: '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
<div class="cards-2">
  <?php if (!$tasks): ?><div class="card empty-card"><?= icon('shield-check', 'ic ic-xl') ?><p>Yoxlama gözləyən iş yoxdur.</p></div><?php endif; ?>
  <?php foreach ($tasks as $t): ?>
  <article class="card task-card">
    <header><h3><?= h($t['title']) ?></h3><span class="pill pill-amber"><?= icon('clock') ?>Yoxlama gözləyir</span></header>
    <div class="meta"><?= h($t['area_name'] ?: '—') ?> <i>·</i> İcraçı: <?= h($t['worker_name'] ?: '—') ?></div>
    <dl class="kv box">
      <dt>Faktiki icra vaxtı</dt><dd class="mono"><?= fmt_t($t['actual_start']) ?> – <?= fmt_t($t['actual_end']) ?> <span class="muted">(<?= fmt_d($t['actual_start']) ?>)</span></dd>
      <dt>Üsul</dt><dd><?= h($t['method'] ?: '—') ?></dd>
      <dt>Kimyəvi vasitə</dt><dd><?= h($t['chem_name'] ?: 'İstifadə edilmir') ?></dd>
      <dt class="full">Qeyd: <span><?= h($t['exec_note'] ?: '—') ?></span></dt>
    </dl>
    <footer><span></span><button class="btn btn-primary" data-dialog="decideDlg" data-fill='<?= h(json_encode(['id' => $t['id'], 'title' => $t['title']])) ?>'><?= icon('shield-check') ?>Yoxla və qərar ver</button></footer>
  </article>
  <?php endforeach; ?>
</div>

<dialog id="decideDlg" class="dlg">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="id">
    <header><h3>Yoxlama qərarı</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <p class="muted" data-text="title"></p>
    <div class="choice">
      <label><input type="radio" name="decision" value="approve" checked><span class="c-ok"><?= icon('check-circle') ?>Təsdiqlə — təmizlik qəbul edilir</span></label>
      <label><input type="radio" name="decision" value="reject"><span class="c-bad"><?= icon('x-circle') ?>Rədd et — yenidən icraya qaytar</span></label>
    </div>
    <label class="field"><span>Nəzarətçi qeydi (rədd edərkən mütləqdir)</span><textarea name="review_note" rows="3"></textarea></label>
    <label class="check"><input type="checkbox" name="create_nc" value="1" checked> Rədd edilərsə uyğunsuzluq qeydə alınsın</label>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Qərarı yadda saxla</button></footer>
  </form>
</dialog>
<?php endif; ?>
