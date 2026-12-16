<?php
require __DIR__ . '/includes/bootstrap.php';
require_login(); $me = user();
$bookCtx = null; $openConv = (int)($_GET['c'] ?? 0);

// find or create the one chat between these two users, with the book attached
if (is_post() && isset($_POST['start_book'])) {
  csrf_check();
  $b = q("SELECT id,owner_id,title FROM books WHERE id=? AND status<>'removed'", [(int)$_POST['start_book']])->fetch();
  if (!$b) { flash('Book not found.', 'error'); redirect('explore.php'); }
  $other = (int)$b['owner_id'];
  if ($other === (int)$me['id']) {   // the owner is starting this chat from one of their requests
    $with = (int)($_POST['with'] ?? 0);
    $ok = $with && q("SELECT 1 FROM requests WHERE book_id=? AND owner_id=? AND requester_id=?", [$b['id'], $me['id'], $with])->fetch();
    if (!$ok) { flash('You cannot message yourself.', 'error'); redirect('details.php?id=' . $b['id']); }
    $other = $with;
  }
  [$a, $z] = [min($me['id'], $other), max($me['id'], $other)];
  q("INSERT IGNORE INTO conversations (user_a,user_b) VALUES (?,?)", [$a, $z]);
  $cid = q("SELECT id FROM conversations WHERE user_a=? AND user_b=?", [$a, $z])->fetchColumn();
  redirect("messages.php?c=$cid&book=" . $b['id']);
}
if ($openConv && !q("SELECT 1 FROM conversations WHERE id=? AND (user_a=? OR user_b=?)", [$openConv, $me['id'], $me['id']])->fetch()) { http_response_code(403); exit('You are not part of that conversation.'); }
if (!empty($_GET['book'])) $bookCtx = q("SELECT id,title,author,cover FROM books WHERE id=? AND status<>'removed'", [(int)$_GET['book']])->fetch() ?: null;
$title = 'Messages'; $active = 'messages'; $scripts = ['assets/js/chat.js'];
require __DIR__ . '/includes/header.php'; ?>
<div class="chat <?= $openConv ? 'has-thread' : '' ?>" id="chat" data-me="<?= (int)$me['id'] ?>" data-open="<?= $openConv ?>" data-book="<?= $bookCtx ? (int)$bookCtx['id'] : 0 ?>">
  <section class="conv-list" aria-label="Conversations">
    <h2>Messages</h2>
    <div id="convs"><p class="muted pad">Loading conversations…</p></div>
  </section>
  <section class="thread" aria-label="Conversation">
    <div class="thread-empty" id="threadEmpty"><h2>Select a conversation</h2><p class="muted">Or open a book and press “Message owner” to start one.</p></div>
    <div class="thread-box" id="threadBox" hidden>
      <header class="thread-head"><button class="iconbtn" id="backBtn" aria-label="Back to conversations">←</button><div><strong id="withName"></strong><div class="muted small"><span class="dot" id="withDot"></span><span id="withState"></span></div></div></header>
      <div class="msgs" id="msgs" aria-live="polite"><button class="btn sm ghost" id="olderBtn" hidden>Load older messages</button><div id="msgList"></div></div>
      <div id="ctxBar" class="ctxbar" <?= $bookCtx ? '' : 'hidden' ?>>
        <?php if ($bookCtx): ?><img src="<?= $bookCtx['cover'] ? url('uploads/book-covers/' . e($bookCtx['cover'])) : url('assets/img/no-cover.svg') ?>" alt=""><span>About <strong><?= e($bookCtx['title']) ?></strong> by <?= e($bookCtx['author']) ?></span><button type="button" class="iconbtn" id="ctxClose" aria-label="Remove book from next message">×</button><?php endif; ?>
      </div>
      <form id="sendForm" class="composer" enctype="multipart/form-data">
        <label class="iconbtn" title="Attach photo">📎<input type="file" id="imgInput" accept="image/jpeg,image/png,image/webp" hidden></label>
        <input id="bodyInput" autocomplete="off" placeholder="Write a message…" maxlength="2000" aria-label="Message">
        <button class="btn" id="sendBtn">Send</button>
      </form>
      <div class="muted small pad" id="imgName" hidden></div>
    </div>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php';
