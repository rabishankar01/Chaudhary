<?php
require __DIR__ . '/includes/bootstrap.php';
if (user()) redirect('dashboard.php');
$error = '';
if (is_post()) {
  csrf_check();
  $email = clean($_POST['email'] ?? '', 150);
  if (rate_limited()) { $error = 'Too many attempts. Please wait 10 minutes and try again.'; }
  else {
    $u = q("SELECT * FROM users WHERE email=?", [$email])->fetch();
    if (!$u || !password_verify($_POST['password'] ?? '', $u['password_hash'])) { log_attempt($email); $error = 'Email or password is incorrect.'; }
    elseif (!$u['is_active']) $error = 'This account has been suspended. Contact an administrator.';
    elseif (!$u['email_verified']) $error = 'Please verify your email first (check your inbox).';
    else {
      login_user($u['id']);
      $next = $_GET['next'] ?? '';
      redirect(preg_match('#^/[^/\\\\]#', $next) || $next === '' ? ($next ?: 'dashboard.php') : 'dashboard.php');
    }
  }
}
$title = 'Log in'; require __DIR__ . '/includes/header.php'; ?>
<section class="auth card">
  <h1>Welcome back</h1>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Email<input type="email" name="email" required autocomplete="email"></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn block">Log in</button>
  </form>
  <p class="muted center"><a href="<?= url('forgot.php') ?>">Forgot password?</a> · <a href="<?= url('register.php') ?>">Create account</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php';
