<?php
require __DIR__ . '/includes/bootstrap.php';
require_login(); $me = user();
if (is_post()) {
  csrf_check();
  if (($_POST['do'] ?? '') === 'profile') {
    $phone = clean($_POST['phone'] ?? '', 20); $name = clean($_POST['full_name'] ?? '', 100); $err = null;
    if (mb_strlen($name) < 2) $err = 'Enter your full name.';
    elseif ($phone !== '' && !preg_match('/^\+?[0-9]{8,15}$/', $phone)) $err = 'Phone must be digits with country code, e.g. +9779812345678.';
    $avatar = $me['avatar'];
    if (!$err && !empty($_FILES['avatar']['name'])) { try { $new = save_image($_FILES['avatar'], 'profiles', 400); if ($avatar) @unlink(ROOT . '/uploads/profiles/' . $avatar); $avatar = $new; } catch (RuntimeException $ex) { $err = $ex->getMessage(); } }
    if ($err) flash($err, 'error');
    else { q("UPDATE users SET full_name=?, phone=?, location=?, bio=?, avatar=? WHERE id=?", [$name, $phone ?: null, clean($_POST['location'] ?? '', 120) ?: null, clean($_POST['bio'] ?? '', 500) ?: null, $avatar, $me['id']]); flash('Profile saved.'); }
  } elseif (($_POST['do'] ?? '') === 'password') {
    if (!password_verify($_POST['current'] ?? '', $me['password_hash'])) flash('Your current password is incorrect.', 'error');
    elseif (strlen($_POST['new'] ?? '') < 8 || $_POST['new'] !== ($_POST['new2'] ?? '')) flash('New passwords must match and be at least 8 characters.', 'error');
    else { q("UPDATE users SET password_hash=? WHERE id=?", [password_hash($_POST['new'], PASSWORD_DEFAULT), $me['id']]); session_regenerate_id(true); flash('Password changed.'); }
  }
  redirect('profile.php');
}
$id = $me['id'];
$counts = ['Books uploaded' => (int)q("SELECT COUNT(*) FROM books WHERE owner_id=? AND status<>'removed'", [$id])->fetchColumn(),
  'Books donated' => (int)q("SELECT COUNT(*) FROM requests WHERE owner_id=? AND type='donate' AND status='completed'", [$id])->fetchColumn(),
  'Books borrowed' => (int)q("SELECT COUNT(*) FROM requests WHERE requester_id=? AND type='borrow' AND status IN ('active','completed')", [$id])->fetchColumn(),
  'Books exchanged' => (int)q("SELECT COUNT(*) FROM requests WHERE type='exchange' AND status='completed' AND (owner_id=? OR requester_id=?)", [$id, $id])->fetchColumn()];
$title = 'Profile & Settings'; $active = 'profile'; require __DIR__ . '/includes/header.php'; ?>
<div class="pagehead"><h1>Profile &amp; settings</h1><span class="muted">Member since <?= e(date('M Y', strtotime($me['created_at']))) ?></span></div>
<div class="stats small"><?php foreach ($counts as $l => $v): ?><div class="stat card"><strong><?= $v ?></strong><span><?= e($l) ?></span></div><?php endforeach; ?></div>
<div class="two-panels">
<form method="post" enctype="multipart/form-data" class="form card"><?= csrf_field() ?><input type="hidden" name="do" value="profile"><h2>Your details</h2>
  <label>Full name<input name="full_name" value="<?= e($me['full_name']) ?>" required></label>
  <label>Email<input value="<?= e($me['email']) ?>" disabled></label>
  <div class="row2"><label>Phone (used for WhatsApp)<input name="phone" value="<?= e($me['phone']) ?>" placeholder="+9779812345678"></label><label>Location<input name="location" value="<?= e($me['location']) ?>"></label></div>
  <label>Short bio<textarea name="bio" rows="3" maxlength="500"><?= e($me['bio']) ?></textarea></label>
  <label>Profile picture<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp"></label>
  <button class="btn">Save profile</button></form>
<form method="post" class="form card"><?= csrf_field() ?><input type="hidden" name="do" value="password"><h2>Change password</h2>
  <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
  <label>New password<input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
  <label>Confirm new password<input type="password" name="new2" required autocomplete="new-password"></label>
  <button class="btn">Change password</button></form>
</div>
<?php require __DIR__ . '/includes/footer.php';
