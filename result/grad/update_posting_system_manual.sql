-- =====================================================
-- Manual SQL Script for Post to Branch Feature
-- Run these commands one by one or all at once
-- =====================================================

-- =====================================================
-- WAREHOUSE DATABASE
-- =====================================================

USE warehouse;

-- Step 1: Update status enum to include 'posted_to_branch'
-- (This will work even if the enum already includes it)
ALTER TABLE picking_orders 
MODIFY COLUMN status ENUM('pending','in_progress','completed','cancelled','posted_to_branch') 
DEFAULT 'pending';

-- Step 2: Add posted_at column (only if it doesn't exist)
-- Check first, then add if needed
SET @col_exists = (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.COLUMNS 
                   WHERE TABLE_SCHEMA = 'warehouse' 
                     AND TABLE_NAME = 'picking_orders' 
                     AND COLUMN_NAME = 'posted_at');

SET @sql = IF(@col_exists = 0,
    'ALTER TABLE picking_orders ADD COLUMN posted_at DATETIME NULL AFTER updated_at',
    'SELECT "posted_at column already exists - skipping" AS message');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 3: Add posted_to_branch_id column (only if it doesn't exist)
SET @col_exists = (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.COLUMNS 
                   WHERE TABLE_SCHEMA = 'warehouse' 
                     AND TABLE_NAME = 'picking_orders' 
                     AND COLUMN_NAME = 'posted_to_branch_id');

SET @sql = IF(@col_exists = 0,
    'ALTER TABLE picking_orders ADD COLUMN posted_to_branch_id INT NULL AFTER branch',
    'SELECT "posted_to_branch_id column already exists - skipping" AS message');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 4: Add indexes (only if they don't exist)
SET @idx_exists = (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.STATISTICS 
                   WHERE TABLE_SCHEMA = 'warehouse' 
                     AND TABLE_NAME = 'picking_orders' 
                     AND INDEX_NAME = 'idx_posted_status');

SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE picking_orders ADD INDEX idx_posted_status (status, posted_at)',
    'SELECT "idx_posted_status index already exists - skipping" AS message');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_exists = (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.STATISTICS 
                   WHERE TABLE_SCHEMA = 'warehouse' 
                     AND TABLE_NAME = 'picking_orders' 
                     AND INDEX_NAME = 'idx_posted_branch');

SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE picking_orders ADD INDEX idx_posted_branch (posted_to_branch_id)',
    'SELECT "idx_posted_branch index already exists - skipping" AS message');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- BRANCH SYSTEM DATABASE
-- =====================================================

USE branch_system;

-- Step 5: Update order_requests status (only if table exists)
SET @table_exists = (SELECT COUNT(*) 
                     FROM INFORMATION_SCHEMA.TABLES 
                     WHERE TABLE_SCHEMA = 'branch_system' 
                       AND TABLE_NAME = 'order_requests');

SET @sql = IF(@table_exists > 0,
    'SELECT COLUMN_TYPE INTO @current_type FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ''branch_system'' AND TABLE_NAME = ''order_requests'' AND COLUMN_NAME = ''status'' LIMIT 1',
    'SELECT "order_requests table does not exist" AS message');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Get the current status column type
SET @current_type = NULL;
SELECT COLUMN_TYPE INTO @current_type
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_SCHEMA = 'branch_system' 
  AND TABLE_NAME = 'order_requests' 
  AND COLUMN_NAME = 'status'
LIMIT 1;

-- Update status column if it exists and doesn't already include posted_to_branch
SET @sql = IF(
    @current_type IS NOT NULL AND @current_type NOT LIKE '%posted_to_branch%',
    IF(
        @current_type LIKE 'enum%',
        CONCAT('ALTER TABLE order_requests MODIFY COLUMN status ENUM(', 
               REPLACE(REPLACE(@current_type, 'enum(', ''), ')', ''),
               ', ''posted_to_branch'') DEFAULT ''pending'''),
        'ALTER TABLE order_requests MODIFY COLUMN status VARCHAR(50) DEFAULT ''pending'''
    ),
    'SELECT "Status column already updated or does not exist" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 6: Add index for posted orders (only if table and index don't exist)
SET @idx_exists = (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.STATISTICS 
                   WHERE TABLE_SCHEMA = 'branch_system' 
                     AND TABLE_NAME = 'order_requests' 
                     AND INDEX_NAME = 'idx_posted_status');

SET @sql = IF(@table_exists > 0 AND @idx_exists = 0,
    'ALTER TABLE order_requests ADD INDEX idx_posted_status (status, branch_id)',
    'SELECT "Index already exists or table does not exist" AS message');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- VERIFICATION
-- =====================================================

USE warehouse;

SELECT '=== Warehouse Database ===' AS info;
SELECT COLUMN_NAME, COLUMN_TYPE 
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND COLUMN_NAME IN ('status', 'posted_at', 'posted_to_branch_id');

USE branch_system;

SELECT '=== Branch Database ===' AS info;
SELECT COLUMN_NAME, COLUMN_TYPE 
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'branch_system'
  AND TABLE_NAME = 'order_requests'
  AND COLUMN_NAME = 'status';

