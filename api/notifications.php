<?php
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: private, no-store');
$me = user(); if (!$me) { http_response_code(401); exit(json_encode(['error' => 'login'])); }
$a = $_GET['action'] ?? $_POST['action'] ?? 'list';
if (is_post()) csrf_check();
if ($a === 'read' && is_post()) { q("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?", [(int)($_POST['id'] ?? 0), $me['id']]); }
if ($a === 'read_all' && is_post()) { q("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0", [$me['id']]); }
$unread = (int)q("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$me['id']])->fetchColumn();
$items = q("SELECT id,type,message,link,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 8", [$me['id']])->fetchAll();
foreach ($items as &$i) { $i['ago'] = time_ago($i['created_at']); $i['link'] = $i['link'] ? url($i['link']) : null; }
echo json_encode(['unread' => $unread, 'items' => $items]);
