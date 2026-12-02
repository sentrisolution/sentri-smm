<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_can('env.create');
    $area = row('SELECT * FROM areas WHERE id = ?', [(int)post('area_id')]);
    $t = post('temperature') === '' ? null : (float)str_replace(',', '.', (string)post('temperature'));
    $hu = post('humidity') === '' ? null : (float)str_replace(',', '.', (string)post('humidity'));
    if (!$area || ($t === null && $hu === null)) { flash('Sahə və ən azı bir göstərici daxil edilməlidir.', 'err'); redirect(url('env')); }

    $issues = [];
    if ($t !== null && $area['t_min'] !== null && $t < $area['t_min']) $issues[] = "Temperatur aşağıdır: {$t}°C (min {$area['t_min']}°C)";
    if ($t !== null && $area['t_max'] !== null && $t > $area['t_max']) $issues[] = "Temperatur yüksəkdir: {$t}°C (maks {$area['t_max']}°C)";
    if ($hu !== null && $area['h_min'] !== null && $hu < $area['h_min']) $issues[] = "Rütubət aşağıdır: {$hu}% (min {$area['h_min']}%)";
    if ($hu !== null && $area['h_max'] !== null && $hu > $area['h_max']) $issues[] = "Rütubət yüksəkdir: {$hu}% (maks {$area['h_max']}%)";

    $id = insert('env_readings', ['area_id' => $area['id'], 'temperature' => $t, 'humidity' => $hu, 'measured_at' => from_input_dt(post('measured_at')) ?? now(), 'user_id' => user()['id'], 'out_of_range' => $issues ? 1 : 0, 'note' => post('note')]);
    if ($issues) create_nc('env', $id, 'Limitdən kənar göstərici: ' . $area['name'], implode('; ', $issues), (int)$area['id']);
    audit('env.create', "id=$id");
    flash($issues ? 'Ölçmə qeyd edildi. Limitdən kənar göstərici — uyğunsuzluq yaradıldı.' : 'Ölçmə qeyd edildi.', $issues ? 'err' : 'ok');
    redirect(url('env'));
}

$areas = areas_list();
// hər sahə üzrə son ölçmə
$latest = [];
foreach (rows('SELECT r.* FROM env_readings r JOIN (SELECT area_id, MAX(measured_at) m FROM env_readings GROUP BY area_id) x ON x.area_id = r.area_id AND x.m = r.measured_at') as $r) $latest[$r['area_id']] = $r;

$where = ''; $p = [];
if ($a = (int)get('area')) { $where = 'WHERE r.area_id = ?'; $p[] = $a; }
$list = rows("SELECT r.*, a.name area_name, a.t_min, a.t_max, a.h_min, a.h_max, u.full_name user_name FROM env_readings r LEFT JOIN areas a ON a.id = r.area_id LEFT JOIN users u ON u.id = r.user_id $where ORDER BY r.measured_at DESC LIMIT 300", $p);

function range_txt($min, $max, string $u): string
{
    if ($min === null && $max === null) return 'limit yoxdur';
    return ($min ?? '…') . ' – ' . ($max ?? '…') . $u;
}
?>
<div class="page-head">
  <div><h1>Temperatur və Rütubət</h1><p>Sahələr üzrə mikroiqlim göstəricilərinin qeydiyyatı və limitlərə nəzarət</p></div>
  <?php if (can('env.create')): ?><button class="btn btn-primary" data-dialog="envDlg"><?= icon('plus') ?>Yeni ölçmə</button><?php endif; ?>
</div>

<div class="stat-grid">
  <?php foreach ($areas as $a): $r = $latest[$a['id']] ?? null; ?>
  <div class="card env-tile<?= $r && $r['out_of_range'] ? ' bad' : '' ?>">
    <div class="env-name"><?= h($a['name']) ?></div>
    <?php if ($r): ?>
      <div class="env-vals">
        <span><?= icon('thermo') ?><b><?= $r['temperature'] !== null ? h($r['temperature']) . '°C' : '—' ?></b></span>
        <span><?= icon('droplet') ?><b><?= $r['humidity'] !== null ? h($r['humidity']) . '%' : '—' ?></b></span>
      </div>
      <small class="mono"><?= fmt_dt($r['measured_at']) ?></small>
    <?php else: ?><small class="muted">Ölçmə yoxdur</small><?php endif; ?>
    <small class="muted">Limit: <?= range_txt($a['t_min'], $a['t_max'], '°C') ?> · <?= range_txt($a['h_min'], $a['h_max'], '%') ?></small>
  </div>
  <?php endforeach; ?>
</div>

<form class="card filters" method="get">
  <input type="hidden" name="p" value="env">
  <select name="area" onchange="this.form.submit()"><?= options($areas, get('area'), 'id', 'name', 'Bütün sahələr') ?></select>
</form>

<div class="card table-card">
  <table class="table">
    <thead><tr><th>Sahə</th><th>Temperatur</th><th>Rütubət</th><th>Tarix və saat</th><th>Ölçən</th><th>Nəticə</th><th>Qeyd</th></tr></thead>
    <tbody>
    <?php if (!$list): ?><tr><td colspan="7" class="empty">Ölçmə qeydə alınmayıb.</td></tr><?php endif; ?>
    <?php foreach ($list as $r): ?>
      <tr>
        <td><strong><?= h($r['area_name']) ?></strong></td>
        <td class="mono"><?= $r['temperature'] !== null ? h($r['temperature']) . ' °C' : '—' ?></td>
        <td class="mono"><?= $r['humidity'] !== null ? h($r['humidity']) . ' %' : '—' ?></td>
        <td class="mono"><?= fmt_dt($r['measured_at']) ?></td>
        <td><?= h($r['user_name'] ?: '—') ?></td>
        <td><?= $r['out_of_range'] ? '<span class="pill pill-red">' . icon('alert') . 'Limitdən kənar</span>' : '<span class="pill pill-green">' . icon('check-circle') . 'Normada</span>' ?></td>
        <td class="muted"><?= h($r['note'] ?: '') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<dialog id="envDlg" class="dlg">
  <form method="post">
    <?= csrf_field() ?>
    <header><h3>Yeni ölçmə</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <div class="grid-2">
      <label class="field span-2"><span>Sahə *</span><select name="area_id" required><?= options($areas, null, 'id', 'name', '— Seçin —') ?></select></label>
      <label class="field"><span>Temperatur (°C)</span><input name="temperature" inputmode="decimal"></label>
      <label class="field"><span>Rütubət (%)</span><input name="humidity" inputmode="decimal"></label>
      <label class="field span-2"><span>Tarix və saat</span><input type="datetime-local" name="measured_at" value="<?= input_dt(now()) ?>"></label>
      <label class="field span-2"><span>Qeyd</span><input name="note"></label>
    </div>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Qeyd et</button></footer>
  </form>
</dialog>
