-- =====================================================
-- Fix users table foreign key constraint issue
-- =====================================================
-- Problem: users table has foreign key to branches table
-- but branches table doesn't exist in warehouse database
-- Solution: Remove foreign key constraint and make branch_id nullable
-- =====================================================

USE warehouse;

-- Step 1: Drop the foreign key constraint if it exists
SET @constraint_name = NULL;
SELECT CONSTRAINT_NAME INTO @constraint_name
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'users'
  AND CONSTRAINT_NAME = 'fk_users_branch'
  AND REFERENCED_TABLE_NAME = 'branches'
LIMIT 1;

SET @sql = IF(@constraint_name IS NOT NULL,
    CONCAT('ALTER TABLE users DROP FOREIGN KEY ', @constraint_name),
    'SELECT "Foreign key constraint does not exist" AS message');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 2: Check if branch_id column exists, if yes make it nullable
SET @column_exists = NULL;
SELECT COUNT(*) INTO @column_exists
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'users'
  AND COLUMN_NAME = 'branch_id';

SET @sql = IF(@column_exists > 0,
    'ALTER TABLE users MODIFY COLUMN branch_id INT NULL',
    'SELECT "branch_id column does not exist" AS message');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 3: Set all existing users' branch_id to NULL (warehouse users don't belong to branches)
UPDATE users SET branch_id = NULL WHERE branch_id IS NOT NULL;

-- Step 4: Verify the fix
SELECT 'Fix completed! users table structure:' AS message;
SHOW CREATE TABLE users;

