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
    $profile = ProfilePages::class;
    return [
        'GET login' => ['public', [$auth, 'loginForm']],
        'POST login' => ['public', [$auth, 'login']],
        'GET login-code' => ['public', [$auth, 'codeForm']],
        'POST login-code' => ['public', [$auth, 'useCode']],
        'GET postfach' => ['public', [$auth, 'mailbox']],
        'GET password-forgot' => ['public', [$auth, 'forgotForm']],
        'POST password-forgot' => ['public', [$auth, 'requestReset']],
        'GET password-set' => ['public', [$auth, 'setForm']],
        'POST password-set' => ['public', [$auth, 'setPassword']],
        'GET email-confirm' => ['public', [$profile, 'confirmPage']],
        'POST email-confirm' => ['public', [$profile, 'confirmEmail']],
        'GET home' => ['self', [$auth, 'home']],
        'GET profile' => ['self', [$profile, 'show']],
        'POST profile-save' => ['self', [$profile, 'save']],
        'POST profile-email' => ['self', [$profile, 'requestEmail']],
        'POST profile-password' => ['self', [$profile, 'changePassword']],
        'POST profile-colors' => ['self', [$profile, 'colors']],
        'POST profile-avatar' => ['self', [$profile, 'avatar']],
        'POST profile-avatar-remove' => ['self', [$profile, 'removeAvatar']],
        'POST profile-photo' => ['self', [$profile, 'photo']],
        'GET avatar' => ['self', [$profile, 'avatarImage']],
        'POST profile-consent' => ['self', [$profile, 'consent']],
        'POST profile-export' => ['self', [$profile, 'export']],
        'POST member-export' => ['members.export_data', [$members, 'exportData']],
        'POST logout' => ['self', [$auth, 'logout']],
        'POST logout-all' => ['self', [$auth, 'logoutAll']],
        'GET admin' => ['admin.area', [AdminPages::class, 'start']],
        'GET tournaments' => ['tournaments.manage', [TournamentPages::class, 'list']],
        'GET tournament' => ['tournaments.manage', [TournamentPages::class, 'detail']],
        'GET tournament-edit' => ['tournaments.manage', [TournamentPages::class, 'editForm']],
        'POST tournament-save' => ['tournaments.manage', [TournamentPages::class, 'save']],
        'POST tournament-cancel' => ['tournaments.manage', [TournamentPages::class, 'cancel']],
        'POST tournament-organizers' => ['tournaments.manage', [TournamentPages::class, 'organizers']],
        'POST tournament-entry-remove' => ['tournaments.manage', [TournamentPages::class, 'removeEntry']],
        'POST tournament-invite' => ['tournaments.manage', [TournamentPages::class, 'invite']],
        'POST tournament-remind' => ['tournaments.manage', [TournamentPages::class, 'remind']],
        'POST tournament-csv' => ['tournaments.manage', [TournamentPages::class, 'csv']],
        'GET posts' => ['self', [PostPages::class, 'list']],
        'GET post-edit' => ['posts.write', [PostPages::class, 'editForm']],
        'POST post-save' => ['posts.write', [PostPages::class, 'save']],
        'GET post-preview' => ['posts.write', [PostPages::class, 'preview']],
        'POST post-review' => ['posts.publish', [PostPages::class, 'review']],
        'GET my-tournaments' => ['self', [TournamentPages::class, 'myTournaments']],
        'POST tournament-join' => ['self', [TournamentPages::class, 'join']],
        'POST tournament-leave' => ['self', [TournamentPages::class, 'leave']],
        'GET message-new' => ['members.message', [AdminPages::class, 'messageNew']],
        'POST message-new' => ['members.message', [AdminPages::class, 'messagePreview']],
        'POST message-send' => ['members.message', [AdminPages::class, 'messageSend']],
        'GET unsubscribe' => ['public', [AdminPages::class, 'unsubscribePage']],
        'POST unsubscribe' => ['public', [AdminPages::class, 'unsubscribe']],
        'GET members-import' => ['members.import', [AdminPages::class, 'importPage']],
        'POST members-import' => ['members.import', [AdminPages::class, 'importUpload']],
        'POST members-import-apply' => ['members.import', [AdminPages::class, 'importApply']],
        'GET members' => ['members.manage', [$members, 'list']],
        'GET member' => ['members.manage', [$members, 'detail']],
        'POST member-save' => ['members.manage', [$members, 'save']],
        'POST member-handicap' => ['members.manage', [$members, 'addHandicap']],
        'POST member-consent-revoke' => ['members.manage', [$members, 'revokeConsent']],
        'POST members-csv' => ['members.manage', [$members, 'csv']],
        'POST member-invite' => ['members.manage', [$members, 'invite']],
        'GET members-invite' => ['members.manage', [$members, 'inviteAllForm']],
        'POST members-invite' => ['members.manage', [$members, 'inviteAll']],
        'POST member-role' => ['roles.assign', [$members, 'setRole']],
        'POST member-sessions-end' => ['sessions.revoke', [$members, 'endSessions']],
    ];
}
