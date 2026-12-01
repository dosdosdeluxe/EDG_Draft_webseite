-- Posts of the club and their photos.
CREATE TABLE posts (
  id INTEGER PRIMARY KEY,
  author_id INTEGER NOT NULL REFERENCES members(id),
  tournament_id INTEGER REFERENCES tournaments(id),
  title TEXT NOT NULL,
  body TEXT NOT NULL,
  video_url TEXT,
  status TEXT NOT NULL CHECK (status IN ('entwurf','wartet','veroeffentlicht','abgelehnt')),
  version INTEGER NOT NULL DEFAULT 1,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  submitted_at INTEGER,
  -- first publication; stays when a post is taken offline
  published_at INTEGER,
  reviewed_by INTEGER REFERENCES members(id),
  reject_reason TEXT,
  reminded_at INTEGER
);
CREATE INDEX posts_by_status ON posts (status, published_at);
-- file is the random part of the file names next to the database
CREATE TABLE media (
  id INTEGER PRIMARY KEY,
  uploaded_by INTEGER NOT NULL REFERENCES members(id),
  file TEXT NOT NULL UNIQUE,
  width INTEGER NOT NULL,
  height INTEGER NOT NULL,
  bytes INTEGER NOT NULL,
  alt TEXT NOT NULL DEFAULT '',
  consent_by INTEGER REFERENCES members(id),
  consent_at INTEGER,
  created_at INTEGER NOT NULL
);
CREATE TABLE post_media (
  post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
  media_id INTEGER NOT NULL REFERENCES media(id),
  position INTEGER NOT NULL,
  PRIMARY KEY (post_id, media_id)
);
