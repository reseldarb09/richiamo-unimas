-- columns needed for Forgot Password (customer/forgot.php and reset.php).
-- Run once in phpMyAdmin > richiamo_unimas > SQL.
-- Member 1: please also add these two lines to the users table in database.sql.

ALTER TABLE users
    ADD COLUMN reset_token_hash CHAR(64) NULL AFTER locked_until,
    ADD COLUMN reset_expires    DATETIME NULL AFTER reset_token_hash;
