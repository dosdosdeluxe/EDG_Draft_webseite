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
        'admin.area' => ['spielfuehrer', 'vorstand', 'admin'],
        'tournaments.manage' => ['spielfuehrer', 'vorstand', 'admin'],
        // tournament organizers may write too, see allows()
        'posts.write' => ['redakteur', 'admin'],
        'posts.publish' => ['redakteur', 'admin'],
        'members.manage' => ['vorstand', 'admin'],
        'members.import' => ['vorstand', 'admin'],
        'members.message' => ['vorstand', 'admin'],
        'roles.assign' => ['admin'],
        'sessions.revoke' => ['admin'],
        'members.export_data' => ['admin'],
    ];

    /** Roles that can be given; "mitglied" is everybody's base role. */
    public const EXTRA_ROLES = ['admin', 'vorstand', 'spielfuehrer', 'redakteur'];

    /** The extra roles of a member, highest first; old rows without "roles" fall back to "role". */
    public static function roles(array $member): array {
        if (isset($member['roles'])) return $member['roles'];
        return ($member['role'] ?? 'mitglied') === 'mitglied' ? [] : [$member['role']];
    }

    public static function sortRoles(array $roles): array {
        $roles = array_values(array_unique($roles));
        usort($roles, fn ($a, $b) => [self::RANK[$b] ?? 0, $a] <=> [self::RANK[$a] ?? 0, $b]);
        return $roles;
    }

    /** The main role kept in members.role: the highest one. */
    public static function highest(array $roles): string { return self::sortRoles($roles)[0] ?? 'mitglied'; }

    /** "Vorstand, Redakteur" or "Mitglied". */
    public static function label(array $member): string {
        $roles = self::sortRoles(self::roles($member));
        return $roles ? implode(', ', array_map(fn ($r) => self::ROLES[$r], $roles)) : self::ROLES['mitglied'];
    }

    /** Rights add up over all roles of a member. */
    public static function allows(?array $member, string $right): bool {
        if ($right === 'public') return true;
        if (!isset(self::RIGHTS[$right])) throw new \LogicException("unknown right '$right'");
        if ($member === null) return false;
        // organizing a tournament lets a member write for a while; the Router sets the flag on every request
        if ($right === 'posts.write' && ($member['organizes'] ?? false) === true) return true;
        return in_array($right, self::rightsOfRoles($member), true);
    }

    private static function rightsOfRoles(array $member): array {
        $roles = array_merge(['mitglied'], self::roles($member));
        return array_keys(array_filter(self::RIGHTS, fn ($holders) => (bool) array_intersect($roles, $holders)));
    }

    /**
     * The address is the key to an account. Address and status of others may only be changed by an
     * admin, or by someone who has all rights of that person and at least one more; otherwise a
     * takeover would hand out rights. The temporary right of organizers does not count.
     */
    public static function mayChangeIdentity(array $actor, array $target): bool {
        if (in_array('admin', self::roles($actor), true)) return true;
        $mine = self::rightsOfRoles($actor);
        $theirs = self::rightsOfRoles($target);
        return !array_diff($theirs, $mine) && (bool) array_diff($mine, $theirs);
    }
}
