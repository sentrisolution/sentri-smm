<?php
$today = date('Y-m-d');
$ownOnly = role() === 'worker';
$wf = $ownOnly ? ' AND worker_id = ' . (int)(user()['worker_id'] ?? 0) : '';

$k = [
    'today'    => (int)val("SELECT COUNT(*) FROM tasks WHERE substr(planned_at,1,10) = ? $wf", [$today]),
    'done'     => (int)val("SELECT COUNT(*) FROM tasks WHERE substr(planned_at,1,10) = ? AND status IN ('awaiting_review','approved') $wf", [$today]),
    'review'   => (int)val("SELECT COUNT(*) FROM tasks WHERE status = 'awaiting_review' $wf"),
    'overdue'  => (int)val("SELECT COUNT(*) FROM tasks WHERE status IN ('pending','rejected') AND planned_at < ? $wf", [now()]),
    'nc'       => (int)val("SELECT COUNT(*) FROM nonconformities WHERE status <> 'closed'"),
];
$since = date('Y-m-d H:i:s', strtotime('-30 days'));
$hyg = rows("SELECT status, COUNT(*) n FROM hygiene_checks WHERE checked_at >= ? GROUP BY status", [$since]);
$ar  = rows("SELECT status, COUNT(*) n FROM area_checks WHERE checked_at >= ? GROUP BY status", [$since]);
$pct = function (array $r) { $t = array_sum(array_column($r, 'n')); if (!$t) return null; $ok = 0; foreach ($r as $x) if ($x['status'] === 'ok') $ok = $x['n']; return round($ok * 100 / $t); };
$hygPct = $pct($hyg); $areaPct = $pct($ar);

// son 7 gün
$days = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $days[] = [
        'd' => $d,
        'plan' => (int)val("SELECT COUNT(*) FROM tasks WHERE substr(planned_at,1,10) = ? $wf", [$d]),
        'ok'   => (int)val("SELECT COUNT(*) FROM tasks WHERE substr(planned_at,1,10) = ? AND status = 'approved' $wf", [$d]),
    ];
}
$maxBar = max(1, ...array_column($days, 'plan'));

$schedule = rows("SELECT t.*, a.name area_name, w.full_name worker_name FROM tasks t LEFT JOIN areas a ON a.id = t.area_id LEFT JOIN workers w ON w.id = t.worker_id
    WHERE (substr(t.planned_at,1,10) = ? OR (t.status IN ('pending','rejected','in_progress') AND t.planned_at < ?)) " . str_replace('worker_id', 't.worker_id', $wf) . " ORDER BY t.planned_at LIMIT 12", [$today, now()]);
$ncs = rows("SELECT n.*, a.name area_name FROM nonconformities n LEFT JOIN areas a ON a.id = n.area_id WHERE n.status <> 'closed' ORDER BY n.created_at DESC LIMIT 5");
$chemAlerts = rows("SELECT * FROM chemicals WHERE active = 1 AND ((min_stock > 0 AND stock <= min_stock) OR (expiry_date IS NOT NULL AND expiry_date <= ?)) ORDER BY name", [date('Y-m-d', strtotime('+30 days'))]);
$envBad = (int)val('SELECT COUNT(*) FROM env_readings WHERE out_of_range = 1 AND measured_at >= ?', [date('Y-m-d H:i:s', strtotime('-24 hours'))]);
$wd = ['B.', 'B.e', 'Ç.a', 'Ç.', 'C.a', 'C.', 'Ş.'];
?>
<div class="page-head">
  <div><h1>Salam, <?= h(explode(' ', user()['full_name'])[0]) ?></h1><p><?= $ownOnly ? 'Bu gün sizə təyin olunmuş işlər' : 'İstehsalatda təmizlik və gigiyenanın bugünkü vəziyyəti' ?></p></div>
  <?php if (can('plan.manage')): ?><a class="btn btn-primary" href="<?= url('plan', ['edit' => 'new']) ?>"><?= icon('plus') ?>Yeni təmizlik işi</a><?php endif; ?>
</div>

<div class="kpis">
  <a class="kpi" href="<?= url('plan', ['date' => $today]) ?>"><span class="kpi-ic g"><?= icon('calendar') ?></span><div><b><?= $k['done'] ?><small>/<?= $k['today'] ?></small></b><span>Bugünkü işlər icra olunub</span></div></a>
  <a class="kpi" href="<?= url(can('task.review') ? 'reviews' : 'execution', can('task.review') ? [] : ['tab' => 'review']) ?>"><span class="kpi-ic a"><?= icon('shield-check') ?></span><div><b><?= $k['review'] ?></b><span>Yoxlama gözləyir</span></div></a>
  <a class="kpi" href="<?= url('plan', ['status' => 'overdue']) ?>"><span class="kpi-ic r"><?= icon('clock') ?></span><div><b><?= $k['overdue'] ?></b><span>Gecikmiş tapşırıq</span></div></a>
  <a class="kpi" href="<?= url('nc') ?>"><span class="kpi-ic r"><?= icon('alert') ?></span><div><b><?= $k['nc'] ?></b><span>Açıq uyğunsuzluq</span></div></a>
</div>

<div class="dash-grid">
  <section class="card">
    <div class="card-head"><h2>Bugünkü cədvəl</h2><a class="link" href="<?= url('execution') ?>">İcraya keç →</a></div>
    <ul class="timeline">
      <?php if (!$schedule): ?><li class="empty">Bu gün üçün tapşırıq yoxdur.</li><?php endif; ?>
      <?php foreach ($schedule as $t): ?>
      <li>
        <span class="tl-time mono"><?= substr($t['planned_at'], 0, 10) === $today ? fmt_t($t['planned_at']) : fmt_d($t['planned_at']) ?></span>
        <div class="tl-body"><strong><?= h($t['title']) ?></strong><small><?= h($t['area_name'] ?: '—') ?> · <?= h($t['worker_name'] ?: '—') ?></small></div>
        <?= status_pill($t['status'], task_is_overdue($t)) ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card">
    <div class="card-head"><h2>Son 7 gün</h2><span class="legend"><i class="lg-plan"></i>Plan <i class="lg-ok"></i>Təsdiqlənib</span></div>
    <div class="bars">
      <?php foreach ($days as $d): ?>
      <div class="bar-col" title="<?= fmt_d($d['d']) ?>: <?= $d['ok'] ?>/<?= $d['plan'] ?>">
        <div class="bar"><span class="b-plan" style="height:<?= round($d['plan'] * 100 / $maxBar) ?>%"><span class="b-ok" style="height:<?= $d['plan'] ? round($d['ok'] * 100 / $d['plan']) : 0 ?>%"></span></span></div>
        <small><?= $wd[(int)date('w', strtotime($d['d']))] ?></small>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="rings">
      <div class="ring" style="--v:<?= $hygPct ?? 0 ?>"><b><?= $hygPct === null ? '—' : $hygPct . '%' ?></b><span>Gigiyena uyğunluğu<br><small>son 30 gün</small></span></div>
      <div class="ring" style="--v:<?= $areaPct ?? 0 ?>"><b><?= $areaPct === null ? '—' : $areaPct . '%' ?></b><span>Sahə uyğunluğu<br><small>son 30 gün</small></span></div>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2>Açıq uyğunsuzluqlar</h2><a class="link" href="<?= url('nc') ?>">Hamısı →</a></div>
    <ul class="mini-list">
      <?php if (!$ncs): ?><li class="empty">Açıq uyğunsuzluq yoxdur.</li><?php endif; ?>
      <?php foreach ($ncs as $n): ?>
      <li><span class="dot <?= $n['severity'] === 'critical' ? 'dot-red' : 'dot-amber' ?>"></span><div><strong><?= h($n['title']) ?></strong><small><?= h(NC_SOURCES[$n['source']] ?? '') ?> · <?= fmt_dt($n['created_at']) ?></small></div></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card">
    <div class="card-head"><h2>Xəbərdarlıqlar</h2></div>
    <ul class="mini-list">
      <?php if ($envBad): ?><li><span class="dot dot-red"></span><div><strong>Son 24 saatda <?= $envBad ?> limitdən kənar ölçmə</strong><small><a class="link" href="<?= url('env') ?>">Temperatur və rütubət</a></small></div></li><?php endif; ?>
      <?php foreach ($chemAlerts as $c): ?>
      <li><span class="dot dot-amber"></span><div><strong><?= h($c['name']) ?></strong><small><?= $c['min_stock'] > 0 && $c['stock'] <= $c['min_stock'] ? 'Anbar qalığı azdır (' . h((float)$c['stock']) . ' ' . h($c['unit']) . ')' : '' ?><?= $c['expiry_date'] && $c['expiry_date'] <= date('Y-m-d', strtotime('+30 days')) ? ' İstifadə müddəti: ' . fmt_d($c['expiry_date']) : '' ?></small></div></li>
      <?php endforeach; ?>
      <?php if (!$envBad && !$chemAlerts): ?><li class="empty">Xəbərdarlıq yoxdur.</li><?php endif; ?>
    </ul>
  </section>
</div>
