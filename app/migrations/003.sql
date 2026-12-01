-- Several roles per member. "mitglied" is everybody's base role and has no row here.
-- members.role stays as the highest role (rank, display, counting admins).
CREATE TABLE member_roles (
  member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  role TEXT NOT NULL CHECK (role IN ('redakteur','spielfuehrer','vorstand','admin')),
  PRIMARY KEY (member_id, role)
);
INSERT INTO member_roles (member_id, role) SELECT id, role FROM members WHERE role <> 'mitglied';
