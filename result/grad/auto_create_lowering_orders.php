<?php
// Auto-create lowering orders when low shelf quantity <= 2
// This script checks all items and creates lowering orders for items that need to be moved from high shelves to low shelves

include 'db_connect.php';

// Get all unique items from inventory (including items with 0 quantity)
// We need to check all items, not just those with quantity > 0, because an item might have 0 on low shelf but > 0 on high shelf
$items_query = "SELECT DISTINCT item_barcode FROM inventory";
$items_result = $conn->query($items_query);

$orders_created = 0;
$orders_skipped = 0;
$errors = [];

if ($items_result && $items_result->num_rows > 0) {
    while ($item_row = $items_result->fetch_assoc()) {
        $item_barcode = $item_row['item_barcode'];
        
        // Calculate total quantity on low shelves (shelf_number <= 2)
        // Only count locations that explicitly have shelf_number <= 2 (not NULL)
        // NULL shelf_number means location doesn't exist in locations table - treat as unknown/other location
        $low_shelf_query = "
            SELECT COALESCE(SUM(i.quantity), 0) as total_low_shelf
            FROM inventory i
            INNER JOIN locations loc ON i.location_code = loc.location_code
            WHERE i.item_barcode = ? 
                AND loc.shelf_number <= 2
        ";
        $low_stmt = $conn->prepare($low_shelf_query);
        $low_stmt->bind_param("s", $item_barcode);
        $low_stmt->execute();
        $low_result = $low_stmt->get_result();
        $low_row = $low_result->fetch_assoc();
        $total_low_shelf = intval($low_row['total_low_shelf'] ?? 0);
        $low_stmt->close();
        
        // If low shelf quantity <= 2, check for items in other locations
        if ($total_low_shelf <= 2) {
            // Find ALL items with quantity > 0 that are NOT in low shelf locations (shelf_number <= 2)
            // This will catch:
            // 1. Items in high shelves (shelf_number > 2)
            // 2. Items in locations not in the locations table (shelf_number IS NULL)
            // 3. Items in any location that's different from low shelf locations
            $high_shelf_query = "
                SELECT i.*, loc.shelf_number, loc.full_location_code,
                       COALESCE(z.zone_code, i.zone) as zone_code
                FROM inventory i
                LEFT JOIN locations loc ON i.location_code = loc.location_code
                LEFT JOIN zones z ON loc.zone_id = z.id OR (i.zone IS NOT NULL AND z.zone_code = i.zone)
                WHERE i.item_barcode = ? 
                    AND i.quantity > 0
                    AND (
                        -- Include high shelves: shelf_number > 2
                        (loc.shelf_number IS NOT NULL AND loc.shelf_number > 2)
                        OR
                        -- Include locations not in locations table: shelf_number IS NULL
                        (loc.shelf_number IS NULL)
                    )
                ORDER BY 
                    CASE WHEN loc.shelf_number IS NULL THEN 1 ELSE 0 END,
                    loc.shelf_number ASC,
                    i.quantity DESC
            ";
            $high_stmt = $conn->prepare($high_shelf_query);
            $high_stmt->bind_param("s", $item_barcode);
            $high_stmt->execute();
            $high_result = $high_stmt->get_result();
            
            if ($high_result->num_rows > 0) {
                // Choose the BEST location for this item (only ONE lowering order per item)
                // Priority: 1) Highest quantity, 2) Lowest shelf number (if available)
                $best_location = null;
                $best_quantity = 0;
                $best_shelf = 999;
                
                while ($high_row = $high_result->fetch_assoc()) {
                    $high_quantity = intval($high_row['quantity']);
                    $high_shelf = $high_row['shelf_number'] ?? 999;
                    
                    // Choose location with highest quantity, or if same quantity, lowest shelf
                    if ($high_quantity > $best_quantity || 
                        ($high_quantity == $best_quantity && $high_shelf < $best_shelf)) {
                        $best_location = $high_row;
                        $best_quantity = $high_quantity;
                        $best_shelf = $high_shelf;
                    }
                }
                
                // If we found a best location, create ONE lowering order for this item
                if ($best_location) {
                    $high_location = $best_location['location_code'];
                    $high_zone = $best_location['zone_code'] ?? $best_location['zone'] ?? 'A';
                    $high_full_location = $best_location['full_location_code'] ?? ($high_zone . '-' . $high_location);
                    $high_quantity = intval($best_location['quantity']);
                    
                    // Check if lowering order already exists for this item (any location)
                    $check_existing = $conn->prepare("
                        SELECT id FROM lowering_orders 
                        WHERE item_barcode = ? 
                            AND status IN ('pending', 'in_progress')
                        LIMIT 1
                    ");
                    $check_existing->bind_param("s", $item_barcode);
                    $check_existing->execute();
                    $existing_result = $check_existing->get_result();
                    
                    if ($existing_result->num_rows === 0) {
                        // Create ONE lowering order for this item from the best location
                        $create_stmt = $conn->prepare("
                            INSERT INTO lowering_orders 
                            (item_barcode, from_location_code, from_zone, from_full_location, 
                             quantity_at_source, priority, created_by)
                            VALUES (?, ?, ?, ?, ?, 1, 'System')
                        ");
                        $create_stmt->bind_param("ssssi", 
                            $item_barcode, $high_location, $high_zone, 
                            $high_full_location, $high_quantity
                        );
                        
                        if ($create_stmt->execute()) {
                            $orders_created++;
                        } else {
                            $errors[] = "Failed to create lowering order for {$item_barcode} from {$high_full_location}: " . $create_stmt->error;
                        }
                        $create_stmt->close();
                    } else {
                        $orders_skipped++;
                    }
                    $check_existing->close();
                }
            }
            $high_stmt->close();
        }
    }
}

// Debug: Check a specific item if needed (for testing)
$debug_info = [];
if (isset($_GET['debug']) && $_GET['debug'] == '1') {
    // Debug mode: check item 123 specifically
    $debug_barcode = '123';
    $debug_low_query = "
        SELECT COALESCE(SUM(i.quantity), 0) as total_low_shelf,
               GROUP_CONCAT(CONCAT(i.location_code, ':', i.quantity) SEPARATOR ', ') as low_locations
        FROM inventory i
        LEFT JOIN locations loc ON i.location_code = loc.location_code
        WHERE i.item_barcode = ? 
            AND (loc.shelf_number IS NULL OR loc.shelf_number <= 2)
    ";
    $debug_low_stmt = $conn->prepare($debug_low_query);
    $debug_low_stmt->bind_param("s", $debug_barcode);
    $debug_low_stmt->execute();
    $debug_low_result = $debug_low_stmt->get_result();
    $debug_low_row = $debug_low_result->fetch_assoc();
    $debug_info['low_shelf_total'] = $debug_low_row['total_low_shelf'] ?? 0;
    $debug_info['low_locations'] = $debug_low_row['low_locations'] ?? '';
    
    $debug_high_query = "
        SELECT i.location_code, i.quantity, loc.shelf_number
        FROM inventory i
        LEFT JOIN locations loc ON i.location_code = loc.location_code
        WHERE i.item_barcode = ? 
            AND i.quantity > 0
            AND NOT (loc.shelf_number IS NOT NULL AND loc.shelf_number <= 2)
    ";
    $debug_high_stmt = $conn->prepare($debug_high_query);
    $debug_high_stmt->bind_param("s", $debug_barcode);
    $debug_high_stmt->execute();
    $debug_high_result = $debug_high_stmt->get_result();
    $debug_high_locations = [];
    while ($debug_row = $debug_high_result->fetch_assoc()) {
        $debug_high_locations[] = $debug_row['location_code'] . ' (qty: ' . $debug_row['quantity'] . ', shelf: ' . ($debug_row['shelf_number'] ?? 'NULL') . ')';
    }
    $debug_info['high_locations'] = implode(', ', $debug_high_locations);
    $debug_low_stmt->close();
    $debug_high_stmt->close();
}

// Return results
$response = [
    'success' => true,
    'orders_created' => $orders_created,
    'orders_skipped' => $orders_skipped,
    'errors' => $errors,
    'debug' => $debug_info,
    'message' => $orders_created > 0 
        ? "Created {$orders_created} new lowering order(s) for items with low shelf quantity <= 2. " . ($orders_skipped > 0 ? "Skipped {$orders_skipped} existing order(s)." : "")
        : ($orders_skipped > 0 
            ? "No new lowering orders needed. {$orders_skipped} existing order(s) found." 
            : "No items found that need lowering orders. All items have sufficient stock on low shelves.")
];

// If called via web, output JSON; if called directly, output text
if (php_sapi_name() !== 'cli') {
    header('Content-Type: application/json');
    echo json_encode($response);
} else {
    echo "Auto-create lowering orders completed:\n";
    echo "- Orders created: {$orders_created}\n";
    echo "- Orders skipped: {$orders_skipped}\n";
    if (!empty($errors)) {
        echo "- Errors: " . count($errors) . "\n";
        foreach ($errors as $error) {
            echo "  * {$error}\n";
        }
    }
}

$conn->close();
?>
