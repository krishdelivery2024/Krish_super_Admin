-- Widen customer contact/name/email/payment_method columns on orders so valid
-- addresses from user_address (where mobile is BIGINT and email is VARCHAR(300))
-- never fail with SQL error 1406 (Data too long for column).
ALTER TABLE `orders`
  MODIFY COLUMN `mobile` VARCHAR(20) NOT NULL,
  MODIFY COLUMN `name` VARCHAR(150) DEFAULT NULL,
  MODIFY COLUMN `email` VARCHAR(255) DEFAULT NULL,
  MODIFY COLUMN `payment_method` VARCHAR(32) NOT NULL;
