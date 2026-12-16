<?php
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
  csrf_check();
  $email = clean($_POST['email'] ?? '', 150);
  $u = q("SELECT id FROM users WHERE email=?", [$email])->fetch();
  $msg = 'If that email exists, a reset link has been sent.';
  if ($u) {
    $t = bin2hex(random_bytes(20));
    q("UPDATE users SET reset_token=?, reset_expires=NOW() + INTERVAL 1 HOUR WHERE id=?", [hash('sha256', $t), $u['id']]);
    $link = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . url('reset.php?token=' . $t);
    @mail($email, 'Reset your password', "Reset link (valid 1 hour): $link");
    if ($CONFIG['dev_mode']) $msg .= " Dev mode – link: $link";
  }
  flash($msg); redirect('forgot.php');
}
$title = 'Forgot password'; require __DIR__ . '/includes/header.php'; ?>
<section class="auth card"><h1>Reset your password</h1>
<form method="post" class="form"><?= csrf_field() ?>
<label>Email<input type="email" name="email" required></label><button class="btn block">Send reset link</button></form></section>
<?php require __DIR__ . '/includes/footer.php';
