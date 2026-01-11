<?php
/**
 * Post Work Order to Branch
 * Allows warehouse manager to post a completed work order to the branch
 */

include 'db_connect.php';
include 'branch_connection.php';

header('Content-Type: application/json');

// Check if work_id is provided
if (!isset($_POST['work_id']) || empty($_POST['work_id'])) {
    echo json_encode(['success' => false, 'message' => 'Work ID is required']);
    exit;
}

$work_id = mysqli_real_escape_string($conn, $_POST['work_id']);

// Get work order details
$work_query = "SELECT * FROM picking_orders WHERE work_id = '$work_id'";
$work_result = $conn->query($work_query);

if ($work_result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Work order not found']);
    exit;
}

$work_order = $work_result->fetch_assoc();

// Check if work is completed or ready to post
if ($work_order['status'] !== 'completed' && $work_order['status'] !== 'in_progress') {
    echo json_encode(['success' => false, 'message' => 'Work order must be completed or in progress before posting']);
    exit;
}

// Get branch name
$branch_name = $work_order['branch'] ?? '';

if (empty($branch_name)) {
    echo json_encode(['success' => false, 'message' => 'Branch name not found for this work order']);
    exit;
}

// Get branch_id from branch system
$branch_conn = getBranchConnection();
if (!$branch_conn) {
    echo json_encode(['success' => false, 'message' => 'Failed to connect to branch system']);
    exit;
}

// Find branch by name
$branch_query = "SELECT branch_id, branch_name FROM branches WHERE branch_name = '" . mysqli_real_escape_string($branch_conn, $branch_name) . "' OR branch_code = '" . mysqli_real_escape_string($branch_conn, $branch_name) . "' LIMIT 1";
$branch_result = mysqli_query($branch_conn, $branch_query);

if (!$branch_result || mysqli_num_rows($branch_result) === 0) {
    echo json_encode(['success' => false, 'message' => "Branch '$branch_name' not found in branch system"]);
    exit;
}

$branch_data = mysqli_fetch_assoc($branch_result);
$branch_id = $branch_data['branch_id'];
$branch_name_found = $branch_data['branch_name'];

// Start transaction
mysqli_begin_transaction($conn);
mysqli_begin_transaction($branch_conn);

try {
    // Update warehouse picking_orders status
    // First, check if status enum includes 'posted_to_branch', if not, add it
    $check_enum = $conn->query("SHOW COLUMNS FROM picking_orders WHERE Field = 'status'");
    if ($check_enum && $row = $check_enum->fetch_assoc()) {
        $enum_values = $row['Type'];
        if (strpos($enum_values, 'posted_to_branch') === false) {
            // Add posted_to_branch to enum
            $conn->query("ALTER TABLE picking_orders MODIFY COLUMN status ENUM('pending','in_progress','completed','cancelled','posted_to_branch') DEFAULT 'pending'");
        }
    }
    
    // Add posted_at column if it doesn't exist
    $check_posted_at = $conn->query("SHOW COLUMNS FROM picking_orders LIKE 'posted_at'");
    if ($check_posted_at->num_rows == 0) {
        $conn->query("ALTER TABLE picking_orders ADD COLUMN posted_at DATETIME NULL AFTER updated_at");
    }
    
    // Add posted_to_branch_id column if it doesn't exist
    $check_branch_id = $conn->query("SHOW COLUMNS FROM picking_orders LIKE 'posted_to_branch_id'");
    if ($check_branch_id->num_rows == 0) {
        $conn->query("ALTER TABLE picking_orders ADD COLUMN posted_to_branch_id INT NULL AFTER branch");
    }
    
    // Update picking order status
    $update_query = "UPDATE picking_orders 
                     SET status = 'posted_to_branch', 
                         posted_at = NOW(),
                         posted_to_branch_id = $branch_id,
                         updated_at = NOW()
                     WHERE work_id = '$work_id'";
    
    if (!$conn->query($update_query)) {
        throw new Exception("Failed to update picking order: " . $conn->error);
    }
    
    // Get work order items
    $items_query = "SELECT poi.*, 
                           COALESCE(ad.name, ad.description, poi.item_barcode) as item_name
                    FROM picking_order_items poi
                    LEFT JOIN adddesc ad ON poi.item_barcode = ad.barcode
                    WHERE poi.work_id = '$work_id' AND poi.status = 'picked'";
    $items_result = $conn->query($items_query);
    
    // Create or update order in branch system
    // Check if order already exists in branch system (by barcode/work_id)
    $check_order = mysqli_query($branch_conn, "SELECT order_id FROM order_requests WHERE barcode = '$work_id' OR order_number = '$work_id'");
    
    if (mysqli_num_rows($check_order) > 0) {
        // Update existing order
        $existing_order = mysqli_fetch_assoc($check_order);
        $order_id = $existing_order['order_id'];
        
        $update_branch_order = "UPDATE order_requests 
                               SET status = 'posted_to_branch',
                                   updated_at = NOW()
                               WHERE order_id = $order_id";
        mysqli_query($branch_conn, $update_branch_order);
    } else {
        // Create new order record in branch system for posted works
        // This is for works created directly in warehouse (not from branch orders)
        $insert_order = "INSERT INTO order_requests 
                        (order_number, barcode, branch_id, requested_by, order_date, status, notes, created_at, updated_at)
                        VALUES (
                            '$work_id',
                            '$work_id',
                            $branch_id,
                            0,
                            NOW(),
                            'posted_to_branch',
                            'Posted from warehouse',
                            NOW(),
                            NOW()
                        )";
        
        if (!mysqli_query($branch_conn, $insert_order)) {
            throw new Exception("Failed to create order in branch system: " . mysqli_error($branch_conn));
        }
        
        $order_id = mysqli_insert_id($branch_conn);
        
        // Insert order items
        while ($item = $items_result->fetch_assoc()) {
            // Find product by item_barcode (which should match product_code)
            $product_query = "SELECT product_id FROM products WHERE product_code = '" . mysqli_real_escape_string($branch_conn, $item['item_barcode']) . "' LIMIT 1";
            $product_result = mysqli_query($branch_conn, $product_query);
            
            if ($product_result && mysqli_num_rows($product_result) > 0) {
                $product = mysqli_fetch_assoc($product_result);
                $product_id = $product['product_id'];
                
                $insert_item = "INSERT INTO order_request_items 
                               (order_id, product_id, quantity, created_at)
                               VALUES ($order_id, $product_id, " . intval($item['quantity_picked']) . ", NOW())";
                mysqli_query($branch_conn, $insert_item);
            }
        }
    }
    
    // Commit transactions
    mysqli_commit($conn);
    mysqli_commit($branch_conn);
    
    echo json_encode([
        'success' => true,
        'message' => "Work order posted successfully to branch: $branch_name_found",
        'work_id' => $work_id,
        'branch_id' => $branch_id,
        'branch_name' => $branch_name_found
    ]);
    
} catch (Exception $e) {
    // Rollback transactions
    mysqli_rollback($conn);
    mysqli_rollback($branch_conn);
    
    echo json_encode([
        'success' => false,
        'message' => 'Error posting work order: ' . $e->getMessage()
    ]);
}
?>

