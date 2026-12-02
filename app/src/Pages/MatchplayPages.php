<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * Matchplay: the two players report and confirm their match, the captain sets up the season, pairs the
 * players and releases results. Who may do what is decided here and in the routes, not in the templates.
 */
final class MatchplayPages {
    private const DONE = ['saison' => 'Die Saison ist angelegt.', 'paarung' => 'Die Paarung ist gespeichert.',
        'freigegeben' => 'Das Ergebnis ist freigegeben.', 'zurueck' => 'Das Ergebnis wurde zurückgewiesen. Die Partie ist wieder offen.',
        'korrigiert' => 'Das Ergebnis ist korrigiert.', 'zurueckgenommen' => 'Die Freigabe ist zurückgenommen. Die Partie ist wieder offen.'];
    private const MINE_DONE = ['gemeldet' => 'Ihr Ergebnis ist gemeldet. Ihr Gegner bekommt Gelegenheit, es zu bestätigen.',
        'bestaetigt' => 'Danke, Sie haben das Ergebnis bestätigt. Es wartet jetzt auf die Freigabe.',
        'widerspruch' => 'Ihr Widerspruch ist eingetragen. Der Spielführer entscheidet.'];
    private const CHANGED = 'Die Partie wurde inzwischen geändert. Nichts ist gespeichert. Bitte prüfen Sie den aktuellen Stand.';
    private const BLOCKED = 'Die nächste Partie hat schon begonnen. Nichts ist geändert. Korrigieren oder nehmen Sie erst dort zurück, von der letzten Runde nach vorn.';
    private const RESULT_PROBLEM = 'Bitte Sieger und Ergebnis angeben, zum Beispiel 3&2.';

    /** The mails of an action that is already done: a failing mailer is logged and never turns it into an error page. @return int[] */
    private static function mails(callable $make): array {
        try {
            return $make();
        } catch (\Throwable $e) {
            error_log('edg matchplay mail: ' . $e->getMessage());
            return [];
        }
    }

    /** A redirect that delivers the queued mails once the response is sent. @param int[] $mails */
    private static function redirect(Context $c, string $to, array $mails = []): Response {
        $response = Response::redirect($to);
        foreach ($mails as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    private static function match(Context $c): ?array {
        $id = $c->request->param('id');
        return preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->matchplay->find((int) $id) : null;
    }

    private static function notFound(Context $c): Response {
        return $c->message(404, 'Nicht gefunden', 'Diese Partie gibt es nicht.');
    }

    private static function resultOf(Context $c): ?string {
        $fields = [];
        foreach (['result_type', 'n', 'm', 'up', 'hole'] as $key) $fields[$key] = $c->request->input($key);
        return Matchplay::result($fields);
    }

    private static function line(string $v, int $min, int $max): bool {
        $length = mb_strlen($v, 'UTF-8');
        return $length >= $min && $length <= $max && preg_match('/^[^\p{C}]*$/u', $v) === 1;
    }

    // ---- the captain -------------------------------------------------------------------------------------

    private static function admin(Context $c, array $errors = [], int $status = 200, ?array $typed = null): Response {
        $m = $c->app->matchplay;
        $wanted = $c->request->param('saison');
        $season = preg_match('/^[1-9]\d{0,9}$/', $wanted) ? $m->season((int) $wanted) : ($m->seasons()[0] ?? null);
        $players = array_values(array_filter($c->app->members->all(), fn ($member) => $member['status'] === 'aktiv'));
        return $c->page('matchplay-admin', 'Matchplay', [
            'seasons' => $m->seasons(), 'season' => $season, 'matches' => $season ? $m->matches((int) $season['id']) : [],
            'waiting' => $m->waiting(), 'players' => $players, 'errors' => $errors, 'typed' => $typed ?? [],
            'done' => self::DONE[$c->request->param('ok')] ?? null, 'year' => (int) localDate($c->app->now(), 'Y'),
        ], $status);
    }

    public static function adminPage(Context $c): Response { return self::admin($c); }

    public static function createSeason(Context $c): Response {
        $year = $c->request->input('year');
        $name = trim($c->request->input('name'));
        $size = $c->request->input('size');
        $typed = ['year' => $year, 'name' => $name, 'size' => $size];
        $errors = [];
        if (preg_match('/^(20[2-9]\d)$/', $year) !== 1) $errors[] = 'Bitte ein Jahr zwischen 2020 und 2099 angeben.';
        if (!self::line($name, 1, 60)) $errors[] = 'Bitte einen Namen angeben (eine Zeile, höchstens 60 Zeichen).';
        if (!in_array($size, array_map('strval', Matchplay::SIZES), true)) $errors[] = 'Bitte 4, 8 oder 16 Spieler wählen.';
        if ($errors) return self::admin($c, $errors, 422, $typed);
        $id = $c->app->matchplay->createSeason((int) $year, $name, (int) $size, (int) $c->member['id']);
        if ($id === 'year') return self::admin($c, ['Für dieses Jahr gibt es schon eine Saison.'], 422, $typed);
        $c->app->audit->log('matchplay_season', (int) $c->member['id'], null, "Saison $id");
        return Response::redirect("?r=matchplay-admin&saison=$id&ok=saison");
    }

    public static function pair(Context $c): Response {
        $match = self::match($c);
        // only the first round is paired by hand; later rounds are filled by results
        if (!$match || (int) $match['round'] !== 1) return self::notFound($c);
        $a = $c->request->input('player_a');
        $b = $c->request->input('player_b');
        $ids = preg_match('/^[1-9]\d{0,9}$/', $a) === 1 && preg_match('/^[1-9]\d{0,9}$/', $b) === 1;
        $problem = $ids ? $c->app->matchplay->pair((int) $match['id'], (int) $c->request->input('version'), (int) $a, (int) $b, (int) $c->member['id'])
            : 'Bitte zwei Spieler wählen.';
        if ($problem === null) return Response::redirect("?r=matchplay-admin&saison={$match['season_id']}&ok=paarung");
        if (in_array($problem, ['stale', 'locked'], true)) return self::admin($c, [self::CHANGED], 409);
        return self::admin($c, [$problem], 422);
    }

    public static function decide(Context $c): Response {
        $match = self::match($c);
        if (!$match) return self::notFound($c);
        $action = $c->request->input('aktion');
        if (!in_array($action, ['freigeben', 'zurueckweisen', 'korrigieren', 'zuruecknehmen'], true)) return $c->message(404, 'Nicht gefunden', 'Diese Aktion gibt es nicht.');
        $version = (int) $c->request->input('version');
        if ((int) $match['version'] !== $version) return self::admin($c, [self::CHANGED], 409);
        $by = (int) $c->member['id'];
        $m = $c->app->matchplay;
        if ($action === 'zuruecknehmen') {
            $problem = $m->revoke((int) $match['id'], $version);
            if ($problem !== null) return self::admin($c, [$problem === 'blocked' ? self::BLOCKED : self::CHANGED], 409);
            $c->app->audit->log('matchplay_revoke', $by, null, "Partie {$match['id']}");
            return self::redirect($c, "?r=matchplay-admin&saison={$match['season_id']}&ok=zurueckgenommen", self::mails(fn () => $m->mailRevoked((int) $match['id'])));
        }
        if ($action === 'zurueckweisen') {
            if (!$m->reject((int) $match['id'], $version)) return self::admin($c, [self::CHANGED], 409);
            $c->app->audit->log('matchplay_reject', $by, null, "Partie {$match['id']}");
            return self::redirect($c, "?r=matchplay-admin&saison={$match['season_id']}&ok=zurueck", self::mails(fn () => $m->mailRejected((int) $match['id'])));
        }
        if ($match['player_a'] === null || $match['player_b'] === null) return self::admin($c, ['Zuerst müssen beide Spieler eingetragen sein.'], 409);
        $winner = $c->request->input('winner');
        $result = self::resultOf($c);
        if (!in_array($winner, [(string) $match['player_a'], (string) $match['player_b']], true) || $result === null) return self::admin($c, [self::RESULT_PROBLEM], 422);
        if ($action === 'korrigieren') {
            $problem = $m->correct((int) $match['id'], $version, (int) $winner, $result);
            if ($problem !== null) return self::admin($c, [$problem === 'blocked' ? self::BLOCKED : self::CHANGED], 409);
            $c->app->audit->log('matchplay_correct', $by, null, "Partie {$match['id']}");
            return self::redirect($c, "?r=matchplay-admin&saison={$match['season_id']}&ok=korrigiert", self::mails(fn () => $m->mailCorrected((int) $match['id'], (int) $match['winner_id'] !== (int) $winner)));
        }
        if (!$m->release((int) $match['id'], $version, $by, (int) $winner, $result)) return self::admin($c, [self::CHANGED], 409);
        $c->app->audit->log('matchplay_release', $by, null, "Partie {$match['id']}");
        return self::redirect($c, "?r=matchplay-admin&saison={$match['season_id']}&ok=freigegeben", self::mails(fn () => $m->mailReleased((int) $match['id'])));
    }

    // ---- everybody ---------------------------------------------------------------------------------------

    /** The bracket for visitors: released results only, names only with the consent of the player. Reads, never writes. */
    public static function publicPage(Context $c): Response {
        $m = $c->app->matchplay;
        $wanted = $c->request->param('saison');
        $season = preg_match('/^[1-9]\d{0,9}$/', $wanted) ? $m->season((int) $wanted) : null;
        $season = $season ?? ($m->seasons()[0] ?? null);
        $matches = $season ? $m->matches((int) $season['id']) : [];
        $consent = [];
        foreach ($matches as $match) {
            foreach (['player_a', 'player_b'] as $slot) {
                if ($match[$slot] !== null && !isset($consent[(int) $match[$slot]])) $consent[(int) $match[$slot]] = $m->mayShowName((int) $match[$slot]);
            }
        }
        return $c->publicPage('matchplay-public', 'Matchplay', ['seasons' => $m->seasons(), 'season' => $season, 'matches' => $matches, 'consent' => $consent, 'now' => $c->app->now()]);
    }

    // ---- the players -------------------------------------------------------------------------------------

    private static function mine(Context $c, array $errors = [], int $status = 200): Response {
        return $c->page('my-matchplay', 'Matchplay', [
            'matches' => $c->app->matchplay->ofMember((int) $c->member['id']), 'errors' => $errors,
            'done' => self::MINE_DONE[$c->request->param('ok')] ?? null,
        ], $status);
    }

    public static function minePage(Context $c): Response { return self::mine($c); }

    /** The match, if the member plays it; everybody else gets "not found", not "forbidden". */
    private static function ownMatch(Context $c): ?array {
        $match = self::match($c);
        return $match && Matchplay::plays($match, (int) $c->member['id']) ? $match : null;
    }

    public static function report(Context $c): Response {
        $match = self::ownMatch($c);
        if (!$match) return self::notFound($c);
        $winner = $c->request->input('winner');
        $result = self::resultOf($c);
        if (!in_array($winner, [(string) $match['player_a'], (string) $match['player_b']], true) || $result === null) return self::mine($c, [self::RESULT_PROBLEM], 422);
        // the checks above were made on the row just read: it must still be the one the person saw
        if ((int) $match['version'] !== (int) $c->request->input('version')) return self::mine($c, [self::CHANGED], 409);
        if (!$c->app->matchplay->report((int) $match['id'], (int) $c->request->input('version'), (int) $c->member['id'], (int) $winner, $result)) {
            return self::mine($c, [self::CHANGED], 409);
        }
        $c->app->audit->log('matchplay_report', (int) $c->member['id'], null, "Partie {$match['id']}");
        return self::redirect($c, '?r=my-matchplay&ok=gemeldet', self::mails(fn () => $c->app->matchplay->mailReported((int) $match['id'])));
    }

    public static function confirm(Context $c): Response {
        $match = self::ownMatch($c);
        if (!$match) return self::notFound($c);
        // whoever reported cannot confirm their own report
        if ((int) $match['reported_by'] === (int) $c->member['id']) return self::mine($c, ['Ihr eigenes Ergebnis bestätigt Ihr Gegner.'], 409);
        $version = (int) $c->request->input('version');
        if ((int) $match['version'] !== $version) return self::mine($c, [self::CHANGED], 409);
        $action = $c->request->input('aktion');
        $m = $c->app->matchplay;
        if ($action === 'widersprechen') {
            $reason = trim(str_replace(["\r\n", "\r"], "\n", $c->request->input('grund')));
            $length = mb_strlen($reason, 'UTF-8');
            if ($length < 1 || $length > 300 || preg_match('/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]*$/u', $reason) !== 1) {
                return self::mine($c, ['Bitte begründen Sie Ihren Widerspruch (höchstens 300 Zeichen).'], 422);
            }
            if (!$m->dispute((int) $match['id'], $version, $reason)) return self::mine($c, [self::CHANGED], 409);
            $c->app->audit->log('matchplay_dispute', (int) $c->member['id'], null, "Partie {$match['id']}");
            return self::redirect($c, '?r=my-matchplay&ok=widerspruch', self::mails(fn () => $m->mailDisputed((int) $match['id'])));
        }
        if ($action !== 'bestaetigen') return $c->message(404, 'Nicht gefunden', 'Diese Aktion gibt es nicht.');
        if (!$m->confirm((int) $match['id'], $version)) return self::mine($c, [self::CHANGED], 409);
        $c->app->audit->log('matchplay_confirm', (int) $c->member['id'], null, "Partie {$match['id']}");
        return Response::redirect('?r=my-matchplay&ok=bestaetigt');
    }
}
