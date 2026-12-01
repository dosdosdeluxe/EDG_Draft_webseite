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

    private static function importView(Context $c, array $data, int $status = 200): Response {
        return $c->page('import', 'Mitglieder importieren', $data + ['error' => '', 'rows' => null, 'batch' => 0, 'created' => null], $status);
    }

    private static function expired(Context $c): Response {
        return $c->message(410, 'Vorschau abgelaufen', 'Diese Vorschau ist abgelaufen. Bitte laden Sie die Datei noch einmal hoch.');
    }

    public static function importPage(Context $c): Response {
        $batch = $c->request->param('batch');
        if ($batch !== '') {
            $rows = preg_match('/^[1-9]\d{0,9}$/', $batch) ? $c->app->imports->rows((int) $batch, (int) $c->member['id']) : null;
            return $rows === null ? self::expired($c) : self::importView($c, ['rows' => $rows, 'batch' => (int) $batch]);
        }
        $created = $c->request->param('angelegt');
        return self::importView($c, ['created' => preg_match('/^\d{1,5}$/', $created) ? (int) $created : null]);
    }

    public static function importUpload(Context $c): Response {
        $bytes = $c->request->fileContents('datei', MemberImport::MAX_BYTES);
        $parsed = $bytes === null
            ? ['error' => isset($c->request->files['datei']) && ($c->request->files['datei']['size'] ?? 0) > MemberImport::MAX_BYTES
                ? 'Die Datei ist zu groß (höchstens 1 MB und 2000 Zeilen).' : 'Bitte eine CSV-Datei auswählen.', 'rows' => []]
            : MemberImport::parse($bytes, $c->app->today());
        if ($parsed['error'] !== null) return self::importView($c, ['error' => $parsed['error']], 422);
        $rows = array_map(function (array $r) use ($c) {
            if ($r['state'] !== 'neu') return $r;
            if (!$c->app->config->isAllowedMemberEmail($r['email'])) {
                return ['state' => 'fehler', 'problem' => 'Im Prototyp sind nur Adressen mit @example.org erlaubt.'] + $r;
            }
            $existing = $c->app->members->byEmail($r['email']);
            return $existing ? ['state' => 'vorhanden', 'problem' => self::differences($existing, $r)] + $r : $r;
        }, $parsed['rows']);
        return Response::redirect('?r=members-import&batch=' . $c->app->imports->create((int) $c->member['id'], $rows));
    }

    private static function differences(array $m, array $r): string {
        $labels = ['first_name' => 'Vorname', 'last_name' => 'Nachname', 'phone' => 'Telefon', 'status' => 'Status'];
        $differ = [];
        foreach ($labels as $field => $label) if ((string) $m[$field] !== (string) $r[$field] && !($field === 'phone' && $r[$field] === '')) $differ[] = $label;
        if ($r['hcpi_tenths'] !== null && (int) $r['hcpi_tenths'] !== (int) $m['hcpi_tenths']) $differ[] = 'Vorgabe';
        return $differ ? 'Abweichend: ' . implode(', ', $differ) . '. Wird nicht geändert.' : 'Gleich, wird nicht geändert.';
    }

    public static function importApply(Context $c): Response {
        $batch = $c->request->input('batch');
        $created = preg_match('/^[1-9]\d{0,9}$/', $batch) ? $c->app->imports->apply((int) $batch, (int) $c->member['id']) : null;
        return $created === null ? self::expired($c) : Response::redirect("?r=members-import&angelegt=$created");
    }
}
