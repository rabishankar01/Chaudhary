<?php
function wa_icon() {
  return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.3-.15-1.263-.465-2.403-1.485-.888-.795-1.484-1.77-1.66-2.07-.174-.3-.019-.465.13-.615.136-.135.301-.345.451-.523.146-.181.194-.301.297-.496.1-.21.049-.375-.025-.524-.075-.15-.672-1.62-.922-2.206-.24-.584-.487-.51-.672-.51-.172-.015-.371-.015-.571-.015-.2 0-.523.074-.797.359-.273.3-1.045 1.02-1.045 2.475s1.07 2.865 1.219 3.075c.149.195 2.105 3.195 5.1 4.485.714.3 1.27.48 1.704.629.714.227 1.365.195 1.88.121.574-.091 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>';
}
function wa_link($phone, $text) {
  $digits = preg_replace('/\D/', '', (string)$phone);
  return $digits === '' ? null : 'https://wa.me/' . $digits . '?text=' . rawurlencode($text);
}
function wa_book_link($b, $me) {
  if (!$me || (int)$b['owner_id'] === (int)$me['id']) return null;
  if (!setting('whatsapp_enabled') || !$b['show_whatsapp']) return null;
  $ask = ['borrow' => 'Can I borrow it?', 'donate' => 'Is it still available for donation?', 'exchange' => 'I would like to exchange a book with you.', 'sale' => 'Is it still for sale?'][$b['listing_type']] ?? 'Is it still available?';
  return wa_link($b['owner_phone'] ?? '', "Hello {$b['owner_name']}! I found your book \"{$b['title']}\" on Digital Public Library. $ask");
}
function cover_url($b) { return $b['cover'] ? url('uploads/book-covers/' . e($b['cover'])) : url('assets/img/no-cover.svg'); }
function status_badge($s) {
  $map = ['available' => ['Available', 'ok'], 'reserved' => ['Reserved', 'warn'], 'borrowed' => ['Borrowed', 'warn'], 'donated' => ['Donated', 'off'], 'exchanged' => ['Exchanged', 'off'], 'removed' => ['Removed', 'off']];
  [$l, $c] = $map[$s] ?? [$s, 'off']; return '<span class="badge ' . $c . '">' . e($l) . '</span>';
}
function book_card($b, $me) {
  $mine = $me && (int)$b['owner_id'] === (int)$me['id'];
  $avail = $b['status'] === 'available';
  ob_start(); ?>
  <article class="book">
    <a class="cover" href="<?= url('details.php?id=' . (int)$b['id']) ?>"><img loading="lazy" width="300" height="400" src="<?= cover_url($b) ?>" alt="Cover of <?= e($b['title']) ?>"></a>
    <div class="book-body">
      <div class="tags"><span class="badge dark"><?= e(LISTING[$b['listing_type']]) ?></span><?= status_badge($b['status']) ?></div>
      <h3><a href="<?= url('details.php?id=' . (int)$b['id']) ?>"><?= e($b['title']) ?></a></h3>
      <p class="muted"><?= e($b['author']) ?></p>
      <p class="meta"><?= e($b['category_name'] ?? 'Uncategorised') ?> · <?= e(CONDITIONS[$b['condition_type']]) ?><?= $b['location'] ? ' · ' . e($b['location']) : '' ?></p>
      <p class="owner">Shared by <strong><?= e($b['owner_name']) ?></strong></p>
      <div class="actions">
        <a class="btn sm ghost" href="<?= url('details.php?id=' . (int)$b['id']) ?>">View details</a>
        <?php if (!$mine && $avail && $me): ?>
          <?php if ($b['listing_type'] === 'exchange'): ?><a class="btn sm" href="<?= url('details.php?id=' . (int)$b['id']) ?>#request">Exchange</a>
          <?php elseif (in_array($b['listing_type'], ['borrow', 'donate'])): ?>
          <form method="post" action="<?= url('actions.php') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="request_create"><input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="type" value="<?= e($b['listing_type']) ?>">
            <button class="btn sm"><?= $b['listing_type'] === 'borrow' ? 'Borrow' : 'Request' ?></button></form>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (!$mine && $me): ?>
          <form method="post" action="<?= url('messages.php') ?>"><?= csrf_field() ?><input type="hidden" name="start_book" value="<?= (int)$b['id'] ?>"><button class="btn sm ghost" title="Contact owner">Message</button></form>
          <?php if ($wa = wa_book_link($b, $me)): ?><a class="btn sm wa" target="_blank" rel="noopener noreferrer" href="<?= e($wa) ?>" title="Connect on WhatsApp" aria-label="Connect with <?= e($b['owner_name']) ?> on WhatsApp"><?= wa_icon() ?></a><?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </article>
<?php return ob_get_clean(); }

const BOOK_SELECT = "SELECT b.*, c.name AS category_name, u.full_name AS owner_name, u.phone AS owner_phone, u.last_seen AS owner_seen
  FROM books b JOIN users u ON u.id=b.owner_id LEFT JOIN categories c ON c.id=b.category_id";
