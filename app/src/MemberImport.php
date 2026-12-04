<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Reads a member list saved from Excel as CSV. Only reading and checking, nothing is stored here. */
final class MemberImport {
    public const MAX_BYTES = 1024 * 1024;
    public const MAX_ROWS = 2000;
    private const COLUMNS = [
        'first_name' => ['vorname'],
        'last_name' => ['nachname'],
        'email' => ['e-mail', 'email', 'e-mail-adresse', 'mail'],
        'phone' => ['telefon', 'tel', 'telefonnummer', 'handy', 'mobil'],
        'joined' => ['eintrittsjahr', 'eintritt', 'eintrittsdatum', 'mitglied seit'],
        'status' => ['status'],
        'hcp' => ['handicap', 'vorgabe', 'hcp', 'hcpi'],
        'member_no' => ['mitgliedsnummer', 'vereinsnummer', 'mitgliedsnr', 'mitglieds-nr'],
    ];
    private const REQUIRED = ['first_name' => 'Vorname', 'last_name' => 'Nachname', 'email' => 'E-Mail'];
    private const TOO_BIG = 'Die Datei ist zu groß (höchstens 1 MB und 2000 Zeilen).';

    /**
     * @return array{error:?string,rows:array<int,array>} each row: line, first_name, last_name, email, phone,
     *         joined_on, status, hcpi_tenths, state (neu or fehler), problem
     */
    public static function parse(string $bytes, string $today): array {
        if (trim($bytes) === '') return ['error' => 'Bitte eine CSV-Datei auswählen.', 'rows' => []];
        if (strlen($bytes) > self::MAX_BYTES) return ['error' => self::TOO_BIG, 'rows' => []];
        if (strncmp($bytes, "\xEF\xBB\xBF", 3) === 0) $bytes = substr($bytes, 3);
        // Excel's plain "CSV" is Windows-1252, "CSV UTF-8" is UTF-8
        if (!mb_check_encoding($bytes, 'UTF-8')) $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        $firstLine = strtok($bytes, "\r\n");
        $delimiter = substr_count((string) $firstLine, ';') >= substr_count((string) $firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $header = fgetcsv($stream, 0, $delimiter, '"', '');
        $columns = [];
        foreach ((array) $header as $index => $name) {
            $name = mb_strtolower(trim((string) $name), 'UTF-8');
            foreach (self::COLUMNS as $field => $names) {
                if (in_array($name, $names, true) && !isset($columns[$field])) $columns[$field] = $index;
            }
        }
        foreach (self::REQUIRED as $field => $label) {
            if (!isset($columns[$field])) return ['error' => "Die Spalte „{$label}“ fehlt in der ersten Zeile.", 'rows' => []];
        }

        $rows = [];
        $seen = [];
        $numbers = [];
        $line = 1;
        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || trim(implode('', $cells)) === '') continue;
            if (count($rows) >= self::MAX_ROWS) return ['error' => self::TOO_BIG, 'rows' => []];
            $cell = fn (string $field): string => isset($columns[$field]) ? trim((string) ($cells[$columns[$field]] ?? '')) : '';
            $rows[] = self::row($line, $cell, $today, $seen, $numbers);
        }
        fclose($stream);
        return ['error' => null, 'rows' => $rows];
    }

    private static function row(int $line, callable $cell, string $today, array &$seen, array &$numbers): array {
        $f = ['first_name' => $cell('first_name'), 'last_name' => $cell('last_name'), 'phone' => $cell('phone')];
        $problems = MemberPages::contactErrors($f);
        $email = Config::email($cell('email'));
        if (!Config::isValidEmail($email)) $problems[] = 'Keine gültige E-Mail-Adresse.';
        elseif (isset($seen[$email])) $problems[] = 'Diese Adresse steht weiter oben schon.';
        $seen[$email] = true;

        $no = $cell('member_no');
        if (!MemberRepo::validNumber($no)) $problems[] = 'Mitgliedsnummer: höchstens 20 Zeichen aus Buchstaben, Ziffern, Punkt, Bindestrich und Schrägstrich.';
        elseif ($no !== '' && isset($numbers[$no])) $problems[] = "Mitgliedsnummer $no steht weiter oben schon.";
        if ($no !== '') $numbers[$no] = true;

        $joined = self::date($cell('joined'), $today);
        if ($joined === null) $problems[] = 'Eintritt nicht lesbar (Jahr oder TT.MM.JJJJ).';
        $status = mb_strtolower($cell('status'), 'UTF-8') ?: 'aktiv';
        if (!isset(MemberRepo::STATUS[$status])) $problems[] = 'Status muss aktiv, ruhend oder ausgetreten sein.';
        $hcp = $cell('hcp');
        $tenths = null;
        if ($hcp !== '') {
            $tenths = preg_match('/^-?\d{1,2}([.,]\d)?$/', $hcp) ? (int) round((float) str_replace(',', '.', $hcp) * 10) : null;
            if ($tenths === null || $tenths < -100 || $tenths > 540) {
                $problems[] = 'Handicap nicht lesbar (zum Beispiel 18,4).';
                $tenths = null;
            }
        }
        return $f + [
            'line' => $line, 'email' => $email, 'joined_on' => (string) $joined, 'status' => $status, 'hcpi_tenths' => $tenths, 'member_no' => $no,
            'state' => $problems ? 'fehler' : 'neu', 'problem' => implode(' ', $problems),
        ];
    }

    /** A year means 1 January; empty means today. */
    private static function date(string $value, string $today): ?string {
        if ($value === '') return $today;
        if (preg_match('/^(\d{4})$/', $value, $m)) $iso = "$m[1]-01-01";
        elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m)) $iso = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        elseif (preg_match('/^\d{4}-\d\d-\d\d$/', $value)) $iso = $value;
        else return null;
        [$y, $mo, $d] = array_map('intval', explode('-', $iso));
        return checkdate($mo, $d, $y) && $y >= 1900 && $iso <= $today ? $iso : null;
    }
}
