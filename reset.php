<?php
require __DIR__ . '/includes/bootstrap.php';
$t = $_GET['token'] ?? '';
$u = q("SELECT id FROM users WHERE reset_token=? AND reset_expires > NOW()", [hash('sha256', $t)])->fetch();
if (!$u) { flash('This reset link is invalid or has expired.', 'error'); redirect('forgot.php'); }
if (is_post()) {
  csrf_check();
  $pw = $_POST['password'] ?? '';
  if (strlen($pw) < 8 || $pw !== ($_POST['password2'] ?? '')) flash('Passwords must match and be at least 8 characters.', 'error');
  else { q("UPDATE users SET password_hash=?, reset_token=NULL, reset_expires=NULL WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $u['id']]); flash('Password changed. Log in with your new password.'); redirect('login.php'); }
}
$title = 'New password'; require __DIR__ . '/includes/header.php'; ?>
<section class="auth card"><h1>Choose a new password</h1>
<form method="post" class="form"><?= csrf_field() ?>
<label>New password<input type="password" name="password" required minlength="8"></label>
<label>Confirm password<input type="password" name="password2" required></label>
<button class="btn block">Change password</button></form></section>
<?php require __DIR__ . '/includes/footer.php';
