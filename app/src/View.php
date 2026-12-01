<?php
namespace Edg;
defined('EDG_APP') || exit;

function e($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function hcpi($tenths): string { return $tenths === null ? '–' : number_format($tenths / 10, 1, ',', ''); }
function germanDate(string $iso): string { return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $iso, $m) ? "$m[3].$m[2].$m[1]" : $iso; }
function localDate(int $time, string $format = 'd.m.Y'): string {
    return (new \DateTimeImmutable('@' . $time))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format($format);
}

final class View {
    private const TEMPLATES = __DIR__ . '/../templates';

    /** Renders templates/<name>.php into the page frame of the website. */
    public static function page(string $template, string $title, array $data): string {
        $content = self::partial('layout', ['content' => self::partial($template, $data)] + $data);
        // one pass: placeholders inside member data stay untouched
        $html = strtr(file_get_contents(self::TEMPLATES . '/frame.html'), ['{{TITLE}}' => e($title), '{{CONTENT}}' => $content]);
        // the member's color profile switches the colors of the member area (src/styles/app.css)
        $profile = $data['me']['color_profile'] ?? 'klassisch';
        if (!isset(MemberRepo::COLOR_PROFILES[$profile])) $profile = 'klassisch';
        return preg_replace('/<html\b/i', '<html data-profil="' . $profile . '"', $html, 1);
    }
    public static function partial(string $template, array $data): string {
        extract($data, EXTR_SKIP);
        ob_start();
        require self::TEMPLATES . "/$template.php";
        return ob_get_clean();
    }
}
