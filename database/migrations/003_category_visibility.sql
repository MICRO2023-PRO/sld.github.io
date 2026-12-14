-- Apply once to existing installations. Current categories remain public.
ALTER TABLE room_categories
    ADD COLUMN is_private BOOLEAN NOT NULL DEFAULT FALSE;
