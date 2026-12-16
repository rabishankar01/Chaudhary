  </main>
<?php if (user()): ?></div><?php endif; ?>
<script src="<?= url('assets/js/app.js') ?>?v=1" defer></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= url($s) ?>?v=1" defer></script><?php endforeach; ?>
</body></html>
