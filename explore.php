<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/book_card.php';
$me = user();
$per = 12; $page = max(1, (int)($_GET['page'] ?? 1));
$w = ["b.status <> 'removed'"]; $p = [];
$qs = clean($_GET['q'] ?? '', 100);
if ($qs !== '') { $w[] = "(b.title LIKE ? OR b.author LIKE ? OR b.isbn LIKE ?)"; $like = "%$qs%"; array_push($p, $like, $like, $like); }
if (!empty($_GET['category'])) { $w[] = "b.category_id=?"; $p[] = (int)$_GET['category']; }
if (($l = clean($_GET['language'] ?? '', 40)) !== '') { $w[] = "b.language LIKE ?"; $p[] = "%$l%"; }
if (($l = clean($_GET['location'] ?? '', 80)) !== '') { $w[] = "b.location LIKE ?"; $p[] = "%$l%"; }
if (in_array($_GET['status'] ?? '', ['available', 'reserved', 'borrowed', 'donated'])) { $w[] = "b.status=?"; $p[] = $_GET['status']; }
if (isset(CONDITIONS[$_GET['condition'] ?? ''])) { $w[] = "b.condition_type=?"; $p[] = $_GET['condition']; }
if (isset(LISTING[$_GET['type'] ?? ''])) { $w[] = "b.listing_type=?"; $p[] = $_GET['type']; }
$sort = $_GET['sort'] ?? 'newest';
$order = ['newest' => 'b.created_at DESC', 'oldest' => 'b.created_at ASC',
  'relevance' => $qs !== '' ? "(b.title LIKE ?) DESC, (b.title LIKE ?) DESC, b.created_at DESC" : 'b.created_at DESC'][$sort] ?? 'b.created_at DESC';
$where = implode(' AND ', $w);
$total = (int)q("SELECT COUNT(*) FROM books b WHERE $where", $p)->fetchColumn();
$ordP = ($sort === 'relevance' && $qs !== '') ? ["$qs%", "%$qs%"] : [];
$books = q(BOOK_SELECT . " WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), array_merge($p, $ordP))->fetchAll();
$pages = max(1, (int)ceil($total / $per));
$qsBase = $_GET; unset($qsBase['page']);
$title = 'Explore Books'; $active = 'explore'; require __DIR__ . '/includes/header.php'; ?>
<div class="pagehead"><h1>Explore books</h1><p class="muted"><?= $total ?> book<?= $total === 1 ? '' : 's' ?> found</p></div>
<form class="filters card" method="get">
  <input name="q" value="<?= e($qs) ?>" placeholder="Title, author or ISBN" aria-label="Search">
  <select name="category" aria-label="Category"><option value="">All categories</option><?php foreach (categories() as $c): ?><option value="<?= $c['id'] ?>" <?= ($_GET['category'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="type" aria-label="Listing type"><option value="">Borrow / Donate / Exchange</option><?php foreach (LISTING as $k => $v): if ($k === 'sale' && !setting('sale_enabled')) continue; ?><option value="<?= $k ?>" <?= ($_GET['type'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select name="status" aria-label="Availability"><option value="">Any availability</option><?php foreach (['available', 'reserved', 'borrowed', 'donated'] as $s): ?><option value="<?= $s ?>" <?= ($_GET['status'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
  <select name="condition" aria-label="Condition"><option value="">Any condition</option><?php foreach (CONDITIONS as $k => $v): ?><option value="<?= $k ?>" <?= ($_GET['condition'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <input name="language" value="<?= e($_GET['language'] ?? '') ?>" placeholder="Language">
  <input name="location" value="<?= e($_GET['location'] ?? '') ?>" placeholder="Location">
  <select name="sort" aria-label="Sort"><option value="newest">Newest</option><option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest</option><option value="relevance" <?= $sort === 'relevance' ? 'selected' : '' ?>>Relevance</option></select>
  <button class="btn">Search</button><a class="btn ghost" href="<?= url('explore.php') ?>">Clear</a>
</form>
<?php if (!$books): ?>
  <div class="empty card"><h2>No books match your search</h2><p class="muted">Try fewer filters, or be the first to share one.</p><a class="btn" href="<?= url('upload.php') ?>">Upload a book</a></div>
<?php else: ?>
  <div class="grid"><?php foreach ($books as $b) echo book_card($b, $me); ?></div>
  <?php if ($pages > 1): ?><nav class="pager" aria-label="Pagination">
    <?php for ($i = 1; $i <= $pages; $i++): if ($i > 1 && $i < $page - 2 && $i < $pages) { if ($i == 2) echo '<span>…</span>'; continue; } if ($i > $page + 2 && $i < $pages) { if ($i == $page + 3) echo '<span>…</span>'; continue; } ?>
      <a class="<?= $i === $page ? 'on' : '' ?>" href="?<?= e(http_build_query($qsBase + ['page' => $i])) ?>"><?= $i ?></a>
    <?php endfor; ?></nav><?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
