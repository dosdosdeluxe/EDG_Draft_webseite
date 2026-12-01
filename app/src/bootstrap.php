<?php
defined('EDG_APP') || exit;

foreach (['Config', 'Passwords', 'Db', 'Http', 'Permissions', 'RateLimit', 'Audit', 'Mailer', 'Session', 'Auth', 'MemberRepo', 'MemberImport', 'ImportBatches', 'Newsletter', 'Avatars',
          'View', 'DataExport', 'App', 'Router', 'Pages/AuthPages', 'Pages/MemberPages', 'Pages/AdminPages', 'Pages/ProfilePages', 'routes'] as $name) {
    require __DIR__ . "/$name.php";
}
require __DIR__ . '/../seed/seed.php';
