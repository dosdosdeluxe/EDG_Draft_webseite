<?php
namespace Edg;
defined('EDG_APP') || exit;

final class AuthPages {
    private static function loginPage(Context $c, string $error = '', string $email = '', int $status = 200): Response {
        return $c->page('login', 'Anmeldung', [
            'error' => $error, 'email' => $email,
            'loggedOut' => $c->request->param('abgemeldet') === '1', 'changed' => $c->request->param('geaendert') === '1',
        ], $status);
    }

    public static function loginForm(Context $c): Response {
        if ($c->member) return Response::redirect('?r=home');
        return self::loginPage($c);
    }

    /** The password is never trimmed and never shown again. */
    public static function login(Context $c): Response {
        $email = Config::email($c->request->input('email'));
        if (!Config::isValidEmail($email)) {
            return self::loginPage($c, 'Bitte geben Sie eine gültige E-Mail-Adresse ein.', '', 422);
        }
        $result = $c->app->auth->login($email, $c->request->input('password'), hash('sha256', $c->preToken()), $c->ip(), $c->device());
        if ($result['status'] === 'ok') return self::startSession($c, $result['session']);
        if ($result['status'] === 'code') {
            $response = Response::redirect('?r=login-code');
            if ($result['mail'] !== null) $response->after[] = fn () => $c->app->mailer->deliver($result['mail']);
            return $response;
        }
        if ($result['status'] === 'blocked') {
            return self::loginPage($c, 'Zu viele Versuche. Bitte versuchen Sie es in einer Stunde noch einmal oder legen Sie über „Passwort vergessen?“ ein neues Passwort fest.', $email, 429);
        }
        return self::loginPage($c, 'E-Mail-Adresse oder Passwort stimmt nicht.', $email, 422);
    }

    public static function codeForm(Context $c): Response {
        return $c->page('login-code', 'Anmeldung bestätigen', ['error' => '']);
    }

    public static function useCode(Context $c): Response {
        $code = preg_replace('/\s+/', '', $c->request->input('code'));
        $token = preg_match('/^\d{6}$/', $code)
            ? $c->app->auth->useCode($code, hash('sha256', $c->preToken()), $c->ip(), $c->device()) : null;
        if ($token === null) {
            return $c->page('login-code', 'Anmeldung bestätigen',
                ['error' => 'Der Code passt nicht oder gilt nicht mehr. Melden Sie sich neu an, dann bekommen Sie einen neuen Code.'], 422);
        }
        return self::startSession($c, $token);
    }

    private static function startSession(Context $c, string $token, string $to = '?r=home'): Response {
        $c->setCookie('session', $token, Session::LIFETIME);
        $c->setCookie('pre', '', 0);
        return Response::redirect($to);
    }

    public static function forgotForm(Context $c): Response {
        return $c->page('password-forgot', 'Passwort vergessen', ['error' => '', 'sent' => $c->request->param('gesendet') === '1']);
    }

    public static function requestReset(Context $c): Response {
        $email = Config::email($c->request->input('email'));
        if (!Config::isValidEmail($email)) {
            return $c->page('password-forgot', 'Passwort vergessen', ['error' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.', 'sent' => false], 422);
        }
        $mail = $c->app->auth->requestReset($email, $c->ip());
        $response = Response::redirect('?r=password-forgot&gesendet=1');
        if ($mail !== null) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }

    private static function setLinkInvalid(Context $c): Response {
        return $c->message(410, 'Link nicht mehr gültig',
            'Dieser Link ist abgelaufen oder wurde schon benutzt. Haben Sie Ihr Passwort gerade festgelegt, melden Sie sich einfach an. '
            . 'Sonst fordern Sie über „Passwort vergessen?“ einen neuen Link an.');
    }

    private static function setPage(Context $c, array $member, string $token, string $error = '', int $status = 200): Response {
        return $c->page('password-set', 'Passwort festlegen', ['account' => $member['email'], 'token' => $token, 'error' => $error], $status);
    }

    /** Reading only: mail scanners open links, that must not use them up. */
    public static function setForm(Context $c): Response {
        $token = $c->request->param('t');
        $member = $c->app->auth->setLinkMember($token);
        return $member ? self::setPage($c, $member, $token) : self::setLinkInvalid($c);
    }

    public static function setPassword(Context $c): Response {
        $token = $c->request->input('t');
        $member = $c->app->auth->setLinkMember($token);
        if (!$member) return self::setLinkInvalid($c);
        $password = $c->request->input('password');
        $problem = Passwords::problem($password, $c->request->input('password_repeat'), $member);
        if ($problem !== null) return self::setPage($c, $member, $token, $problem, 422);
        $result = $c->app->auth->setPasswordWithLink($token, $password, $c->device());
        if ($result === null) return self::setLinkInvalid($c);
        $response = self::startSession($c, $result['session'], '?r=home&passwort=1');
        if ($result['mail'] !== null) $response->after[] = fn () => $c->app->mailer->deliver($result['mail']);
        return $response;
    }

    public static function home(Context $c): Response {
        return $c->page('home', 'Mein Bereich', ['passwordSet' => $c->request->param('passwort') === '1', 'avatar' => $c->app->avatars->of((int) $c->member['id'])]);
    }

    public static function logout(Context $c): Response {
        $c->app->sessions->end((int) $c->member['session_id']);
        return self::loggedOut($c, 'logout');
    }

    public static function logoutAll(Context $c): Response {
        $c->app->sessions->endAll((int) $c->member['id']);
        // also open links, e.g. an address change started from a stolen session
        $c->app->auth->closeRequests((int) $c->member['id']);
        return self::loggedOut($c, 'logout_all');
    }

    private static function loggedOut(Context $c, string $action): Response {
        $c->app->audit->log($action, (int) $c->member['id'], (int) $c->member['id']);
        $c->setCookie('session', '', 0);
        return Response::redirect('?r=login&abgemeldet=1');
    }

    public static function mailbox(Context $c): Response {
        if ($c->app->config->mailMode() === 'off') return $c->message(404, 'Seite nicht gefunden', 'Diese Seite gibt es nicht.');
        return $c->page('mailbox', 'Testpostfach', ['mails' => $c->app->mailer->mailbox(), 'baseUrl' => $c->app->config->baseUrl()]);
    }
}
