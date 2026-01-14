<?php
// Include database configuration
require_once 'config.php';

echo "<h1>Password Reset System Test</h1>";

// Check if verification_codes table exists
echo "<h2>1. Checking verification_codes table</h2>";
$result = $conn->query("SHOW TABLES LIKE 'verification_codes'");
if ($result->num_rows > 0) {
    echo "<p style='color:green'>✓ verification_codes table exists</p>";
    
    // Check table structure
    echo "<h3>Table structure:</h3>";
    echo "<pre>";
    $columns = $conn->query("DESCRIBE verification_codes");
    while ($column = $columns->fetch_assoc()) {
        echo $column['Field'] . " - " . $column['Type'] . " - " . ($column['Null'] === 'YES' ? 'Nullable' : 'Not Nullable') . "\n";
    }
    echo "</pre>";
    
    // Check if needed columns exist
    $neededColumns = ['id', 'user_id', 'code', 'expires_at', 'is_used', 'purpose'];
    $missingColumns = [];
    
    foreach ($neededColumns as $column) {
        $check = $conn->query("SHOW COLUMNS FROM verification_codes LIKE '$column'");
        if ($check->num_rows === 0) {
            $missingColumns[] = $column;
        }
    }
    
    if (empty($missingColumns)) {
        echo "<p style='color:green'>✓ All required columns exist</p>";
    } else {
        echo "<p style='color:red'>✗ Missing columns: " . implode(', ', $missingColumns) . "</p>";
        
        // Create table if missing columns
        echo "<h3>SQL to add missing columns:</h3>";
        echo "<pre>";
        foreach ($missingColumns as $column) {
            $sql = "";
            switch ($column) {
                case 'id':
                    $sql = "ALTER TABLE verification_codes ADD COLUMN id INT PRIMARY KEY AUTO_INCREMENT";
                    break;
                case 'user_id':
                    $sql = "ALTER TABLE verification_codes ADD COLUMN user_id INT NOT NULL";
                    break;
                case 'code':
                    $sql = "ALTER TABLE verification_codes ADD COLUMN code VARCHAR(10) NOT NULL";
                    break;
                case 'expires_at':
                    $sql = "ALTER TABLE verification_codes ADD COLUMN expires_at DATETIME NOT NULL";
                    break;
                case 'is_used':
                    $sql = "ALTER TABLE verification_codes ADD COLUMN is_used TINYINT(1) NOT NULL DEFAULT 0";
                    break;
                case 'purpose':
                    $sql = "ALTER TABLE verification_codes ADD COLUMN purpose VARCHAR(20) NOT NULL DEFAULT 'verification'";
                    break;
            }
            echo $sql . ";\n";
        }
        echo "</pre>";
    }
    
    // Check for existing verification codes
    echo "<h3>Recent verification codes:</h3>";
    $codes = $conn->query("SELECT id, user_id, code, purpose, expires_at, is_used FROM verification_codes ORDER BY id DESC LIMIT 5");
    if ($codes->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>User ID</th><th>Code</th><th>Purpose</th><th>Expires At</th><th>Used</th></tr>";
        while ($code = $codes->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $code['id'] . "</td>";
            echo "<td>" . $code['user_id'] . "</td>";
            echo "<td>" . $code['code'] . "</td>";
            echo "<td>" . $code['purpose'] . "</td>";
            echo "<td>" . $code['expires_at'] . "</td>";
            echo "<td>" . ($code['is_used'] ? 'Yes' : 'No') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No verification codes found</p>";
    }
} else {
    echo "<p style='color:red'>✗ verification_codes table does not exist</p>";
    
    // Create table if it doesn't exist
    echo "<h3>SQL to create table:</h3>";
    echo "<pre>";
    echo "CREATE TABLE verification_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    code VARCHAR(10) NOT NULL,
    expires_at DATETIME NOT NULL,
    is_used TINYINT(1) NOT NULL DEFAULT 0,
    purpose VARCHAR(20) NOT NULL DEFAULT 'verification',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);";
    echo "</pre>";
    
    echo "<p>Do you want to create this table now?</p>";
    echo "<form method='post'>";
    echo "<input type='hidden' name='create_table' value='1'>";
    echo "<button type='submit'>Create Table</button>";
    echo "</form>";
}

// Check for the create_table form submission
if (isset($_POST['create_table'])) {
    $createTableSQL = "CREATE TABLE verification_codes (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        code VARCHAR(10) NOT NULL,
        expires_at DATETIME NOT NULL,
        is_used TINYINT(1) NOT NULL DEFAULT 0,
        purpose VARCHAR(20) NOT NULL DEFAULT 'verification',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    if ($conn->query($createTableSQL)) {
        echo "<p style='color:green'>✓ Table created successfully!</p>";
        echo "<p>Please refresh the page to see the table details.</p>";
    } else {
        echo "<p style='color:red'>✗ Error creating table: " . $conn->error . "</p>";
    }
}

// Check users table for reset-related fields
echo "<h2>2. Checking users table</h2>";
$requiredFields = [
    ['field' => 'id', 'type' => 'int'],
    ['field' => 'email', 'type' => 'varchar'],
    ['field' => 'password', 'type' => 'varchar'],
    ['field' => 'role', 'type' => 'varchar']
];

$userTable = $conn->query("DESCRIBE users");
$userFields = [];
while ($field = $userTable->fetch_assoc()) {
    $userFields[$field['Field']] = $field['Type'];
}

foreach ($requiredFields as $rf) {
    if (!isset($userFields[$rf['field']])) {
        echo "<p style='color:red'>✗ Missing required field: " . $rf['field'] . "</p>";
    } else {
        echo "<p style='color:green'>✓ Field " . $rf['field'] . " exists with type " . $userFields[$rf['field']] . "</p>";
    }
}

// Check authentication functions in auth.php
echo "<h2>3. Checking auth.php file</h2>";
if (file_exists('auth.php')) {
    echo "<p style='color:green'>✓ auth.php file exists</p>";
    
    // Check if specific functions exist
    $authContent = file_get_contents('auth.php');
    $requiredFunctions = [
        'handleForgotPassword',
        'handlePasswordResetVerification'
    ];
    
    foreach ($requiredFunctions as $function) {
        if (strpos($authContent, "function $function") !== false) {
            echo "<p style='color:green'>✓ Function $function exists</p>";
        } else {
            echo "<p style='color:red'>✗ Function $function is missing</p>";
        }
    }
} else {
    echo "<p style='color:red'>✗ auth.php file does not exist</p>";
}

// Close connection
$conn->close();
?> 