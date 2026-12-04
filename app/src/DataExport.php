<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * Everything stored about one member, as a readable HTML file.
 * Every table and column must appear in SECTIONS or be excluded with a reason;
 * a test compares this with the real database schema.
 */
final class DataExport {
    public const SECTIONS = [
        'members' => ['title' => 'Stammdaten', 'columns' => [
            'id' => 'Interne Nummer', 'member_no' => 'Vereinsnummer', 'first_name' => 'Vorname', 'last_name' => 'Nachname', 'email' => 'E-Mail-Adresse',
            'phone' => 'Telefon', 'joined_on' => 'Eintrittsdatum', 'status' => 'Status', 'role' => 'Höchste Rolle',
            'password_set_at' => 'Passwort festgelegt am', 'color_profile' => 'Farbprofil',
        ], 'hidden' => ['version' => 'technical counter against overwriting', 'password_hash' => 'secret']],
        'member_avatars' => ['title' => 'Avatar', 'columns' => ['motif' => 'Motiv', 'updated_at' => 'Gewählt am'],
            'hidden' => ['member_id' => 'the member', 'image' => 'own photo, shown below the tables as a picture']],
        'tournament_organizers' => ['title' => 'Veranstalter von Turnieren', 'columns' => ['tournament' => 'Turnier'],
            'hidden' => ['tournament_id' => 'shown as the tournament name', 'member_id' => 'the member']],
        'entries' => ['title' => 'Turnieranmeldungen', 'columns' => ['tournament' => 'Turnier', 'state' => 'Stand', 'invited_at' => 'Eingeladen am',
            'registered_at' => 'Angemeldet am', 'promoted_at' => 'Nachgerückt am', 'seq' => 'Nummer der Anmeldung'],
            'hidden' => ['tournament_id' => 'shown as the tournament name', 'member_id' => 'the member']],
        'posts' => ['title' => 'Beiträge (von Ihnen geschrieben)', 'columns' => [
            'title' => 'Überschrift', 'body' => 'Text', 'video_url' => 'Video-Link', 'status' => 'Stand', 'tournament' => 'Turnier',
            'created_at' => 'Geschrieben am', 'updated_at' => 'Geändert am', 'submitted_at' => 'Eingereicht am', 'published_at' => 'Veröffentlicht am',
            'reject_reason' => 'Ablehnungsgrund', 'reminded_at' => 'Redakteure erinnert am',
        ], 'hidden' => ['id' => 'row number', 'author_id' => 'the member', 'tournament_id' => 'shown as the tournament name', 'version' => 'technical',
            'reviewed_by' => 'another person', 'form_token' => 'technical']],
        'matchplay_matches' => ['title' => 'Matchplay-Partien', 'columns' => [
            'round' => 'Runde', 'status' => 'Stand', 'winner_id' => 'Sieger', 'result' => 'Ergebnis', 'reported_at' => 'Gemeldet am', 'confirmed_at' => 'Bestätigt am',
            'disputed_at' => 'Widerspruch am', 'dispute_reason' => 'Begründung des Widerspruchs', 'released_at' => 'Freigegeben am',
        ], 'hidden' => ['id' => 'row number', 'season_id' => 'the season', 'position' => 'technical', 'player_a' => 'the players, the other is another person',
            'player_b' => 'the players, the other is another person', 'reported_by' => 'one of the two players',
            'released_by' => 'another person', 'released_auto' => 'technical', 'reminded_at' => 'technical', 'version' => 'technical']],
        'media' => ['title' => 'Fotos (von Ihnen hochgeladen)', 'columns' => [
            'width' => 'Breite in Pixeln', 'height' => 'Höhe in Pixeln', 'bytes' => 'Größe in Byte', 'alt' => 'Bildbeschreibung',
            'consent_at' => 'Einverständnis bestätigt am', 'created_at' => 'Hochgeladen am',
        ], 'hidden' => ['id' => 'row number', 'uploaded_by' => 'the member', 'file' => 'technical', 'consent_by' => 'may be another person']],
        'archive_entries' => ['title' => 'Archiveinträge (von Ihnen angelegt)', 'columns' => [
            'chapter' => 'Kapitel', 'year' => 'Jahr', 'event' => 'Event', 'title' => 'Titel oder Ehrung', 'name' => 'Name', 'link' => 'Link',
            'created_at' => 'Angelegt am', 'updated_at' => 'Geändert am',
        ], 'hidden' => ['id' => 'row number', 'created_by' => 'the author', 'media_id' => 'the photo is listed under Fotos', 'version' => 'technical', 'form_token' => 'technical']],
        'member_roles' => ['title' => 'Rollen', 'columns' => ['role' => 'Rolle'], 'hidden' => ['member_id' => 'the member']],
        'newsletter_drafts' => ['title' => 'Nachrichten an Mitglieder (von Ihnen geschrieben)', 'columns' => [
            'subject' => 'Betreff', 'created_at' => 'Geschrieben am', 'sent_at' => 'Verschickt am',
        ], 'hidden' => ['id' => 'row number', 'created_by' => 'the author', 'body' => 'the text went to many members, it is in their mails',
            'with_dormant' => 'technical']],
        'handicap_entries' => ['title' => 'Vorgabenverlauf', 'columns' => [
            'valid_from' => 'Gültig ab', 'hcpi_tenths' => 'Vorgabe', 'occasion' => 'Anlass',
            'recorded_by' => 'Eingetragen von', 'recorded_at' => 'Eingetragen am',
        ], 'hidden' => ['id' => 'row number', 'member_id' => 'the member']],
        'consent_events' => ['title' => 'Einwilligungen', 'columns' => [
            'kind' => 'Wofür', 'action' => 'Entscheidung', 'at' => 'Zeitpunkt', 'source' => 'Weg',
            'recorded_by' => 'Erfasst von', 'text_version' => 'Textfassung',
        ], 'hidden' => ['id' => 'row number', 'member_id' => 'the member']],
        'sessions' => ['title' => 'Angemeldete Geräte', 'columns' => [
            'created_at' => 'Angemeldet am', 'last_seen_at' => 'Zuletzt genutzt', 'expires_at' => 'Anmeldung läuft ab', 'device' => 'Gerät (Browserkennung)',
        ], 'hidden' => ['id' => 'row number', 'member_id' => 'the member', 'token_hash' => 'secret']],
        'login_requests' => ['title' => 'Angeforderte Links', 'columns' => [
            'purpose' => 'Zweck', 'new_email' => 'Gewünschte neue Adresse', 'created_at' => 'Angefordert am',
            'expires_at' => 'Gültig bis', 'used_at' => 'Erledigt am', 'failed_tries' => 'Falsche Codes',
        ], 'hidden' => ['id' => 'row number', 'member_id' => 'the member', 'email_key' => 'keyed hash of the address',
            'token_hash' => 'secret', 'code_mac' => 'secret', 'browser_hash' => 'secret']],
        'outbox' => ['title' => 'E-Mails an Sie', 'columns' => [
            'kind' => 'Art', 'recipient' => 'Empfänger', 'subject' => 'Betreff', 'body' => 'Text',
            'created_at' => 'Erstellt am', 'sent_at' => 'Abgelegt oder verschickt am', 'channel' => 'Versandweg',
        ], 'hidden' => ['id' => 'row number', 'member_id' => 'the member', 'dedupe_key' => 'technical']],
        'audit_log' => ['title' => 'Protokoll', 'columns' => [
            'at' => 'Wann', 'actor_id' => 'Wer', 'action' => 'Vorgang', 'subject_member_id' => 'Betrifft', 'details' => 'Einzelheiten',
        ], 'hidden' => ['id' => 'row number']],
    ];
    public const EXCLUDED_TABLES = [
        'post_media' => 'only the order of photos within posts',
        'matchplay_seasons' => 'the club\'s seasons; what concerns the member is under the matches',
        'rate_events' => 'counters against abuse, only keyed hashes, kept for at most a day',
        'tournaments' => 'the club\'s tournaments; what concerns the member is under registrations and organizers',
        'import_batches' => 'upload of the board, about other people, deleted after an hour',
        'import_rows' => 'upload of the board, about other people, deleted after an hour',
    ];

    private const ACTIONS = [
        'login' => 'Anmeldung', 'logout' => 'Abmeldung', 'logout_all' => 'Überall abgemeldet', 'member_change' => 'Stammdaten geändert (Verwaltung)',
        'profile_change' => 'Eigene Daten geändert', 'email_change' => 'E-Mail-Adresse geändert', 'role_change' => 'Rolle geändert',
        'handicap_add' => 'Vorgabe eingetragen', 'consent_withdraw' => 'Widerruf eingetragen', 'sessions_end' => 'Anmeldungen beendet',
        'members_export' => 'Mitgliederliste exportiert', 'data_export' => 'Datenexport', 'password_set' => 'Passwort festgelegt', 'invite_sent' => 'Einladung verschickt', 'password_change' => 'Passwort geändert', 'members_import' => 'Mitglieder importiert', 'message_sent' => 'Nachricht an Mitglieder verschickt', 'organizer_add' => 'Als Veranstalter eingetragen',
        'organizer_remove' => 'Als Veranstalter entfernt', 'tournament_cancel' => 'Turnier abgesagt', 'entry_remove' => 'Anmeldung durch die Turnierleitung entfernt', 'tournament_invite' => 'Turniereinladungen verschickt', 'starter_csv' => 'Starterliste heruntergeladen', 'starter_flights' => 'Starterlisten-Tool geöffnet',
        'post_publish' => 'Beitrag veröffentlicht', 'post_reject' => 'Beitrag abgelehnt', 'post_offline' => 'Beitrag offline genommen', 'post_delete' => 'Beitrag gelöscht', 'matchplay_season' => 'Matchplay-Saison angelegt', 'matchplay_pairing' => 'Matchplay-Paarung eingetragen',
        'matchplay_report' => 'Matchplay-Ergebnis gemeldet', 'matchplay_confirm' => 'Matchplay-Ergebnis bestätigt', 'matchplay_dispute' => 'Matchplay-Ergebnis bestritten',
        'matchplay_release' => 'Matchplay-Ergebnis freigegeben', 'matchplay_reject' => 'Matchplay-Ergebnis zurückgewiesen', 'matchplay_correct' => 'Matchplay-Ergebnis korrigiert', 'matchplay_release_auto' => 'Matchplay-Ergebnis automatisch freigegeben', 'matchplay_revoke' => 'Matchplay-Freigabe zurückgenommen', 'media_delete' => 'Foto gelöscht',
        'archive_add' => 'Archiveintrag angelegt', 'archive_change' => 'Archiveintrag geändert', 'archive_delete' => 'Archiveintrag gelöscht',
    ];

    /** Stored codes in words, per column. */
    private const WORDS = [
        'purpose' => ['login' => 'Anmeldung', 'email_change' => 'Neue Adresse bestätigen', 'invite' => 'Einladung',
            'reset' => 'Neues Passwort', 'second_factor' => 'Anmeldecode'],
        'source' => ['testdaten' => 'Beispieldaten', 'mitglied' => 'Ihr Profil', 'verwaltung' => 'Verwaltung', 'abmeldelink' => 'Abmeldelink in einer E-Mail'],
        'channel' => ['mailbox' => 'Testpostfach', 'real' => 'per E-Mail verschickt', 'failed' => 'Versand fehlgeschlagen'],
    ];
    private const MAIL_KINDS = ['login' => 'Anmeldung', 'email_confirm' => 'Neue Adresse bestätigen', 'email_changed' => 'Hinweis auf geänderte Adresse',
        'password_reset' => 'Neues Passwort', 'password_changed' => 'Hinweis auf neues Passwort', 'invite' => 'Einladung', 'login_code' => 'Anmeldecode', 'rundmail' => 'Rundmail', 'tournament_invite' => 'Turniereinladung',
        'tournament_reminder' => 'Erinnerung an ein Turnier', 'tournament_promoted' => 'Nachgerückt', 'tournament_cancelled' => 'Turnier abgesagt',
        'post_rejected' => 'Beitrag nicht freigegeben', 'post_reminder' => 'Erinnerung an eine Freigabe',
        'match_reported' => 'Matchplay: Ergebnis zu bestätigen', 'match_disputed' => 'Matchplay: Widerspruch', 'match_rejected' => 'Matchplay: Ergebnis zurückgewiesen',
        'match_won' => 'Matchplay: gewonnen', 'match_lost' => 'Matchplay: Partie ausgewertet', 'match_next' => 'Matchplay: Gegner steht fest',
        'match_next_changed' => 'Matchplay: Gegner hat sich geändert', 'match_corrected' => 'Matchplay: Ergebnis korrigiert',
        'match_revoked' => 'Matchplay: Freigabe zurückgenommen', 'match_reminder' => 'Matchplay: Erinnerung an die Freigabe'];

    public static function download(Context $c, int $memberId): Response {
        // logged first, so that the file names its own creation
        $c->app->audit->log('data_export', (int) $c->member['id'], $memberId);
        $photo = $c->app->avatars->photo($memberId);
        // nobody gets the picture of someone else, not even through the admin's export
        $own = $memberId === (int) $c->member['id'];
        $body = View::partial('export', ['sections' => self::collect($c->app, $memberId), 'date' => localDate($c->app->now()),
            'photo' => $photo !== null && $own ? base64_encode($photo) : null, 'photoWithheld' => $photo !== null && !$own]);
        return new Response(200, $body, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="meine-daten-' . $c->app->today() . '.html"',
        ]);
    }

    private static function rows(App $app, string $table, int $id): array {
        if ($table === 'members') return $app->db->all('SELECT * FROM members WHERE id = ?', [$id]);
        if ($table === 'newsletter_drafts') return $app->db->all('SELECT * FROM newsletter_drafts WHERE created_by = ? ORDER BY id', [$id]);
        if ($table === 'tournament_organizers' || $table === 'entries') {
            return $app->db->all("SELECT x.*, t.name AS tournament FROM $table x JOIN tournaments t ON t.id = x.tournament_id WHERE x.member_id = ? ORDER BY t.play_date", [$id]);
        }
        if ($table === 'posts') {
            return $app->db->all('SELECT p.*, t.name AS tournament FROM posts p LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE p.author_id = ? ORDER BY p.id', [$id]);
        }
        if ($table === 'matchplay_matches') return $app->db->all('SELECT * FROM matchplay_matches WHERE player_a = ? OR player_b = ? ORDER BY id', [$id, $id]);
        if ($table === 'media') return $app->db->all('SELECT * FROM media WHERE uploaded_by = ? ORDER BY id', [$id]);
        if ($table === 'archive_entries') return $app->db->all('SELECT * FROM archive_entries WHERE created_by = ? ORDER BY id', [$id]);
        if ($table === 'member_avatars') return $app->db->all('SELECT * FROM member_avatars WHERE member_id = ?', [$id]);
        if ($table === 'member_roles') return $app->db->all('SELECT * FROM member_roles WHERE member_id = ? ORDER BY role', [$id]);
        if ($table === 'audit_log') {
            return $app->db->all('SELECT * FROM audit_log WHERE actor_id = ? OR subject_member_id = ? ORDER BY id', [$id, $id]);
        }
        // table names come from SECTIONS only
        return $app->db->all("SELECT * FROM $table WHERE member_id = ? ORDER BY id", [$id]);
    }

    /** @return array<int,array{title:string,labels:string[],rows:string[][]}> */
    private static function collect(App $app, int $id): array {
        $sections = [];
        foreach (self::SECTIONS as $table => $section) {
            $rows = [];
            foreach (self::rows($app, $table, $id) as $row) {
                $line = [];
                foreach (array_keys($section['columns']) as $column) {
                    // "kind" means something else for mails than for consents
                    // and a post has its own stages, its text is shown exactly as written
                    if ($table === 'outbox' && $column === 'kind') $line[] = self::MAIL_KINDS[$row[$column]] ?? (string) $row[$column];
                    elseif ($table === 'posts' && $column === 'status') $line[] = Posts::STATUS[$row[$column]];
                    elseif ($table === 'matchplay_matches' && $column === 'status') $line[] = Matchplay::STATUS[$row[$column]];
                    // the opponent is another person: only said who won, not named
                    elseif ($table === 'matchplay_matches' && $column === 'winner_id') $line[] = $row[$column] === null ? '' : ((int) $row[$column] === $id ? 'Sie' : 'Ihr Gegner');
                    elseif ($table === 'posts' && $column === 'body') $line[] = (string) $row[$column];
                    else $line[] = self::readable($column, $row[$column], $row, $id);
                }
                $rows[] = $line;
            }
            $sections[] = ['title' => $section['title'], 'labels' => array_values($section['columns']), 'rows' => $rows];
        }
        return $sections;
    }

    private static function readable(string $column, $value, array $row, int $id): string {
        // other people are never named
        if ($column === 'recorded_by' || $column === 'actor_id') {
            if ($value === null) return $column === 'actor_id' ? '–' : 'Testdaten';
            return (int) $value === $id ? 'Sie selbst' : 'Verwaltung';
        }
        if ($column === 'subject_member_id') {
            if ($value === null) return '–';
            return (int) $value === $id ? 'Sie' : 'anderes Mitglied';
        }
        if ($column === 'details' && (int) ($row['subject_member_id'] ?? 0) !== $id) return '–';
        if ($column === 'details' && ($row['action'] ?? '') === 'password_set') {
            return ['invite' => 'über eine Einladung', 'reset' => 'über „Passwort vergessen“'][$value] ?? (string) $value;
        }
        if ($value === null || $value === '') return '–';
        if (isset(self::WORDS[$column])) return self::WORDS[$column][$value] ?? (string) $value;
        switch ($column) {
            case 'at': case 'created_at': case 'expires_at': case 'used_at': case 'sent_at': case 'last_seen_at': case 'recorded_at': case 'password_set_at': case 'updated_at': case 'invited_at': case 'registered_at': case 'promoted_at': case 'submitted_at': case 'published_at': case 'consent_at': case 'reminded_at':
                return localDate((int) $value, 'd.m.Y, H:i');
            case 'joined_on': case 'valid_from': return germanDate((string) $value);
            case 'hcpi_tenths': return hcpi($value);
            case 'chapter': return Archive::CHAPTERS[$value] ?? (string) $value;
            case 'status': return MemberRepo::STATUS[$value];
            case 'role': return Permissions::ROLES[$value];
            case 'state': return Entries::STATE[$value] ?? (string) $value;
            case 'motif': return Avatars::MOTIFS[$value] ?? (string) $value;
            case 'color_profile': return MemberRepo::COLOR_PROFILES[$value] ?? (string) $value;
            case 'action': return self::ACTIONS[$value] ?? (string) $value;
            case 'kind': return MemberRepo::CONSENTS[$value] ?? (string) $value;
            case 'body':
                // a stored mail may still hold a working link or code
                return preg_replace(['/([?&][tk]=)[A-Za-z0-9_-]+/', '/^(\s*)\d{6}[ \t]*$/m'], ['$1[entfernt]', '$1[Code entfernt]'], (string) $value);
        }
        return (string) $value;
    }
}
