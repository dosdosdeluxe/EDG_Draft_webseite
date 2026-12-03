<?php
defined('EDG_APP') || exit;

foreach (['Config', 'Passwords', 'Db', 'Http', 'Permissions', 'RateLimit', 'Audit', 'Mailer', 'Session', 'Auth', 'MemberRepo', 'MemberImport', 'ImportBatches', 'Newsletter', 'Images', 'Avatars', 'Tournaments', 'Entries', 'StarterTool', 'Posts', 'Media', 'Matchplay',
          'View', 'DataExport', 'App', 'Router', 'Pages/AuthPages', 'Pages/MemberPages', 'Pages/AdminPages', 'Pages/TournamentPages', 'Pages/PostPages', 'Pages/NewsPages', 'Pages/MediaPages', 'Pages/MatchplayPages', 'Pages/ProfilePages', 'routes'] as $name) {
    require __DIR__ . "/$name.php";
}
require __DIR__ . '/../seed/seed.php';
