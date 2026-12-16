<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$me = user();
$id = (int)($_GET['id'] ?? 0);
$book = null;
if ($id) {
  $book = q("SELECT * FROM books WHERE id=? AND status<>'removed'", [$id])->fetch();
  if (!$book || ($book['owner_id'] != $me['id'] && !is_admin())) { http_response_code(403); exit('You can only edit your own listings.'); }
}
$f = $book ?: ['title' => '', 'author' => '', 'isbn' => '', 'category_id' => '', 'description' => '', 'language' => 'English', 'pub_year' => '', 'publisher' => '',
  'condition_type' => 'good', 'listing_type' => 'borrow', 'location' => $me['location'], 'show_whatsapp' => 1, 'price' => ''];
$errors = [];
if (is_post()) {
  csrf_check();
  $d = ['title' => clean($_POST['title'] ?? '', 200), 'author' => clean($_POST['author'] ?? '', 150), 'isbn' => preg_replace('/[^0-9Xx-]/', '', $_POST['isbn'] ?? ''),
    'category_id' => (int)($_POST['category_id'] ?? 0) ?: null, 'description' => clean($_POST['description'] ?? '', 2000), 'language' => clean($_POST['language'] ?? 'English', 40),
    'pub_year' => (int)($_POST['pub_year'] ?? 0) ?: null, 'publisher' => clean($_POST['publisher'] ?? '', 120), 'condition_type' => $_POST['condition_type'] ?? '',
    'listing_type' => $_POST['listing_type'] ?? '', 'location' => clean($_POST['location'] ?? '', 120), 'show_whatsapp' => isset($_POST['show_whatsapp']) ? 1 : 0,
    'price' => $_POST['price'] !== '' ? max(0, (float)$_POST['price']) : null];
  if ($d['title'] === '') $errors[] = 'Title is required.';
  if ($d['author'] === '') $errors[] = 'Author is required.';
  if (!isset(CONDITIONS[$d['condition_type']])) $errors[] = 'Choose a condition.';
  if (!isset(LISTING[$d['listing_type']]) || ($d['listing_type'] === 'sale' && !setting('sale_enabled'))) $errors[] = 'Choose a valid listing type.';
  if ($d['pub_year'] && ($d['pub_year'] < 1400 || $d['pub_year'] > (int)date('Y') + 1)) $errors[] = 'Publication year looks wrong.';
  $cover = $book['cover'] ?? null; $bfile = $book['book_file'] ?? null;
  if (!$errors && !empty($_FILES['cover']['name'])) {
    try { $new = save_image($_FILES['cover'], 'book-covers'); if ($cover) @unlink(ROOT . '/uploads/book-covers/' . $cover); $cover = $new; }
    catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); }
  }
  if (!$errors && !empty($_FILES['book_file']['name'])) {
    $ext = strtolower(pathinfo($_FILES['book_file']['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['book_file']['tmp_name']);
    if (empty($_POST['rights'])) $errors[] = 'Confirm you have the legal right to distribute the PDF/EPUB file.';
    elseif (!in_array($ext, ['pdf', 'epub']) || !in_array($mime, ['application/pdf', 'application/epub+zip', 'application/zip'])) $errors[] = 'Only PDF or EPUB files are allowed.';
    elseif ($_FILES['book_file']['error'] !== UPLOAD_ERR_OK || $_FILES['book_file']['size'] > 20 * 1024 * 1024) $errors[] = 'The file upload failed or is larger than 20 MB.';
    else { $bfile = bin2hex(random_bytes(12)) . '.' . $ext; move_uploaded_file($_FILES['book_file']['tmp_name'], ROOT . '/uploads/files/' . $bfile); }
  }
  if (!$errors) {
    if ($book) {
      q("UPDATE books SET title=?,author=?,isbn=?,category_id=?,description=?,language=?,pub_year=?,publisher=?,condition_type=?,listing_type=?,location=?,show_whatsapp=?,price=?,cover=?,book_file=? WHERE id=?",
        [$d['title'], $d['author'], $d['isbn'] ?: null, $d['category_id'], $d['description'], $d['language'], $d['pub_year'], $d['publisher'], $d['condition_type'], $d['listing_type'], $d['location'], $d['show_whatsapp'], $d['price'], $cover, $bfile, $book['id']]);
      $newId = $book['id']; flash('Listing updated.');
    } else {
      q("INSERT INTO books (owner_id,title,author,isbn,category_id,description,language,pub_year,publisher,condition_type,listing_type,location,show_whatsapp,price,cover,book_file) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        [$me['id'], $d['title'], $d['author'], $d['isbn'] ?: null, $d['category_id'], $d['description'], $d['language'], $d['pub_year'], $d['publisher'], $d['condition_type'], $d['listing_type'], $d['location'], $d['show_whatsapp'], $d['price'], $cover, $bfile]);
      $newId = $GLOBALS['pdo']->lastInsertId(); flash('Book uploaded. It is now visible to the community.');
    }
    invalidate_book_caches();
    redirect('details.php?id=' . $newId);
  }
  $f = array_merge($f, $d);
}
$title = $book ? 'Edit listing' : 'Upload a Book'; $active = 'upload'; $scripts = ['assets/js/upload.js'];
require __DIR__ . '/includes/header.php'; ?>
<div class="pagehead"><h1><?= $book ? 'Edit listing' : 'Upload a book' ?></h1></div>
<?php foreach ($errors as $er): ?><div class="alert error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="form card two-col" data-upload>
  <?= csrf_field() ?>
  <div class="cover-pick">
    <img id="preview" src="<?= !empty($book['cover']) ? url('uploads/book-covers/' . e($book['cover'])) : url('assets/img/no-cover.svg') ?>" alt="Cover preview">
    <label class="btn ghost sm">Choose cover (JPG, PNG, WebP)<input type="file" name="cover" id="coverInput" accept="image/jpeg,image/png,image/webp" hidden></label>
    <label>Optional PDF / EPUB<input type="file" name="book_file" accept=".pdf,.epub"></label>
    <label class="check"><input type="checkbox" name="rights" value="1"> I have the legal right to share this file</label>
    <div class="progress" id="prog" hidden><i></i></div>
  </div>
  <div class="fields">
    <label>Title *<input name="title" value="<?= e($f['title']) ?>" required maxlength="200"></label>
    <label>Author *<input name="author" value="<?= e($f['author']) ?>" required maxlength="150"></label>
    <div class="row2"><label>ISBN (optional)<input name="isbn" value="<?= e($f['isbn']) ?>" maxlength="20"></label>
      <label>Category<select name="category_id"><option value="">Choose…</option><?php foreach (categories() as $c): ?><option value="<?= $c['id'] ?>" <?= $f['category_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label></div>
    <label>Description<textarea name="description" rows="4" maxlength="2000"><?= e($f['description']) ?></textarea></label>
    <div class="row3"><label>Language<input name="language" value="<?= e($f['language']) ?>"></label>
      <label>Publication year<input type="number" name="pub_year" value="<?= e($f['pub_year']) ?>"></label>
      <label>Publisher<input name="publisher" value="<?= e($f['publisher']) ?>"></label></div>
    <div class="row3"><label>Condition<select name="condition_type"><?php foreach (CONDITIONS as $k => $v): ?><option value="<?= $k ?>" <?= $f['condition_type'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
      <label>Listing type<select name="listing_type" id="ltype"><?php foreach (LISTING as $k => $v): if ($k === 'sale' && !setting('sale_enabled')) continue; ?><option value="<?= $k ?>" <?= $f['listing_type'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
      <label>Location<input name="location" value="<?= e($f['location']) ?>"></label></div>
    <label id="priceRow" hidden>Price<input type="number" step="0.01" min="0" name="price" value="<?= e($f['price']) ?>"></label>
    <label class="check"><input type="checkbox" name="show_whatsapp" <?= $f['show_whatsapp'] ? 'checked' : '' ?>> Show a WhatsApp contact button on this listing</label>
    <div class="btnrow"><button class="btn">Save listing</button><a class="btn ghost" href="<?= url('library.php') ?>">Cancel</a></div>
  </div>
</form>
<?php require __DIR__ . '/includes/footer.php';
