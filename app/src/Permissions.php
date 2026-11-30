<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Permissions {
    public const ROLES = [
        'mitglied' => 'Mitglied', 'redakteur' => 'Redakteur', 'spielfuehrer' => 'Spielführer',
        'vorstand' => 'Vorstand', 'admin' => 'Admin',
    ];
    private const RANK = ['mitglied' => 1, 'redakteur' => 1, 'spielfuehrer' => 2, 'vorstand' => 3, 'admin' => 4];
    private const RIGHTS = [
        'self' => ['mitglied', 'redakteur', 'spielfuehrer', 'vorstand', 'admin'],
        'members.manage' => ['vorstand', 'admin'],
        'roles.assign' => ['admin'],
        'sessions.revoke' => ['admin'],
        'members.export_data' => ['admin'],
    ];

    public static function allows(?array $member, string $right): bool {
        if ($right === 'public') return true;
        if (!isset(self::RIGHTS[$right])) throw new \LogicException("unknown right '$right'");
        return $member !== null && in_array($member['role'], self::RIGHTS[$right], true);
    }

    /**
     * The address is the key to an account. Address and status of others may only be changed
     * from strictly above, otherwise the board could take over an admin account.
     */
    public static function mayChangeIdentity(array $actor, array $target): bool {
        return $actor['role'] === 'admin' || self::RANK[$actor['role']] > self::RANK[$target['role']];
    }
}
