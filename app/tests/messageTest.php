<?php
const NEWS = ['subject' => 'Saisonabschluss', 'body' => "Liebe Mitglieder,\nam Samstag feiern wir den Saisonabschluss.", 'ruhende' => ''];
function previewMessage(Browser $b, array $f = NEWS) { $b->get('message-new'); return $b->post('message-new', $f); }
function draftOf($res): string {
    if (!preg_match('/name="draft" value="(\d+)"/', $res->body, $m)) throw new Failure('no draft in preview');
    return $m[1];
}
function sendMessage(Browser $b, array $f = NEWS) { return $b->post('message-send', ['draft' => draftOf(previewMessage($b, $f))]); }
function recipients(World $w, string $statuses): int {
    return (int) $w->value("SELECT COUNT(*) FROM members m WHERE m.status IN ($statuses)
        AND (SELECT action FROM consent_events c WHERE c.member_id = m.id AND c.kind = 'rundmail' ORDER BY id DESC LIMIT 1) = 'erteilt'");
}
function unsubscribeLink(World $w, string $email): array {
    if (!preg_match('/unsubscribe&m=(\d+)&k=([a-f0-9]+)/', $w->lastMail($email)['body'], $m)) throw new Failure('no unsubscribe link');
    return ['m' => $m[1], 'k' => $m[2]];
}

test('only active members with the newsletter consent get the message', function () {
    $w = new World();
    consent($w->browser()->loginAs(MEMBER2), 'rundmail', 'widerrufen');
    $b = $w->browser()->loginAs(BOARD);
    $n = recipients($w, "'aktiv'");
    contains("Die Nachricht geht an $n Mitglieder.", previewMessage($b)->body);
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'"), 'the preview sends nothing');
    same("?r=admin&nachricht=$n", location(sendMessage($b)));
    contains("Die Nachricht ging an $n Mitglieder.", $b->get('admin', ['nachricht' => (string) $n])->body);
    same($n, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'"));
    same('Saisonabschluss', $w->lastMail(MEMBER)['subject']);
    foreach ([MEMBER2, DORMANT, LEFT] as $email) same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail' AND recipient = ?", [$email]), $email);
});

test('dormant members get it only when the box is ticked', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    sendMessage($b, ['ruhende' => '1'] + NEWS);
    same(recipients($w, "'aktiv', 'ruhend'"), (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'"));
    same(1, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail' AND recipient = ?", [DORMANT]));
});

test('a withdrawal after the preview is respected when sending', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $draft = draftOf(previewMessage($b));
    consent($w->browser()->loginAs(MEMBER), 'rundmail', 'widerrufen');
    $b->refreshCsrf();
    same(302, $b->post('message-send', ['draft' => $draft])->status);
    yes((int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'") > 0, 'sent to the others');
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail' AND recipient = ?", [MEMBER]));
});

test('every message carries an unsubscribe link that works without login, once', function () {
    $w = new World();
    sendMessage($w->browser()->loginAs(BOARD));
    $body = $w->lastMail(MEMBER)['body'];
    contains('Sie bekommen diese E-Mail, weil Sie Rundmails des Vereins zugestimmt haben. Abmelden: ' . BASE_URL . '?r=unsubscribe&m=', $body);
    $link = unsubscribeLink($w, MEMBER);
    $id = $w->member(MEMBER)['id'];
    $events = (int) $w->value('SELECT COUNT(*) FROM consent_events WHERE member_id = ?', [$id]);
    $anon = $w->browser();
    $page = $anon->get('unsubscribe', $link);
    same(200, $page->status);
    contains('Rundmails abbestellen', $page->body);
    lacks(MEMBER, $page->body);
    same($events, (int) $w->value('SELECT COUNT(*) FROM consent_events WHERE member_id = ?', [$id]), 'GET changes nothing');
    $res = $anon->post('unsubscribe', $link);
    same(302, $res->status);
    contains('Sie bekommen keine Rundmails mehr.', $anon->get('unsubscribe', $link + ['erledigt' => '1'])->body);
    $last = $w->row("SELECT action, source FROM consent_events WHERE member_id = ? AND kind = 'rundmail' ORDER BY id DESC LIMIT 1", [$id]);
    same(['widerrufen', 'abmeldelink'], [$last['action'], $last['source']]);
    $anon->post('unsubscribe', $link);
    same($events + 1, (int) $w->value('SELECT COUNT(*) FROM consent_events WHERE member_id = ?', [$id]));
    $wrong = ['m' => $link['m'], 'k' => str_repeat('0', 64)];
    same(410, $w->browser()->get('unsubscribe', $wrong)->status);
    $anon->get('unsubscribe', $link);
    same(410, $anon->post('unsubscribe', $wrong)->status);
    same(410, $w->browser()->get('unsubscribe', ['m' => (string) $w->member(MEMBER2)['id'], 'k' => $link['k']])->status, 'key of another member');
});

test('subject and text are checked and nothing is sent when they are wrong', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    foreach ([['subject' => ''] + NEWS, ['subject' => "Zeile\nBcc: x@example.org"] + NEWS, ['subject' => str_repeat('a', 151)] + NEWS,
              ['body' => ''] + NEWS, ['body' => str_repeat('a', 10001)] + NEWS] as $bad) {
        same(422, previewMessage($b, $bad)->status);
    }
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'"));
});

test('sending is logged without the text and the export uses words', function () {
    $w = new World();
    sendMessage($w->browser()->loginAs(BOARD));
    $n = recipients($w, "'aktiv'");
    same("$n Empfänger", $w->value("SELECT details FROM audit_log WHERE action = 'message_sent'"));
    lacks('Saisonabschluss', serialize($w->rows('SELECT * FROM audit_log')));
    $w->browser()->post('unsubscribe', unsubscribeLink($w, MEMBER));
    $anon = $w->browser(); $anon->get('unsubscribe', unsubscribeLink($w, MEMBER)); $anon->post('unsubscribe', unsubscribeLink($w, MEMBER));
    $html = $w->browser()->loginAs(MEMBER)->post('profile-export')->body;
    contains('Abmeldelink in einer E-Mail', $html);
    contains('<td>Rundmail</td>', $html);
});

test('review: a message goes out once, even when the form is sent twice', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $draft = draftOf(previewMessage($b));
    same(302, $b->post('message-send', ['draft' => $draft])->status);
    $n = (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'");
    $again = $b->post('message-send', ['draft' => $draft]);
    same(409, $again->status);
    contains('Diese Nachricht ist schon verschickt.', $again->body);
    same($n, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'rundmail'"));
    same(410, $w->browser()->loginAs(ADMIN)->post('message-send', ['draft' => $draft])->status, 'only the author sends a draft');
});
