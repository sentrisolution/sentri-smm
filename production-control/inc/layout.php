<?php
$u = user();
$b = badge_counts();
$nav = [
    ['dashboard', 'grid', null, true],
    ['_group', 'Təmizlik və Gigiyena'],
    ['plan', 'calendar', null, true],
    ['execution', 'check-square', $b['overdue'] ? ['n' => $b['overdue'], 'c' => 'red'] : null, true],
    ['reviews', 'shield-check', $b['reviews'] ? ['n' => $b['reviews'], 'c' => 'amber'] : null, can('task.review')],
    ['hygiene', 'user', null, true],
    ['areacheck', 'pin', null, true],
    ['env', 'thermo', null, true],
    ['chemicals', 'flask', null, true],
    ['_group', 'Nəzarət'],
    ['nc', 'alert', $b['nc'] ? ['n' => $b['nc'], 'c' => 'red'] : null, true],
    ['reports', 'chart', null, can('reports.view')],
    ['_group', 'İdarəetmə'],
    ['master', 'users', null, can('master.manage')],
    ['users', 'key', null, can('users.manage')],
];
?><!doctype html>
<html lang="az">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> — <?= h(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <span class="brand-mark"><?= icon('leaf') ?></span>
      <div><strong lang="en"><?= h(APP_NAME) ?></strong><small><?= h(APP_SUBTITLE) ?></small></div>
    </div>
    <nav class="nav">
      <?php $pendingGroup = null;
      foreach ($nav as $n):
        if ($n[0] === '_group') { $pendingGroup = $n[1]; continue; }
        [$key, $ic, $badge, $show] = $n;
        if (!$show) continue;
        if ($pendingGroup) { echo '<div class="nav-group">' . h($pendingGroup) . '</div>'; $pendingGroup = null; } ?>
        <a href="<?= url($key) ?>" class="nav-item<?= $page === $key ? ' active' : '' ?>">
          <?= icon($ic) ?><span><?= h(PAGES[$key]) ?></span>
          <?php if ($badge): ?><em class="nav-badge nb-<?= $badge['c'] ?>"><?= $badge['n'] ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-user">
      <a href="<?= url('profile') ?>" class="su-info">
        <span class="avatar"><?= h(mb_strtoupper(mb_substr($u['full_name'], 0, 1))) ?></span>
        <span><strong><?= h($u['full_name']) ?></strong><small><?= h(ROLES[$u['role']] ?? $u['role']) ?></small></span>
      </a>
      <form method="post" action="logout.php"><?= csrf_field() ?><button class="icon-btn" title="Çıxış"><?= icon('logout') ?></button></form>
    </div>
  </aside>
  <div class="sidebar-backdrop" onclick="document.body.classList.remove('nav-open')"></div>

  <main class="main">
    <header class="topbar">
      <button class="icon-btn menu-btn" onclick="document.body.classList.toggle('nav-open')" aria-label="Menyu"><?= icon('menu') ?></button>
      <div class="crumbs"><span><?= in_array($page, ['dashboard', 'nc', 'reports', 'master', 'users', 'profile'], true) ? 'Production Control' : 'Təmizlik və Gigiyena' ?></span><i>/</i><strong><?= h($title) ?></strong></div>
      <div class="topbar-right"><span class="today"><?= icon('calendar') ?><?= date('d.m.Y') ?></span></div>
    </header>
    <div class="content">
      <?php foreach (take_flash() as [$t, $m]): ?><div class="alert alert-<?= h($t) ?>"><?= h($m) ?></div><?php endforeach; ?>
      <?= $content ?>
    </div>
  </main>
</div>
<script src="assets/app.js"></script>
</body>
</html>
