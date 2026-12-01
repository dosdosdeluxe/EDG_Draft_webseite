<?php
namespace Edg;
defined('EDG_APP') || exit;

/** The administration area: start page, import and messages to members. */
final class AdminPages {
    public static function start(Context $c): Response {
        return $c->page('admin', 'Verwaltung', [
            'withoutAccess' => count($c->app->auth->inviteCandidates()),
            'openInvites' => $c->app->auth->openInviteCount(),
        ]);
    }
}
