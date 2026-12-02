<?php
$u = user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cur = (string)post('current'); $new = (string)post('new'); $new2 = (string)post('new2');
    if (!password_verify($cur, $u['password_hash'])) flash('Hazırkı parol yanlışdır.', 'err');
    elseif (mb_strlen($new) < 8) flash('Yeni parol ən azı 8 simvol olmalıdır.', 'err');
    elseif ($new !== $new2) flash('Yeni parollar eyni deyil.', 'err');
    else {
        update('users', (int)$u['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        audit('user.password');
        flash('Parol dəyişdirildi.');
    }
    redirect(url('profile'));
}
?>
<div class="page-head"><div><h1>Profil</h1><p><?= h($u['full_name']) ?> · <?= h(ROLES[$u['role']]) ?> · <span class="mono"><?= h($u['username']) ?></span></p></div></div>
<form method="post" class="card form-card narrow">
  <?= csrf_field() ?>
  <h2>Parolu dəyiş</h2>
  <label class="field"><span>Hazırkı parol</span><input type="password" name="current" required autocomplete="current-password"></label>
  <label class="field"><span>Yeni parol</span><input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
  <label class="field"><span>Yeni parol (təkrar)</span><input type="password" name="new2" required minlength="8" autocomplete="new-password"></label>
  <div class="form-actions"><button class="btn btn-primary"><?= icon('key') ?>Dəyiş</button></div>
</form>
