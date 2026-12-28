-- Run this once on an existing database to add product photos.
-- (New installs already get this column from schema.sql.)
USE carmen_store;
ALTER TABLE products ADD COLUMN image VARCHAR(60) NULL AFTER emoji;
