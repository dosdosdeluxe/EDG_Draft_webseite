<?php
namespace Edg;
defined('EDG_APP') || exit;

/** The administration area: start page, import and messages to members. */
final class AdminPages {
    public static function start(Context $c): Response {
        return $c->page('admin', 'Verwaltung', [
            'withoutAccess' => count($c->app->auth->inviteCandidates()),
            'openInvites' => $c->app->auth->openInviteCount(),
            'sentTo' => preg_match('/^\d{1,5}$/', $c->request->param('nachricht')) ? (int) $c->request->param('nachricht') : null,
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
            ? ['error' => $c->request->fileTooBig('datei', MemberImport::MAX_BYTES)
                ? 'Die Datei ist zu groß (höchstens 1 MB und 2000 Zeilen).' : 'Bitte eine CSV-Datei auswählen.', 'rows' => []]
            : MemberImport::parse($bytes, $c->app->today());
        if ($parsed['error'] !== null) return self::importView($c, ['error' => $parsed['error']], 422);
        // A real member list must not end up in the prototype, not even in the preview store.
        $foreign = count(array_filter($parsed['rows'], fn ($r) => Config::isValidEmail($r['email']) && !$c->app->config->isAllowedMemberEmail($r['email'])));
        if ($foreign > 0) {
            return self::importView($c, ['error' => "$foreign Zeilen haben Adressen, die im Prototyp nicht erlaubt sind (nur @example.org). Nichts wurde gespeichert."], 422);
        }
        $rows = array_map(function (array $r) use ($c) {
            if ($r['state'] !== 'neu') return $r;
            $existing = $c->app->members->byEmail($r['email']);
            // a number of another member would be given twice: the row is refused, not created
            if ($r['member_no'] !== '' && $c->app->members->numberTaken($r['member_no'], $existing ? (int) $existing['id'] : 0)) {
                return ['state' => 'fehler', 'problem' => 'Mitgliedsnummer ' . $r['member_no'] . ' gehört schon zu einem anderen Mitglied.'] + $r;
            }
            return $existing ? ['state' => 'vorhanden', 'problem' => self::differences($existing, $r)] + $r : $r;
        }, $parsed['rows']);
        return Response::redirect('?r=members-import&batch=' . $c->app->imports->create((int) $c->member['id'], $rows));
    }

    private static function differences(array $m, array $r): string {
        $labels = ['first_name' => 'Vorname', 'last_name' => 'Nachname', 'phone' => 'Telefon', 'status' => 'Status', 'member_no' => 'Mitgliedsnummer'];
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

    private static function messageForm(Context $c): array {
        return ['subject' => trim($c->request->input('subject')), 'body' => str_replace("\r\n", "\n", $c->request->input('body')),
            'ruhende' => $c->request->input('ruhende') === '1'];
    }

    private static function messageErrors(array $f): array {
        $errors = [];
        $length = mb_strlen($f['subject'], 'UTF-8');
        if ($length < 1 || $length > 150 || !preg_match('/^[^\p{C}]*$/u', $f['subject'])) $errors[] = 'Bitte einen Betreff angeben (eine Zeile, höchstens 150 Zeichen).';
        $text = trim($f['body']);
        if ($text === '' || mb_strlen($f['body'], 'UTF-8') > 10000 || !preg_match('/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]*$/u', $f['body'])) {
            $errors[] = 'Bitte einen Text angeben (höchstens 10.000 Zeichen).';
        }
        return $errors;
    }

    private static function messageView(Context $c, array $form, array $errors = [], int $draft = 0, int $status = 200): Response {
        return $c->page('newsletter', 'Nachricht an Mitglieder', ['form' => $form, 'errors' => $errors, 'preview' => $draft > 0, 'draft' => $draft,
            'count' => $draft > 0 ? count($c->app->newsletter->recipients($form['ruhende'])) : 0], $status);
    }

    public static function messageNew(Context $c): Response {
        return self::messageView($c, ['subject' => '', 'body' => '', 'ruhende' => false]);
    }

    public static function messagePreview(Context $c): Response {
        $form = self::messageForm($c);
        $errors = self::messageErrors($form);
        if ($errors) return self::messageView($c, $form, $errors, 0, 422);
        $draft = $c->app->newsletter->draft((int) $c->member['id'], $form['subject'], $form['body'], $form['ruhende']);
        return self::messageView($c, $form, [], $draft);
    }

    /** Sends the stored draft once; the recipients are read again here, so a withdrawal after the preview counts. */
    public static function messageSend(Context $c): Response {
        $id = $c->request->input('draft');
        $result = preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->newsletter->send((int) $id, (int) $c->member['id']) : 'gone';
        if ($result === 'gone') return $c->message(410, 'Vorschau nicht mehr vorhanden', 'Diese Nachricht gibt es nicht mehr. Bitte schreiben Sie sie neu.');
        if ($result === 'sent') return $c->message(409, 'Schon verschickt', 'Diese Nachricht ist schon verschickt. Sie geht nicht ein zweites Mal hinaus.');
        $response = Response::redirect('?r=admin&nachricht=' . count($result));
        foreach (array_filter($result) as $mail) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    private static function unsubscribeInvalid(Context $c): Response {
        return $c->message(410, 'Link nicht gültig', 'Dieser Abmeldelink ist nicht gültig. Rundmails abbestellen können Sie auch unter „Meine Daten“.');
    }

    /** Reading only, and shows nothing about the member: whoever holds the link need not be the member. */
    public static function unsubscribePage(Context $c): Response {
        $m = $c->request->param('m'); $k = $c->request->param('k');
        if (!$c->app->newsletter->isValid($m, $k)) return self::unsubscribeInvalid($c);
        return $c->page('unsubscribe', 'Rundmails abbestellen', ['m' => $m, 'k' => $k, 'done' => $c->request->param('erledigt') === '1']);
    }

    public static function unsubscribe(Context $c): Response {
        $m = $c->request->input('m'); $k = $c->request->input('k');
        if (!$c->app->newsletter->isValid($m, $k)) return self::unsubscribeInvalid($c);
        $c->app->newsletter->unsubscribe((int) $m);
        return Response::redirect('?r=unsubscribe&m=' . rawurlencode($m) . '&k=' . rawurlencode($k) . '&erledigt=1');
    }
}
