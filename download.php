<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$b = q("SELECT book_file,title FROM books WHERE id=? AND status<>'removed' AND book_file IS NOT NULL", [(int)($_GET['id'] ?? 0)])->fetch();
if (!$b || !is_file(ROOT . '/uploads/files/' . basename($b['book_file']))) { http_response_code(404); exit('File not found.'); }
$ext = pathinfo($b['book_file'], PATHINFO_EXTENSION);
header('Content-Type: ' . ($ext === 'pdf' ? 'application/pdf' : 'application/epub+zip'));
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9 _-]/', '', $b['title']) . '.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
readfile(ROOT . '/uploads/files/' . basename($b['book_file']));
