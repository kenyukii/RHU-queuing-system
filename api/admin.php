<?php
// Include database connection
require_once '../config/database.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and is an admin
function checkAdminAuth() {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
        exit;
    }
    return $_SESSION['user_id'];
}

// Set headers
header('Content-Type: application/json');

// Handle CORS if needed
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

// For preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Create database connection
$db = new Database();
$conn = $db->getConnection();

// Get HTTP method
$method = $_SERVER['REQUEST_METHOD'];

// Get request data
$data = json_decode(file_get_contents('php://input'), true);

// Debug info - log request details but don't display errors in output
error_log('API DEBUG ADMIN REQUEST: ' . print_r([
    'timestamp' => date('Y-m-d H:i:s'),
    'method' => $method,
    'uri' => $_SERVER['REQUEST_URI'],
    'query_params' => $_GET,
    'json_error' => json_last_error_msg()
], true));

// Disable display errors for JSON responses
ini_set('display_errors', 0);
error_reporting(E_ALL);

switch ($method) {
    case 'GET':
        // Check if we're listing all admins or getting a specific admin profile
        if (isset($_GET['action']) && $_GET['action'] === 'list_admins') {
            // List all admin users
            try {
                $user_id = checkAdminAuth(); // Verify the current user is an admin
                
                $stmt = $conn->prepare("
                    SELECT id, username, email, role, created_at
                    FROM users 
                    WHERE role = 'admin'
                    ORDER BY id ASC
                ");
                
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $result = $stmt->get_result();
                
                $admins = [];
                while ($row = $result->fetch_assoc()) {
                    // Remove sensitive data
                    unset($row['password']);
                    $admins[] = $row;
                }
                
                echo json_encode([
                    'status' => 'success',
                    'admins' => $admins
                ]);
            } catch (Exception $e) {
                error_log("Admin list error: " . $e->getMessage());
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Error loading admin users: ' . $e->getMessage()
                ]);
            }
            exit;
        } else if (isset($_GET['action']) && $_GET['action'] === 'get_profile') {
            // Get admin profile
            try {
                $user_id = checkAdminAuth();

                $stmt = $conn->prepare("
                    SELECT u.id, u.username, u.email, u.role
                    FROM users u
                    WHERE u.id = ? AND u.role = 'admin'
                ");
                
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('i', $user_id);
                
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $result = $stmt->get_result();
                $admin = $result->fetch_assoc();

                if ($admin) {
                    echo json_encode($admin);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Admin profile not found']);
                }
            } catch (Exception $e) {
                error_log("Admin profile error: " . $e->getMessage());
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Error loading admin profile: ' . $e->getMessage()
                ]);
            }
        } else {
            // Default to getting the current admin's profile
            try {
                $user_id = checkAdminAuth();

                $stmt = $conn->prepare("
                    SELECT u.id, u.username, u.email, u.role
                    FROM users u
                    WHERE u.id = ? AND u.role = 'admin'
                ");
                
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('i', $user_id);
                
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $result = $stmt->get_result();
                $admin = $result->fetch_assoc();

                if ($admin) {
                    echo json_encode($admin);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Admin profile not found']);
                }
            } catch (Exception $e) {
                error_log("Admin profile error: " . $e->getMessage());
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Error loading admin profile: ' . $e->getMessage()
                ]);
            }
        }
        break;
        
    case 'PUT':
        // Update admin profile
        try {
            $user_id = checkAdminAuth();
            
            // Validate required fields
            if (!isset($data['id']) || $data['id'] != $user_id) {
                throw new Exception("Invalid admin ID");
            }
            
            // Check if admin exists
            $stmt = $conn->prepare("SELECT id, email FROM users WHERE id = ? AND role = 'admin'");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('i', $user_id);
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Admin not found");
            }
            
            $admin = $result->fetch_assoc();
            
            // Start transaction
            $db->beginTransaction();
            
            // Check if email changed and already exists
            if (isset($data['email']) && $data['email'] !== $admin['email']) {
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('si', $data['email'], $user_id);
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    throw new Exception("Email already exists");
                }
                
                // Update email in users table
                $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('si', $data['email'], $user_id);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update email: " . $conn->error);
                }
            }
            
            // Update username if provided
            if (isset($data['username']) && !empty($data['username'])) {
                $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('si', $data['username'], $user_id);
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    throw new Exception("Username already exists");
                }
                
                $stmt = $conn->prepare("UPDATE users SET username = ? WHERE id = ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('si', $data['username'], $user_id);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update username: " . $conn->error);
                }
            }
            
            // Update password if provided
            if (isset($data['current_password']) && isset($data['new_password'])) {
                // Verify current password
                $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('i', $user_id);
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $result = $stmt->get_result();
                $user = $result->fetch_assoc();
                
                if (!password_verify($data['current_password'], $user['password'])) {
                    throw new Exception("Current password is incorrect");
                }
                
                // Hash and update new password
                $hashedPassword = password_hash($data['new_password'], PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param('si', $hashedPassword, $user_id);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update password: " . $conn->error);
                }
            }
            
            // Commit transaction
            $db->commitTransaction();
            
            echo json_encode(['status' => 'success', 'message' => 'Admin profile updated successfully']);
        } catch (Exception $e) {
            // Rollback on error
            if (isset($db) && $db->inTransaction()) {
                $db->rollbackTransaction();
            }
            error_log("Admin profile update error: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'POST':
        // Create new admin user
        try {
            $user_id = checkAdminAuth(); // Only admins can create other admins
            
            // Validate required fields
            if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
                throw new Exception("Missing required fields: username, email, password");
            }
            
            // Check if email already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('s', $data['email']);
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                throw new Exception("Email already exists");
            }
            
            // Check if username already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('s', $data['username']);
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                throw new Exception("Username already exists");
            }
            
            // Start transaction
            $db->beginTransaction();
            
            // Hash password
            $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
            
            // Insert new admin user
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'admin')");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('sss', $data['username'], $data['email'], $hashedPassword);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to create admin user: " . $conn->error);
            }
            
            $newAdminId = $conn->insert_id;
            
            // Commit transaction
            $db->commitTransaction();
            
            echo json_encode([
                'status' => 'success',
                'message' => 'Admin user created successfully',
                'id' => $newAdminId
            ]);
        } catch (Exception $e) {
            // Rollback on error
            if (isset($db) && $db->inTransaction()) {
                $db->rollbackTransaction();
            }
            error_log("Admin user creation error: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        // Delete admin user
        try {
            $user_id = checkAdminAuth(); // Only admins can delete other admins
            
            // Get admin ID to delete
            $id = isset($_GET['id']) ? $_GET['id'] : (isset($data['id']) ? $data['id'] : null);
            
            if (!$id) {
                throw new Exception("Admin ID is required");
            }
            
            // Don't allow deleting self
            if ($id == $user_id) {
                throw new Exception("You cannot delete your own account");
            }
            
            // Check if admin exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin'");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Admin user not found");
            }
            
            // Start transaction
            $db->beginTransaction();
            
            // Delete from users table
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'admin'");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('i', $id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete admin user: " . $conn->error);
            }
            
            // Commit transaction
            $db->commitTransaction();
            
            echo json_encode(['status' => 'success', 'message' => 'Admin user deleted successfully']);
        } catch (Exception $e) {
            // Rollback on error
            if (isset($db) && $db->inTransaction()) {
                $db->rollbackTransaction();
            }
            error_log("Admin user deletion error: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    default:
        echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
        break;
}

// Close connection
$conn->close();
?> 