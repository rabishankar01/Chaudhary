<?php
// all book and request actions go through here, and I re-check permissions on every one
require __DIR__ . '/includes/bootstrap.php';
require_login();
if (!is_post()) redirect('dashboard.php');
csrf_check();
$me = user(); $do = $_POST['do'] ?? '';
$back = fn($p = 'dashboard.php') => redirect($p);

function bad($msg, $to = 'dashboard.php') { flash($msg, 'error'); redirect($to); }

if ($do === 'request_create') {
  $type = $_POST['type'] ?? '';
  if (!in_array($type, ['borrow', 'donate', 'exchange'])) bad('Invalid request type.');
  $b = q("SELECT * FROM books WHERE id=?", [(int)($_POST['book_id'] ?? 0)])->fetch();
  if (!$b || $b['status'] !== 'available') bad('This book is not available right now.', 'explore.php');
  if ($b['owner_id'] == $me['id']) bad('You cannot request your own book.', 'details.php?id=' . $b['id']);
  if ($b['listing_type'] !== $type) bad('This listing does not accept that kind of request.', 'details.php?id=' . $b['id']);
  if (q("SELECT 1 FROM requests WHERE book_id=? AND requester_id=? AND status IN ('pending','accepted','active')", [$b['id'], $me['id']])->fetch()) bad('You already have an open request for this book.', 'details.php?id=' . $b['id']);
  $offered = null;
  if ($type === 'exchange') {
    $o = q("SELECT * FROM books WHERE id=? AND owner_id=? AND status='available'", [(int)($_POST['offered_book_id'] ?? 0), $me['id']])->fetch();
    if (!$o) bad('Choose one of your own available books to offer.', 'details.php?id=' . $b['id']);
    $offered = $o['id'];
  }
  q("INSERT INTO requests (type,book_id,requester_id,owner_id,offered_book_id,message) VALUES (?,?,?,?,?,?)", [$type, $b['id'], $me['id'], $b['owner_id'], $offered, clean($_POST['message'] ?? '', 300) ?: null]);
  $label = ['borrow' => 'wants to borrow', 'donate' => 'requested the donated book', 'exchange' => 'proposed an exchange for'][$type];
  notify($b['owner_id'], $type, "{$me['full_name']} $label “{$b['title']}”.", "requests.php?type=$type&tab=incoming");
  flash('Request sent. The owner has been notified.');
  redirect("requests.php?type=$type&tab=mine");
}

if ($do === 'request_update') {
  $op = $_POST['op'] ?? '';
  $pdo->beginTransaction();
  try {
    $r = q("SELECT * FROM requests WHERE id=? FOR UPDATE", [(int)($_POST['id'] ?? 0)])->fetch();
    if (!$r || ($r['owner_id'] != $me['id'] && $r['requester_id'] != $me['id'])) { $pdo->rollBack(); bad('Request not found.'); }
    $isOwner = $r['owner_id'] == $me['id'];
    // lock the books in id order so two accepts can't deadlock
    $ids = array_filter([$r['book_id'], $r['offered_book_id']]); sort($ids);
    $books = [];
    foreach ($ids as $bid) $books[$bid] = q("SELECT * FROM books WHERE id=? FOR UPDATE", [$bid])->fetch();
    $bk = $books[$r['book_id']]; $other = $isOwner ? $r['requester_id'] : $r['owner_id'];
    $setBook = fn($id, $st) => q("UPDATE books SET status=? WHERE id=?", [$st, $id]);
    $st = fn($s, $extra = '') => q("UPDATE requests SET status=? $extra WHERE id=?", [$s, $r['id']]);
    $link = "requests.php?type={$r['type']}&tab=";
    $msg = 'Done.';

    if ($op === 'accept' && $isOwner && $r['status'] === 'pending') {
      if ($bk['status'] !== 'available') throw new RuntimeException('This book is no longer available, so the request cannot be accepted.');
      if ($r['type'] === 'exchange') {
        $ob = $books[$r['offered_book_id']] ?? null;
        if (!$ob || $ob['status'] !== 'available' || $ob['owner_id'] != $r['requester_id']) throw new RuntimeException('The offered book is no longer available.');
        $setBook($ob['id'], 'reserved');
      }
      $setBook($bk['id'], 'reserved'); $st('accepted');
      // someone else's pending requests for this book can't win now, so decline them
      $others = q("SELECT id,requester_id FROM requests WHERE book_id=? AND status='pending' AND id<>?", [$bk['id'], $r['id']])->fetchAll();
      foreach ($others as $o) { q("UPDATE requests SET status='rejected' WHERE id=?", [$o['id']]); notify($o['requester_id'], $r['type'], "“{$bk['title']}” was given to another request.", $link . 'mine'); }
      notify($r['requester_id'], $r['type'], "Your request for “{$bk['title']}” was accepted. Message the owner to arrange collection.", $link . 'mine');
      $msg = 'Request accepted. The book is now reserved.';
    } elseif ($op === 'reject' && $isOwner && $r['status'] === 'pending') {
      $st('rejected'); notify($r['requester_id'], $r['type'], "Your request for “{$bk['title']}” was declined.", $link . 'mine'); $msg = 'Request declined.';
    } elseif ($op === 'cancel' && !$isOwner && in_array($r['status'], ['pending', 'accepted'])) {
      if ($r['status'] === 'accepted') { $setBook($bk['id'], 'available'); if ($r['offered_book_id']) $setBook($r['offered_book_id'], 'available'); }
      $st('cancelled'); notify($r['owner_id'], $r['type'], "{$me['full_name']} cancelled the request for “{$bk['title']}”.", $link . 'incoming'); $msg = 'Request cancelled.';
    } elseif ($op === 'handover' && $isOwner && $r['type'] === 'borrow' && $r['status'] === 'accepted') {
      $days = max(1, (int)setting('loan_days', 14));
      $st('active', ", due_date = CURDATE() + INTERVAL $days DAY"); $setBook($bk['id'], 'borrowed');
      notify($r['requester_id'], 'borrow', "“{$bk['title']}” is marked as handed over. Please return it within $days days.", $link . 'mine'); $msg = "Marked as handed over. Due in $days days.";
    } elseif ($op === 'return_notice' && !$isOwner && $r['type'] === 'borrow' && $r['status'] === 'active') {
      notify($r['owner_id'], 'borrow', "{$me['full_name']} says “{$bk['title']}” has been returned. Please confirm.", $link . 'incoming'); $msg = 'The owner has been asked to confirm your return.';
    } elseif ($op === 'confirm_return' && $isOwner && $r['type'] === 'borrow' && $r['status'] === 'active') {
      $st('completed', ', returned_at = NOW()'); $setBook($bk['id'], 'available');
      notify($r['requester_id'], 'borrow', "Return of “{$bk['title']}” confirmed. Thank you!", $link . 'mine'); $msg = 'Return confirmed. The book is available again.';
    } elseif ($op === 'mark_donated' && $isOwner && $r['type'] === 'donate' && $r['status'] === 'accepted') {
      $st('completed'); $setBook($bk['id'], 'donated');
      notify($r['requester_id'], 'donate', "“{$bk['title']}” has been marked as donated to you. Enjoy!", $link . 'mine'); $msg = 'Marked as donated.';
    } elseif ($op === 'confirm_exchange' && $r['type'] === 'exchange' && $r['status'] === 'accepted') {
      $col = $isOwner ? 'owner_confirmed' : 'requester_confirmed';
      q("UPDATE requests SET $col=1 WHERE id=?", [$r['id']]);
      $r2 = q("SELECT owner_confirmed,requester_confirmed FROM requests WHERE id=?", [$r['id']])->fetch();
      if ($r2['owner_confirmed'] && $r2['requester_confirmed']) {
        // both sides confirmed, so swap the owners
        q("UPDATE books SET owner_id=?, status='available' WHERE id=?", [$r['requester_id'], $r['book_id']]);
        q("UPDATE books SET owner_id=?, status='available' WHERE id=?", [$r['owner_id'], $r['offered_book_id']]);
        $st('completed'); $msg = 'Exchange completed! The books now belong to their new owners.';
        notify($other, 'exchange', 'Exchange completed. Enjoy your new book!', $link . 'mine');
      } else { notify($other, 'exchange', "{$me['full_name']} confirmed the exchange. Please confirm too once you have swapped.", $link . ($isOwner ? 'mine' : 'incoming')); $msg = 'Your confirmation was saved. Waiting for the other person.'; }
    } else { throw new RuntimeException('That action is not allowed for this request.'); }
    $pdo->commit();
    invalidate_book_caches();
    flash($msg);
  } catch (RuntimeException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash($ex->getMessage(), 'error'); }
  catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('Something went wrong. Please try again.', 'error'); }
  $t = $_POST['type'] ?? 'borrow'; redirect('requests.php?type=' . (in_array($t, ['borrow', 'donate', 'exchange']) ? $t : 'borrow') . '&tab=' . ($_POST['tab'] ?? 'incoming'));
}

if ($do === 'book_delete') {
  $b = q("SELECT * FROM books WHERE id=?", [(int)($_POST['book_id'] ?? 0)])->fetch();
  if (!$b || ($b['owner_id'] != $me['id'] && !is_admin())) bad('You can only delete your own listings.');
  if (q("SELECT 1 FROM requests WHERE (book_id=? OR offered_book_id=?) AND status IN ('accepted','active')", [$b['id'], $b['id']])->fetch()) bad('This book is part of an ongoing request. Finish or cancel it first.', 'library.php');
  q("UPDATE requests SET status='rejected' WHERE book_id=? AND status='pending'", [$b['id']]);
  q("UPDATE books SET status='removed' WHERE id=?", [$b['id']]);
  invalidate_book_caches(); if ($b['owner_id'] != $me['id']) audit('book_removed', "Book #{$b['id']} {$b['title']}");
  flash('Listing deleted.'); redirect(is_admin() && $b['owner_id'] != $me['id'] ? 'admin/index.php?tab=books' : 'library.php');
}

if ($do === 'report') {
  $b = (int)($_POST['book_id'] ?? 0); $reason = clean($_POST['reason'] ?? '', 300);
  if ($reason === '' || !q("SELECT 1 FROM books WHERE id=?", [$b])->fetch()) bad('Please describe the problem.');
  q("INSERT INTO reports (book_id,reporter_id,reason) VALUES (?,?,?)", [$b, $me['id'], $reason]);
  flash('Thanks. An administrator will review this listing.'); redirect('details.php?id=' . $b);
}
redirect('dashboard.php');
