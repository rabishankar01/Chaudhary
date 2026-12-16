<?php
// chat API: every call checks login and that the user is part of the conversation
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
function out($d, $code = 200) { http_response_code($code); echo json_encode($d); exit; }
$me = user(); if (!$me) out(['error' => 'Please log in again.'], 401);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
if (is_post()) csrf_check();

function conv_for_me($id, $me) {
  $c = q("SELECT * FROM conversations WHERE id=? AND (user_a=? OR user_b=?)", [(int)$id, $me['id'], $me['id']])->fetch();
  if (!$c) out(['error' => 'Conversation not found.'], 403);
  return $c;
}
function fmt_msg($m) {
  $o = ['id' => (int)$m['id'], 'sender_id' => (int)$m['sender_id'], 'body' => $m['body'], 'created_at' => $m['created_at'], 'time' => date('M j, H:i', strtotime($m['created_at'])),
        'image' => $m['image'] ? url('uploads/chat/' . $m['image']) : null, 'read' => $m['read_at'] !== null, 'book' => null];
  if ($m['book_id'] && $m['b_title'] !== null) {
    $o['book'] = ['id' => (int)$m['book_id'], 'title' => $m['b_title'], 'author' => $m['b_author'], 'cover' => $m['b_cover'] ? url('uploads/book-covers/' . $m['b_cover']) : url('assets/img/no-cover.svg'),
      'condition' => CONDITIONS[$m['b_condition']] ?? '', 'status' => ucfirst($m['b_status']), 'type' => LISTING[$m['b_type']] ?? '', 'link' => url('details.php?id=' . $m['book_id'])];
  }
  return $o;
}
const MSG_SQL = "SELECT m.*, b.title b_title, b.author b_author, b.cover b_cover, b.condition_type b_condition, b.status b_status, b.listing_type b_type
  FROM messages m LEFT JOIN books b ON b.id=m.book_id";

if ($action === 'list') {
  $rows = q("SELECT c.id, c.updated_at, u.id uid, u.full_name, u.avatar, u.last_seen,
      (SELECT COUNT(*) FROM messages m WHERE m.conversation_id=c.id AND m.sender_id<>? AND m.read_at IS NULL) unread,
      (SELECT COALESCE(NULLIF(m.body,''), '📷 Photo') FROM messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_body,
      (SELECT m.created_at FROM messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_at
    FROM conversations c JOIN users u ON u.id = IF(c.user_a=?, c.user_b, c.user_a)
    WHERE c.user_a=? OR c.user_b=? ORDER BY c.updated_at DESC LIMIT 50", [$me['id'], $me['id'], $me['id'], $me['id']])->fetchAll();
  $list = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['full_name'], 'initial' => mb_strtoupper(mb_substr($r['full_name'], 0, 1)), 'avatar' => $r['avatar'] ? url('uploads/profiles/' . $r['avatar']) : null,
    'online' => $r['last_seen'] && strtotime($r['last_seen']) > time() - 180, 'unread' => (int)$r['unread'], 'last' => $r['last_body'], 'last_at' => $r['last_at'] ? time_ago($r['last_at']) : ''], $rows);
  out(['conversations' => $list, 'unread_total' => array_sum(array_column($list, 'unread'))]);
}

if ($action === 'unread') {
  out(['unread' => (int)q("SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id WHERE (c.user_a=? OR c.user_b=?) AND m.sender_id<>? AND m.read_at IS NULL", [$me['id'], $me['id'], $me['id']])->fetchColumn()]);
}

if ($action === 'messages') {
  $c = conv_for_me($_GET['c'] ?? 0, $me);
  $limit = 30; $after = (int)($_GET['after'] ?? 0); $before = (int)($_GET['before'] ?? 0);
  if ($after) $rows = q(MSG_SQL . " WHERE m.conversation_id=? AND m.id>? ORDER BY m.id ASC LIMIT 100", [$c['id'], $after])->fetchAll();
  elseif ($before) $rows = array_reverse(q(MSG_SQL . " WHERE m.conversation_id=? AND m.id<? ORDER BY m.id DESC LIMIT $limit", [$c['id'], $before])->fetchAll());
  else $rows = array_reverse(q(MSG_SQL . " WHERE m.conversation_id=? ORDER BY m.id DESC LIMIT $limit", [$c['id']])->fetchAll());
  q("UPDATE messages SET read_at=NOW() WHERE conversation_id=? AND sender_id<>? AND read_at IS NULL", [$c['id'], $me['id']]);
  $otherId = $c['user_a'] == $me['id'] ? $c['user_b'] : $c['user_a'];
  $o = q("SELECT full_name,last_seen FROM users WHERE id=?", [$otherId])->fetch();
  out(['messages' => array_map('fmt_msg', $rows), 'has_more' => count($rows) === $limit && !$after,
       'with' => ['name' => $o['full_name'], 'online' => $o['last_seen'] && strtotime($o['last_seen']) > time() - 180]]);
}

if ($action === 'send' && is_post()) {
  $c = conv_for_me($_POST['c'] ?? 0, $me);
  if (q("SELECT COUNT(*) FROM messages WHERE sender_id=? AND created_at > NOW() - INTERVAL 1 MINUTE", [$me['id']])->fetchColumn() >= 30) out(['error' => 'You are sending messages too fast. Wait a moment.'], 429);
  $body = trim(mb_substr((string)($_POST['body'] ?? ''), 0, 2000));
  $img = null;
  if (!empty($_FILES['image']['name'])) { try { $img = save_image($_FILES['image'], 'chat', 900); } catch (RuntimeException $ex) { out(['error' => $ex->getMessage()], 422); } }
  if ($body === '' && !$img) out(['error' => 'Write a message first.'], 422);
  $bookId = (int)($_POST['book_id'] ?? 0) ?: null;
  if ($bookId && !q("SELECT 1 FROM books WHERE id=? AND status<>'removed'", [$bookId])->fetch()) $bookId = null;
  q("INSERT INTO messages (conversation_id,sender_id,book_id,body,image) VALUES (?,?,?,?,?)", [$c['id'], $me['id'], $bookId, $body !== '' ? $body : null, $img]);
  $id = $GLOBALS['pdo']->lastInsertId();
  q("UPDATE conversations SET updated_at=NOW() WHERE id=?", [$c['id']]);
  $otherId = $c['user_a'] == $me['id'] ? $c['user_b'] : $c['user_a'];
  notify($otherId, 'message', "New message from {$me['full_name']}", 'messages.php?c=' . $c['id']);
  $m = q(MSG_SQL . " WHERE m.id=?", [$id])->fetch();
  out(['message' => fmt_msg($m)]);
}
out(['error' => 'Unknown action.'], 400);
