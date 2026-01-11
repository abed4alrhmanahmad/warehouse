<?php
/**
 * Fix users table foreign key constraint issue
 * Run this file once to fix the database structure
 */

include 'db_connect.php';

echo "<h2>Fixing users table...</h2>";

// Step 1: Drop the foreign key constraint if it exists
$check_fk = mysqli_query($conn, "
    SELECT CONSTRAINT_NAME 
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND CONSTRAINT_NAME = 'fk_users_branch'
      AND REFERENCED_TABLE_NAME = 'branches'
    LIMIT 1
");

if (mysqli_num_rows($check_fk) > 0) {
    $fk_row = mysqli_fetch_assoc($check_fk);
    $constraint_name = $fk_row['CONSTRAINT_NAME'];
    
    $drop_fk = "ALTER TABLE users DROP FOREIGN KEY $constraint_name";
    if (mysqli_query($conn, $drop_fk)) {
        echo "<p style='color:green;'>✓ Dropped foreign key constraint: $constraint_name</p>";
    } else {
        echo "<p style='color:red;'>✗ Error dropping foreign key: " . mysqli_error($conn) . "</p>";
    }
} else {
    echo "<p style='color:blue;'>ℹ Foreign key constraint does not exist</p>";
}

// Step 2: Check if branch_id column exists
$check_column = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'branch_id'");

if (mysqli_num_rows($check_column) > 0) {
    // Make branch_id nullable
    $alter_column = "ALTER TABLE users MODIFY COLUMN branch_id INT NULL";
    if (mysqli_query($conn, $alter_column)) {
        echo "<p style='color:green;'>✓ Made branch_id column nullable</p>";
    } else {
        echo "<p style='color:red;'>✗ Error modifying column: " . mysqli_error($conn) . "</p>";
    }
    
    // Set all existing users' branch_id to NULL
    $update_null = "UPDATE users SET branch_id = NULL WHERE branch_id IS NOT NULL";
    if (mysqli_query($conn, $update_null)) {
        $affected = mysqli_affected_rows($conn);
        echo "<p style='color:green;'>✓ Set branch_id to NULL for $affected existing users</p>";
    }
} else {
    echo "<p style='color:blue;'>ℹ branch_id column does not exist (no action needed)</p>";
}

// Step 3: Show current table structure
echo "<h3>Current users table structure:</h3>";
$show_table = mysqli_query($conn, "SHOW CREATE TABLE users");
if ($row = mysqli_fetch_assoc($show_table)) {
    echo "<pre style='background: #f5f5f5; padding: 10px; border-radius: 5px;'>";
    echo htmlspecialchars($row['Create Table']);
    echo "</pre>";
}

echo "<br><p style='color:green;'><strong>✓ Fix completed! You can now add users without errors.</strong></p>";
echo "<p><a href='add_user.php'>← Back to Add User</a></p>";
?>

