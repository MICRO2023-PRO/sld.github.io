ALTER TABLE dining_orders
    ADD COLUMN IF NOT EXISTS room_number VARCHAR(16) NULL AFTER items;
