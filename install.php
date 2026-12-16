<?php
// run once from the terminal: php install.php "Name" email "Password"
// it makes the first super admin, then delete this file
if (PHP_SAPI !== 'cli') exit('Run this from the command line.');
require __DIR__ . '/includes/bootstrap.php';
[$_, $name, $email, $pw] = array_pad($argv, 4, null);
if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string)$pw) < 8) exit("Usage: php install.php \"Name\" email password(8+ chars)\n");
q("INSERT INTO users (full_name,email,password_hash,role,email_verified) VALUES (?,?,?,'superadmin',1)", [$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
echo "Super administrator created. Log in at /login.php, then delete install.php.\n";
