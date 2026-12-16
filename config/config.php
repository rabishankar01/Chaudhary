<?php
return [
  'db_host' => getenv('MYSQLHOST') ?: '127.0.0.1',
  'db_port' => getenv('MYSQLPORT') ?: '3306',
  'db_name' => getenv('MYSQLDATABASE') ?: 'digital_library',
  'db_user' => getenv('MYSQLUSER') ?: 'root',
  'db_pass' => getenv('MYSQLPASSWORD') ?: '',
  'base_url' => '',          // leave empty at web root, or '/digital-library' in a sub-folder
  'dev_mode' => true,        // true shows verify/reset links on screen, no mail server needed
  'site_name' => 'Digital Public Library',
];
