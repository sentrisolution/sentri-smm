<?php
require __DIR__ . '/inc/bootstrap.php';

if (user()) redirect(url('dashboard'));

$setup = (int)val('SELECT COUNT(*) FROM users') === 0;
$error = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ($setup) {
        // İlk işə salınma: administrator hesabı yaradılır
        $u = post('username'); $n = post('full_name'); $p = (string)post('password'); $p2 = (string)post('password2');
        if (!preg_match('/^[a-zA-Z0-9._-]{3,32}$/', (string)$u)) $error = 'İstifadəçi adı 3–32 simvol olmalıdır (hərf, rəqəm, . _ -).';
        elseif (mb_strlen($p) < 8) $error = 'Parol ən azı 8 simvol olmalıdır.';
        elseif ($p !== $p2) $error = 'Parollar eyni deyil.';
        else {
            $id = insert('users', ['username' => $u, 'password_hash' => password_hash($p, PASSWORD_DEFAULT), 'full_name' => $n ?: 'Sistem Administratoru', 'role' => 'admin', 'active' => 1, 'created_at' => now()]);
            session_regenerate_id(true);
            $_SESSION['uid'] = $id;
            audit('setup', 'İlk administrator yaradıldı');
            flash('Administrator hesabı yaradıldı. İndi sahələri, işçiləri və kimyəvi vasitələri əlavə edin.');
            redirect(url('master'));
        }
    } else {
        q('DELETE FROM login_attempts WHERE attempted_at < ?', [time() - 900]);
        $fails = (int)val('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [$ip]);
        if ($fails >= 5) {
            $error = 'Çox sayda uğursuz cəhd. 15 dəqiqə sonra yenidən yoxlayın.';
        } else {
            $u = row('SELECT * FROM users WHERE username = ? AND active = 1', [post('username')]);
            if ($u && password_verify((string)post('password'), $u['password_hash'])) {
                q('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    update('users', (int)$u['id'], ['password_hash' => password_hash((string)post('password'), PASSWORD_DEFAULT)]);
                }
                session_regenerate_id(true);
                $_SESSION['uid'] = (int)$u['id'];
                update('users', (int)$u['id'], ['last_login' => now()]);
                audit('login');
                redirect(url('dashboard'));
            }
            insert('login_attempts', ['ip' => $ip, 'attempted_at' => time()]);
            usleep(400000);
            $error = 'İstifadəçi adı və ya parol yanlışdır.';
        }
    }
}
?><!doctype html>
<html lang="az">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Giriş — <?= h(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/app.css">
</head>
<body class="auth">
<div class="auth-wrap">
  <section class="auth-hero">
    <div class="brand brand-lg">
      <span class="brand-mark"><?= icon('leaf') ?></span>
      <div><strong lang="en"><?= h(APP_NAME) ?></strong><small><?= h(APP_SUBTITLE) ?></small></div>
    </div>
    <div class="auth-copy">
      <h1>Təmizlik, gigiyena və<br>istehsalat nəzarəti — <em>bir yerdə.</em></h1>
      <p>Təmizlik planı, icra və təsdiq, işçi gigiyenası, sahə yoxlamaları, temperatur-rütubət və uyğunsuzluqların izlənməsi.</p>
      <ul class="auth-points">
        <li><?= icon('calendar') ?>Planlaşdırma və avtomatik təkrarlanan tapşırıqlar</li>
        <li><?= icon('shield-check') ?>Nəzarətçi təsdiqi və iz qeydləri</li>
        <li><?= icon('alert') ?>Uyğunsuzluqların avtomatik qeydiyyatı</li>
      </ul>
    </div>
    <div class="auth-foot">HACCP / ISO 22000 tələblərinə uyğun qeydiyyat</div>
  </section>

  <section class="auth-card">
    <form method="post" autocomplete="on">
      <?= csrf_field() ?>
      <?php if ($setup): ?>
        <h2>İlk quraşdırma</h2>
        <p class="muted">Sistemdə hələ istifadəçi yoxdur. Administrator hesabını yaradın.</p>
      <?php else: ?>
        <h2>Sistemə giriş</h2>
        <p class="muted">Davam etmək üçün hesabınıza daxil olun.</p>
      <?php endif; ?>

      <?php foreach (take_flash() as [$t, $m]): ?><div class="alert alert-<?= h($t) ?>"><?= h($m) ?></div><?php endforeach; ?>
      <?php if ($error): ?><div class="alert alert-err"><?= h($error) ?></div><?php endif; ?>

      <?php if ($setup): ?>
        <label class="field"><span>Ad, soyad</span><input name="full_name" value="<?= h(post('full_name', 'Sistem Administratoru')) ?>"></label>
      <?php endif; ?>
      <label class="field"><span>İstifadəçi adı</span><input name="username" required autofocus autocomplete="username" value="<?= h(post('username', '')) ?>"></label>
      <label class="field"><span>Parol</span><input type="password" name="password" required autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>"></label>
      <?php if ($setup): ?>
        <label class="field"><span>Parol (təkrar)</span><input type="password" name="password2" required autocomplete="new-password"></label>
      <?php endif; ?>

      <button class="btn btn-primary btn-block" type="submit"><?= icon($setup ? 'check' : 'key') ?><?= $setup ? 'Hesabı yarat' : 'Daxil ol' ?></button>
    </form>
  </section>
</div>
</body>
</html>
