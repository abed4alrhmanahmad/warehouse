<?php
/**
 * Branch Database Connection Helper (for Warehouse System)
 * Connects to the branch database to get order details
 */

// Branch database configuration
define('BRANCH_DB_HOST', 'localhost');
define('BRANCH_DB_USER', 'root');
define('BRANCH_DB_PASS', '');
define('BRANCH_DB_NAME', 'branch_system');

/**
 * Get branch database connection
 * @return mysqli|null Connection object or null on failure
 */
function getBranchConnection() {
    static $branch_conn = null;
    
    if ($branch_conn === null) {
        $branch_conn = @mysqli_connect(
            BRANCH_DB_HOST,
            BRANCH_DB_USER,
            BRANCH_DB_PASS,
            BRANCH_DB_NAME
        );
        
        if (!$branch_conn) {
            error_log("Branch connection failed: " . mysqli_connect_error());
            return null;
        }
        
        mysqli_set_charset($branch_conn, 'utf8mb4');
    }
    
    return $branch_conn;
}

/**
 * Get branch order details by work_id
 * @param string $work_id Work ID (e.g., "work1232")
 * @return array|null Order details or null if not found
 */
function getBranchOrderDetails($work_id) {
    $branch_conn = getBranchConnection();
    
    if (!$branch_conn) {
        return null;
    }
    
    $work_id = mysqli_real_escape_string($branch_conn, $work_id);
    
    $query = "SELECT or.order_id, or.order_number, or.barcode, or.branch_id, or.requested_by, 
                     or.order_date, or.status, or.notes, or.created_at,
                     b.branch_name, b.branch_code,
                     u.username, u.full_name as requested_by_name,
                     COUNT(DISTINCT ori.item_id) as item_count,
                     SUM(ori.quantity) as total_quantity
              FROM order_requests or
              LEFT JOIN branches b ON or.branch_id = b.branch_id
              LEFT JOIN users u ON or.requested_by = u.user_id
              LEFT JOIN order_request_items ori ON or.order_id = ori.order_id
              WHERE or.barcode = '$work_id' OR or.order_number = '$work_id'
              GROUP BY or.order_id";
    
    $result = mysqli_query($branch_conn, $query);
    
    if ($result && $row = mysqli_fetch_assoc($result)) {
        return $row;
    }
    
    return null;
}

/**
 * Get branch order items
 * @param int $order_id Branch order ID
 * @return array Array of order items
 */
function getBranchOrderItems($order_id) {
    $branch_conn = getBranchConnection();
    
    if (!$branch_conn) {
        return [];
    }
    
    $order_id = intval($order_id);
    
    $query = "SELECT ori.item_id, ori.product_id, ori.quantity, ori.reason,
                     p.product_name, p.product_code, p.barcode, p.unit
              FROM order_request_items ori
              LEFT JOIN products p ON ori.product_id = p.product_id
              WHERE ori.order_id = $order_id
              ORDER BY ori.item_id";
    
    $result = mysqli_query($branch_conn, $query);
    $items = [];
    
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = $row;
        }
    }
    
    return $items;
}
?>

