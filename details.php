<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/book_card.php';
$me = user();
$b = q(BOOK_SELECT . " WHERE b.id=?", [(int)($_GET['id'] ?? 0)])->fetch();
if (!$b || ($b['status'] === 'removed' && !is_admin())) { http_response_code(404); $title = 'Not found'; require __DIR__ . '/includes/header.php'; echo '<div class="empty card"><h2>Book not found</h2><a class="btn" href="' . url('explore.php') . '">Browse books</a></div>'; require __DIR__ . '/includes/footer.php'; exit; }
$mine = $me && $b['owner_id'] == $me['id'];
$avail = $b['status'] === 'available';
$myBooks = [];
if ($me && !$mine && $b['listing_type'] === 'exchange' && $avail)
  $myBooks = q("SELECT id,title FROM books WHERE owner_id=? AND status='available' ORDER BY title", [$me['id']])->fetchAll();
$existing = $me ? q("SELECT id,status FROM requests WHERE book_id=? AND requester_id=? AND status IN ('pending','accepted','active')", [$b['id'], $me['id']])->fetch() : null;
$wa = wa_book_link($b, $me);
$online = $b['owner_seen'] && strtotime($b['owner_seen']) > time() - 180;
$title = $b['title']; $active = 'explore'; require __DIR__ . '/includes/header.php'; ?>
<a class="back" href="<?= url('explore.php') ?>">← Back to books</a>
<div class="detail card">
  <img class="big-cover" src="<?= cover_url($b) ?>" alt="Cover of <?= e($b['title']) ?>">
  <div>
    <div class="tags"><span class="badge dark"><?= e(LISTING[$b['listing_type']]) ?></span><?= status_badge($b['status']) ?><span class="badge"><?= e(CONDITIONS[$b['condition_type']]) ?></span></div>
    <h1><?= e($b['title']) ?></h1>
    <p class="lead">by <?= e($b['author']) ?></p>
    <dl class="facts">
      <dt>Category</dt><dd><?= e($b['category_name'] ?? '—') ?></dd>
      <dt>Language</dt><dd><?= e($b['language']) ?></dd>
      <dt>Published</dt><dd><?= e(trim(($b['pub_year'] ?: '') . ' ' . ($b['publisher'] ?: '')) ?: '—') ?></dd>
      <dt>ISBN</dt><dd><?= e($b['isbn'] ?: '—') ?></dd>
      <dt>Location</dt><dd><?= e($b['location'] ?: '—') ?></dd>
      <?php if ($b['listing_type'] === 'sale' && $b['price'] !== null): ?><dt>Price</dt><dd><?= e(number_format($b['price'], 2)) ?></dd><?php endif; ?>
    </dl>
    <?php if ($b['description']): ?><p><?= nl2br(e($b['description'])) ?></p><?php endif; ?>
    <p class="owner">Shared by <strong><?= e($b['owner_name']) ?></strong> <span class="dot <?= $online ? 'on' : '' ?>"></span><span class="muted"><?= $online ? 'online' : 'offline' ?></span></p>

    <?php if (!$me): ?>
      <a class="btn" href="<?= url('login.php?next=' . urlencode($_SERVER['REQUEST_URI'])) ?>">Log in to request this book</a>
    <?php elseif ($mine): ?>
      <div class="btnrow"><a class="btn" href="<?= url('upload.php?id=' . $b['id']) ?>">Edit listing</a><a class="btn ghost" href="<?= url('library.php') ?>">My library</a></div>
    <?php else: ?>
      <div class="btnrow" id="request">
        <?php if ($existing): ?><span class="badge ok">You already have a <?= e($existing['status']) ?> request</span>
        <?php elseif ($avail && in_array($b['listing_type'], ['borrow', 'donate'])): ?>
          <form method="post" action="<?= url('actions.php') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="request_create"><input type="hidden" name="book_id" value="<?= $b['id'] ?>"><input type="hidden" name="type" value="<?= e($b['listing_type']) ?>">
            <input name="message" placeholder="Optional note to the owner" maxlength="300"><button class="btn"><?= $b['listing_type'] === 'borrow' ? 'Request to borrow' : 'Request this donation' ?></button></form>
        <?php elseif ($avail && $b['listing_type'] === 'exchange'): ?>
          <?php if ($myBooks): ?><form method="post" action="<?= url('actions.php') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="request_create"><input type="hidden" name="book_id" value="<?= $b['id'] ?>"><input type="hidden" name="type" value="exchange">
            <select name="offered_book_id" required aria-label="Book you offer"><option value="">Offer one of your books…</option><?php foreach ($myBooks as $mb): ?><option value="<?= $mb['id'] ?>"><?= e($mb['title']) ?></option><?php endforeach; ?></select>
            <button class="btn">Propose exchange</button></form>
          <?php else: ?><p class="muted">You need an available book of your own to propose an exchange. <a href="<?= url('upload.php') ?>">Upload one</a>.</p><?php endif; ?>
        <?php elseif (!$avail): ?><span class="badge warn">Not available right now</span><?php endif; ?>
      </div>
      <div class="btnrow">
        <form method="post" action="<?= url('messages.php') ?>"><?= csrf_field() ?><input type="hidden" name="start_book" value="<?= $b['id'] ?>"><button class="btn ghost">Message owner</button></form>
        <?php if ($wa): ?><a class="btn wa" target="_blank" rel="noopener noreferrer" href="<?= e($wa) ?>"><?= wa_icon() ?> Connect on WhatsApp</a><?php endif; ?>
        <?php if ($b['book_file']): ?><a class="btn ghost" href="<?= url('download.php?id=' . $b['id']) ?>">Download PDF/EPUB</a><?php endif; ?>
      </div>
      <details class="report"><summary>Report this listing</summary>
        <form method="post" action="<?= url('actions.php') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="report"><input type="hidden" name="book_id" value="<?= $b['id'] ?>">
          <input name="reason" required maxlength="300" placeholder="What is wrong with this listing?"><button class="btn sm ghost">Send report</button></form></details>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php';
