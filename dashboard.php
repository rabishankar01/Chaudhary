<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/book_card.php';
require_login(); $me = user(); $id = $me['id'];
$s = public_stats();
$n = fn($sql, $p = null) => (int)q($sql, $p ?? [$id])->fetchColumn();
$stats = [
  ['Books available', $s['available'], 'explore.php?status=available'],
  ['Books I uploaded', $n("SELECT COUNT(*) FROM books WHERE owner_id=? AND status<>'removed'"), 'library.php'],
  ['Books I donated', $n("SELECT COUNT(*) FROM requests WHERE owner_id=? AND type='donate' AND status='completed'"), 'requests.php?type=donate'],
  ['Currently borrowed', $n("SELECT COUNT(*) FROM requests WHERE requester_id=? AND type='borrow' AND status='active'"), 'requests.php?type=borrow&tab=mine'],
  ['Pending requests', $n("SELECT COUNT(*) FROM requests WHERE owner_id=? AND status='pending'"), 'requests.php?type=borrow'],
  ['Completed exchanges', $n("SELECT COUNT(*) FROM requests WHERE type='exchange' AND status='completed' AND (owner_id=? OR requester_id=?)", [$id, $id]), 'requests.php?type=exchange'],
  ['Active conversations', $n("SELECT COUNT(*) FROM conversations WHERE user_a=? OR user_b=?", [$id, $id]), 'messages.php'],
];
$notes = q("SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 5", [$id])->fetchAll();
$recent = q(BOOK_SELECT . " WHERE b.status='available' AND b.owner_id<>? ORDER BY b.created_at DESC LIMIT 4", [$id])->fetchAll();
$title = 'Dashboard'; $active = 'dashboard'; require __DIR__ . '/includes/header.php'; ?>
<div class="pagehead"><h1>Hello, <?= e(explode(' ', $me['full_name'])[0]) ?></h1><a class="btn" href="<?= url('upload.php') ?>">Upload a book</a></div>
<div class="stats"><?php foreach ($stats as $i => [$l, $v, $href]): ?>
  <a class="stat card <?= $i === 0 ? 'hero' : '' ?>" href="<?= url($href) ?>"><strong><?= $v ?></strong><span><?= e($l) ?></span></a><?php endforeach; ?></div>
<div class="two-panels">
  <section class="card"><h2>Recent notifications</h2>
    <?php if (!$notes): ?><p class="muted">Nothing yet. Requests and messages will show up here.</p><?php endif; ?>
    <?php foreach ($notes as $x): ?><a class="note <?= $x['is_read'] ? '' : 'unread' ?>" href="<?= $x['link'] ? url($x['link']) : '#' ?>"><span><?= e($x['message']) ?></span><small><?= e(time_ago($x['created_at'])) ?></small></a><?php endforeach; ?></section>
  <section class="card"><h2>Newly shared</h2>
    <?php if (!$recent): ?><p class="muted">No other books yet. Invite friends to share theirs.</p><?php endif; ?>
    <?php foreach ($recent as $b): ?><a class="row-book" href="<?= url('details.php?id=' . $b['id']) ?>"><img loading="lazy" src="<?= cover_url($b) ?>" alt=""><span><strong><?= e($b['title']) ?></strong><br><small class="muted"><?= e($b['author']) ?> · <?= e(LISTING[$b['listing_type']]) ?></small></span></a><?php endforeach; ?></section>
</div>
<?php require __DIR__ . '/includes/footer.php';
