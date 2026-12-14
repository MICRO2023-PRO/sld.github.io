-- Existing rooms keep their current public visibility.
ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS is_private BOOLEAN NOT NULL DEFAULT FALSE;
