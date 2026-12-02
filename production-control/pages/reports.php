<?php
require_can('reports.view');

$from = get('from', date('Y-m-01'));
$to   = get('to', date('Y-m-d'));
$isDate = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d);
if (!$isDate($from)) $from = date('Y-m-01');
if (!$isDate($to)) $to = date('Y-m-d');
$f = $from . ' 00:00:00'; $t = $to . ' 23:59:59';

// ---------- CSV ixracı ----------
if ($exp = get('export')) {
    $sets = [
        'tasks' => ['Təmizlik işləri', 'SELECT t.id, t.title "İş", a.name "Sahə", t.equipment "Avadanlıq", t.cleaning_type "Növ", t.frequency "Tezlik", t.planned_at "Plan", w.full_name "Məsul", t.priority "Prioritet", t.status "Status", t.actual_start "Başlama", t.actual_end "Bitmə", t.method "Üsul", u.full_name "Yoxlayan", t.reviewed_at "Yoxlama vaxtı", t.review_note "Yoxlama qeydi" FROM tasks t LEFT JOIN areas a ON a.id=t.area_id LEFT JOIN workers w ON w.id=t.worker_id LEFT JOIN users u ON u.id=t.reviewed_by WHERE t.planned_at BETWEEN ? AND ? ORDER BY t.planned_at'],
        'hygiene' => ['İşçi gigiyenası', 'SELECT c.id, w.full_name "İşçi", u.full_name "Yoxlayan", c.checked_at "Tarix", c.status "Nəticə", c.failed_items "Uyğunsuz bəndlər", c.note "Qeyd" FROM hygiene_checks c LEFT JOIN workers w ON w.id=c.worker_id LEFT JOIN users u ON u.id=c.inspector_id WHERE c.checked_at BETWEEN ? AND ? ORDER BY c.checked_at'],
        'area' => ['Sahə yoxlamaları', 'SELECT c.id, a.name "Sahə", u.full_name "Yoxlayan", c.checked_at "Tarix", c.status "Nəticə", c.failed_items "Uyğunsuz bəndlər", c.note "Qeyd" FROM area_checks c LEFT JOIN areas a ON a.id=c.area_id LEFT JOIN users u ON u.id=c.inspector_id WHERE c.checked_at BETWEEN ? AND ? ORDER BY c.checked_at'],
        'env' => ['Temperatur və rütubət', 'SELECT r.id, a.name "Sahə", r.temperature "Temperatur", r.humidity "Rütubət", r.measured_at "Tarix", u.full_name "Ölçən", r.out_of_range "Limitdən kənar", r.note "Qeyd" FROM env_readings r LEFT JOIN areas a ON a.id=r.area_id LEFT JOIN users u ON u.id=r.user_id WHERE r.measured_at BETWEEN ? AND ? ORDER BY r.measured_at'],
        'nc' => ['Uyğunsuzluqlar', 'SELECT n.id, n.source "Mənbə", n.title "Başlıq", n.description "Təsvir", a.name "Sahə", n.severity "Ciddilik", n.status "Status", n.corrective_action "Düzəldici tədbir", n.responsible "Məsul", n.due_date "Son tarix", n.created_at "Yaradılıb", n.closed_at "Bağlanıb" FROM nonconformities n LEFT JOIN areas a ON a.id=n.area_id WHERE n.created_at BETWEEN ? AND ? ORDER BY n.created_at'],
    ];
    if (isset($sets[$exp])) {
        $data = rows($sets[$exp][1], [$f, $t]);
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $exp . "_{$from}_{$to}.csv\"");
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel üçün UTF-8 BOM
        if ($data) fputcsv($out, array_keys($data[0]), ';');
        foreach ($data as $r) fputcsv($out, $r, ';');
        exit;
    }
}

$byArea = rows("SELECT a.name,
    SUM(CASE WHEN t.id IS NOT NULL THEN 1 ELSE 0 END) total,
    SUM(CASE WHEN t.status = 'approved' THEN 1 ELSE 0 END) approved,
    SUM(CASE WHEN t.status = 'rejected' THEN 1 ELSE 0 END) rejected,
    SUM(CASE WHEN t.status = 'awaiting_review' THEN 1 ELSE 0 END) review,
    SUM(CASE WHEN t.status IN ('pending','rejected','in_progress') AND t.planned_at < ? THEN 1 ELSE 0 END) overdue
    FROM areas a LEFT JOIN tasks t ON t.area_id = a.id AND t.planned_at BETWEEN ? AND ?
    WHERE a.active = 1 GROUP BY a.id, a.name ORDER BY a.name", [now(), $f, $t]);

$byWorker = rows("SELECT w.full_name,
    COUNT(c.id) checks, SUM(CASE WHEN c.status = 'ok' THEN 1 ELSE 0 END) ok,
    (SELECT COUNT(*) FROM tasks t WHERE t.worker_id = w.id AND t.status = 'approved' AND t.planned_at BETWEEN ? AND ?) tasks_ok
    FROM workers w LEFT JOIN hygiene_checks c ON c.worker_id = w.id AND c.checked_at BETWEEN ? AND ?
    WHERE w.active = 1 GROUP BY w.id, w.full_name ORDER BY w.full_name", [$f, $t, $f, $t]);

$ncBySrc = rows("SELECT source, COUNT(*) n, SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) closed FROM nonconformities WHERE created_at BETWEEN ? AND ? GROUP BY source", [$f, $t]);
$totals = ['total' => array_sum(array_column($byArea, 'total')), 'approved' => array_sum(array_column($byArea, 'approved'))];
$exUrl = fn($e) => url('reports', ['from' => $from, 'to' => $to, 'export' => $e]);
?>
<div class="page-head">
  <div><h1>Hesabatlar</h1><p><?= fmt_d($from) ?> – <?= fmt_d($to) ?> dövrü üzrə xülasə</p></div>
  <div class="head-actions no-print"><button class="btn btn-ghost" onclick="print()"><?= icon('printer') ?>Çap / PDF</button></div>
</div>

<form class="card filters no-print" method="get">
  <input type="hidden" name="p" value="reports">
  <label class="inline-field">Başlanğıc <input type="date" name="from" value="<?= h($from) ?>"></label>
  <label class="inline-field">Son <input type="date" name="to" value="<?= h($to) ?>"></label>
  <button class="btn btn-soft">Göstər</button>
  <div class="export">
    <span class="muted small">CSV (Excel):</span>
    <?php foreach (['tasks' => 'Təmizlik', 'hygiene' => 'Gigiyena', 'area' => 'Sahə', 'env' => 'Temp./Rütubət', 'nc' => 'Uyğunsuzluq'] as $k => $l): ?>
      <a class="chip" href="<?= $exUrl($k) ?>"><?= icon('download') ?><?= $l ?></a>
    <?php endforeach; ?>
  </div>
</form>

<div class="kpis">
  <div class="kpi"><span class="kpi-ic g"><?= icon('check-square') ?></span><div><b><?= $totals['approved'] ?><small>/<?= $totals['total'] ?></small></b><span>Təsdiqlənmiş təmizlik işi</span></div></div>
  <div class="kpi"><span class="kpi-ic g"><?= icon('chart') ?></span><div><b><?= $totals['total'] ? round($totals['approved'] * 100 / $totals['total']) : 0 ?>%</b><span>Plan icrası</span></div></div>
  <div class="kpi"><span class="kpi-ic r"><?= icon('alert') ?></span><div><b><?= array_sum(array_column($ncBySrc, 'n')) ?></b><span>Uyğunsuzluq qeydə alınıb</span></div></div>
  <div class="kpi"><span class="kpi-ic a"><?= icon('check-circle') ?></span><div><b><?= array_sum(array_column($ncBySrc, 'closed')) ?></b><span>Uyğunsuzluq bağlanıb</span></div></div>
</div>

<div class="card table-card">
  <div class="card-head"><h2>Sahələr üzrə təmizlik icrası</h2></div>
  <table class="table">
    <thead><tr><th>Sahə</th><th>Plan</th><th>Təsdiqlənib</th><th>Yoxlamada</th><th>Rədd edilib</th><th>Gecikmiş</th><th>İcra %</th></tr></thead>
    <tbody>
    <?php foreach ($byArea as $r): $p = $r['total'] ? round($r['approved'] * 100 / $r['total']) : null; ?>
      <tr><td><strong><?= h($r['name']) ?></strong></td><td><?= (int)$r['total'] ?></td><td><?= (int)$r['approved'] ?></td><td><?= (int)$r['review'] ?></td><td><?= (int)$r['rejected'] ?></td><td class="<?= $r['overdue'] ? 't-red' : '' ?>"><?= (int)$r['overdue'] ?></td>
        <td><?php if ($p === null): ?><span class="muted">—</span><?php else: ?><div class="progress"><span style="width:<?= $p ?>%"></span></div><small class="mono"><?= $p ?>%</small><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="cards-2">
  <div class="card table-card">
    <div class="card-head"><h2>İşçilər üzrə</h2></div>
    <table class="table">
      <thead><tr><th>İşçi</th><th>Təsdiqlənmiş iş</th><th>Gigiyena yoxlaması</th><th>Uyğunluq</th></tr></thead>
      <tbody>
      <?php foreach ($byWorker as $r): ?>
        <tr><td><strong><?= h($r['full_name']) ?></strong></td><td><?= (int)$r['tasks_ok'] ?></td><td><?= (int)$r['checks'] ?></td><td><?= $r['checks'] ? round($r['ok'] * 100 / $r['checks']) . '%' : '—' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card table-card">
    <div class="card-head"><h2>Uyğunsuzluqlar mənbəyə görə</h2></div>
    <table class="table">
      <thead><tr><th>Mənbə</th><th>Qeydə alınıb</th><th>Bağlanıb</th></tr></thead>
      <tbody>
      <?php if (!$ncBySrc): ?><tr><td colspan="3" class="empty">Bu dövrdə uyğunsuzluq yoxdur.</td></tr><?php endif; ?>
      <?php foreach ($ncBySrc as $r): ?>
        <tr><td><?= h(NC_SOURCES[$r['source']] ?? $r['source']) ?></td><td><?= (int)$r['n'] ?></td><td><?= (int)$r['closed'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
