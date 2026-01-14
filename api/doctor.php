<?php
// Include database connection
require_once '../config.php';

// If database connection already exists from config.php, use it
if (!isset($conn) || !$conn) {
    // Otherwise try to load the database class
    if (file_exists('../config/database.php')) {
        require_once '../config/database.php';
        $db = new Database();
        $conn = $db->getConnection();
    } else {
        // If neither is available, fail gracefully
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Database configuration not found']);
        exit;
    }
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Log session state for debugging
error_log("Doctor API - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set'));

// Check if user is an admin
function checkAdminAuth() {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
        exit;
    }
    return $_SESSION['user_id'];
}

// Check if user is a doctor updating their own profile
function checkDoctorSelfUpdate($doctorId) {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'doctor') {
        return false;
    }
    
    // Get the doctor ID for the logged-in user
    global $conn;
    $userId = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return false;
    }
    
    $doctor = $result->fetch_assoc();
    
    // Check if the doctor is updating their own profile
    return $doctor['id'] == $doctorId;
}

// Set headers
header('Content-Type: application/json; charset=utf-8');

// Handle CORS if needed
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

// For preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Ensure clean output buffer
if (ob_get_level()) ob_end_clean();

// Get HTTP method
$method = $_SERVER['REQUEST_METHOD'];

// Get request data - sanitize input
$rawInput = file_get_contents('php://input');
// Remove any BOM or invisible characters
$rawInput = preg_replace('/[\x00-\x1F\x7F\xA0]/u', '', $rawInput);
$rawInput = preg_replace('/^\xEF\xBB\xBF/', '', $rawInput); // Remove UTF-8 BOM
$data = json_decode($rawInput, true);

// Enable detailed error reporting for development
ini_set('display_errors', 0); // Disable direct error output for API
error_reporting(E_ALL);

// Debug info - log request details
$debugInfo = [
    'timestamp' => date('Y-m-d H:i:s'),
    'method' => $method,
    'uri' => $_SERVER['REQUEST_URI'],
    'query_params' => $_GET,
    'json_error' => json_last_error_msg()
];
error_log('API DEBUG DOCTOR: ' . print_r($debugInfo, true));

switch ($method) {
    case 'GET':
        try {
            // For doctor listing, we allow access without admin rights
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            
            // Get all doctors or a specific doctor
            if (isset($_GET['id'])) {
                // Get doctor by ID
                $id = $_GET['id'];
                
                // Ensure ID is a valid integer
                if (!is_numeric($id) || $id <= 0) {
                    echo json_encode([
                        'status' => 'error', 
                        'message' => 'Invalid doctor ID format', 
                        'provided_id' => $id
                    ]);
                    exit;
                }
                
                // Log the requested ID
                error_log("Looking up doctor with ID: " . $id);
                
                $stmt = $conn->prepare("
                    SELECT d.*, u.email, u.role
                    FROM doctors d
                    JOIN users u ON d.user_id = u.id
                    WHERE d.id = ?
                ");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $result = $stmt->get_result();
                $doctor = $result->fetch_assoc();
                
                if ($doctor) {
                    // Ensure all values are properly encoded and sanitized
                    array_walk_recursive($doctor, function(&$item) {
                        if (is_string($item)) {
                            $item = mb_convert_encoding($item, 'UTF-8', 'UTF-8');
                        }
                    });
                    echo json_encode($doctor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Doctor not found', 'requested_id' => $id]);
                }
            } else {
                // Get all doctors
                $stmt = $conn->prepare("
                    SELECT d.*, u.email, u.role
                    FROM doctors d
                    JOIN users u ON d.user_id = u.id
                    WHERE u.role = 'doctor'
                    ORDER BY d.full_name
                ");
                $stmt->execute();
                $result = $stmt->get_result();
                $doctors = [];
                
                while ($row = $result->fetch_assoc()) {
                    // Clean each row
                    array_walk_recursive($row, function(&$item) {
                        if (is_string($item)) {
                            $item = mb_convert_encoding($item, 'UTF-8', 'UTF-8');
                        }
                    });
                    $doctors[] = $row;
                }
                
                // Output JSON with error handling
                $json_result = json_encode($doctors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if ($json_result === false) {
                    throw new Exception("JSON encoding failed: " . json_last_error_msg());
                }
                echo $json_result;
            }
        } catch (Exception $e) {
            error_log("Error in doctor API GET: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
        }
        break;
        
    case 'POST':
        // Add new doctor (requires admin rights)
        checkAdminAuth();
        
        // Validate required fields
        if (empty($data['full_name']) || empty($data['email']) || empty($data['password']) || empty($data['specialization']) || empty($data['phone'])) {
            echo json_encode(['status' => 'error', 'message' => 'Missing required fields: full_name, email, password, specialization, phone']);
            exit;
        }
        
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param('s', $data['email']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Email already exists']);
            exit;
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Create username from full name (lowercase, remove spaces)
            $username = strtolower(str_replace(' ', '', $data['full_name']));
            
            // Check if username exists and append numbers if needed
            $baseUsername = $username;
            $counter = 1;
            
            while (true) {
                $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
                $stmt->bind_param('s', $username);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows === 0) {
                    break;
                }
                
                $username = $baseUsername . $counter;
                $counter++;
            }
            
            // Hash password
            $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
            
            // Insert into users table
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'doctor')");
            $stmt->bind_param('sss', $username, $data['email'], $hashedPassword);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to create user account: " . $conn->error);
            }
            
            $userId = $conn->insert_id;
            
            // Set optional values
            $schedule = isset($data['schedule']) ? $data['schedule'] : null;
            $experience = isset($data['experience']) ? $data['experience'] : null;
            $qualification = isset($data['qualification']) ? $data['qualification'] : null;
            
            // Insert into doctors table
            $stmt = $conn->prepare("INSERT INTO doctors (user_id, full_name, specialization, phone, schedule, experience, qualification) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('issssss', $userId, $data['full_name'], $data['specialization'], $data['phone'], $schedule, $experience, $qualification);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to create doctor record: " . $conn->error);
            }
            
            $doctorId = $conn->insert_id;
            
            // Commit transaction
            $conn->commit();
            
            echo json_encode([
                'status' => 'success', 
                'message' => 'Doctor created successfully', 
                'id' => $doctorId,
                'user_id' => $userId,
                'username' => $username
            ]);
            
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'PUT':
        // Check if this is a self-update by a doctor
        if (isset($data['action']) && $data['action'] === 'update_profile') {
            // Ensure we have a valid session
            if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'doctor') {
                echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
                exit;
            }
            
            // Get the doctor ID for the current user
            $userId = $_SESSION['user_id'];
            $stmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['status' => 'error', 'message' => 'Doctor profile not found']);
                exit;
            }
            
            $doctor = $result->fetch_assoc();
            $doctorId = $doctor['id'];
            
            // Make sure they're updating their own profile
            if ($doctorId != $data['id']) {
                echo json_encode(['status' => 'error', 'message' => 'You can only update your own profile']);
                exit;
            }
            
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // First, update username if provided
                if (isset($data['username']) && !empty($data['username'])) {
                    // Check if username already exists
                    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                    $stmt->bind_param('si', $data['username'], $userId);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($result->num_rows > 0) {
                        throw new Exception("Username already taken. Please choose another one.");
                    }
                    
                    // Update username in users table
                    $stmt = $conn->prepare("UPDATE users SET username = ? WHERE id = ?");
                    $stmt->bind_param('si', $data['username'], $userId);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to update username: " . $conn->error);
                    }
                    
                    // Update session with new username
                    $_SESSION['username'] = $data['username'];
                }
                
                // Prepare update query for doctors table
                $updateFields = [];
                $types = '';
                $params = [];
                
                if (isset($data['full_name'])) {
                    $updateFields[] = "full_name = ?";
                    $types .= 's';
                    $params[] = $data['full_name'];
                }
                
                if (isset($data['specialization'])) {
                    $updateFields[] = "specialization = ?";
                    $types .= 's';
                    $params[] = $data['specialization'];
                }
                
                if (isset($data['phone'])) {
                    $updateFields[] = "phone = ?";
                    $types .= 's';
                    $params[] = $data['phone'];
                }
                
                if (isset($data['schedule'])) {
                    $updateFields[] = "schedule = ?";
                    $types .= 's';
                    $params[] = $data['schedule'];
                }
                
                if (isset($data['experience'])) {
                    $updateFields[] = "experience = ?";
                    $types .= 's';
                    $params[] = $data['experience'];
                }
                
                if (isset($data['qualification'])) {
                    $updateFields[] = "qualification = ?";
                    $types .= 's';
                    $params[] = $data['qualification'];
                }
                
                if (!empty($updateFields)) {
                    // Add ID to parameters
                    $types .= 'i';
                    $params[] = $doctorId;
                    
                    // Execute update
                    $sql = "UPDATE doctors SET " . implode(', ', $updateFields) . " WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param($types, ...$params);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to update doctor profile: " . $conn->error);
                    }
                }
                
                // Commit transaction
                $conn->commit();
                
                echo json_encode(['status' => 'success', 'message' => 'Profile updated successfully']);
            } catch (Exception $e) {
                // Rollback on error
                $conn->rollback();
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            // Update doctor (requires admin rights)
            checkAdminAuth();
            
            // Check if doctor exists
            $stmt = $conn->prepare("SELECT d.*, u.id as user_id, u.email FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.id = ?");
            $stmt->bind_param('i', $data['id']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['status' => 'error', 'message' => 'Doctor not found']);
                exit;
            }
            
            $doctor = $result->fetch_assoc();
            
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Check if email changed and already exists
                if (isset($data['email']) && $data['email'] !== $doctor['email']) {
                    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                    $stmt->bind_param('si', $data['email'], $doctor['user_id']);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($result->num_rows > 0) {
                        throw new Exception("Email already exists");
                    }
                    
                    // Update email in users table
                    $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                    $stmt->bind_param('si', $data['email'], $doctor['user_id']);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to update email: " . $conn->error);
                    }
                }
                
                // Update password if provided
                if (isset($data['password']) && !empty($data['password'])) {
                    $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->bind_param('si', $hashedPassword, $doctor['user_id']);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to update password: " . $conn->error);
                    }
                }
                
                // Prepare update query for doctors table
                $updateFields = [];
                $types = '';
                $params = [];
                
                if (isset($data['full_name'])) {
                    $updateFields[] = "full_name = ?";
                    $types .= 's';
                    $params[] = $data['full_name'];
                }
                
                if (isset($data['specialization'])) {
                    $updateFields[] = "specialization = ?";
                    $types .= 's';
                    $params[] = $data['specialization'];
                }
                
                if (isset($data['phone'])) {
                    $updateFields[] = "phone = ?";
                    $types .= 's';
                    $params[] = $data['phone'];
                }
                
                if (isset($data['schedule'])) {
                    $updateFields[] = "schedule = ?";
                    $types .= 's';
                    $params[] = $data['schedule'];
                }
                
                if (isset($data['experience'])) {
                    $updateFields[] = "experience = ?";
                    $types .= 's';
                    $params[] = $data['experience'];
                }
                
                if (isset($data['qualification'])) {
                    $updateFields[] = "qualification = ?";
                    $types .= 's';
                    $params[] = $data['qualification'];
                }
                
                if (!empty($updateFields)) {
                    // Add ID to parameters
                    $types .= 'i';
                    $params[] = $data['id'];
                    
                    // Execute update
                    $sql = "UPDATE doctors SET " . implode(', ', $updateFields) . " WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param($types, ...$params);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to update doctor: " . $conn->error);
                    }
                }
                
                // Commit transaction
                $conn->commit();
                
                echo json_encode(['status' => 'success', 'message' => 'Doctor updated successfully']);
            } catch (Exception $e) {
                // Rollback on error
                $conn->rollback();
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            }
        }
        break;
        
    case 'DELETE':
        // Delete doctor (requires admin rights)
        checkAdminAuth();
        
        // Get doctor ID
        $id = isset($_GET['id']) ? $_GET['id'] : (isset($data['id']) ? $data['id'] : null);
        
        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'Doctor ID is required']);
            exit;
        }
        
        // Check if doctor exists and get user_id
        $stmt = $conn->prepare("SELECT user_id FROM doctors WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Doctor not found']);
            exit;
        }
        
        $doctor = $result->fetch_assoc();
        $userId = $doctor['user_id'];
        
        // Check if doctor has appointments
        $stmt = $conn->prepare("SELECT id FROM appointments WHERE doctor_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot delete doctor with existing appointments']);
            exit;
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Delete from doctors table
            $stmt = $conn->prepare("DELETE FROM doctors WHERE id = ?");
            $stmt->bind_param('i', $id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete doctor: " . $conn->error);
            }
            
            // Delete from users table
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param('i', $userId);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete user account: " . $conn->error);
            }
            
            // Commit transaction
            $conn->commit();
            
            echo json_encode(['status' => 'success', 'message' => 'Doctor deleted successfully']);
            
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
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