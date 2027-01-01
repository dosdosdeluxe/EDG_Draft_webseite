<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Tournaments for captain, board and admin. */
final class TournamentPages {
    private static function target(Context $c): ?array {
        $id = $c->request->param('id');
        return preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->tournaments->find((int) $id) : null;
    }

    private static function notFound(Context $c): Response {
        return $c->message(404, 'Nicht gefunden', 'Dieses Turnier gibt es nicht.');
    }

    public static function list(Context $c): Response {
        return $c->page('tournaments', 'Turniere', ['tournaments' => $c->app->tournaments->all(), 'today' => $c->app->today()]);
    }

    public static function detail(Context $c): Response {
        $t = self::target($c);
        return $t ? self::show($c, $t) : self::notFound($c);
    }

    private static function show(Context $c, array $t, array $errors = [], int $status = 200): Response {
        $organizers = $c->app->tournaments->organizers((int) $t['id']);
        $taken = array_column($organizers, 'id');
        $candidates = array_values(array_filter($c->app->members->all(), fn ($m) => $m['status'] !== 'ausgetreten' && !in_array($m['id'], $taken)));
        return $c->page('tournament', $t['name'], [
            't' => $t, 'organizers' => $organizers, 'candidates' => $candidates, 'errors' => $errors,
            'entries' => $c->app->entries->ofTournament((int) $t['id']),
            'saved' => $c->request->param('ok') === '1',
            'invited' => preg_match('/^\d{1,5}$/', $c->request->param('eingeladen')) ? (int) $c->request->param('eingeladen') : null,
            'reminder' => $c->app->entries->reminderState($t),
            'today' => $c->app->today(),
        ], $status);
    }

    public static function editForm(Context $c): Response {
        if ($c->request->param('id') === '') return self::form($c, null, ['name' => '', 'play_date' => '', 'end_date' => '', 'venue' => '',
            'format' => '', 'capacity' => '', 'deadline_on' => '', 'remind' => true, 'status' => 'entwurf', 'version' => 0]);
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        return self::form($c, $t, ['remind' => (bool) $t['remind'], 'end_date' => (string) $t['end_date']] + $t);
    }

    private static function form(Context $c, ?array $t, array $f, array $errors = [], int $status = 200): Response {
        return $c->page('tournament-edit', $t ? 'Turnier bearbeiten' : 'Neues Turnier', ['t' => $t, 'f' => $f, 'errors' => $errors], $status);
    }

    private static function isDate(string $v): bool {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $p) === 1 && checkdate((int) $p[2], (int) $p[3], (int) $p[1]);
    }

    private static function isLine(string $v, int $min, int $max): bool {
        $length = mb_strlen($v, 'UTF-8');
        return preg_match('/^[^\p{C}]*$/u', $v) === 1 && $length >= $min && $length <= $max;
    }

    public static function errors(array $f): array {
        $errors = [];
        if (!self::isLine($f['name'], 1, 100)) $errors[] = 'Bitte einen Namen angeben (höchstens 100 Zeichen).';
        if (!self::isDate($f['play_date'])) $errors[] = 'Bitte einen gültigen Spieltag angeben.';
        if ($f['end_date'] !== '' && (!self::isDate($f['end_date']) || $f['end_date'] < $f['play_date'])) {
            $errors[] = 'Der letzte Spieltag muss ein gültiges Datum am oder nach dem ersten Spieltag sein.';
        }
        if (!self::isLine($f['venue'], 1, 100)) $errors[] = 'Bitte den Platz angeben (höchstens 100 Zeichen).';
        if (!self::isLine($f['format'], 0, 60)) $errors[] = 'Das Format darf höchstens 60 Zeichen haben.';
        if (!preg_match('/^[1-9]\d{0,2}$/', $f['capacity'])) $errors[] = 'Bitte die Zahl der Plätze angeben (1 bis 999).';
        if (!self::isDate($f['deadline_on']) || (self::isDate($f['play_date']) && $f['deadline_on'] > $f['play_date'])) {
            $errors[] = 'Der Anmeldeschluss muss ein gültiges Datum am oder vor dem Spieltag sein.';
        }
        if (!in_array($f['status'], ['entwurf', 'offen'], true)) $errors[] = 'Bitte Entwurf oder Offen wählen.';
        return $errors;
    }

    public static function save(Context $c): Response {
        $t = null;
        if ($c->request->param('id') !== '') {
            $t = self::target($c);
            if (!$t) return self::notFound($c);
        }
        $f = [];
        foreach (['name', 'play_date', 'end_date', 'venue', 'format', 'capacity', 'deadline_on', 'status'] as $k) $f[$k] = trim($c->request->input($k));
        $f['remind'] = $c->request->input('remind') === '1';
        $f['version'] = (int) $c->request->input('version');
        $errors = self::errors($f);
        if ($errors) return self::form($c, $t, $f, $errors, 422);
        $result = $c->app->db->transaction(function () use ($c, $t, $f) {
            $result = $c->app->tournaments->save($t ? (int) $t['id'] : null, $f['version'], $f);
            // more places can move people up from the waiting list
            if (is_int($result)) return ['id' => $result, 'mails' => $c->app->entries->fillFromWaitlist($result)];
            return $result;
        });
        if ($result === 'stale') return self::form($c, $t, $f, ['Das Turnier wurde inzwischen geändert. Bitte laden Sie die Seite neu.'], 409);
        $response = Response::redirect("?r=tournament&id={$result['id']}");
        foreach (array_filter($result['mails']) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function cancel(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $result = $c->app->entries->cancelTournament((int) $t['id'], (int) $c->member['id']);
        if ($result['error'] !== null) return self::show($c, $t, [$result['error']], 422);
        $mails = $result['mails'];
        $response = Response::redirect("?r=tournament&id={$t['id']}&ok=1");
        foreach (array_filter($mails) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function invite(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $result = $c->app->entries->invite((int) $t['id'], (int) $c->member['id']);
        if ($result['error'] !== null) return self::show($c, $t, [$result['error']], 422);
        $response = Response::redirect("?r=tournament&id={$t['id']}&eingeladen=" . count($result['mails']));
        foreach (array_filter($result['mails']) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function remind(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $result = $c->app->entries->remindNow((int) $t['id']);
        if ($result['error'] !== null) return self::show($c, $t, [$result['error']], 422);
        $response = Response::redirect("?r=tournament&id={$t['id']}&ok=1");
        foreach (array_filter($result['mails']) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function csv(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $c->app->audit->log('starter_csv', (int) $c->member['id'], null, $t['name']);
        return new Response(200, $c->app->entries->starterCsv((int) $t['id']), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="starterliste-' . $t['play_date'] . '.csv"',
        ]);
    }

    /** The starter list tool with everybody who has a place; the flights stay in the browser. */
    public static function flights(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $c->app->audit->log('starter_flights', (int) $c->member['id'], null, $t['name']);
        return StarterTool::page($t, $c->app->entries->starterCsv((int) $t['id']));
    }

    public static function removeEntry(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $member = $c->request->input('member');
        $result = preg_match('/^[1-9]\d{0,9}$/', $member) ? $c->app->entries->leave((int) $t['id'], (int) $member, true)
            : ['error' => 'Diese Anmeldung gibt es nicht.', 'mails' => []];
        if ($result['error'] !== null) return self::show($c, $t, [$result['error']], 422);
        $c->app->audit->log('entry_remove', (int) $c->member['id'], (int) $member, $t['name']);
        $response = Response::redirect("?r=tournament&id={$t['id']}&ok=1");
        foreach (array_filter($result['mails']) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    // ── for members ─────────────────────────────────────────────

    private static function mine(Context $c, array $errors = [], int $status = 200): Response {
        $ok = $c->request->param('ok');
        $t = (string) $c->request->param('t');
        // the note belongs to one card: the tournament named in the address, if it is a real id
        return $c->page('my-tournaments', 'Turniere', ['tournaments' => $c->app->entries->forMember((int) $c->member['id']),
            'errors' => $errors, 'ok' => in_array($ok, ['platz', 'warteliste', 'abgesagt'], true) ? $ok : '',
            'okTournament' => preg_match('/^[1-9]\d{0,9}$/', $t) ? (int) $t : 0,
            'today' => $c->app->today(), 'active' => $c->member['status'] === 'aktiv'], $status);
    }

    public static function myTournaments(Context $c): Response { return self::mine($c); }

    private static function chosen(Context $c): int {
        $t = $c->request->input('t');
        return preg_match('/^[1-9]\d{0,9}$/', $t) ? (int) $t : 0;
    }

    public static function join(Context $c): Response {
        $result = $c->app->entries->join(self::chosen($c), $c->member);
        if ($result['error'] !== null) return self::mine($c, [$result['error']], 422);
        $id = self::chosen($c);
        return Response::redirect("?r=my-tournaments&ok={$result['state']}&t=$id#turnier-$id");
    }

    public static function leave(Context $c): Response {
        $result = $c->app->entries->leave(self::chosen($c), (int) $c->member['id'], false);
        if ($result['error'] !== null) return self::mine($c, [$result['error']], 422);
        $id = self::chosen($c);
        $response = Response::redirect("?r=my-tournaments&ok=abgesagt&t=$id#turnier-$id");
        foreach (array_filter($result['mails']) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function organizers(Context $c): Response {
        $t = self::target($c);
        if (!$t) return self::notFound($c);
        $member = $c->request->input('member');
        $m = preg_match('/^[1-9]\d{0,9}$/', $member) ? $c->app->members->find((int) $member) : null;
        $on = $c->request->input('action') === 'add';
        if (!$m || ($on && $m['status'] === 'ausgetreten')) return self::show($c, $t, ['Bitte ein Mitglied wählen.'], 422);
        $c->app->db->transaction(function () use ($c, $t, $m, $on) {
            $c->app->tournaments->setOrganizer((int) $t['id'], (int) $m['id'], $on);
            $c->app->audit->log($on ? 'organizer_add' : 'organizer_remove', (int) $c->member['id'], (int) $m['id'], $t['name']);
        });
        return Response::redirect("?r=tournament&id={$t['id']}&ok=1");
    }
}
