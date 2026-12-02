<?php
// Database and time settings.
// The defaults below are for a local XAMPP / Open Server install. On hosting, create
// includes/config.local.php (git-ignored) and define only the values that differ, e.g.:
//
//   <?php
//   define('DB_HOST', 'sql123.example-host.com');
//   define('DB_NAME', 'my_database');
//   define('DB_USER', 'my_user');
//   define('DB_PASS', 'secret');
//
// That file is loaded first, so real credentials never have to be committed.
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'kbtu_culturist');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');

// One time zone for PHP and MySQL: db.php sets the MySQL session to the same UTC offset,
// so "upcoming class" checks in PHP (time()) and in SQL (NOW()) always agree.
defined('APP_TIMEZONE') || define('APP_TIMEZONE', 'Asia/Almaty');
date_default_timezone_set(APP_TIMEZONE);
