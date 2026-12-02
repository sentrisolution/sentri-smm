<?php
/**
 * İşçi gigiyenası və sahə yoxlaması üçün ümumi modul.
 * $cfg: page, table, subject_col, subject_label, subjects, subject_name_col, items, nc_source, title, subtitle, new_label
 */
function render_checks(array $cfg): void
{
    $page = $cfg['page']; $table = $cfg['table']; $col = $cfg['subject_col'];
    $items = $cfg['items'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_can('check.create');
        $subject = (int)post('subject_id');
        if (!$subject) { flash($cfg['subject_label'] . ' seçilməlidir.', 'err'); redirect(url($page)); }
        $failed = [];
        foreach ($items as $k => $l) if (post("i_$k") === 'nc') $failed[] = $k;
        foreach ((array)post('custom', []) as $c) if (trim((string)$c) !== '') $failed[] = 'custom:' . trim((string)$c);
        $status = $failed ? 'nc' : 'ok';
        $id = insert($table, [
            $col => $subject, 'inspector_id' => user()['id'],
            'checked_at' => from_input_dt(post('checked_at')) ?? now(),
            'failed_items' => json_encode($failed, JSON_UNESCAPED_UNICODE), 'note' => post('note'), 'status' => $status,
        ]);
        if ($failed) {
            $labels = array_map(fn($k) => str_starts_with($k, 'custom:') ? substr($k, 7) : ($items[$k] ?? $k), $failed);
            $name = val("SELECT {$cfg['subject_name_col']} FROM {$cfg['subject_table']} WHERE id = ?", [$subject]);
            $areaId = $cfg['subject_table'] === 'areas' ? $subject : (val('SELECT area_id FROM workers WHERE id = ?', [$subject]) ?: null);
            create_nc($cfg['nc_source'], $id, $cfg['nc_title'] . ': ' . $name, 'Uyğunsuz bəndlər: ' . implode('; ', $labels) . (post('note') ? "\nQeyd: " . post('note') : ''), $areaId ? (int)$areaId : null);
        }
        audit("$table.create", "id=$id status=$status");
        flash($failed ? 'Yoxlama qeyd edildi. ' . count($failed) . ' uyğunsuz bənd uyğunsuzluqlar siyahısına əlavə olundu.' : 'Yoxlama qeyd edildi — hər şey uyğundur.', $failed ? 'err' : 'ok');
        redirect(url($page));
    }

    $subjects = $cfg['subjects'];

    // ---------- Yeni yoxlama formu ----------
    if (get('new') !== null && can('check.create')) { ?>
        <div class="page-head">
          <div><h1><?= h($cfg['new_label']) ?></h1><p>Hər bəndi qiymətləndirin. Uyğunsuz bəndlər avtomatik uyğunsuzluq kimi qeydə alınır.</p></div>
          <a class="btn btn-ghost" href="<?= url($page) ?>"><?= icon('x') ?>Ləğv et</a>
        </div>
        <form method="post" class="card form-card">
          <?= csrf_field() ?>
          <div class="grid-2">
            <label class="field"><span><?= h($cfg['subject_label']) ?> *</span><select name="subject_id" required><?= options($subjects, get('subject'), 'id', $cfg['subject_name_col'], '— Seçin —') ?></select></label>
            <label class="field"><span>Tarix və saat</span><input type="datetime-local" name="checked_at" value="<?= input_dt(now()) ?>"></label>
          </div>
          <div class="checklist">
            <?php foreach ($items as $k => $l): ?>
            <div class="cl-row">
              <span><?= h($l) ?></span>
              <div class="seg">
                <label><input type="radio" name="i_<?= $k ?>" value="ok" checked><span class="s-ok"><?= icon('check') ?>Uyğun</span></label>
                <label><input type="radio" name="i_<?= $k ?>" value="nc"><span class="s-bad"><?= icon('x') ?>Uyğunsuz</span></label>
              </div>
            </div>
            <?php endforeach; ?>
            <div class="cl-row cl-custom"><input name="custom[]" placeholder="Digər uyğunsuzluq (istəyə görə)"></div>
          </div>
          <label class="field"><span>Qeyd</span><textarea name="note" rows="2"></textarea></label>
          <div class="form-actions"><button class="btn btn-primary"><?= icon('check') ?>Yoxlamanı qeyd et</button></div>
        </form>
        <?php return;
    }

    // ---------- Ətraflı baxış ----------
    if ($vid = (int)get('view')) {
        $c = row("SELECT c.*, s.{$cfg['subject_name_col']} subject_name, u.full_name inspector FROM $table c LEFT JOIN {$cfg['subject_table']} s ON s.id = c.$col LEFT JOIN users u ON u.id = c.inspector_id WHERE c.id = ?", [$vid]);
        if (!$c) redirect(url($page));
        $failed = json_decode($c['failed_items'] ?: '[]', true) ?: []; ?>
        <div class="page-head">
          <div><h1><?= h($c['subject_name']) ?></h1><p><?= h($cfg['title']) ?> · <?= fmt_dt($c['checked_at']) ?> · Yoxlayan: <?= h($c['inspector'] ?: '—') ?></p></div>
          <div class="head-actions"><button class="btn btn-ghost" onclick="print()"><?= icon('printer') ?>Çap et</button><a class="btn btn-ghost" href="<?= url($page) ?>">Geri</a></div>
        </div>
        <div class="card form-card">
          <p><?= result_pill($c['status'], count($failed)) ?></p>
          <div class="checklist readonly">
            <?php foreach ($items as $k => $l): $bad = in_array($k, $failed, true); ?>
              <div class="cl-row"><span><?= h($l) ?></span><?= $bad ? '<span class="pill pill-red">' . icon('x') . 'Uyğunsuz</span>' : '<span class="pill pill-green">' . icon('check') . 'Uyğun</span>' ?></div>
            <?php endforeach; ?>
            <?php foreach ($failed as $k): if (!str_starts_with($k, 'custom:')) continue; ?>
              <div class="cl-row"><span><?= h(substr($k, 7)) ?></span><span class="pill pill-red"><?= icon('x') ?>Uyğunsuz</span></div>
            <?php endforeach; ?>
          </div>
          <?php if ($c['note']): ?><div class="box"><strong>Qeyd:</strong> <?= nl2br(h($c['note'])) ?></div><?php endif; ?>
        </div>
        <?php return;
    }

    // ---------- Siyahı ----------
    $where = ''; $p = [];
    if ($s = (int)get('subject')) { $where .= " AND c.$col = ?"; $p[] = $s; }
    if ($st = get('status')) { $where .= ' AND c.status = ?'; $p[] = $st; }
    $list = rows("SELECT c.*, s.{$cfg['subject_name_col']} subject_name, u.full_name inspector" . ($cfg['extra_select'] ?? '') . " FROM $table c
        LEFT JOIN {$cfg['subject_table']} s ON s.id = c.$col LEFT JOIN users u ON u.id = c.inspector_id " . ($cfg['extra_join'] ?? '') . "
        WHERE 1=1 $where ORDER BY c.checked_at DESC LIMIT 300", $p); ?>
    <div class="page-head">
      <div><h1><?= h($cfg['title']) ?></h1><p><?= h($cfg['subtitle']) ?></p></div>
      <?php if (can('check.create')): ?><a class="btn btn-primary" href="<?= url($page, ['new' => 1]) ?>"><?= icon('plus') ?><?= h($cfg['new_label']) ?></a><?php endif; ?>
    </div>
    <form class="card filters" method="get">
      <input type="hidden" name="p" value="<?= h($page) ?>">
      <select name="subject" onchange="this.form.submit()"><?= options($subjects, get('subject'), 'id', $cfg['subject_name_col'], 'Hamısı') ?></select>
      <select name="status" onchange="this.form.submit()"><?= options(['ok' => 'Uyğundur', 'nc' => 'Uyğunsuzluq var'], get('status'), 'id', 'name', 'Bütün nəticələr') ?></select>
    </form>
    <div class="card table-card">
      <table class="table">
        <thead><tr><th><?= h($cfg['subject_label']) ?></th><th>Yoxlayan</th><?= isset($cfg['extra_th']) ? '<th>' . h($cfg['extra_th']) . '</th>' : '' ?><th>Tarix və saat</th><th>Uyğunsuz bəndlər</th><th>Nəticə</th><th class="r">Baxış</th></tr></thead>
        <tbody>
        <?php if (!$list): ?><tr><td colspan="7" class="empty">Hələ yoxlama qeydə alınmayıb.</td></tr><?php endif; ?>
        <?php foreach ($list as $c): $failed = json_decode($c['failed_items'] ?: '[]', true) ?: [];
            $labels = array_map(fn($k) => str_starts_with($k, 'custom:') ? substr($k, 7) : ($items[$k] ?? $k), $failed); ?>
          <tr>
            <td><strong><?= h($c['subject_name']) ?></strong></td>
            <td><?= h($c['inspector'] ?: '—') ?></td>
            <?php if (isset($cfg['extra_th'])): ?><td><?= h($c['extra'] ?? '—') ?></td><?php endif; ?>
            <td class="mono"><?= fmt_dt($c['checked_at']) ?></td>
            <td><?= $failed ? '<span class="t-red">' . count($failed) . ' bənd (' . h(implode(', ', $labels)) . ')</span>' : '<span class="muted">Yoxdur</span>' ?></td>
            <td><?= result_pill($c['status']) ?></td>
            <td class="r"><a class="link" href="<?= url($page, ['view' => $c['id']]) ?>"><?= icon('eye') ?>Ətraflı</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php }
