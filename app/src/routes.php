<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * "METHOD route" => [right, function]. Every route names its right.
 * Routes for the own account take no member id.
 */
function routes(): array {
    $auth = AuthPages::class;
    $members = MemberPages::class;
    return [
        'GET login' => ['public', [$auth, 'loginForm']],
        'POST login' => ['public', [$auth, 'requestLogin']],
        'GET login-code' => ['public', [$auth, 'codeForm']],
        'POST login-code' => ['public', [$auth, 'useCode']],
        'GET login-link' => ['public', [$auth, 'linkPage']],
        'POST login-link' => ['public', [$auth, 'useLink']],
        'GET postfach' => ['public', [$auth, 'mailbox']],
        'GET home' => ['self', [$auth, 'home']],
        'POST logout' => ['self', [$auth, 'logout']],
        'POST logout-all' => ['self', [$auth, 'logoutAll']],
        'GET members' => ['members.manage', [$members, 'list']],
        'GET member' => ['members.manage', [$members, 'detail']],
        'POST member-save' => ['members.manage', [$members, 'save']],
        'POST member-handicap' => ['members.manage', [$members, 'addHandicap']],
        'POST member-consent-revoke' => ['members.manage', [$members, 'revokeConsent']],
        'POST members-csv' => ['members.manage', [$members, 'csv']],
        'POST member-role' => ['roles.assign', [$members, 'setRole']],
        'POST member-sessions-end' => ['sessions.revoke', [$members, 'endSessions']],
    ];
}
