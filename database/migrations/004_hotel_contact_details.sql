-- Replace the original demo values while preserving any custom entries.
UPDATE hotel_settings
SET
    phone = CASE WHEN phone = '+63 2 8555 0198' THEN '+63 966 442 4189' ELSE phone END,
    email = CASE WHEN email = 'stay@aurelia.example' THEN 'seventyfive.inn@gmail.com' ELSE email END,
    address = CASE
        WHEN address = '18 Amihan Avenue, Makati City, Metro Manila, Philippines'
        THEN '9404 Urma Drive, Airport Village, Parañaque, Metro Manila 1705, Philippines'
        ELSE address
    END
WHERE id = 1;

UPDATE room_categories
SET description = 'A quiet retreat with a king bed and warm oak finishes.'
WHERE description = 'A quiet retreat with a king bed, warm oak finishes and floor-to-ceiling views of the Makati skyline.';

UPDATE promotions
SET name = 'Weeklong Stay'
WHERE name = 'A week in Makati';
