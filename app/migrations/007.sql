-- One token per opened form for a new post, so that a double click creates one post.
-- NULL for every post that was not made from a form with a token; SQLite lets NULLs repeat.
ALTER TABLE posts ADD COLUMN form_token TEXT;
CREATE UNIQUE INDEX posts_form_token ON posts (author_id, form_token);
