-- The motif list lives in Avatars::MOTIFS and the app checks it. The old CHECK listed eight names and would need a new
-- migration with every new motif, so the table is rebuilt without it. Nothing else changes.
CREATE TABLE member_avatars_new (
  member_id INTEGER PRIMARY KEY REFERENCES members(id) ON DELETE CASCADE,
  motif TEXT,
  image BLOB,
  updated_at INTEGER NOT NULL,
  CHECK ((motif IS NULL) <> (image IS NULL))
);
INSERT INTO member_avatars_new (member_id, motif, image, updated_at) SELECT member_id, motif, image, updated_at FROM member_avatars;
DROP TABLE member_avatars;
ALTER TABLE member_avatars_new RENAME TO member_avatars;
