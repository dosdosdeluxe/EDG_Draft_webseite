-- Tournaments: invitation, registration with places and waiting list, organizers.
CREATE TABLE tournaments (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL,
  play_date TEXT NOT NULL,
  end_date TEXT,
  venue TEXT NOT NULL,
  format TEXT NOT NULL DEFAULT '',
  capacity INTEGER NOT NULL CHECK (capacity > 0),
  deadline_on TEXT NOT NULL,
  remind INTEGER NOT NULL DEFAULT 1,
  reminded_at INTEGER,
  status TEXT NOT NULL CHECK (status IN ('entwurf','offen','abgesagt')),
  next_seq INTEGER NOT NULL DEFAULT 1,
  version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE entries (
  tournament_id INTEGER NOT NULL REFERENCES tournaments(id) ON DELETE CASCADE,
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  state TEXT NOT NULL CHECK (state IN ('eingeladen','platz','warteliste','abgesagt')),
  invited_at INTEGER,
  seq INTEGER,
  registered_at INTEGER,
  promoted_at INTEGER,
  PRIMARY KEY (tournament_id, member_id),
  UNIQUE (tournament_id, seq)
);
CREATE TABLE tournament_organizers (
  tournament_id INTEGER NOT NULL REFERENCES tournaments(id) ON DELETE CASCADE,
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  PRIMARY KEY (tournament_id, member_id)
);
