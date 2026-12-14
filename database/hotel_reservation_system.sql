-- Import once into a new schema. All sample names and transactions are fictional.
CREATE DATABASE IF NOT EXISTS hotel_reservation_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE hotel_reservation_system;

SET NAMES utf8mb4;

SET
    time_zone = '+08:00';

SET
    default_storage_engine = InnoDB;

CREATE TABLE roles (id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(20) NOT NULL UNIQUE);

CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    active BOOLEAN NOT NULL DEFAULT 1,
    version INT NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE user_roles (
    user_id INT PRIMARY KEY,
    role_id INT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users (id),
    FOREIGN KEY (role_id) REFERENCES roles (id)
);

CREATE TABLE staff (
    user_id INT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users (id)
);

CREATE TABLE password_resets (
    user_id INT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users (id)
);

CREATE TABLE attempts (bucket CHAR(64) PRIMARY KEY, started DATETIME NOT NULL, hits INT NOT NULL);

CREATE TABLE guests (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    notes TEXT,
    FOREIGN KEY (user_id) REFERENCES users (id),
    INDEX (email),
    INDEX (name)
);

CREATE TABLE room_categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(80) NOT NULL UNIQUE,
    description TEXT NOT NULL,
    capacity INT NOT NULL CHECK (capacity BETWEEN 1 AND 12),
    bed VARCHAR(60) NOT NULL,
    area INT NULL DEFAULT NULL CHECK (area > 0),
    rate DECIMAL(10, 2) NOT NULL CHECK (rate > 0),
    is_private BOOLEAN NOT NULL DEFAULT FALSE
);

CREATE TABLE rooms (
    id INT PRIMARY KEY AUTO_INCREMENT,
    number VARCHAR(16) NOT NULL UNIQUE,
    category_id INT NOT NULL,
    state ENUM('available', 'maintenance', 'archived') NOT NULL DEFAULT 'available',
    is_private BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (category_id) REFERENCES room_categories (id),
    INDEX (category_id, state)
);

CREATE TABLE room_images (
    id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT NOT NULL,
    path VARCHAR(255) NOT NULL,
    FOREIGN KEY (category_id) REFERENCES room_categories (id) ON DELETE CASCADE
);

CREATE TABLE amenities (id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(60) NOT NULL UNIQUE);

CREATE TABLE room_amenities (
    category_id INT,
    amenity_id INT,
    PRIMARY KEY (category_id, amenity_id),
    FOREIGN KEY (category_id) REFERENCES room_categories (id) ON DELETE CASCADE,
    FOREIGN KEY (amenity_id) REFERENCES amenities (id)
);

CREATE TABLE promotions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    min_nights INT NOT NULL,
    discount_pct DECIMAL(5, 2) NOT NULL CHECK (discount_pct BETWEEN 0 AND 100),
    valid_until DATE NOT NULL
);

CREATE TABLE reservations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reference VARCHAR(30) NOT NULL UNIQUE,
    guest_id INT NOT NULL,
    guest_name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    arrival DATE NOT NULL,
    departure DATE NOT NULL,
    people INT NOT NULL CHECK (people > 0),
    requests TEXT,
    status ENUM('pending', 'confirmed', 'checked-in', 'checked-out', 'cancelled') NOT NULL DEFAULT 'pending',
    subtotal DECIMAL(12, 2) NOT NULL,
    discount DECIMAL(12, 2) NOT NULL DEFAULT 0,
    tax DECIMAL(12, 2) NOT NULL,
    fee DECIMAL(12, 2) NOT NULL,
    total DECIMAL(12, 2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    checked_in_at DATETIME,
    checked_out_at DATETIME,
    FOREIGN KEY (guest_id) REFERENCES guests (id),
    CHECK (departure > arrival),
    CHECK (
        total = subtotal - discount + tax + fee
        AND total >= 0
    ),
    INDEX (status, arrival, departure),
    INDEX (created_at)
);

CREATE TABLE reservation_rooms (
    reservation_id INT,
    room_id INT,
    room_name VARCHAR(80) NOT NULL,
    rate DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (reservation_id, room_id),
    FOREIGN KEY (reservation_id) REFERENCES reservations (id),
    FOREIGN KEY (room_id) REFERENCES rooms (id)
);

-- Active inventory only. A duplicate room and night aborts the write.
CREATE TABLE room_nights (
    room_id INT,
    night DATE,
    reservation_id INT NOT NULL,
    PRIMARY KEY (room_id, night),
    FOREIGN KEY (reservation_id, room_id) REFERENCES reservation_rooms (reservation_id, room_id),
    INDEX (night)
);

CREATE TABLE payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reservation_id INT NOT NULL UNIQUE,
    amount DECIMAL(12, 2) NOT NULL CHECK (amount >= 0),
    method VARCHAR(50) NOT NULL,
    status ENUM('unpaid', 'pending', 'paid', 'refunded') NOT NULL DEFAULT 'unpaid',
    paid_at DATETIME,
    refunded_at DATETIME,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations (id),
    INDEX (status, paid_at)
);

CREATE TABLE payment_events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    payment_id INT NOT NULL,
    status VARCHAR(20) NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    evidence VARCHAR(160),
    actor INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payment_id) REFERENCES payments (id),
    FOREIGN KEY (actor) REFERENCES users (id),
    INDEX (created_at)
);

CREATE TABLE invoices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    payment_id INT NOT NULL UNIQUE,
    issued_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payment_id) REFERENCES payments (id)
);

CREATE TABLE reviews (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reservation_id INT NOT NULL UNIQUE,
    category_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    body TEXT NOT NULL,
    FOREIGN KEY (reservation_id) REFERENCES reservations (id),
    FOREIGN KEY (category_id) REFERENCES room_categories (id)
);

CREATE TABLE notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    body VARCHAR(500) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME,
    FOREIGN KEY (user_id) REFERENCES users (id)
);

CREATE TABLE cancellation_requests (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reservation_id INT NOT NULL,
    kind ENUM('cancellation', 'modification') NOT NULL,
    details TEXT NOT NULL,
    status ENUM('open', 'accepted', 'declined') DEFAULT 'open',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations (id),
    INDEX (status)
);

CREATE TABLE dining_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    receipt_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    guest_name VARCHAR(100) NOT NULL,
    guest_phone VARCHAR(30) NOT NULL,
    items JSON NOT NULL,
    room_number VARCHAR(16) NULL,
    status ENUM('pending', 'confirmed', 'declined') NOT NULL DEFAULT 'pending',
    staff_note VARCHAR(250) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    INDEX (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hotel_settings (
    id INT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(190) NOT NULL,
    address VARCHAR(250) NOT NULL,
    policy TEXT NOT NULL,
    cancellation TEXT NOT NULL,
    tax_pct DECIMAL(5, 2) NOT NULL CHECK (tax_pct BETWEEN 0 AND 100),
    fee_pct DECIMAL(5, 2) NOT NULL CHECK (fee_pct BETWEEN 0 AND 100),
    notify BOOLEAN DEFAULT 1
);

CREATE TABLE audit_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    actor INT,
    action VARCHAR(100) NOT NULL,
    detail TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor) REFERENCES users (id),
    INDEX (created_at)
);

INSERT INTO
    roles (name)
VALUES
    ('customer'),
    ('staff'),
    ('admin');

INSERT INTO
    hotel_settings
VALUES
    (
        1,
        'Seventy Five Inn',
        '+63 966 442 4189',
        'seventyfive.inn@gmail.com',
        '9404 Urma Drive, Airport Village, Parañaque, Metro Manila 1705, Philippines',
        'Check in from 2 PM. Check out by noon. Bring a valid ID and your booking reference. All rooms are non-smoking.',
        'Request changes or cancellation from My Reservations. Requests are subject to hotel approval. Please contact us at least 48 hours before arrival.',
        12,
        5,
        1
    );

INSERT INTO
    room_categories (name, description, capacity, bed, area, rate)
VALUES
    (
        'Deluxe Room',
        'A quiet retreat with a king bed and warm oak finishes.',
        2,
        '1 King Bed',
        36,
        5900
    ),
    (
        'Executive Suite',
        'A spacious suite with a dedicated work area, marble bath and a window-side seat overlooking the city.',
        3,
        '1 King Bed',
        48,
        8900
    ),
    (
        'Premier Suite',
        'An expansive corner suite with a separate lounge, handcrafted furnishings and panoramic sunset views.',
        4,
        '1 King Bed',
        60,
        12900
    );

INSERT INTO
    rooms (number, category_id)
VALUES
    ('301', 1),
    ('302', 1),
    ('303', 1),
    ('304', 1),
    ('501', 2),
    ('502', 2),
    ('503', 2),
    ('701', 3),
    ('702', 3),
    ('703', 3);

INSERT INTO
    room_images (category_id, path)
VALUES
    (1, 'assets/images/deluxe.jpg'),
    (2, 'assets/images/executive.jpg'),
    (3, 'assets/images/premier.jpg');

INSERT INTO
    amenities (name)
VALUES
    ('High-speed Wi-Fi'),
    ('Smart TV'),
    ('Air conditioning'),
    ('City view'),
    ('In-room safe'),
    ('Work desk'),
    ('Bathtub'),
    ('Breakfast included'),
    ('Separate lounge'),
    ('Daily housekeeping');

INSERT INTO
    room_amenities
SELECT
    c.id,
    a.id
FROM
    room_categories c
    CROSS JOIN amenities a
WHERE
    a.id IN (1, 2, 3, 4, 5, 10)
    OR (
        c.id >= 2
        AND a.id IN (6, 7, 8)
    )
    OR (
        c.id = 3
        AND a.id = 9
    );

INSERT INTO
    promotions (name, min_nights, discount_pct, valid_until)
VALUES
    ('Stay a little longer', 4, 10, CURDATE() + INTERVAL 1 YEAR),
    ('Weeklong Stay', 7, 15, CURDATE() + INTERVAL 1 YEAR);

INSERT INTO
    guests (name, email, phone)
VALUES
    ('Ella Medina', 'ella@example.org', '+63 917 555 0101'),
    ('Marco Santos', 'marco@example.org', '+63 917 555 0102'),
    ('Bea Reyes', 'bea@example.org', '+63 917 555 0103');

INSERT INTO
    reservations (
        reference,
        guest_id,
        guest_name,
        email,
        phone,
        arrival,
        departure,
        people,
        status,
        subtotal,
        tax,
        fee,
        total,
        created_at
    )
SELECT
    CONCAT('AGH-DEMO-00', s.n),
    g.id,
    g.name,
    g.email,
    g.phone,
    CURDATE() + INTERVAL s.d DAY,
    CURDATE() + INTERVAL(s.d + 2) DAY,
    2,
    s.st,
    c.rate * 2,
    c.rate * .24,
    c.rate * .1,
    c.rate * 2.34,
    CURDATE() + INTERVAL(s.d -8) DAY
FROM
    (
        SELECT
            1 n,
            1 g,
            1 c,
            -6 d,
            'checked-out' st
        UNION ALL
        SELECT
            2,
            2,
            2,
            -15,
            'checked-out'
        UNION ALL
        SELECT
            3,
            3,
            3,
            -32,
            'checked-out'
        UNION ALL
        SELECT
            4,
            1,
            3,
            -1,
            'checked-in'
        UNION ALL
        SELECT
            5,
            2,
            1,
            0,
            'confirmed'
        UNION ALL
        SELECT
            6,
            3,
            2,
            4,
            'pending'
    ) s
    JOIN guests g ON g.id = s.g
    JOIN room_categories c ON c.id = s.c
ORDER BY
    s.n;

UPDATE reservations
SET
    checked_in_at = TIMESTAMP(arrival, '14:00:00')
WHERE
    status IN ('checked-in', 'checked-out');

UPDATE reservations
SET
    checked_out_at = TIMESTAMP(departure, '11:00:00')
WHERE
    status = 'checked-out';

INSERT INTO
    reservation_rooms
SELECT
    r.id,
    b.id,
    c.name,
    c.rate
FROM
    reservations r
    JOIN rooms b ON b.id = ELT(r.id, 1, 5, 8, 9, 2, 6)
    JOIN room_categories c ON c.id = b.category_id;

INSERT INTO
    room_nights
SELECT
    b.room_id,
    r.arrival + INTERVAL x.n DAY,
    r.id
FROM
    reservations r
    JOIN reservation_rooms b ON r.id = b.reservation_id
    CROSS JOIN (
        SELECT
            0 n
        UNION ALL
        SELECT
            1
    ) x
WHERE
    r.id >= 4;

INSERT INTO
    payments (reservation_id, amount, method, status, paid_at)
SELECT
    id,
    total,
    'Pay at hotel',
    IF(id <= 4, 'paid', 'unpaid'),
    checked_in_at
FROM
    reservations
ORDER BY
    id;

INSERT INTO
    payment_events (payment_id, status, amount, evidence, created_at)
SELECT
    id,
    status,
    amount,
    'Sample record',
    COALESCE(paid_at, NOW())
FROM
    payments;

INSERT INTO
    invoices (payment_id, issued_at)
SELECT
    id,
    paid_at
FROM
    payments
WHERE
    status = 'paid';

INSERT INTO
    reviews (reservation_id, category_id, rating, body)
VALUES
    (
        1,
        1,
        5,
        'The skyline at sunset was beautiful, and the room was wonderfully quiet.'
    ),
    (2, 2, 5, 'The desk by the window was my favorite spot between meetings.'),
    (3, 3, 5, 'Our family loved having a lounge to gather in after a day in the city.');
