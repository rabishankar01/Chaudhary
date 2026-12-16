<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/book_card.php';
require_admin(); $me = user(); $super = $me['role'] === 'superadmin';
$tab = $_GET['tab'] ?? 'stats';
if (is_post()) {
  csrf_check(); $do = $_POST['do'] ?? ''; $id = (int)($_POST['id'] ?? 0);
  if ($do === 'user_toggle' && $id !== (int)$me['id']) {
    $t = q("SELECT * FROM users WHERE id=?", [$id])->fetch();
    if ($t && ($t['role'] === 'user' || $super)) { q("UPDATE users SET is_active=1-is_active WHERE id=?", [$id]); audit($t['is_active'] ? 'user_suspended' : 'user_activated', $t['email']); flash('User updated.'); }
    else flash('You cannot change this account.', 'error');
  } elseif ($do === 'user_role' && $super && $id !== (int)$me['id'] && in_array($_POST['role'] ?? '', ['user', 'admin', 'superadmin'])) {
    q("UPDATE users SET role=? WHERE id=?", [$_POST['role'], $id]); audit('role_changed', "User #$id → {$_POST['role']}"); flash('Role updated.');
  } elseif ($do === 'user_delete' && $super && $id !== (int)$me['id']) {
    $t = q("SELECT email FROM users WHERE id=?", [$id])->fetch(); q("DELETE FROM users WHERE id=?", [$id]); invalidate_book_caches(); audit('user_deleted', $t['email'] ?? "#$id"); flash('User deleted.');
  } elseif ($do === 'report') {
    $st = $_POST['status'] === 'dismissed' ? 'dismissed' : 'resolved';
    $r = q("SELECT book_id FROM reports WHERE id=?", [$id])->fetch();
    if ($r && !empty($_POST['remove'])) { q("UPDATE books SET status='removed' WHERE id=?", [$r['book_id']]); invalidate_book_caches(); audit('book_removed', "Book #{$r['book_id']} via report #$id"); }
    q("UPDATE reports SET status=? WHERE id=?", [$st, $id]); audit('report_' . $st, "Report #$id"); flash('Report ' . $st . '.');
  } elseif ($do === 'cat_add' && ($n = clean($_POST['name'] ?? '', 80)) !== '') {
    q("INSERT IGNORE INTO categories (name) VALUES (?)", [$n]); cache_forget('categories'); audit('category_added', $n); flash('Category added.');
  } elseif ($do === 'cat_delete') { q("DELETE FROM categories WHERE id=?", [$id]); cache_forget('categories'); audit('category_deleted', "#$id"); flash('Category deleted.');
  } elseif ($do === 'settings' && $super) {
    foreach (['whatsapp_enabled', 'sale_enabled'] as $k) q("REPLACE INTO settings (k,v) VALUES (?,?)", [$k, isset($_POST[$k]) ? '1' : '0']);
    q("REPLACE INTO settings (k,v) VALUES ('loan_days',?)", [max(1, min(90, (int)($_POST['loan_days'] ?? 14)))]);
    cache_forget('settings'); audit('settings_changed', 'Platform settings updated'); flash('Settings saved.');
  } else flash('Action not allowed.', 'error');
  redirect('admin/index.php?tab=' . urlencode($tab));
}
$tabs = ['stats' => 'Statistics', 'users' => 'Users', 'books' => 'Books', 'reports' => 'Reports', 'activity' => 'Activity', 'categories' => 'Categories', 'settings' => 'Settings', 'audit' => 'Audit log'];
$title = 'Admin panel'; $active = 'admin'; require __DIR__ . '/../includes/header.php';
function pform($do, $id, $label, $cls = '', $extra = '', $confirm = '') {
  return '<form method="post" class="inline" ' . ($confirm ? 'data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . (int)$id . '">' . $extra . '<button class="btn sm ' . $cls . '">' . e($label) . '</button></form>';
}
?>
<div class="pagehead"><h1>Admin panel</h1></div>
<div class="tabs scroll"><?php foreach ($tabs as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><?= e($l) ?></a><?php endforeach; ?></div>

<?php if ($tab === 'stats'):
  $cnt = fn($s) => (int)q($s)->fetchColumn(); ?>
  <div class="stats"><?php foreach ([['Users', $cnt("SELECT COUNT(*) FROM users")], ['Books listed', $cnt("SELECT COUNT(*) FROM books WHERE status<>'removed'")], ['Open requests', $cnt("SELECT COUNT(*) FROM requests WHERE status IN ('pending','accepted','active')")],
    ['Completed shares', $cnt("SELECT COUNT(*) FROM requests WHERE status='completed'")], ['Open reports', $cnt("SELECT COUNT(*) FROM reports WHERE status='open'")], ['Messages sent', $cnt("SELECT COUNT(*) FROM messages")]] as $i => [$l, $v]): ?>
    <div class="stat card <?= $i === 0 ? 'hero' : '' ?>"><strong><?= $v ?></strong><span><?= e($l) ?></span></div><?php endforeach; ?></div>

<?php elseif ($tab === 'users'): $rows = q("SELECT * FROM users ORDER BY created_at DESC LIMIT 200")->fetchAll(); ?>
  <div class="table-wrap card"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $u): ?><tr><td><?= e($u['full_name']) ?></td><td><?= e($u['email']) ?></td>
    <td><?php if ($super && $u['id'] != $me['id']): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="user_role"><input type="hidden" name="id" value="<?= $u['id'] ?>">
      <select name="role" onchange="this.form.submit()" aria-label="Role"><?php foreach (['user', 'admin', 'superadmin'] as $r): ?><option <?= $u['role'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></form><?php else: echo e($u['role']); endif; ?></td>
    <td><?= $u['is_active'] ? '<span class="badge ok">Active</span>' : '<span class="badge bad">Suspended</span>' ?></td>
    <td class="right"><?php if ($u['id'] != $me['id']) { echo pform('user_toggle', $u['id'], $u['is_active'] ? 'Suspend' : 'Activate', 'ghost'); if ($super) echo pform('user_delete', $u['id'], 'Delete', 'danger', '', 'Delete this user and all their data?'); } ?></td></tr><?php endforeach; ?></tbody></table></div>

<?php elseif ($tab === 'books'): $rows = q(BOOK_SELECT . " WHERE b.status<>'removed' ORDER BY b.created_at DESC LIMIT 200")->fetchAll(); ?>
  <div class="table-wrap card"><table><thead><tr><th>Book</th><th>Owner</th><th>Type</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $b): ?><tr><td><a href="<?= url('details.php?id=' . $b['id']) ?>"><?= e($b['title']) ?></a></td><td><?= e($b['owner_name']) ?></td><td><?= e(LISTING[$b['listing_type']]) ?></td><td><?= status_badge($b['status']) ?></td>
    <td class="right"><form method="post" action="<?= url('actions.php') ?>" class="inline" data-confirm="Remove this listing?"><?= csrf_field() ?><input type="hidden" name="do" value="book_delete"><input type="hidden" name="book_id" value="<?= $b['id'] ?>"><button class="btn sm danger">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div>

<?php elseif ($tab === 'reports'): $rows = q("SELECT r.*, b.title, u.full_name reporter FROM reports r JOIN books b ON b.id=r.book_id JOIN users u ON u.id=r.reporter_id ORDER BY FIELD(r.status,'open','resolved','dismissed'), r.id DESC LIMIT 100")->fetchAll(); ?>
  <?php if (!$rows): ?><div class="empty card"><h2>No reports</h2><p class="muted">Reported listings appear here.</p></div><?php else: ?>
  <div class="table-wrap card"><table><thead><tr><th>Book</th><th>Reason</th><th>By</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a href="<?= url('details.php?id=' . $r['book_id']) ?>"><?= e($r['title']) ?></a></td><td><?= e($r['reason']) ?></td><td><?= e($r['reporter']) ?></td><td><?= e($r['status']) ?></td>
    <td class="right"><?php if ($r['status'] === 'open') { echo pform('report', $r['id'], 'Remove book', 'danger', '<input type="hidden" name="status" value="resolved"><input type="hidden" name="remove" value="1">', 'Remove the reported book?'), pform('report', $r['id'], 'Dismiss', 'ghost', '<input type="hidden" name="status" value="dismissed">'); } ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

<?php elseif ($tab === 'activity'): $rows = q("SELECT r.*, b.title, ru.full_name rn, ou.full_name onm FROM requests r JOIN books b ON b.id=r.book_id JOIN users ru ON ru.id=r.requester_id JOIN users ou ON ou.id=r.owner_id ORDER BY r.id DESC LIMIT 100")->fetchAll(); ?>
  <div class="table-wrap card"><table><thead><tr><th>Type</th><th>Book</th><th>Requester → Owner</th><th>Status</th><th>Due</th><th>When</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><?= e($r['type']) ?></td><td><?= e($r['title']) ?></td><td><?= e($r['rn']) ?> → <?= e($r['onm']) ?></td><td><?= e($r['status']) ?></td><td><?= e($r['due_date'] ?? '—') ?></td><td><?= e(time_ago($r['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div>

<?php elseif ($tab === 'categories'): ?>
  <div class="card"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="cat_add"><input name="name" required maxlength="80" placeholder="New category name"><button class="btn">Add category</button></form>
  <div class="chips"><?php foreach (categories() as $c) echo '<span class="chip">' . e($c['name']) . pform('cat_delete', $c['id'], '×', 'ghost sm', '', 'Delete this category? Books keep existing but become uncategorised.') . '</span>'; ?></div></div>

<?php elseif ($tab === 'settings'): ?>
  <form method="post" class="form card"><?= csrf_field() ?><input type="hidden" name="do" value="settings"><h2>Platform settings</h2>
  <?php if (!$super): ?><p class="muted">Only super administrators can change settings.</p><?php endif; ?>
  <label class="check"><input type="checkbox" name="whatsapp_enabled" <?= setting('whatsapp_enabled') ? 'checked' : '' ?> <?= $super ? '' : 'disabled' ?>> Enable “Contact via WhatsApp” buttons</label>
  <label class="check"><input type="checkbox" name="sale_enabled" <?= setting('sale_enabled') ? 'checked' : '' ?> <?= $super ? '' : 'disabled' ?>> Allow “For sale” listings</label>
  <label>Default loan length (days)<input type="number" name="loan_days" min="1" max="90" value="<?= (int)setting('loan_days', 14) ?>" <?= $super ? '' : 'disabled' ?>></label>
  <?php if ($super): ?><button class="btn">Save settings</button><?php endif; ?></form>

<?php elseif ($tab === 'audit'): $rows = q("SELECT a.*, u.full_name FROM audit_logs a LEFT JOIN users u ON u.id=a.admin_id ORDER BY a.id DESC LIMIT 100")->fetchAll(); ?>
  <div class="table-wrap card"><table><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?><tr><td><?= e($a['created_at']) ?></td><td><?= e($a['full_name'] ?? '—') ?></td><td><?= e($a['action']) ?></td><td><?= e($a['details']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php';
