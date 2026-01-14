<?php
// Check database structure
try {
    $db = new mysqli('localhost', 'root', '', 'queuing_system');
    
    if ($db->connect_error) {
        die("Connection failed: " . $db->connect_error);
    }
    
    echo "Connected successfully to database.\n\n";
    
    // Check if users table exists
    $result = $db->query("SHOW TABLES LIKE 'users'");
    if ($result->num_rows > 0) {
        echo "Users table exists.\n\n";
        
        // Get columns
        echo "Columns in users table:\n";
        $result = $db->query("SHOW COLUMNS FROM users");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
            }
        } else {
            echo "Error getting columns: " . $db->error;
        }
    } else {
        echo "Users table does not exist.\n";
    }
    
    $db->close();
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage();
}
?> 