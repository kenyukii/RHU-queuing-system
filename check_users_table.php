<?php
// Include database connection
require_once 'config.php';

// Check if the connection exists
if (isset($conn)) {
    echo "Connected to database successfully.\n\n";
    
    // Check users table structure
    echo "USERS TABLE STRUCTURE:\n";
    $result = $conn->query("DESCRIBE users");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "Field: " . $row['Field'] . ", Type: " . $row['Type'] . ", Null: " . $row['Null'] . "\n";
        }
    } else {
        echo "Error fetching table structure: " . $conn->error . "\n";
    }
    
    // Check if Google auth fields exist
    echo "\nCHECKING GOOGLE AUTH FIELDS:\n";
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'google_id'");
    if ($result->num_rows > 0) {
        echo "✓ google_id field exists\n";
    } else {
        echo "✗ google_id field is missing\n";
        echo "  SQL to add: ALTER TABLE users ADD COLUMN google_id VARCHAR(255) NULL AFTER role;\n";
    }
    
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'is_google_account'");
    if ($result->num_rows > 0) {
        echo "✓ is_google_account field exists\n";
    } else {
        echo "✗ is_google_account field is missing\n";
        echo "  SQL to add: ALTER TABLE users ADD COLUMN is_google_account TINYINT(1) NOT NULL DEFAULT 0 AFTER google_id;\n";
    }
    
    // Check if reset token fields exist
    echo "\nCHECKING PASSWORD RESET FIELDS:\n";
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token'");
    if ($result->num_rows > 0) {
        echo "✓ reset_token field exists\n";
    } else {
        echo "✗ reset_token field is missing\n";
        echo "  SQL to add: ALTER TABLE users ADD COLUMN reset_token VARCHAR(255) NULL AFTER password;\n";
    }
    
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token_expiry'");
    if ($result->num_rows > 0) {
        echo "✓ reset_token_expiry field exists\n";
    } else {
        echo "✗ reset_token_expiry field is missing\n";
        echo "  SQL to add: ALTER TABLE users ADD COLUMN reset_token_expiry DATETIME NULL AFTER reset_token;\n";
    }
    
    $conn->close();
} else {
    echo "Failed to connect to database.\n";
}
?> 