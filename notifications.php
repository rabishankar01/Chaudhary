<?php
require __DIR__ . '/includes/bootstrap.php';
require_login(); $me = user();
if (is_post()) { csrf_check(); q("UPDATE notifications SET is_read=1 WHERE user_id=?", [$me['id']]); flash('All notifications marked as read.'); redirect('notifications.php'); }
$page = max(1, (int)($_GET['page'] ?? 1));
$rows = q("SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 21 OFFSET " . (($page - 1) * 20), [$me['id']])->fetchAll();
$more = count($rows) > 20; $rows = array_slice($rows, 0, 20);
q("UPDATE notifications SET is_read=1 WHERE user_id=? AND id IN (" . (implode(',', array_map('intval', array_column($rows, 'id'))) ?: '0') . ")", [$me['id']]);
$title = 'Notifications'; $active = 'notifications'; require __DIR__ . '/includes/header.php'; ?>
<div class="pagehead"><h1>Notifications</h1><form method="post"><?= csrf_field() ?><button class="btn ghost sm">Mark all as read</button></form></div>
<?php if (!$rows): ?><div class="empty card"><h2>No notifications yet</h2><p class="muted">Requests, replies and reminders will appear here.</p></div>
<?php else: ?><div class="card list"><?php foreach ($rows as $n): ?>
  <a class="note <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= $n['link'] ? url($n['link']) : '#' ?>"><span><?= e($n['message']) ?></span><small><?= e(time_ago($n['created_at'])) ?></small></a>
<?php endforeach; ?></div>
<nav class="pager"><?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">← Newer</a><?php endif; ?><?php if ($more): ?><a href="?page=<?= $page + 1 ?>">Older →</a><?php endif; ?></nav><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
