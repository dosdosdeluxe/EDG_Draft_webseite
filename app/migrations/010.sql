-- Archive of the members area: Hall of Fame and honours. No CHECK list for the chapter (see 009): the app checks it.
CREATE TABLE archive_entries (
  id INTEGER PRIMARY KEY,
  chapter TEXT NOT NULL,
  year INTEGER NOT NULL,
  event TEXT NOT NULL DEFAULT '',
  title TEXT NOT NULL,
  name TEXT NOT NULL,
  link TEXT NOT NULL DEFAULT '',
  media_id INTEGER REFERENCES media(id),
  created_by INTEGER NOT NULL REFERENCES members(id),
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  version INTEGER NOT NULL DEFAULT 1,
  form_token TEXT NOT NULL UNIQUE
);
CREATE INDEX archive_entries_media ON archive_entries(media_id);
