<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * The golf starter list tool (app/starterliste/starterliste.html) as a page of the members area.
 * It is the only page with JavaScript, so it gets its own policy: exactly its own scripts may run.
 */
final class StarterTool {
    private const FILE = __DIR__ . '/../starterliste/starterliste.html';

    /** @param array $t tournament row  @param string $csv Entries::starterCsv() */
    public static function page(array $t, string $csv): Response {
        $id = (int) $t['id'];
        // members choose their own names: no angle brackets reach the tool
        $plain = fn (string $s): string => str_replace(['<', '>'], '', $s);
        $data = json_encode([
            'turnier' => ['id' => $id, 'name' => $plain($t['name']), 'datum' => $t['play_date'], 'ort' => $plain((string) $t['venue'])],
            'csv' => $plain($csv),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $html = strtr(file_get_contents(self::FILE), [
            '<!--EDG-KOPF-->' => '<p style="margin:0;padding:10px 16px"><a href="?r=tournament&amp;id=' . $id . '">Zurück zum Turnier</a></p>',
            '<!--EDG-DATEN-->' => '<script type="application/json" id="edg-start">' . $data . '</script>',
        ]);
        return new Response(200, $html, ['Content-Security-Policy' => self::policy($html)]);
    }

    /** The tool's script and the one it writes into its print windows, each allowed by its hash. */
    private static function policy(string $html): string {
        preg_match('/<script>(.*?)<\/script>/s', $html, $tool);
        preg_match_all('/<script>(.*?)<\\\\\/script>/s', $tool[1], $print);
        $hashes = array_map(fn ($s) => "'sha256-" . base64_encode(hash('sha256', $s, true)) . "'", array_merge([$tool[1]], $print[1]));
        return "default-src 'none'; script-src " . implode(' ', array_unique($hashes)) . "; style-src 'unsafe-inline'; img-src 'self' data: blob:; "
            . "form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
    }
}
