<?php
require __DIR__ . '/includes/bootstrap.php';
if (user()) redirect('dashboard.php');
$errors = []; $v = ['full_name' => '', 'email' => '', 'phone' => '', 'location' => ''];
if (is_post()) {
  csrf_check();
  foreach ($v as $k => $_) $v[$k] = clean($_POST[$k] ?? '', 150);
  $pw = $_POST['password'] ?? '';
  if (mb_strlen($v['full_name']) < 2) $errors[] = 'Enter your full name.';
  if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
  if ($v['phone'] !== '' && !preg_match('/^\+?[0-9]{8,15}$/', $v['phone'])) $errors[] = 'Phone must be digits with country code, e.g. +9779812345678.';
  if (strlen($pw) < 8) $errors[] = 'Password must be at least 8 characters.';
  if ($pw !== ($_POST['password2'] ?? '')) $errors[] = 'Passwords do not match.';
  if (!$errors && q("SELECT 1 FROM users WHERE email=?", [$v['email']])->fetch()) $errors[] = 'An account with this email already exists.';
  if (!$errors) {
    $token = bin2hex(random_bytes(20));
    q("INSERT INTO users (full_name,email,password_hash,phone,location,verify_token) VALUES (?,?,?,?,?,?)",
      [$v['full_name'], $v['email'], password_hash($pw, PASSWORD_DEFAULT), $v['phone'] ?: null, $v['location'] ?: null, $token]);
    $link = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . url('verify.php?token=' . $token);
    @mail($v['email'], 'Verify your email', "Welcome! Verify your account: $link");
    flash($CONFIG['dev_mode'] ? "Account created. Dev mode – verify here: $link" : 'Account created. Check your email for the verification link.');
    redirect('login.php');
  }
}
$title = 'Create account'; require __DIR__ . '/includes/header.php'; ?>
<section class="auth card">
  <h1>Create your account</h1>
  <p class="muted">One account for books, requests and chat.</p>
  <?php foreach ($errors as $er): ?><div class="alert error"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <label>Full name<input name="full_name" value="<?= e($v['full_name']) ?>" required autocomplete="name"></label>
    <label>Email<input type="email" name="email" value="<?= e($v['email']) ?>" required autocomplete="email"></label>
    <div class="row2"><label>Phone (for WhatsApp)<input name="phone" value="<?= e($v['phone']) ?>" placeholder="+9779812345678"></label>
    <label>Location<input name="location" value="<?= e($v['location']) ?>" placeholder="City"></label></div>
    <div class="row2"><label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>Confirm password<input type="password" name="password2" required autocomplete="new-password"></label></div>
    <button class="btn block">Create account</button>
  </form>
  <p class="muted center">Already a member? <a href="<?= url('login.php') ?>">Log in</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php';
