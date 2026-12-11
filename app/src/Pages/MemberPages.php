<?php
namespace Edg;
defined('EDG_APP') || exit;

final class MemberPages {
    public static function list(Context $c): Response {
        $filter = ['q' => trim($c->request->param('q')), 'status' => $c->request->param('status'), 'band' => $c->request->param('band'),
            'gespielt' => $c->request->param('gespielt') === 'nein' ? 'nein' : ''];
        $all = $c->app->members->all();
        return $c->page('members', 'Mitgliederverwaltung', [
            'members' => $c->app->members->search($filter['q'], $filter['status'], $filter['band'], $filter['gespielt']),
            'year' => substr($c->app->today(), 0, 4),
            'filter' => $filter,
            'total' => count($all),
            'counts' => array_count_values(array_column($all, 'status')),
            'admins' => $c->app->members->adminCount(),
            'invitedCount' => preg_match('/^\d{1,5}$/', $c->request->param('eingeladen')) ? (int) $c->request->param('eingeladen') : null,
        ]);
    }

    /** The member named in ?id=, or null. */
    private static function target(Context $c): ?array {
        $id = $c->request->param('id');
        return preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->members->find((int) $id) : null;
    }

    private static function notFound(Context $c): Response {
        return $c->message(404, 'Nicht gefunden', 'Dieses Mitglied gibt es nicht.');
    }

    private static function show(Context $c, array $m, array $errors = [], int $status = 200, array $form = []): Response {
        return $c->page('member', trim($m['first_name'] . ' ' . $m['last_name']), [
            'm' => $m,
            'form' => $form + $m,
            'errors' => $errors,
            'history' => $c->app->members->handicapHistory((int) $m['id']),
            'consents' => $c->app->members->consents((int) $m['id']),
            'identityEditable' => Permissions::mayChangeIdentity($c->member, $m),
            'mayAssignRoles' => Permissions::allows($c->member, 'roles.assign'),
            'mayEndSessions' => Permissions::allows($c->member, 'sessions.revoke'),
            'mayExportData' => Permissions::allows($c->member, 'members.export_data'),
            'saved' => $c->request->param('ok') === '1',
            'invited' => $c->request->param('eingeladen') === '1',
            'access' => self::access($c, $m),
            'today' => $c->app->today(),
        ], $status);
    }

    /** What stands between this member and the member area. */
    private static function access(Context $c, array $m): array {
        if ($m['status'] === 'ausgetreten') return ['state' => 'left'];
        if ($m['password_hash'] !== null) return ['state' => 'password', 'at' => (int) $m['password_set_at']];
        $invite = $c->app->auth->latestInvite((int) $m['id']);
        if ($invite && $invite['used_at'] === null) {
            return (int) $invite['expires_at'] > $c->app->now()
                ? ['state' => 'invited', 'at' => (int) $invite['created_at'], 'until' => (int) $invite['expires_at']]
                : ['state' => 'expired', 'at' => (int) $invite['created_at']];
        }
        return ['state' => 'none'];
    }

    public static function invite(Context $c): Response {
        $m = self::target($c);
        if (!$m) return self::notFound($c);
        if ($m['status'] === 'ausgetreten') return self::show($c, $m, ['Ausgetretene Mitglieder bekommen keine Einladung.'], 422);
        if ($m['password_hash'] !== null) return self::show($c, $m, ['Dieses Mitglied hat schon ein Passwort.'], 422);
        $mail = $c->app->auth->invite($m, (int) $c->member['id']);
        $response = Response::redirect("?r=member&id={$m['id']}&eingeladen=1");
        if ($mail !== null) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function inviteAllForm(Context $c): Response {
        return $c->page('members-invite', 'Einladungen verschicken', ['candidates' => $c->app->auth->inviteCandidates()]);
    }

    public static function inviteAll(Context $c): Response {
        $mails = $c->app->auth->inviteAll((int) $c->member['id']);
        $response = Response::redirect('?r=members&eingeladen=' . count($mails));
        foreach (array_filter($mails) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    private static function done(array $m): Response { return Response::redirect("?r=member&id={$m['id']}&ok=1"); }

    public static function detail(Context $c): Response {
        $m = self::target($c);
        return $m ? self::show($c, $m) : self::notFound($c);
    }

    private static function isDate(string $value): bool {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $p) && checkdate((int) $p[2], (int) $p[3], (int) $p[1]);
    }

    /** Single line of valid UTF-8, no control characters. */
    private static function isLine(string $value, int $min, int $max): bool {
        if (!preg_match('/^[^\p{C}]*$/u', $value)) return false;
        $length = mb_strlen($value, 'UTF-8');
        return $length >= $min && $length <= $max;
    }

    /** Name and phone, checked the same way for the board and for the member. */
    public static function contactErrors(array $f): array {
        $errors = [];
        if (!self::isLine($f['first_name'], 1, 60)) $errors[] = 'Bitte einen Vornamen angeben (höchstens 60 Zeichen).';
        if (!self::isLine($f['last_name'], 1, 60)) $errors[] = 'Bitte einen Nachnamen angeben (höchstens 60 Zeichen).';
        if (!self::isLine($f['phone'], 0, 40)) $errors[] = 'Die Telefonnummer ist zu lang oder enthält ungültige Zeichen.';
        return $errors;
    }

    public static function exportData(Context $c): Response {
        $m = self::target($c);
        return $m ? DataExport::download($c, (int) $m['id']) : self::notFound($c);
    }

    public static function save(Context $c): Response {
        $m = self::target($c);
        if (!$m) return self::notFound($c);
        $f = [];
        foreach (['first_name', 'last_name', 'phone', 'joined_on', 'status'] as $name) $f[$name] = trim($c->request->input($name));
        $f['email'] = Config::email($c->request->input('email'));
        $f['member_no'] = trim($c->request->input('member_no'));

        $errors = self::contactErrors($f);
        if (!self::isDate($f['joined_on'])) $errors[] = 'Bitte ein gültiges Eintrittsdatum angeben.';
        if (!isset(MemberRepo::STATUS[$f['status']])) $errors[] = 'Bitte einen Status wählen.';
        if (!MemberRepo::validNumber($f['member_no'])) $errors[] = 'Die Mitgliedsnummer darf höchstens 20 Zeichen aus Buchstaben, Ziffern, Punkt, Bindestrich und Schrägstrich haben.';
        elseif ($c->app->members->numberTaken($f['member_no'], (int) $m['id'])) $errors[] = 'Diese Mitgliedsnummer gehört schon zu einem anderen Mitglied.';
        $emailChanged = $f['email'] !== $m['email'];
        if ($emailChanged) {
            if (!Config::isValidEmail($f['email']) || !$c->app->config->isAllowedMemberEmail($f['email'])) {
                $errors[] = 'Im Prototyp sind nur Adressen mit @example.org erlaubt.';
            } elseif ($c->app->members->emailTaken($f['email'], (int) $m['id'])) {
                $errors[] = 'Diese E-Mail-Adresse gehört schon zu einem anderen Mitglied.';
            }
        }
        if ($errors) return self::show($c, $m, $errors, 422, $f);

        $statusChanged = $f['status'] !== $m['status'];
        if (($emailChanged || $statusChanged) && !Permissions::mayChangeIdentity($c->member, $m)) {
            return $c->message(403, 'Kein Zugriff', 'E-Mail-Adresse und Status dürfen Sie bei diesem Mitglied nicht ändern.');
        }

        [$problem, $mail] = $c->app->db->transaction(function () use ($c, $m, $f, $emailChanged, $statusChanged): array {
            $members = $c->app->members;
            $id = (int) $m['id'];
            $by = (int) $c->member['id'];
            if ($statusChanged && $f['status'] === 'ausgetreten' && in_array('admin', $m['roles'], true) && $members->adminCount($id) === 0) {
                return ['last-admin', null];
            }
            if (!$members->update($id, (int) $c->request->input('version'), $f)) return ['stale', null];
            $c->app->audit->log('member_change', $by, $id);
            $mail = null;
            if ($emailChanged) {
                $c->app->audit->log('email_change', $by, $id);
                $mail = $c->app->mailer->queueAddressChanged($id, $m['email']);
            }
            if ($emailChanged || ($statusChanged && $f['status'] === 'ausgetreten')) {
                $c->app->sessions->endAll($id);
                $c->app->auth->closeRequests($id);
            }
            // Nobody keeps a password after leaving. A new address means a new password too: the board
            // changes addresses when a mailbox is lost, and whoever had it may have set the old password.
            if ($emailChanged || ($statusChanged && $f['status'] === 'ausgetreten')) $members->clearPassword($id);
            // a place someone gives up by leaving goes to the waiting list
            $promoted = $statusChanged && $f['status'] === 'ausgetreten' ? $c->app->entries->memberLeft($id) : [];
            return [null, array_merge([$mail], $promoted)];
        });

        if ($problem === 'last-admin') return self::show($c, $m, ['Mindestens ein Admin muss bleiben.'], 422, $f);
        if ($problem === 'stale') return self::stale($c, $m);
        $response = self::done($m);
        foreach (array_filter((array) $mail) as $one) $response->after[] = fn () => $c->app->mailer->deliver($one);
        return $response;
    }

    private static function stale(Context $c, array $m): Response {
        $fresh = $c->app->members->find((int) $m['id']);
        return self::show($c, $fresh, ['Der Datensatz wurde inzwischen geändert. Bitte prüfen Sie den neuen Stand.'], 409);
    }

    public static function setRole(Context $c): Response {
        $m = self::target($c);
        if (!$m) return self::notFound($c);
        $roles = array_values(array_unique($c->request->inputList('roles')));
        foreach ($roles as $role) {
            if (!in_array($role, Permissions::EXTRA_ROLES, true)) return self::show($c, $m, ['Diese Rolle gibt es nicht.'], 422);
        }
        $roles = Permissions::sortRoles($roles);
        $problem = $c->app->db->transaction(function () use ($c, $m, $roles): ?string {
            $id = (int) $m['id'];
            $old = $m['roles'];
            if (in_array('admin', $old, true) && !in_array('admin', $roles, true) && $c->app->members->adminCount($id) === 0) return 'last-admin';
            if (!$c->app->members->setRoles($id, (int) $c->request->input('version'), $roles)) return 'stale';
            // a session started without the code must not gain board or admin rights
            if (array_intersect($roles, Auth::SECOND_FACTOR_ROLES) && !array_intersect($old, Auth::SECOND_FACTOR_ROLES)) $c->app->sessions->endAll($id);
            $c->app->audit->log('role_change', (int) $c->member['id'], $id,
                implode(',', $old ?: ['mitglied']) . ' > ' . implode(',', $roles ?: ['mitglied']));
            return null;
        });
        if ($problem === 'last-admin') return self::show($c, $m, ['Mindestens ein Admin muss bleiben.'], 422);
        return $problem === 'stale' ? self::stale($c, $m) : self::done($m);
    }

    public static function addHandicap(Context $c): Response {
        $m = self::target($c);
        if (!$m) return self::notFound($c);
        $value = trim($c->request->input('hcpi'));
        $from = $c->request->input('valid_from');
        $occasion = trim($c->request->input('occasion'));
        $tenths = preg_match('/^-?\d{1,2}([.,]\d)?$/', $value) ? (int) round((float) str_replace(',', '.', $value) * 10) : null;
        $errors = [];
        if ($tenths === null || $tenths < -100 || $tenths > 540) $errors[] = 'Die Vorgabe liegt zwischen -10,0 und 54,0, mit höchstens einer Nachkommastelle.';
        if (!self::isDate($from) || $from > $c->app->today()) $errors[] = 'Bitte ein Datum angeben, das nicht in der Zukunft liegt.';
        if (!self::isLine($occasion, 1, 100)) $errors[] = 'Bitte einen Anlass angeben (höchstens 100 Zeichen).';
        if ($errors) return self::show($c, $m, $errors, 422);
        $c->app->db->transaction(function () use ($c, $m, $from, $tenths, $occasion) {
            $c->app->members->addHandicap((int) $m['id'], $from, $tenths, $occasion, (int) $c->member['id']);
            $c->app->audit->log('handicap_add', (int) $c->member['id'], (int) $m['id']);
        });
        return self::done($m);
    }

    public static function revokeConsent(Context $c): Response {
        $m = self::target($c);
        if (!$m) return self::notFound($c);
        $kind = $c->request->input('kind');
        $done = $c->app->db->transaction(function () use ($c, $m, $kind): bool {
            $current = $c->app->members->consents((int) $m['id'])[$kind] ?? null;
            if (!$current || $current['action'] !== 'erteilt') return false;
            $c->app->members->withdrawConsent((int) $m['id'], $current, (int) $c->member['id']);
            $c->app->audit->log('consent_withdraw', (int) $c->member['id'], (int) $m['id'], $kind);
            return true;
        });
        return $done ? self::done($m) : self::show($c, $m, ['Für diesen Punkt gibt es keine gültige Einwilligung.'], 422);
    }

    public static function endSessions(Context $c): Response {
        $m = self::target($c);
        if (!$m) return self::notFound($c);
        $c->app->db->transaction(function () use ($c, $m) {
            $c->app->sessions->endAll((int) $m['id']);
            $c->app->auth->closeRequests((int) $m['id']);
            $c->app->audit->log('sessions_end', (int) $c->member['id'], (int) $m['id']);
        });
        return self::done($m);
    }

    /** Spreadsheets run cells that start like a formula; a leading quote stops that. */
    private static function cell(string $value, bool $isText = true): string {
        if ($isText && preg_match('/^[=+\-@\t\r]/', $value)) $value = "'" . $value;
        return '"' . str_replace('"', '""', $value) . '"';
    }

    public static function csv(Context $c): Response {
        $rows = [implode(';', array_map([self::class, 'cell'], ['Nachname', 'Vorname', 'E-Mail', 'Telefon', 'Eintritt', 'Status', 'Rolle', 'Vorgabe', 'Mitgliedsnummer']))];
        foreach ($c->app->members->all() as $m) {
            $cells = array_map([self::class, 'cell'], [
                $m['last_name'], $m['first_name'], $m['email'], (string) $m['phone'], germanDate($m['joined_on']),
                MemberRepo::STATUS[$m['status']], Permissions::label($m),
            ]);
            $cells[] = self::cell($m['hcpi_tenths'] === null ? '' : hcpi($m['hcpi_tenths']), false);
            $cells[] = self::cell((string) $m['member_no']);
            $rows[] = implode(';', $cells);
        }
        $c->app->audit->log('members_export', (int) $c->member['id']);
        return new Response(200, "\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mitglieder-' . $c->app->today() . '.csv"',
        ]);
    }
}
