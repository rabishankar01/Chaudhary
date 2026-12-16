<?php
$CONFIG = require __DIR__ . '/../config/config.php';
define('ROOT', dirname(__DIR__));
ini_set('session.use_strict_mode', 1);
session_set_cookie_params(['lifetime' => 60*60*24*14, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
  'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

try {
  $pdo = new PDO("mysql:host={$CONFIG['db_host']};port={$CONFIG['db_port']};dbname={$CONFIG['db_name']};charset=utf8mb4",
    $CONFIG['db_user'], $CONFIG['db_pass'], [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false]);
} catch (PDOException $ex) { http_response_code(500); error_log('DB connect: '.$ex->getMessage()); exit('Database connection failed: '.e($ex->getMessage())); }

// First run on an empty database: create the tables from schema.sql automatically.
try {
  if (!$pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(ROOT . '/schema.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
      if (preg_match('/^(CREATE DATABASE|USE)\b/i', $stmt)) continue;
      $pdo->exec($stmt);
    }
  }
} catch (PDOException $ex) { http_response_code(500); exit('Database setup failed: ' . e($ex->getMessage())); }

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url($p = '') { global $CONFIG; return $CONFIG['base_url'] . '/' . ltrim($p, '/'); }
function redirect($p) { header('Location: ' . (str_starts_with($p, '/') ? $p : url($p))); exit; }
function q($sql, $params = []) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }
function flash($msg = null, $type = 'success') {
  if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return; }
  $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}
function time_ago($ts) {
  $d = time() - strtotime($ts);
  if ($d < 60) return 'just now'; if ($d < 3600) return floor($d/60) . ' min ago';
  if ($d < 86400) return floor($d/3600) . ' h ago'; if ($d < 604800) return floor($d/86400) . ' d ago';
  return date('M j, Y', strtotime($ts));
}
function clean($s, $max = 255) { return mb_substr(trim(strip_tags((string)$s)), 0, $max); }

function csrf_token() { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check() {
  $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
  if (!hash_equals($_SESSION['csrf'] ?? '', $t)) { http_response_code(419); exit('Security token expired. Go back, refresh the page and try again.'); }
}
function is_post() { return $_SERVER['REQUEST_METHOD'] === 'POST'; }

function setting($k, $default = null) {
  $all = cache_get('settings', 300, function () { return q("SELECT k,v FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR); });
  return $all[$k] ?? $default;
}
function cache_get($key, $ttl, $loader) {
  $f = ROOT . '/cache/' . preg_replace('/[^a-z0-9_]/i', '', $key) . '.json';
  if (is_file($f) && time() - filemtime($f) < $ttl) { $d = json_decode(file_get_contents($f), true); if ($d !== null) return $d; }
  $d = $loader(); @file_put_contents($f, json_encode($d), LOCK_EX); return $d;
}
function cache_forget(...$keys) { foreach ($keys as $k) @unlink(ROOT . '/cache/' . $k . '.json'); }
function invalidate_book_caches() { cache_forget('stats', 'categories'); }
function categories() { return cache_get('categories', 600, fn() => q("SELECT id,name FROM categories ORDER BY name")->fetchAll()); }
function public_stats() {
  return cache_get('stats', 120, fn() => [
    'books' => (int)q("SELECT COUNT(*) FROM books WHERE status<>'removed'")->fetchColumn(),
    'available' => (int)q("SELECT COUNT(*) FROM books WHERE status='available'")->fetchColumn(),
    'members' => (int)q("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn(),
    'shared' => (int)q("SELECT COUNT(*) FROM requests WHERE status='completed'")->fetchColumn()]);
}

function user() {
  static $u = false;
  if ($u === false) {
    $u = null;
    if (!empty($_SESSION['uid'])) {
      $u = q("SELECT * FROM users WHERE id=? AND is_active=1", [$_SESSION['uid']])->fetch() ?: null;
      if (!$u) { unset($_SESSION['uid']); }
    }
  }
  return $u;
}
function require_login() { if (!user()) { flash('Please log in to continue.', 'error'); redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'])); } }
function is_admin($u = null) { $u ??= user(); return $u && in_array($u['role'], ['admin', 'superadmin']); }
function require_admin($super = false) {
  require_login();
  if (!is_admin() || ($super && user()['role'] !== 'superadmin')) { http_response_code(403); exit('403 – You do not have permission to view this page.'); }
}
function login_user($id) { session_regenerate_id(true); $_SESSION['uid'] = $id; }
function audit($action, $details = '') { q("INSERT INTO audit_logs (admin_id,action,details) VALUES (?,?,?)", [user()['id'] ?? null, $action, mb_substr($details, 0, 255)]); }

function rate_limited() {
  q("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");
  return q("SELECT COUNT(*) FROM login_attempts WHERE ip=? AND attempted_at > NOW() - INTERVAL 10 MINUTE", [$_SERVER['REMOTE_ADDR'] ?? '0'])->fetchColumn() >= 8;
}
function log_attempt($email) { q("INSERT INTO login_attempts (ip,email) VALUES (?,?)", [$_SERVER['REMOTE_ADDR'] ?? '0', $email]); }

function notify($userId, $type, $message, $link = null) {
  // only one unread chat notification per conversation, no duplicates
  if ($type === 'message' && q("SELECT 1 FROM notifications WHERE user_id=? AND type='message' AND link=? AND is_read=0", [$userId, $link])->fetch()) return;
  q("INSERT INTO notifications (user_id,type,message,link) VALUES (?,?,?,?)", [$userId, $type, mb_substr($message, 0, 255), $link]);
}

function save_image($file, $dir, $maxW = 900) {
  if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed. Please try again.');
  if ($file['size'] > 5 * 1024 * 1024) throw new RuntimeException('Image must be 5 MB or smaller.');
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
  $loaders = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'];
  if (!isset($loaders[$mime])) throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
  $img = @$loaders[$mime]($file['tmp_name']);
  if (!$img) throw new RuntimeException('That image file is corrupted.');
  if (imagesx($img) > $maxW) { $img = imagescale($img, $maxW); }
  $name = bin2hex(random_bytes(12)) . '.jpg';
  $bg = imagecreatetruecolor(imagesx($img), imagesy($img)); imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
  imagecopy($bg, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
  imagejpeg($bg, ROOT . "/uploads/$dir/$name", 82);
  return $name;
}

const CONDITIONS = ['new' => 'New', 'like_new' => 'Like New', 'good' => 'Good', 'acceptable' => 'Acceptable'];
const LISTING = ['borrow' => 'Borrow', 'donate' => 'Donate', 'exchange' => 'Exchange', 'sale' => 'Sale'];

// once a minute: update last seen and send the due-date reminders
if ($u = user()) {
  if (($_SESSION['seen_at'] ?? 0) < time() - 60) {
    q("UPDATE users SET last_seen=NOW() WHERE id=?", [$u['id']]); $_SESSION['seen_at'] = time();
    $due = q("SELECT r.id, b.title FROM requests r JOIN books b ON b.id=r.book_id
              WHERE r.requester_id=? AND r.type='borrow' AND r.status='active' AND r.reminded=0 AND r.due_date <= CURDATE() + INTERVAL 2 DAY", [$u['id']])->fetchAll();
    foreach ($due as $d) { notify($u['id'], 'due', "Return date is close for “{$d['title']}”.", 'requests.php?tab=mine'); q("UPDATE requests SET reminded=1 WHERE id=?", [$d['id']]); }
  }
}
