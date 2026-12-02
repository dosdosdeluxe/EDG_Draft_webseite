<?php
namespace Edg;
defined('EDG_APP') || exit;

/** State of one request, handed to the page functions. */
final class Context {
    public App $app;
    public Request $request;
    /** the logged in member, read fresh from the database */
    public ?array $member = null;
    /** cookie of visitors who are not logged in, anchors their CSRF token */
    public string $preToken = '';
    private array $cookies = [];

    public function __construct(App $app, Request $request) {
        $this->app = $app;
        $this->request = $request;
    }

    public function isLocal(): bool {
        return $this->request->serverValue('SAPI') === 'cli-server'
            && in_array($this->request->serverValue('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);
    }
    private function cookieName(string $name): string { return ($this->isLocal() ? '' : '__Secure-') . "edg_$name"; }
    public function readCookie(string $name): string { return $this->request->cookie($this->cookieName($name)); }
    public function setCookie(string $name, string $value, int $lifetime): void {
        $this->cookies[] = [
            'name' => $this->cookieName($name), 'value' => $value,
            'expires' => $value === '' ? 1 : $this->app->now() + $lifetime,
            'path' => $this->app->config->cookiePath(), 'secure' => !$this->isLocal(), 'httponly' => true, 'samesite' => 'Lax',
        ];
    }
    public function cookies(): array { return $this->cookies; }

    public function ip(): string { return $this->request->serverValue('REMOTE_ADDR'); }
    public function device(): string { return $this->request->serverValue('HTTP_USER_AGENT'); }

    /** Value of the pre-login cookie, created when needed. */
    public function preToken(): string {
        if ($this->preToken === '') {
            $this->preToken = App::randomToken();
            $this->setCookie('pre', $this->preToken, 86400);
        }
        return $this->preToken;
    }
    private function csrfFor(string $binding): string { return hash_hmac('sha256', "csrf|$binding", $this->app->config->secret()); }
    public function csrf(): string { return $this->csrfFor($this->member ? $this->readCookie('session') : $this->preToken()); }
    public function csrfIsValid(): bool {
        $binding = $this->member ? $this->readCookie('session') : $this->preToken;
        return $binding !== ''
            && $this->request->serverValue('HTTP_ORIGIN') === $this->app->config->origin()
            && hash_equals($this->csrfFor($binding), $this->request->input('csrf'));
    }

    public function page(string $template, string $title, array $data = [], int $status = 200): Response {
        $csrf = $this->csrf();
        $field = '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
        return new Response($status, View::page($template, $title, $data + ['csrfField' => $field, 'me' => $this->member]));
    }
    /** A page anybody may read. Visitors get no cookie; members keep their navigation. */
    public function publicPage(string $template, string $title, array $data = [], int $status = 200): Response {
        if ($this->member !== null) return $this->page($template, $title, $data, $status);
        return new Response($status, View::page($template, $title, $data + ['csrfField' => '', 'me' => null]));
    }
    public function message(int $status, string $title, string $text): Response {
        return $this->page('message', $title, ['heading' => $title, 'text' => $text], $status);
    }
}

/** The one place that decides who may do what. */
final class Router {
    private App $app;
    private array $routes;

    public function __construct(App $app, ?array $routes = null) {
        $this->app = $app;
        $this->routes = $routes ?? routes();
    }

    public function handle(Request $request): Response {
        $context = new Context($this->app, $request);
        try {
            $response = $this->dispatch($context);
        } finally {
            $this->app->db->queryOnly(false);
        }
        $response->cookies = array_merge($response->cookies, $context->cookies());
        $response->headers += [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; font-src 'self'; style-src 'self' 'unsafe-inline'; manifest-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin', // with no-referrer, forms would send "Origin: null"
        ];
        return $response;
    }

    /** Without the dev password protection in front, the app and the test mailbox stay closed. */
    private function isProtected(Context $c): bool {
        // PHP_AUTH_USER does not count: the caller can set it without any password check.
        return $c->request->serverValue('REMOTE_USER') !== ''
            || $c->request->serverValue('REDIRECT_REMOTE_USER') !== ''
            || $c->isLocal();
    }

    private function dispatch(Context $c): Response {
        if (!$this->app->config->isPrototype() || !$this->isProtected($c)) {
            return new Response(403, 'Gesperrt.', ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $c->preToken = $c->readCookie('pre');
        $c->member = $this->app->sessions->member($c->readCookie('session'));
        if ($c->member !== null) {
            $c->member['organizes'] = $this->app->tournaments->organizerWindowOpen((int) $c->member['id'], $this->app->now());
            // former organizers keep the link to their own posts
            $c->member['has_posts'] = $this->app->posts->hasPosts((int) $c->member['id']);
            $c->member['has_matches'] = $this->app->matchplay->hasMatches((int) $c->member['id']);
        }

        // over post_max_size PHP drops the whole form; without this the answer would be "form expired"
        if ($c->request->method === 'POST' && $c->request->post === [] && $c->request->files === []
            && (int) $c->request->serverValue('CONTENT_LENGTH') > Request::iniBytes((string) ini_get('post_max_size'))) {
            return $c->message(413, 'Datei zu groß', 'Die Datei ist zu groß für den Server. Ihr Text wurde nicht gespeichert. Gehen Sie zurück und kopieren Sie ihn, falls er noch da ist, und wählen Sie eine kleinere Datei.');
        }
        $route = $this->routes["{$c->request->method} {$c->request->route}"] ?? null;
        if ($route === null) return $c->message(404, 'Seite nicht gefunden', 'Diese Seite gibt es nicht.');
        [$right, $handler] = $route;

        $allowed = Permissions::allows($c->member, $right);
        if (!$allowed && $c->member === null) return Response::redirect('?r=login');
        if (!$allowed) return $c->message(403, 'Kein Zugriff', 'Für diese Seite fehlt Ihnen das Recht.');

        if ($c->request->method === 'POST') {
            if (!$c->csrfIsValid()) {
                return $c->message(403, 'Formular abgelaufen', 'Bitte laden Sie die Seite neu und senden Sie das Formular noch einmal.');
            }
            if ($c->member) $this->app->sessions->touch($c->member);
            $this->app->imports->purgeExpired();
            // reminders without cron: any form sent sends the ones that are due
            // a failure must never block a form (login!); the manual button does its own sending
            try {
                $due = $c->request->route === 'tournament-remind' ? [] : $this->app->entries->sendDueReminders();
            } catch (\Throwable $e) {
                error_log('edg reminders: ' . $e->getMessage());
                $due = [];
            }
            // on its own: one kind failing must not hold back the other
            try {
                $due = array_merge($due, $this->app->posts->sendDueReminders());
            } catch (\Throwable $e) {
                error_log('edg post reminders: ' . $e->getMessage());
            }
            // matchplay: results nobody touched for 24 hours are released, the captain is reminded after 12
            try {
                $due = array_merge($due, $this->app->matchplay->releaseDue());
            } catch (\Throwable $e) {
                error_log('edg matchplay release: ' . $e->getMessage());
            }
            try {
                $due = array_merge($due, $this->app->matchplay->sendDueReminders());
            } catch (\Throwable $e) {
                error_log('edg matchplay reminders: ' . $e->getMessage());
            }
        } else {
            $this->app->db->queryOnly(true);
        }
        $response = $handler($c);
        foreach (array_filter($due ?? []) as $mail) $response->after[] = fn () => $this->app->mailer->deliver($mail);
        return $response;
    }
}
