<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Wires configuration, database, clock and mail transport together. */
final class App {
    public Config $config;
    public Db $db;
    public RateLimit $rateLimit;
    public Audit $audit;
    public Mailer $mailer;
    public Session $sessions;
    public Auth $auth;
    public MemberRepo $members;
    public ImportBatches $imports;
    public Newsletter $newsletter;
    public Avatars $avatars;
    public Tournaments $tournaments;
    public Entries $entries;
    public Posts $posts;
    public Media $media;
    public Matchplay $matchplay;
    public Archive $archive;
    /** null: decided by the server's extensions (tests set it) */
    public ?bool $photoSupport = null;
    /** @var callable():int */
    private $clock;

    public function __construct(array $config, ?callable $clock = null, ?callable $transport = null) {
        $this->config = new Config($config);
        $this->clock = $clock ?? 'time';
        $this->db = new Db($this->config->dbPath());
        $this->rateLimit = new RateLimit($this);
        $this->audit = new Audit($this);
        $this->mailer = new Mailer($this, $transport ?? fn (string $to, string $subject, string $body, string $headers): bool => mail($to, $subject, $body, $headers));
        $this->sessions = new Session($this);
        $this->auth = new Auth($this);
        $this->members = new MemberRepo($this);
        $this->imports = new ImportBatches($this);
        $this->newsletter = new Newsletter($this);
        $this->avatars = new Avatars($this);
        $this->tournaments = new Tournaments($this);
        $this->entries = new Entries($this);
        $this->posts = new Posts($this);
        $this->media = new Media($this);
        $this->matchplay = new Matchplay($this);
        $this->archive = new Archive($this);
        $this->db->migrate(__DIR__ . '/../migrations', fn () => seed($this));
    }

    public function photosSupported(): bool { return $this->photoSupport ?? Avatars::photoToolsPresent(); }
    public function now(): int { return ($this->clock)(); }
    public function today(): string { return localDate($this->now(), 'Y-m-d'); }
    public static function randomToken(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
}
