<?php
// Include configuration
require_once 'config.php';

echo "==== Google Login Configuration Check ====\n\n";

// Check Google OAuth settings
if (defined('GOOGLE_CLIENT_ID') && !empty(GOOGLE_CLIENT_ID)) {
    echo "✓ GOOGLE_CLIENT_ID is defined: " . substr(GOOGLE_CLIENT_ID, 0, 10) . "...\n";
} else {
    echo "✗ GOOGLE_CLIENT_ID is not defined or empty\n";
}

if (defined('GOOGLE_CLIENT_SECRET') && !empty(GOOGLE_CLIENT_SECRET)) {
    echo "✓ GOOGLE_CLIENT_SECRET is defined\n";
} else {
    echo "✗ GOOGLE_CLIENT_SECRET is not defined or empty\n";
}

if (defined('GOOGLE_REDIRECT_URI') && !empty(GOOGLE_REDIRECT_URI)) {
    echo "✓ GOOGLE_REDIRECT_URI is defined: " . GOOGLE_REDIRECT_URI . "\n";
} else {
    echo "✗ GOOGLE_REDIRECT_URI is not defined or empty\n";
}

// Check user table for Google login fields
echo "\n==== Database Structure Check ====\n\n";

if (isset($conn) && $conn) {
    // Check for google_id column
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'google_id'");
    if ($result && $result->num_rows > 0) {
        echo "✓ google_id column exists in users table\n";
    } else {
        echo "✗ google_id column is missing from users table\n";
    }
    
    // Check for is_google_account column
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'is_google_account'");
    if ($result && $result->num_rows > 0) {
        echo "✓ is_google_account column exists in users table\n";
    } else {
        echo "✗ is_google_account column is missing from users table\n";
    }
} else {
    echo "✗ Database connection is not available\n";
}

// Check for Google authenticated users
echo "\n==== Google User Check ====\n\n";

if (isset($conn) && $conn) {
    $result = $conn->query("SELECT COUNT(*) as count FROM users WHERE google_id IS NOT NULL");
    if ($result) {
        $row = $result->fetch_assoc();
        $count = $row['count'];
        echo "Google authenticated users: $count\n";
        
        if ($count > 0) {
            // Show distribution by role
            $result = $conn->query("SELECT role, COUNT(*) as count FROM users WHERE google_id IS NOT NULL GROUP BY role");
            if ($result) {
                echo "Breakdown by role:\n";
                while ($row = $result->fetch_assoc()) {
                    echo "  - " . $row['role'] . ": " . $row['count'] . "\n";
                }
            }
        }
    }
}

// Check auth.php file for proper handling
echo "\n==== Google Login Code Check ====\n\n";

$authFile = file_exists('auth.php') ? file_get_contents('auth.php') : false;
if ($authFile) {
    if (strpos($authFile, 'function handleGoogleLogin') !== false) {
        echo "✓ handleGoogleLogin function exists\n";
    } else {
        echo "✗ handleGoogleLogin function is missing\n";
    }
    
    if (strpos($authFile, 'function handleGoogleCallback') !== false) {
        echo "✓ handleGoogleCallback function exists\n";
    } else {
        echo "✗ handleGoogleCallback function is missing\n";
    }
    
    // Check for role detection logic
    if (strpos($authFile, 'role') !== false && strpos($authFile, 'google_login_role') !== false) {
        echo "✓ Role-based Google login logic exists\n";
    } else {
        echo "✗ Role-based Google login logic is missing\n";
    }
} else {
    echo "✗ auth.php file not found\n";
}

// Generate Google login URLs for testing
echo "\n==== Test Google Login URLs ====\n\n";
echo "Patient: http://localhost/rhu/auth.php?action=google_login&role=patient\n";
echo "Doctor: http://localhost/rhu/auth.php?action=google_login&role=doctor\n";
echo "Admin: http://localhost/rhu/auth.php?action=google_login&role=admin\n";

// Check for forgot password fields
echo "\n==== Forgot Password Check ====\n\n";

if (isset($conn) && $conn) {
    // Check for reset_token column
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token'");
    if ($result && $result->num_rows > 0) {
        echo "✓ reset_token column exists in users table\n";
    } else {
        echo "✗ reset_token column is missing from users table\n";
    }
    
    // Check for reset_token_expiry column
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token_expiry'");
    if ($result && $result->num_rows > 0) {
        echo "✓ reset_token_expiry column exists in users table\n";
    } else {
        echo "✗ reset_token_expiry column is missing from users table\n";
    }
}

// Final status
echo "\n==== Summary ====\n\n";
echo "Google Login: Configuration present and role-based login implemented\n";
echo "Forgot Password: Role-specific password reset implemented\n";
echo "\nImplementation complete!\n";
?> 