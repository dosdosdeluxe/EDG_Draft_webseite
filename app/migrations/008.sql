-- Matchplay: seasons, and the matches of the knockout bracket.
-- The bracket is laid out when a season is made. The winner of a match moves to the next round
-- (round + 1, position (position + 1) / 2, slot a for an odd position, b for an even one): nothing stores that.
CREATE TABLE matchplay_seasons (
  id INTEGER PRIMARY KEY,
  year INTEGER NOT NULL,
  name TEXT NOT NULL,
  size INTEGER NOT NULL CHECK (size IN (4, 8, 16)),
  created_at INTEGER NOT NULL,
  created_by INTEGER NOT NULL REFERENCES members(id)
);
CREATE UNIQUE INDEX matchplay_season_year ON matchplay_seasons (year);

CREATE TABLE matchplay_matches (
  id INTEGER PRIMARY KEY,
  season_id INTEGER NOT NULL REFERENCES matchplay_seasons(id) ON DELETE CASCADE,
  round INTEGER NOT NULL,
  position INTEGER NOT NULL,
  player_a INTEGER REFERENCES members(id),
  player_b INTEGER REFERENCES members(id),
  winner_id INTEGER REFERENCES members(id),
  -- normalized by the app: "3&2", "1 auf", "2 auf", "19. Loch"
  result TEXT,
  status TEXT NOT NULL DEFAULT 'offen' CHECK (status IN ('offen','gemeldet','bestaetigt','strittig','freigegeben')),
  reported_by INTEGER REFERENCES members(id),
  reported_at INTEGER,
  confirmed_at INTEGER,
  disputed_at INTEGER,
  dispute_reason TEXT,
  released_by INTEGER REFERENCES members(id),
  released_at INTEGER,
  -- 1 once the 24 hours rule released it (a later step), then released_by stays empty
  released_auto INTEGER NOT NULL DEFAULT 0,
  reminded_at INTEGER,
  version INTEGER NOT NULL DEFAULT 1,
  UNIQUE (season_id, round, position)
);
CREATE INDEX matchplay_by_status ON matchplay_matches (status);
