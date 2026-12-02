<?php
require_can('users.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    $me = (int)user()['id'];
    if (post('action') === 'toggle') {
        if ($id === $me) { flash('Öz hesabınızı deaktiv edə bilməzsiniz.', 'err'); redirect(url('users')); }
        q('UPDATE users SET active = 1 - active WHERE id = ?', [$id]);
        audit('user.toggle', "id=$id");
        flash('Hesabın statusu dəyişdirildi.');
        redirect(url('users'));
    }
    $username = (string)post('username'); $pass = (string)post('password');
    $role = array_key_exists(post('role'), ROLES) ? post('role') : 'worker';
    if (!preg_match('/^[a-zA-Z0-9._-]{3,32}$/', $username)) { flash('İstifadəçi adı 3–32 simvol olmalıdır (hərf, rəqəm, . _ -).', 'err'); redirect(url('users')); }
    if (val('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?', [$username, $id])) { flash('Bu istifadəçi adı artıq mövcuddur.', 'err'); redirect(url('users')); }
    if ((!$id || $pass !== '') && mb_strlen($pass) < 8) { flash('Parol ən azı 8 simvol olmalıdır.', 'err'); redirect(url('users')); }
    if ($id === $me && $role !== 'admin') { flash('Öz administrator rolunuzu dəyişə bilməzsiniz.', 'err'); redirect(url('users')); }
    $d = ['username' => $username, 'full_name' => post('full_name') ?: $username, 'role' => $role, 'worker_id' => nullable(post('worker_id'))];
    if ($pass !== '') $d['password_hash'] = password_hash($pass, PASSWORD_DEFAULT);
    if ($id) update('users', $id, $d); else $id = insert('users', $d + ['active' => 1, 'created_at' => now()]);
    audit('user.save', "id=$id role=$role");
    flash('İstifadəçi yadda saxlanıldı.');
    redirect(url('users'));
}

$users = rows('SELECT u.*, w.full_name worker_name FROM users u LEFT JOIN workers w ON w.id = u.worker_id ORDER BY u.active DESC, u.full_name');
$blank = ['id' => '', 'username' => '', 'full_name' => '', 'role' => 'worker', 'worker_id' => ''];
?>
<div class="page-head">
  <div><h1>İstifadəçilər</h1><p>Sistemə giriş hesabları və rollar</p></div>
  <button class="btn btn-primary" data-dialog="uDlg" data-fill='<?= h(json_encode($blank)) ?>'><?= icon('plus') ?>Yeni istifadəçi</button>
</div>

<div class="roles-info">
  <div><b>Administrator</b> — bütün bölmələr, istifadəçilərin idarə edilməsi</div>
  <div><b>Nəzarətçi</b> — plan, təsdiq, yoxlamalar, kimyəvi vasitələr, uyğunsuzluqlar, hesabatlar</div>
  <div><b>İşçi</b> — yalnız özünə təyin olunmuş işlərin icrası və temperatur/rütubət qeydi</div>
</div>

<div class="card table-card">
  <table class="table">
    <thead><tr><th>Ad</th><th>İstifadəçi adı</th><th>Rol</th><th>Bağlı işçi</th><th>Son giriş</th><th>Status</th><th class="r">Əməliyyat</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr class="<?= $u['active'] ? '' : 'is-off' ?>">
        <td><strong><?= h($u['full_name']) ?></strong></td>
        <td class="mono"><?= h($u['username']) ?></td>
        <td><span class="tag <?= $u['role'] === 'admin' ? 'tag-green' : 'tag-muted' ?>"><?= h(ROLES[$u['role']] ?? $u['role']) ?></span></td>
        <td><?= h($u['worker_name'] ?: '—') ?></td>
        <td class="mono"><?= fmt_dt($u['last_login']) ?></td>
        <td><?= $u['active'] ? '<span class="pill pill-green">Aktiv</span>' : '<span class="pill pill-gray">Deaktiv</span>' ?></td>
        <td class="r nowrap">
          <button class="icon-btn" data-dialog="uDlg" data-fill='<?= h(json_encode(array_intersect_key($u, $blank))) ?>'><?= icon('edit') ?></button>
          <?php if ((int)$u['id'] !== (int)user()['id']): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="icon-btn <?= $u['active'] ? 'danger' : '' ?>" title="<?= $u['active'] ? 'Deaktiv et' : 'Aktiv et' ?>"><?= icon($u['active'] ? 'x-circle' : 'check-circle') ?></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<dialog id="uDlg" class="dlg">
  <form method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="id">
    <header><h3>İstifadəçi</h3><button type="button" class="icon-btn" data-close><?= icon('x') ?></button></header>
    <div class="grid-2">
      <label class="field span-2"><span>Ad, soyad</span><input name="full_name"></label>
      <label class="field"><span>İstifadəçi adı *</span><input name="username" required autocomplete="off"></label>
      <label class="field"><span>Parol <small class="muted">(redaktədə boş = dəyişmir)</small></span><input type="password" name="password" autocomplete="new-password" minlength="8"></label>
      <label class="field"><span>Rol</span><select name="role"><?= options(ROLES, 'worker') ?></select></label>
      <label class="field"><span>Bağlı işçi profili</span><select name="worker_id"><?= options(workers_list(), null, 'id', 'full_name', '— Yoxdur —') ?></select></label>
    </div>
    <footer><button type="button" class="btn btn-ghost" data-close>Ləğv et</button><button class="btn btn-primary"><?= icon('check') ?>Yadda saxla</button></footer>
  </form>
</dialog>
