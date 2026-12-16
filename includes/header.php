<?php
require_once __DIR__ . '/bootstrap.php';
$me = user();
$pageTitle = ($title ?? 'Home') . ' · ' . $CONFIG['site_name'];
$active = $active ?? '';
$nav = [
  ['dashboard.php', 'Dashboard', 'home', 'dashboard'],
  ['explore.php', 'Explore Books', 'search', 'explore'],
  ['upload.php', 'Upload a Book', 'plus', 'upload'],
  ['library.php', 'My Library', 'book', 'library'],
  ['requests.php?type=donate', 'My Donations', 'gift', 'donate'],
  ['requests.php?type=borrow', 'Borrow Requests', 'clock', 'borrow'],
  ['requests.php?type=exchange', 'Book Exchange', 'swap', 'exchange'],
  ['messages.php', 'Messages', 'chat', 'messages'],
  ['notifications.php', 'Notifications', 'bell', 'notifications'],
  ['profile.php', 'Profile & Settings', 'user', 'profile'],
];
if (is_admin()) $nav[] = ['admin/index.php', 'Admin panel', 'shield', 'admin'];
function icon($n) {
  $p = ['home' => 'M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z', 'search' => 'M11 4a7 7 0 1 0 4.2 12.6l4.6 4.6 1.4-1.4-4.6-4.6A7 7 0 0 0 11 4z',
    'plus' => 'M11 4h2v7h7v2h-7v7h-2v-7H4v-2h7z', 'book' => 'M5 3h12a2 2 0 0 1 2 2v14H7a2 2 0 0 0-2 2zM7 5v12h10V5z', 'gift' => 'M3 8h18v4H3zm1 5h7v8H4zm9 0h7v8h-7zM12 8V6a3 3 0 1 0-3 3z',
    'clock' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 5v5l4 2-1 1.7-5-2.7V7z', 'swap' => 'M7 7h11l-3-3 1.4-1.4L22 8l-5.6 5.4L15 12l3-3H7zm10 10H6l3 3-1.4 1.4L2 16l5.6-5.4L9 12l-3 3h11z',
    'chat' => 'M4 4h16a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H8l-5 4V5a1 1 0 0 1 1-1z', 'bell' => 'M12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2zm6-6V11a6 6 0 0 0-5-5.9V4a1 1 0 0 0-2 0v1.1A6 6 0 0 0 6 11v5l-2 2v1h16v-1z',
    'user' => 'M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10zm0 2c-5 0-9 2.5-9 6v2h18v-2c0-3.5-4-6-9-6z', 'shield' => 'M12 2l9 4v6c0 5-3.8 9.5-9 10-5.200-.5-9-5-9-10V6z'][$n] ?? '';
  return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $p . '"/></svg>';
}
$unreadMsgs = $unreadNotes = 0;
if ($me) {
  $unreadNotes = (int)q("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$me['id']])->fetchColumn();
  $unreadMsgs = (int)q("SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id
     WHERE (c.user_a=? OR c.user_b=?) AND m.sender_id<>? AND m.read_at IS NULL", [$me['id'], $me['id'], $me['id']])->fetchColumn();
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="<?= url('assets/img/favicon.ico') ?>" sizes="any">
<link rel="apple-touch-icon" href="<?= url('assets/img/apple-touch-icon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/css/style.css') ?>?v=1">
<meta name="csrf" content="<?= csrf_token() ?>">
<meta name="base" content="<?= e(url('')) ?>">
</head>
<body class="<?= $me ? 'app' : 'public' ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if ($me): ?>
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
  <a class="brand" href="<?= url('dashboard.php') ?>"><span class="logo">DL</span> Digital Library</a>
  <nav>
    <?php foreach ($nav as [$href, $label, $ic, $key]): ?>
      <a href="<?= url($href) ?>" class="<?= $active === $key ? 'on' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span>
        <?php if ($key === 'messages' && $unreadMsgs): ?><b class="pill" id="navMsgCount"><?= $unreadMsgs ?></b><?php elseif ($key === 'messages'): ?><b class="pill" id="navMsgCount" hidden></b><?php endif; ?>
        <?php if ($key === 'notifications' && $unreadNotes): ?><b class="pill"><?= $unreadNotes ?></b><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
</aside>
<div class="shell">
  <header class="topbar">
    <button class="burger" id="burger" aria-label="Open menu" aria-controls="sidebar">☰</button>
    <form class="topsearch" action="<?= url('explore.php') ?>"><input name="q" placeholder="Search title, author, ISBN…" aria-label="Search books"></form>
    <div class="top-right">
      <div class="dropwrap">
        <button class="iconbtn" id="bell" aria-label="Notifications" aria-expanded="false"><?= icon('bell') ?><b class="pill sm" id="bellCount" <?= $unreadNotes ? '' : 'hidden' ?>><?= $unreadNotes ?></b></button>
        <div class="dropdown" id="bellMenu" hidden>
          <div class="dd-head"><strong>Notifications</strong><button class="link" id="markAll">Mark all read</button></div>
          <div id="bellList"><p class="muted pad">Loading…</p></div>
          <a class="dd-foot" href="<?= url('notifications.php') ?>">See all notifications</a>
        </div>
      </div>
      <a class="user-chip" href="<?= url('profile.php') ?>"><span class="avatar"><?php if ($me['avatar']): ?><img src="<?= url('uploads/profiles/' . e($me['avatar'])) ?>" alt=""><?php else: ?><?= e(mb_strtoupper(mb_substr($me['full_name'], 0, 1))) ?><?php endif; ?></span><span class="hide-sm"><?= e(explode(' ', $me['full_name'])[0]) ?></span></a>
      <form method="post" action="<?= url('logout.php') ?>"><?= csrf_field() ?><button class="btn ghost sm">Log out</button></form>
    </div>
  </header>
  <main id="main" class="content">
<?php else: ?>
<header class="pubbar">
  <a class="brand" href="<?= url('index.php') ?>"><span class="logo">DL</span> Digital Library</a>
  <nav><a href="<?= url('explore.php') ?>">Explore</a><a href="<?= url('login.php') ?>">Log in</a><a class="btn" href="<?= url('register.php') ?>">Join free</a></nav>
</header>
<main id="main" class="content wide">
<?php endif; ?>
<div class="toasts" id="toasts" aria-live="polite">
<?php foreach (flash() as [$t, $m]): ?><div class="toast <?= e($t) ?>" role="status"><?= e($m) ?></div><?php endforeach; ?>
</div>
