<?php
defined('EDG_APP') || exit;

foreach (['Config', 'Db', 'Http', 'Permissions', 'RateLimit', 'Audit', 'Mailer', 'Session', 'Auth', 'MemberRepo',
          'View', 'App', 'Router', 'Pages/AuthPages', 'Pages/MemberPages', 'routes'] as $name) {
    require __DIR__ . "/$name.php";
}
require __DIR__ . '/../seed/seed.php';
