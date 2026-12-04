-- The club's member number: optional, unique when given. Empty means NULL, so that many members may have none.
ALTER TABLE members ADD COLUMN member_no TEXT;
CREATE UNIQUE INDEX members_member_no ON members(member_no);
-- the preview keeps the number of each row until it is created
ALTER TABLE import_rows ADD COLUMN member_no TEXT NOT NULL DEFAULT '';
