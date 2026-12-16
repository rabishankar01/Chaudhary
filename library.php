<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/book_card.php';
require_login(); $me = user();
$books = q(BOOK_SELECT . " WHERE b.owner_id=? AND b.status<>'removed' ORDER BY b.created_at DESC", [$me['id']])->fetchAll();
$title = 'My Library'; $active = 'library'; require __DIR__ . '/includes/header.php'; ?>
<div class="pagehead"><h1>My library</h1><a class="btn" href="<?= url('upload.php') ?>">Upload a book</a></div>
<?php if (!$books): ?><div class="empty card"><h2>Your shelf is empty</h2><p class="muted">Upload a book to lend, donate or exchange it.</p><a class="btn" href="<?= url('upload.php') ?>">Upload your first book</a></div>
<?php else: ?><div class="table-wrap card"><table>
  <thead><tr><th>Book</th><th>Type</th><th>Status</th><th>Added</th><th></th></tr></thead><tbody>
  <?php foreach ($books as $b): ?><tr>
    <td><a class="row-book" href="<?= url('details.php?id=' . $b['id']) ?>"><img loading="lazy" src="<?= cover_url($b) ?>" alt=""><span><strong><?= e($b['title']) ?></strong><br><small class="muted"><?= e($b['author']) ?></small></span></a></td>
    <td><?= e(LISTING[$b['listing_type']]) ?></td><td><?= status_badge($b['status']) ?></td><td><?= e(date('M j, Y', strtotime($b['created_at']))) ?></td>
    <td class="right"><a class="btn sm ghost" href="<?= url('upload.php?id=' . $b['id']) ?>">Edit</a>
      <form method="post" action="<?= url('actions.php') ?>" class="inline" data-confirm="Delete this listing? Past requests are kept in your history."><?= csrf_field() ?><input type="hidden" name="do" value="book_delete"><input type="hidden" name="book_id" value="<?= $b['id'] ?>"><button class="btn sm danger">Delete</button></form></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
