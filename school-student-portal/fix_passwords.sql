-- Run this in phpMyAdmin to fix the password hashes
-- (only needed if you already imported the old schema.sql)

USE school_portal;

UPDATE users SET password_hash = '$2y$10$UIr63WKNRl3qDfC1giycouBvZePwsSzIO7wxs9Whf0FY/5dp8kvVa' WHERE username = 'admin';
UPDATE users SET password_hash = '$2y$10$P548x5bF/oe4lZQlW/7dN./22LB9wzGPh43.WNqn2d.X8YMzRgpTu' WHERE username = 'teacher1';
UPDATE users SET password_hash = '$2y$10$aQvNixt3HPkCpcH//A/9Cu/tRJkjd.jYbVUEb1iVpZCcDPDUviABe' WHERE username = 'student1';
UPDATE users SET password_hash = '$2y$10$aQvNixt3HPkCpcH//A/9Cu/tRJkjd.jYbVUEb1iVpZCcDPDUviABe' WHERE username = 'student2';

-- Verify
SELECT username, role, status FROM users;
