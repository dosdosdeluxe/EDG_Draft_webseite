<?php
namespace Edg;
defined('EDG_APP') || exit;

/** The own account. Nothing here takes a member id: it is always the one of the session. */
final class ProfilePages {
    private static function page(Context $c, array $errors = [], int $status = 200, array $form = []): Response {
        // read again, a save in this request may have changed it
        $me = $c->app->members->find((int) $c->member['id']);
        return $c->page('profile', 'Meine Daten', [
            'm' => $me,
            'form' => $form + $me,
            'errors' => $errors,
            'history' => $c->app->members->handicapHistory((int) $me['id']),
            'consents' => $c->app->members->consents((int) $me['id']),
            'savedSection' => self::sectionParam($c),
            'mailSent' => $c->request->param('mail') === '1',
            'passwordChanged' => $c->request->param('pw') === '1',
            'avatar' => $c->app->avatars->of((int) $me['id']),
            'photosSupported' => $c->app->photosSupported(),
        ], $status);
    }

    /** The cards of the page. Only these names are accepted in the address, so nothing else is echoed. */
    private const SECTIONS = ['daten', 'darstellung', 'avatar', 'einwilligungen'];

    private static function sectionParam(Context $c): string {
        $section = (string) $c->request->param('ok');
        return in_array($section, self::SECTIONS, true) ? $section : '';
    }

    /** Back to the card that was changed, so the member does not have to scroll back down. */
    private static function done(string $section): Response {
        return Response::redirect("?r=profile&ok=$section#$section");
    }

    public static function show(Context $c): Response { return self::page($c); }

    public static function save(Context $c): Response {
        $f = [];
        foreach (['first_name', 'last_name', 'phone'] as $name) $f[$name] = trim($c->request->input($name));
        $errors = MemberPages::contactErrors($f);
        if ($errors) return self::page($c, $errors, 422, $f);
        $id = (int) $c->member['id'];
        $saved = $c->app->db->transaction(function () use ($c, $id, $f): bool {
            if (!$c->app->members->updateContact($id, (int) $c->request->input('version'), $f['first_name'], $f['last_name'], $f['phone'])) return false;
            $c->app->audit->log('profile_change', $id, $id);
            return true;
        });
        return $saved ? self::done('daten')
            : self::page($c, ['Ihre Daten wurden inzwischen geändert. Bitte prüfen Sie den neuen Stand.'], 409);
    }

    public static function requestEmail(Context $c): Response {
        $email = Config::email($c->request->input('email'));
        $error = null;
        if (!Config::isValidEmail($email)) $error = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
        elseif (!$c->app->config->isAllowedMemberEmail($email)) $error = 'Im Prototyp sind nur Adressen mit @example.org erlaubt.';
        elseif ($email === $c->member['email']) $error = 'Das ist schon Ihre Adresse.';
        if ($error !== null) return self::page($c, [$error], 422);
        $check = self::checkCurrent($c);
        if ($check !== null) return $check;
        $mail = $c->app->auth->requestEmailChange($c->member, $email, $c->ip());
        $response = Response::redirect('?r=profile&mail=1#mailadresse');
        if ($mail !== null) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    /** null if the current password is right, otherwise the page to answer with. */
    private static function checkCurrent(Context $c): ?Response {
        $result = $c->app->auth->verifyCurrent($c->member, $c->request->input('current_password'), $c->ip());
        if ($result === 'blocked') {
            return self::page($c, ['Zu viele Versuche. Bitte versuchen Sie es in einer Stunde noch einmal oder legen Sie über „Passwort vergessen?“ ein neues Passwort fest.'], 429);
        }
        return $result === 'ok' ? null : self::page($c, ['Das Passwort stimmt nicht.'], 422);
    }

    public static function changePassword(Context $c): Response {
        $check = self::checkCurrent($c);
        if ($check !== null) return $check;
        $new = $c->request->input('password');
        $problem = Passwords::problem($new, $c->request->input('password_repeat'), $c->member);
        if ($problem !== null) return self::page($c, [$problem], 422);
        $mail = $c->app->auth->changePassword($c->member, $new);
        $response = Response::redirect('?r=profile&pw=1#passwort');
        if ($mail !== null) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    public static function colors(Context $c): Response {
        $profile = $c->request->input('profil');
        if (!isset(MemberRepo::COLOR_PROFILES[$profile])) return self::page($c, ['Dieses Farbprofil gibt es nicht.'], 422);
        $c->app->members->setColorProfile((int) $c->member['id'], $profile);
        return self::done('darstellung');
    }

    public static function avatar(Context $c): Response {
        $motif = $c->request->input('motiv');
        if (!isset(Avatars::MOTIFS[$motif])) return self::page($c, ['Dieses Motiv gibt es nicht.'], 422);
        $c->app->avatars->setMotif((int) $c->member['id'], $motif);
        return self::done('avatar');
    }

    public static function photo(Context $c): Response {
        if (!$c->app->photosSupported()) return $c->message(404, 'Seite nicht gefunden', 'Diese Seite gibt es nicht.');
        $free = $c->app->db->transaction(function () use ($c) {
            $limits = [[$c->app->rateLimit->bucket('photo', (string) $c->member['id']), 10, 3600]];
            if (!$c->app->rateLimit->isFree($limits)) return false;
            $c->app->rateLimit->record($limits);
            return true;
        });
        if (!$free) return self::page($c, ['Zu viele Fotos in kurzer Zeit. Bitte versuchen Sie es in einer Stunde noch einmal.'], 429);
        $bytes = $c->request->fileContents('foto', Avatars::MAX_BYTES);
        $tooBig = $c->request->fileTooBig('foto', Avatars::MAX_BYTES);
        $result = $bytes === null ? ['jpeg' => null, 'error' => $tooBig ? Avatars::TOO_BIG : Avatars::NOT_A_PHOTO] : Avatars::process($bytes);
        if ($result['error'] !== null) return self::page($c, [$result['error']], 422);
        $c->app->avatars->setPhoto((int) $c->member['id'], $result['jpeg']);
        return self::done('avatar');
    }

    /** Only the own photo; the address carries no member id. */
    public static function avatarImage(Context $c): Response {
        $jpeg = $c->app->avatars->photo((int) $c->member['id']);
        if ($jpeg === null) return $c->message(404, 'Seite nicht gefunden', 'Diese Seite gibt es nicht.');
        // no-store like every page: the photo must not stay on a shared device after logout
        return new Response(200, $jpeg, ['Content-Type' => 'image/jpeg']);
    }

    public static function removeAvatar(Context $c): Response {
        $c->app->avatars->remove((int) $c->member['id']);
        return self::done('avatar');
    }

    public static function consent(Context $c): Response {
        $kind = $c->request->input('kind');
        $action = $c->request->input('action');
        if (!isset(MemberRepo::CONSENTS[$kind]) || !in_array($action, ['erteilt', 'widerrufen'], true)) {
            return self::page($c, ['Diese Einwilligung gibt es nicht.'], 422);
        }
        $id = (int) $c->member['id'];
        $c->app->db->transaction(function () use ($c, $id, $kind, $action) {
            $given = (($c->app->members->consents($id)[$kind]['action'] ?? '') === 'erteilt');
            // sending the same state again records nothing
            if ($given === ($action === 'erteilt')) return;
            $c->app->members->recordOwnConsent($id, $kind, $action);
        });
        return self::done('einwilligungen');
    }

    public static function export(Context $c): Response { return DataExport::download($c, (int) $c->member['id']); }

    private static function linkInvalid(Context $c): Response {
        return $c->message(410, 'Link nicht mehr gültig',
            'Dieser Link ist abgelaufen, wurde schon benutzt oder durch einen neueren ersetzt. Sie können die Änderung erneut anstoßen.');
    }

    /** Reading only, and shows nothing but the new address: whoever has the link need not be the member. */
    public static function confirmPage(Context $c): Response {
        $token = $c->request->param('t');
        $address = $c->app->auth->addressForChangeLink($token);
        return $address === null ? self::linkInvalid($c)
            : $c->page('email-confirm', 'Neue Adresse bestätigen', ['address' => $address, 'token' => $token]);
    }

    public static function confirmEmail(Context $c): Response {
        $result = $c->app->auth->confirmEmailChange($c->request->input('t'));
        if ($result === null) return self::linkInvalid($c);
        if ($c->member && (int) $c->member['id'] === $result['member']) $c->setCookie('session', '', 0);
        $response = Response::redirect('?r=login&geaendert=1');
        if ($result['mail'] !== null) $response->after[] = fn () => $c->app->mailer->deliver($result['mail']);
        return $response;
    }
}
