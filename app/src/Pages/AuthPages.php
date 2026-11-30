<?php
namespace Edg;
defined('EDG_APP') || exit;

final class AuthPages {
    public static function loginForm(Context $c): Response {
        if ($c->member) return Response::redirect('?r=home');
        return $c->page('login', 'Anmeldung', ['error' => '', 'loggedOut' => $c->request->param('abgemeldet') === '1', 'changed' => $c->request->param('geaendert') === '1']);
    }

    public static function requestLogin(Context $c): Response {
        $email = Config::email($c->request->input('email'));
        if (!Config::isValidEmail($email)) {
            return $c->page('login', 'Anmeldung', ['error' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.', 'loggedOut' => false, 'changed' => false], 422);
        }
        $mail = $c->app->auth->request($email, hash('sha256', $c->preToken()), $c->ip());
        $response = Response::redirect('?r=login-code');
        if ($mail !== null) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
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
                ['error' => 'Der Code passt nicht oder gilt nicht mehr. Prüfen Sie die neueste E-Mail oder fordern Sie eine neue an.'], 422);
        }
        return self::startSession($c, $token);
    }

    public static function linkPage(Context $c): Response {
        $token = $c->request->param('t');
        $account = $c->app->auth->accountForLink($token);
        if ($account === null) return self::linkInvalid($c);
        return $c->page('login-link', 'Jetzt anmelden', ['account' => $account, 'token' => $token]);
    }

    public static function useLink(Context $c): Response {
        $token = $c->app->auth->useLink($c->request->input('t'), $c->device());
        return $token === null ? self::linkInvalid($c) : self::startSession($c, $token);
    }

    private static function linkInvalid(Context $c): Response {
        return $c->message(410, 'Link nicht mehr gültig',
            'Dieser Link ist abgelaufen oder wurde schon benutzt. Fordern Sie auf der Anmeldeseite einen neuen an.');
    }

    private static function startSession(Context $c, string $token): Response {
        $c->setCookie('session', $token, Session::LIFETIME);
        $c->setCookie('pre', '', 0);
        return Response::redirect('?r=home');
    }

    public static function home(Context $c): Response {
        return $c->page('home', 'Mein Bereich');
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
