-- =====================================================
-- Update Database for Post to Branch Feature
-- =====================================================
-- This script updates the picking_orders table to support
-- posting work orders to branches
-- =====================================================

USE warehouse;

-- Step 1: Update status enum to include 'posted_to_branch'
-- Check current enum values first
SET @enum_exists = NULL;
SELECT COUNT(*) INTO @enum_exists
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND COLUMN_NAME = 'status'
  AND COLUMN_TYPE LIKE '%posted_to_branch%';

SET @sql = IF(
    @enum_exists = 0,
    "ALTER TABLE picking_orders MODIFY COLUMN status ENUM('pending','in_progress','completed','cancelled','posted_to_branch') DEFAULT 'pending'",
    'SELECT "Status enum already includes posted_to_branch" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 2: Add posted_at column to track when order was posted
SET @column_exists = NULL;
SELECT COUNT(*) INTO @column_exists
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND COLUMN_NAME = 'posted_at';

SET @sql = IF(
    @column_exists = 0,
    'ALTER TABLE picking_orders ADD COLUMN posted_at DATETIME NULL AFTER updated_at',
    'SELECT "posted_at column already exists" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 3: Add posted_to_branch_id to link to branch system
SET @column_exists = NULL;
SELECT COUNT(*) INTO @column_exists
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND COLUMN_NAME = 'posted_to_branch_id';

SET @sql = IF(
    @column_exists = 0,
    'ALTER TABLE picking_orders ADD COLUMN posted_to_branch_id INT NULL AFTER branch',
    'SELECT "posted_to_branch_id column already exists" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 4: Add indexes for faster queries
SET @index_exists = NULL;
SELECT COUNT(*) INTO @index_exists
FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND INDEX_NAME = 'idx_posted_status';

SET @sql = IF(
    @index_exists = 0,
    'ALTER TABLE picking_orders ADD INDEX idx_posted_status (status, posted_at)',
    'SELECT "idx_posted_status index already exists" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists = NULL;
SELECT COUNT(*) INTO @index_exists
FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND INDEX_NAME = 'idx_posted_branch';

SET @sql = IF(
    @index_exists = 0,
    'ALTER TABLE picking_orders ADD INDEX idx_posted_branch (posted_to_branch_id)',
    'SELECT "idx_posted_branch index already exists" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- Branch System Updates (branch_system database)
-- =====================================================

USE branch_system;

-- Step 5: Update order_requests status to include 'posted_to_branch'
-- First check if table exists
SET @table_exists = NULL;
SELECT COUNT(*) INTO @table_exists
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA = 'branch_system'
  AND TABLE_NAME = 'order_requests';

SET @sql = IF(
    @table_exists > 0,
    'SELECT COLUMN_TYPE INTO @current_type FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ''branch_system'' AND TABLE_NAME = ''order_requests'' AND COLUMN_NAME = ''status'' LIMIT 1',
    'SELECT "order_requests table does not exist" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Now update the status column if table exists
SET @current_type = NULL;
SELECT COLUMN_TYPE INTO @current_type
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_SCHEMA = 'branch_system' 
  AND TABLE_NAME = 'order_requests' 
  AND COLUMN_NAME = 'status'
LIMIT 1;

SET @sql = IF(
    @current_type IS NOT NULL,
    IF(
        @current_type LIKE 'enum%' AND @current_type NOT LIKE '%posted_to_branch%',
        CONCAT('ALTER TABLE order_requests MODIFY COLUMN status ENUM(', 
               REPLACE(REPLACE(@current_type, 'enum(', ''), ')', ''),
               ', ''posted_to_branch'') DEFAULT ''pending'''),
        IF(
            @current_type LIKE '%posted_to_branch%',
            'SELECT "Status already includes posted_to_branch" AS message',
            'ALTER TABLE order_requests MODIFY COLUMN status VARCHAR(50) DEFAULT ''pending'''
        )
    ),
    'SELECT "order_requests.status column does not exist" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Step 6: Add index for faster queries on posted orders (if table exists)
SET @index_exists = NULL;
SELECT COUNT(*) INTO @index_exists
FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA = 'branch_system'
  AND TABLE_NAME = 'order_requests'
  AND INDEX_NAME = 'idx_posted_status';

SET @sql = IF(
    @table_exists > 0 AND @index_exists = 0,
    'ALTER TABLE order_requests ADD INDEX idx_posted_status (status, branch_id)',
    'SELECT "Index already exists or table does not exist" AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- Verification Queries
-- =====================================================

USE warehouse;

SELECT 'Warehouse picking_orders structure:' AS info;
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'warehouse'
  AND TABLE_NAME = 'picking_orders'
  AND COLUMN_NAME IN ('status', 'posted_at', 'posted_to_branch_id')
ORDER BY ORDINAL_POSITION;

USE branch_system;

SELECT 'Branch order_requests structure:' AS info;
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'branch_system'
  AND TABLE_NAME = 'order_requests'
  AND COLUMN_NAME = 'status';

-- =====================================================
-- Notes
-- =====================================================
-- 
-- After running this script:
-- 1. Warehouse manager can post completed orders to branches
-- 2. Posted orders will appear in branch receiver dashboard
-- 3. Status will show "Posted to Branch: [Branch Name]" in warehouse
-- 4. Branch receivers can see orders in "Ready for Receiving" section
--
-- =====================================================
