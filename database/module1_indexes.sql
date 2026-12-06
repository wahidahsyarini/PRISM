-- PRISM Module 1 (User and Role Management)
-- Index for the staff list (filter by role and status, newest first).
-- Run once in phpMyAdmin on the prism database. The username column is
-- already UNIQUE in the group schema, so the login lookup is indexed.
CREATE INDEX idx_users_role_status ON users (role, user_status, user_id);
