-- How the member area looks for this member, and the member's picture.
ALTER TABLE members ADD COLUMN color_profile TEXT NOT NULL DEFAULT 'klassisch' CHECK (color_profile IN ('klassisch','grau','modern'));
-- one picture per member: a motif or an own photo (256 x 256 JPEG, re-encoded, no metadata)
CREATE TABLE member_avatars (
  member_id INTEGER PRIMARY KEY REFERENCES members(id) ON DELETE CASCADE,
  motif TEXT CHECK (motif IN ('golfball','fahne','schlaeger','golfcap','fussball','tor','pfeife','pokal')),
  image BLOB,
  updated_at INTEGER NOT NULL,
  CHECK ((motif IS NULL) <> (image IS NULL))
);
