ALTER TABLE members ADD COLUMN password_hash TEXT;
ALTER TABLE members ADD COLUMN password_set_at INTEGER;
-- login links and codes are gone; pending address changes stay valid
CREATE TABLE login_requests_new (
  id INTEGER PRIMARY KEY,
  member_id INTEGER REFERENCES members(id) ON DELETE CASCADE,
  email_key TEXT NOT NULL,
  purpose TEXT NOT NULL CHECK (purpose IN ('invite','reset','email_change','second_factor','login')),
  new_email TEXT,
  token_hash TEXT NOT NULL UNIQUE,
  code_mac TEXT NOT NULL DEFAULT '',
  browser_hash TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  failed_tries INTEGER NOT NULL DEFAULT 0,
  used_at INTEGER
);
INSERT INTO login_requests_new SELECT id, member_id, email_key, purpose, new_email, token_hash, code_mac,
  browser_hash, created_at, expires_at, failed_tries, used_at FROM login_requests WHERE purpose = 'email_change';
DROP TABLE login_requests;
ALTER TABLE login_requests_new RENAME TO login_requests;
CREATE INDEX login_requests_member ON login_requests(member_id, purpose);
-- everybody logs in again, now with a password
DELETE FROM sessions;
DELETE FROM outbox WHERE kind = 'login';
