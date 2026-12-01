-- Several roles per member. "mitglied" is everybody's base role and has no row here.
-- members.role stays as the highest role (rank, display, counting admins).
CREATE TABLE member_roles (
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  role TEXT NOT NULL CHECK (role IN ('redakteur','spielfuehrer','vorstand','admin')),
  PRIMARY KEY (member_id, role)
);
INSERT INTO member_roles (member_id, role) SELECT id, role FROM members WHERE role <> 'mitglied';
-- checked rows of an uploaded member list, between preview and creating; deleted after an hour
CREATE TABLE import_batches (
  id INTEGER PRIMARY KEY,
  created_by INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  created_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL
);
CREATE TABLE import_rows (
  batch_id INTEGER NOT NULL REFERENCES import_batches(id) ON DELETE CASCADE,
  line INTEGER NOT NULL,
  first_name TEXT NOT NULL DEFAULT '',
  last_name TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  joined_on TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT '',
  hcpi_tenths INTEGER,
  state TEXT NOT NULL CHECK (state IN ('neu','vorhanden','fehler')),
  problem TEXT NOT NULL DEFAULT '',
  PRIMARY KEY (batch_id, line)
);
-- a message to members between preview and sending; sent_at makes the second send a no-op
CREATE TABLE newsletter_drafts (
  id INTEGER PRIMARY KEY,
  created_by INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  subject TEXT NOT NULL,
  body TEXT NOT NULL,
  with_dormant INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL,
  sent_at INTEGER
);
