<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/book_card.php';
require_login(); $me = user();
$type = in_array($_GET['type'] ?? '', ['borrow', 'donate', 'exchange']) ? $_GET['type'] : 'borrow';
$tab = ($_GET['tab'] ?? 'incoming') === 'mine' ? 'mine' : 'incoming';
$col = $tab === 'incoming' ? 'r.owner_id' : 'r.requester_id';
$rows = q("SELECT r.*, b.title, b.author, b.cover, ob.title AS offered_title, ru.full_name AS requester_name, ru.phone AS requester_phone, ou.full_name AS owner_name, ou.phone AS owner_phone, b.show_whatsapp
  FROM requests r JOIN books b ON b.id=r.book_id LEFT JOIN books ob ON ob.id=r.offered_book_id
  JOIN users ru ON ru.id=r.requester_id JOIN users ou ON ou.id=r.owner_id
  WHERE r.type=? AND $col=? ORDER BY FIELD(r.status,'pending','accepted','active','completed','rejected','cancelled'), r.created_at DESC LIMIT 100", [$type, $me['id']])->fetchAll();
$names = ['borrow' => 'Borrow requests', 'donate' => 'My donations', 'exchange' => 'Book exchange'];
$title = $names[$type]; $active = $type; require __DIR__ . '/includes/header.php';
function act($r, $op, $label, $cls = '', $type = '', $tab = '') {
  return '<form method="post" action="' . url('actions.php') . '" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="request_update"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><input type="hidden" name="op" value="' . $op . '"><input type="hidden" name="type" value="' . $type . '"><input type="hidden" name="tab" value="' . $tab . '"><button class="btn sm ' . $cls . '">' . e($label) . '</button></form>';
}
?>
<div class="pagehead"><h1><?= e($names[$type]) ?></h1>
  <div class="tabs" role="tablist">
    <a class="<?= $tab === 'incoming' ? 'on' : '' ?>" href="?type=<?= $type ?>&tab=incoming">Requests for my books</a>
    <a class="<?= $tab === 'mine' ? 'on' : '' ?>" href="?type=<?= $type ?>&tab=mine">My requests</a>
  </div></div>
<?php if (!$rows): ?><div class="empty card"><h2>Nothing here yet</h2>
  <p class="muted"><?= $tab === 'incoming' ? 'When someone asks for one of your books it shows up here.' : 'Find a book you like and send your first request.' ?></p>
  <a class="btn" href="<?= url($tab === 'incoming' ? 'upload.php' : 'explore.php?type=' . $type) ?>"><?= $tab === 'incoming' ? 'Upload a book' : 'Explore books' ?></a></div>
<?php else: ?><div class="cards-list">
<?php foreach ($rows as $r):
  $isOwner = $r['owner_id'] == $me['id'];
  $overdue = $r['status'] === 'active' && $r['due_date'] && $r['due_date'] < date('Y-m-d');
  $who = $isOwner ? $r['requester_name'] : $r['owner_name']; $otherId = $isOwner ? $r['requester_id'] : $r['owner_id']; ?>
  <article class="req card">
    <img loading="lazy" src="<?= cover_url($r) ?>" alt="">
    <div class="req-main">
      <h3><a href="<?= url('details.php?id=' . $r['book_id']) ?>"><?= e($r['title']) ?></a> <small class="muted">by <?= e($r['author']) ?></small></h3>
      <p><?= $isOwner ? 'Requested by' : 'Owner:' ?> <strong><?= e($who) ?></strong> · <?= e(time_ago($r['created_at'])) ?></p>
      <?php if ($r['offered_title']): ?><p>Offered in exchange: <strong><?= e($r['offered_title']) ?></strong></p><?php endif; ?>
      <?php if ($r['message']): ?><p class="muted">“<?= e($r['message']) ?>”</p><?php endif; ?>
      <?php if ($r['due_date']): ?><p>Due: <strong><?= e(date('M j, Y', strtotime($r['due_date']))) ?></strong> <?= $overdue ? '<span class="badge bad">Overdue</span>' : '' ?></p><?php endif; ?>
      <?php if ($r['returned_at']): ?><p>Returned: <?= e(date('M j, Y', strtotime($r['returned_at']))) ?></p><?php endif; ?>
    </div>
    <div class="req-side">
      <span class="badge <?= ['pending' => 'warn', 'accepted' => 'ok', 'active' => 'ok', 'completed' => 'dark'][$r['status']] ?? 'off' ?>"><?= e(ucfirst($r['status'])) ?></span>
      <div class="btnrow">
      <?php
      $t = $type; $tb = $tab;
      if ($isOwner && $r['status'] === 'pending') { echo act($r, 'accept', 'Accept', '', $t, $tb), act($r, 'reject', 'Decline', 'ghost', $t, $tb); }
      if (!$isOwner && in_array($r['status'], ['pending', 'accepted'])) echo act($r, 'cancel', 'Cancel request', 'ghost', $t, $tb);
      if ($isOwner && $type === 'borrow' && $r['status'] === 'accepted') echo act($r, 'handover', 'Mark handed over', '', $t, $tb);
      if (!$isOwner && $type === 'borrow' && $r['status'] === 'active') echo act($r, 'return_notice', 'I returned it', 'ghost', $t, $tb);
      if ($isOwner && $type === 'borrow' && $r['status'] === 'active') echo act($r, 'confirm_return', 'Confirm return', '', $t, $tb);
      if ($isOwner && $type === 'donate' && $r['status'] === 'accepted') echo act($r, 'mark_donated', 'Mark as donated', '', $t, $tb);
      if ($type === 'exchange' && $r['status'] === 'accepted') {
        $done = $isOwner ? $r['owner_confirmed'] : $r['requester_confirmed'];
        echo $done ? '<span class="muted">You confirmed</span>' : act($r, 'confirm_exchange', 'Confirm exchange done', '', $t, $tb);
      }
      if (in_array($r['status'], ['pending', 'accepted', 'active']) && setting('whatsapp_enabled') && ($isOwner || $r['show_whatsapp'])) {
        $verb = ['borrow' => 'borrowing', 'donate' => 'getting', 'exchange' => 'exchanging'][$type];
        $text = $isOwner ? "Hello $who! About your request for my book \"{$r['title']}\" on Digital Public Library." : "Hello $who! I sent a request for {$verb} your book \"{$r['title']}\" on Digital Public Library.";
        if ($wa = wa_link($isOwner ? $r['requester_phone'] : $r['owner_phone'], $text)) echo '<a class="btn sm wa" target="_blank" rel="noopener noreferrer" href="' . e($wa) . '">' . wa_icon() . ' WhatsApp</a>';
      }
      if (in_array($r['status'], ['pending', 'accepted', 'active'])) echo '<form method="post" action="' . url('messages.php') . '" class="inline">' . csrf_field() . '<input type="hidden" name="start_book" value="' . (int)$r['book_id'] . '"><input type="hidden" name="with" value="' . (int)$otherId . '"><button class="btn sm ghost">Message</button></form>';
      ?></div>
    </div>
  </article>
<?php endforeach; ?></div><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
