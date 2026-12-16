<?php
require __DIR__ . '/includes/bootstrap.php';
$t = $_GET['token'] ?? '';
if (strlen($t) === 40 && q("UPDATE users SET email_verified=1, verify_token=NULL WHERE verify_token=?", [$t])->rowCount()) flash('Email verified. You can log in now.');
else flash('That verification link is invalid or already used.', 'error');
redirect('login.php');
