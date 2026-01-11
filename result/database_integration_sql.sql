-- =====================================================
-- DATABASE INTEGRATION SQL SCRIPT
-- =====================================================
-- This script ensures both databases (warehouse and branch_system)
-- are properly set up for order synchronization
-- =====================================================

-- =====================================================
-- WAREHOUSE DATABASE (warehouse)
-- =====================================================

USE warehouse;

-- Ensure picking_orders table has all necessary fields
-- (This should already exist, but adding if missing)

-- Check and add branch_id column if it doesn't exist (optional, for better tracking)
-- ALTER TABLE picking_orders ADD COLUMN branch_id INT NULL AFTER branch;
-- ALTER TABLE picking_orders ADD INDEX idx_branch_id (branch_id);

-- Ensure picking_order_items table exists with all fields
-- (This should already exist)

-- =====================================================
-- BRANCH DATABASE (branch_system)
-- =====================================================

USE branch_system;

-- Ensure order_requests table exists with all necessary fields
CREATE TABLE IF NOT EXISTS order_requests (
    order_id INT PRIMARY KEY AUTO_INCREMENT,
    order_number VARCHAR(50) UNIQUE NOT NULL,
    barcode VARCHAR(100) UNIQUE NOT NULL,
    branch_id INT NOT NULL,
    requested_by INT NOT NULL,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(20) DEFAULT 'pending',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_branch (branch_id),
    INDEX idx_status (status),
    INDEX idx_barcode (barcode),
    INDEX idx_order_number (order_number),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Ensure order_request_items table exists
CREATE TABLE IF NOT EXISTS order_request_items (
    item_id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    reason TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_order (order_id),
    INDEX idx_product (product_id),
    FOREIGN KEY (order_id) REFERENCES order_requests(order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- IMPORTANT: Product mapping uses product_code = item_barcode
-- Ensure product_code is unique and matches warehouse inventory.item_barcode
-- No additional columns needed - product_code is already the mapping field

-- Ensure branches table exists
CREATE TABLE IF NOT EXISTS branches (
    branch_id INT PRIMARY KEY AUTO_INCREMENT,
    branch_name VARCHAR(200) NOT NULL,
    branch_code VARCHAR(50) UNIQUE,
    address TEXT,
    city VARCHAR(100),
    phone VARCHAR(50),
    email VARCHAR(100),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_code (branch_code),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================
-- NOTES FOR INTEGRATION
-- =====================================================
-- 
-- 1. Product Mapping:
--    - Branch products.product_code MUST match warehouse inventory.item_barcode
--    - product_code in branch system = item_barcode in warehouse system
--
-- 2. Order Flow:
--    - Branch creates order in order_requests table
--    - Order gets work_id format: "work" + order_number (e.g., "work1232")
--    - Warehouse connection automatically creates picking_order with same work_id
--    - Warehouse manager sees order in dashboard
--
-- 3. Work ID Format:
--    - Branch orders: "work1232" (no zone suffix)
--    - Warehouse internal orders: "workid-123-A" (with zone suffix)
--    - Can identify branch orders by checking: work_id LIKE 'work%' AND work_id NOT LIKE 'work%-%'
--
-- 4. Status Mapping:
--    - Branch: 'pending' -> Warehouse: 'pending'
--    - Branch: 'approved' -> Warehouse: 'in_progress'
--    - Branch: 'completed' -> Warehouse: 'completed'
--    - Branch: 'cancelled' -> Warehouse: 'cancelled'
--
-- =====================================================

