CREATE TABLE IF NOT EXISTS dining_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    receipt_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    guest_name VARCHAR(100) NOT NULL,
    guest_phone VARCHAR(30) NOT NULL,
    items JSON NOT NULL,
    status ENUM('pending', 'confirmed', 'declined') NOT NULL DEFAULT 'pending',
    staff_note VARCHAR(250) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    INDEX (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
