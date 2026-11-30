CREATE TABLE members (
  id INTEGER PRIMARY KEY,
  first_name TEXT NOT NULL,
  last_name TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  phone TEXT,
  joined_on TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('aktiv','ruhend','ausgetreten')),
  role TEXT NOT NULL CHECK (role IN ('mitglied','redakteur','spielfuehrer','vorstand','admin')),
  version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE handicap_entries (
  id INTEGER PRIMARY KEY,
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  valid_from TEXT NOT NULL,
  hcpi_tenths INTEGER NOT NULL CHECK (hcpi_tenths BETWEEN -100 AND 540),
  occasion TEXT NOT NULL,
  recorded_by INTEGER REFERENCES members(id) ON DELETE SET NULL,
  recorded_at INTEGER NOT NULL
);
CREATE INDEX handicap_current ON handicap_entries(member_id, valid_from, id);
-- append only; no row means no consent
CREATE TABLE consent_events (
  id INTEGER PRIMARY KEY,
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  kind TEXT NOT NULL CHECK (kind IN ('rundmail','turnierergebnisse','fotos','name_ergebnisliste')),
  action TEXT NOT NULL CHECK (action IN ('erteilt','widerrufen')),
  at INTEGER NOT NULL,
  source TEXT NOT NULL,
  recorded_by INTEGER REFERENCES members(id) ON DELETE SET NULL,
  text_version TEXT NOT NULL
);
-- member_id NULL: unknown address, the row exists so that the answer is the same
CREATE TABLE login_requests (
  id INTEGER PRIMARY KEY,
  member_id INTEGER REFERENCES members(id) ON DELETE CASCADE,
  email_key TEXT NOT NULL,
  purpose TEXT NOT NULL CHECK (purpose IN ('login','email_change')),
  new_email TEXT,
  token_hash TEXT NOT NULL UNIQUE,
  code_mac TEXT NOT NULL,
  browser_hash TEXT NOT NULL,
  created_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  failed_tries INTEGER NOT NULL DEFAULT 0,
  used_at INTEGER
);
CREATE TABLE sessions (
  id INTEGER PRIMARY KEY,
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  created_at INTEGER NOT NULL,
  last_seen_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  device TEXT NOT NULL
);
CREATE TABLE rate_events (bucket TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX rate_bucket ON rate_events(bucket, at);
CREATE TABLE outbox (
  id INTEGER PRIMARY KEY,
  kind TEXT NOT NULL,
  member_id INTEGER REFERENCES members(id) ON DELETE SET NULL,
  recipient TEXT NOT NULL,
  subject TEXT NOT NULL,
  body TEXT NOT NULL,
  dedupe_key TEXT UNIQUE,
  created_at INTEGER NOT NULL,
  sent_at INTEGER,
  channel TEXT
);
CREATE TABLE audit_log (
  id INTEGER PRIMARY KEY,
  at INTEGER NOT NULL,
  actor_id INTEGER,
  action TEXT NOT NULL,
  subject_member_id INTEGER,
  details TEXT NOT NULL DEFAULT ''
);
