<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/book_card.php';
if (user()) redirect('dashboard.php');
$s = public_stats();
$recent = q(BOOK_SELECT . " WHERE b.status='available' ORDER BY b.created_at DESC LIMIT 4")->fetchAll();
$title = 'Share books with your community'; require __DIR__ . '/includes/header.php'; ?>
<section class="hero">
  <div><h1>Books are better<br>when they travel.</h1>
  <p class="lead">Borrow, donate and swap books with students, schools and neighbours. Message the owner, agree a handover, and track every book you share.</p>
  <div class="btnrow"><a class="btn big" href="<?= url('register.php') ?>">Start sharing</a><a class="btn big ghost" href="<?= url('explore.php') ?>">Browse the shelf</a></div></div>
  <div class="hero-stats"><div class="stat card hero"><strong><?= $s['available'] ?></strong><span>books available now</span></div>
    <div class="stat card"><strong><?= $s['members'] ?></strong><span>members</span></div><div class="stat card"><strong><?= $s['shared'] ?></strong><span>completed shares</span></div></div>
</section>
<?php if ($recent): ?><h2>Fresh on the shelf</h2><div class="grid"><?php foreach ($recent as $b) echo book_card($b, null); ?></div><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
