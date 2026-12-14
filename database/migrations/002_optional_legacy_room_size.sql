-- Room size is no longer collected or displayed.
-- Preserve older values while allowing new categories to omit this field.
ALTER TABLE room_categories MODIFY COLUMN area INT NULL DEFAULT NULL;
