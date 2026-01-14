<?php
// Include database connection
require_once __DIR__ . '/../config/database.php';

// Handle CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized access']);
    exit;
}

// Function to check if the user has admin rights
function checkAdminAuth() {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden: Admin rights required']);
        exit;
    }
}

// Database instance
$db = new Database();

// Handle requests
$method = $_SERVER['REQUEST_METHOD'];
$request_uri = $_SERVER['REQUEST_URI'];
$path = parse_url($request_uri, PHP_URL_PATH);
$path_parts = explode('/', trim($path, '/'));
$endpoint = end($path_parts);

// Get the user ID from request URI if available
$id = null;
if (isset($_GET['id'])) {
    $id = $_GET['id'];
}

switch ($method) {
    case 'GET':
        // For 'role=admin' requests, ensure the user is an admin
        if (isset($_GET['role']) && $_GET['role'] === 'admin') {
            checkAdminAuth();
        }
        
        if ($id) {
            // Get user by ID - requires admin rights
            checkAdminAuth();
            $sql = "SELECT id, username, email, role, created_at, updated_at FROM users WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                http_response_code(200);
                echo json_encode($user);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'User not found']);
            }
        } else {
            // Get all users filtered by role if provided
            $role = isset($_GET['role']) ? $_GET['role'] : null;
            
            if ($role) {
                $sql = "SELECT id, username, email, role, created_at, updated_at FROM users WHERE role = ?";
                $stmt = $db->prepare($sql);
                $stmt->bind_param("s", $role);
            } else {
                $sql = "SELECT id, username, email, role, created_at, updated_at FROM users";
                $stmt = $db->prepare($sql);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            $users = [];
            
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }
            
            http_response_code(200);
            echo json_encode($users);
        }
        break;
        
    case 'POST':
        // Check admin authentication
        checkAdminAuth();
        
        // Create a new user
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        $required_fields = ['username', 'email', 'password', 'role'];
        foreach ($required_fields as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                http_response_code(400);
                echo json_encode(['error' => 'Missing required field: ' . $field]);
                exit;
            }
        }
        
        // Validate email format
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email format']);
            exit;
        }
        
        // Check if username or email already exists
        $sql = "SELECT id FROM users WHERE username = ? OR email = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("ss", $data['username'], $data['email']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            http_response_code(409);
            echo json_encode(['error' => 'Username or email already exists']);
            exit;
        }
        
        // Validate role
        $allowed_roles = ['admin', 'doctor', 'nurse', 'staff'];
        if (!in_array($data['role'], $allowed_roles)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid role. Allowed roles: ' . implode(', ', $allowed_roles)]);
            exit;
        }
        
        // Hash password
        $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
        
        // Insert new user
        $sql = "INSERT INTO users (username, email, password, role, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("ssss", $data['username'], $data['email'], $hashed_password, $data['role']);
        
        try {
            $db->beginTransaction();
            $stmt->execute();
            $user_id = $db->lastInsertId();
            $db->commit();
            
            http_response_code(201);
            echo json_encode([
                'id' => $user_id,
                'username' => $data['username'],
                'email' => $data['email'],
                'role' => $data['role'],
                'message' => 'User created successfully'
            ]);
        } catch (Exception $e) {
            $db->rollback();
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create user: ' . $e->getMessage()]);
        }
        break;
        
    case 'PUT':
        // Update user
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'User ID is required']);
            exit;
        }

        // Check if user exists
        $sql = "SELECT id, role FROM users WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
            exit;
        }

        $user = $result->fetch_assoc();
        
        // Check permissions - only admin can update other users
        // Users can update their own profile but not role
        if ($_SESSION['role'] !== 'admin' && $_SESSION['user_id'] != $id) {
            http_response_code(403);
            echo json_encode(['error' => 'Forbidden: You can only update your own profile']);
            exit;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        
        // Build update fields
        $updateFields = [];
        $params = [];
        $types = "";
        
        if (isset($data['username']) && !empty($data['username'])) {
            // Check if username is already taken by another user
            $sql = "SELECT id FROM users WHERE username = ? AND id != ?";
            $stmt = $db->prepare($sql);
            $stmt->bind_param("si", $data['username'], $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                http_response_code(409);
                echo json_encode(['error' => 'Username is already taken']);
                exit;
            }
            
            $updateFields[] = "username = ?";
            $params[] = $data['username'];
            $types .= "s";
        }
        
        if (isset($data['email']) && !empty($data['email'])) {
            // Validate email format
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid email format']);
                exit;
            }
            
            // Check if email is already taken by another user
            $sql = "SELECT id FROM users WHERE email = ? AND id != ?";
            $stmt = $db->prepare($sql);
            $stmt->bind_param("si", $data['email'], $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                http_response_code(409);
                echo json_encode(['error' => 'Email is already taken']);
                exit;
            }
            
            $updateFields[] = "email = ?";
            $params[] = $data['email'];
            $types .= "s";
        }
        
        if (isset($data['password']) && !empty($data['password'])) {
            $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
            $updateFields[] = "password = ?";
            $params[] = $hashed_password;
            $types .= "s";
        }
        
        // Only admin can change roles
        if (isset($data['role']) && !empty($data['role']) && $_SESSION['role'] === 'admin') {
            $allowed_roles = ['admin', 'doctor', 'nurse', 'staff'];
            if (!in_array($data['role'], $allowed_roles)) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid role. Allowed roles: ' . implode(', ', $allowed_roles)]);
                exit;
            }
            
            $updateFields[] = "role = ?";
            $params[] = $data['role'];
            $types .= "s";
        }
        
        // If no fields to update
        if (empty($updateFields)) {
            http_response_code(400);
            echo json_encode(['error' => 'No fields to update']);
            exit;
        }
        
        // Add updated_at field
        $updateFields[] = "updated_at = NOW()";
        
        // Add id parameter for WHERE clause
        $params[] = $id;
        $types .= "i";
        
        // Update user
        $sql = "UPDATE users SET " . implode(', ', $updateFields) . " WHERE id = ?";
        $stmt = $db->prepare($sql);
        
        // Bind parameters dynamically
        $bindParams = array_merge([$stmt, $types], $params);
        call_user_func_array('mysqli_stmt_bind_param', $bindParams);
        
        try {
            $db->beginTransaction();
            $stmt->execute();
            $db->commit();
            
            http_response_code(200);
            echo json_encode(['message' => 'User updated successfully']);
        } catch (Exception $e) {
            $db->rollback();
            http_response_code(500);
            echo json_encode(['error' => 'Failed to update user: ' . $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        // Check admin authentication
        checkAdminAuth();
        
        // Delete user
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'User ID is required']);
            exit;
        }
        
        // Check if user exists
        $sql = "SELECT id, role FROM users WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
            exit;
        }

        $user = $result->fetch_assoc();
        
        // Prevent deleting the last admin
        if ($user['role'] === 'admin') {
            $sql = "SELECT COUNT(*) as admin_count FROM users WHERE role = 'admin'";
            $result = $db->query($sql);
            $row = $result->fetch_assoc();
            
            if ($row['admin_count'] <= 1) {
                http_response_code(400);
                echo json_encode(['error' => 'Cannot delete the last admin user']);
                exit;
            }
        }
        
        // Check for associated doctor records
        if ($user['role'] === 'doctor') {
            $sql = "SELECT id FROM doctors WHERE user_id = ?";
            $stmt = $db->prepare($sql);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Cannot delete user with associated doctor records']);
                exit;
            }
        }
        
        // Check for appointments
        $sql = "SELECT id FROM appointments WHERE user_id = ? OR doctor_id = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("ii", $id, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Cannot delete user with associated appointments']);
            exit;
        }
        
        // Delete user
        $sql = "DELETE FROM users WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("i", $id);
        
        try {
            $db->beginTransaction();
            $stmt->execute();
            $db->commit();
            
            http_response_code(200);
            echo json_encode(['message' => 'User deleted successfully']);
        } catch (Exception $e) {
            $db->rollback();
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete user: ' . $e->getMessage()]);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;
}
?> 