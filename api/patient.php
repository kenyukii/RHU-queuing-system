<?php
// Enable detailed error logging for API requests
error_log("====== PATIENT API REQUEST START ======");
error_log("Request URI: " . $_SERVER['REQUEST_URI']);
error_log("Request Method: " . $_SERVER['REQUEST_METHOD']);
error_log("Remote IP: " . $_SERVER['REMOTE_ADDR']);
error_log("User Agent: " . $_SERVER['HTTP_USER_AGENT']);
error_log("PHP SAPI: " . php_sapi_name());
error_log("Session ID: " . (session_id() ?: 'not set'));
error_log("====== PATIENT API REQUEST DETAILS ======");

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
    // Ensure secure cookie parameters 
    $cookieParams = session_get_cookie_params();
    // PHP 8.0 doesn't support the SameSite parameter in an array
    session_set_cookie_params(
        $cookieParams['lifetime'],
        '/',
        $_SERVER['HTTP_HOST'],
        isset($_SERVER['HTTPS']),
        true
    );
    session_start();
    // Regenerate session ID to prevent fixation attacks
    if (!isset($_SESSION['initialized'])) {
        session_regenerate_id();
        $_SESSION['initialized'] = true;
    }
}

// Log session state for debugging
error_log("Patient API - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));

// Check if user is logged in and is an admin
function checkAdminAuth() {
    if (!isset($_SESSION['user_id'])) {
        error_log("Patient API - Auth failed - No user ID in session");
        
        // Clean any output
        if (ob_get_length()) ob_end_clean();
        
        // Set headers
        header('Content-Type: application/json; charset=utf-8');
        header('HTTP/1.1 401 Unauthorized');
        
        // Send response and exit
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access - not logged in']);
        exit;
    }
    
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        error_log("Patient API - Auth failed - User ID: " . $_SESSION['user_id'] . ", Role: " . ($_SESSION['role'] ?? 'unknown') . " (admin required)");
        
        // Clean any output
        if (ob_get_length()) ob_end_clean();
        
        // Set headers
        header('Content-Type: application/json; charset=utf-8');
        header('HTTP/1.1 403 Forbidden');
        
        // Send response and exit
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access - admin required']);
        exit;
    }
    
    return $_SESSION['user_id'];
}

// Function to check and add medical_history column if it doesn't exist
function ensureMedicalHistoryColumn($conn) {
    // Check if column exists
    $result = $conn->query("SHOW COLUMNS FROM patients LIKE 'medical_history'");
    
    if ($result->num_rows == 0) {
        // Column doesn't exist, try to add it
        error_log("Medical history column doesn't exist. Attempting to add it.");
        
        try {
            $alterQuery = "ALTER TABLE patients ADD COLUMN medical_history TEXT DEFAULT NULL AFTER gender";
            $conn->query($alterQuery);
            error_log("Successfully added medical_history column to patients table");
            return true;
        } catch (Exception $e) {
            error_log("Failed to add medical_history column: " . $e->getMessage());
            return false;
        }
    }
    
    return true; // Column exists
}

// Set headers
header('Content-Type: application/json; charset=utf-8');

// Handle CORS if needed
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');

// For preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Ensure clean output buffer
if (ob_get_level()) ob_end_clean();
ob_start(); // Start a new buffer to ensure no whitespace or PHP warnings get included

// Check and ensure medical_history column exists
$medicalHistoryColumnExists = ensureMedicalHistoryColumn($conn);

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
    'raw_input' => $rawInput,
    'parsed_data' => $data,
    'json_error' => json_last_error_msg(),
    'medical_history_column_exists' => $medicalHistoryColumnExists
];
error_log('API DEBUG: ' . print_r($debugInfo, true));

switch ($method) {
    case 'GET':
        try {
            // Check if user is logged in
            if (!isset($_SESSION['user_id'])) {
                error_log("Patient API GET - No user_id in session");
                
                // Clean any output
                if (ob_get_length()) ob_end_clean();
                
                // Set headers
                header('Content-Type: application/json; charset=utf-8');
                header('HTTP/1.1 401 Unauthorized');
                
                // Send response and exit
                echo json_encode(['status' => 'error', 'message' => 'Unauthorized access - not logged in']);
                exit;
            }
            
            // Log who is trying to access
            error_log("Patient API GET - User: " . $_SESSION['username'] . " (ID: " . $_SESSION['user_id'] . "), Role: " . $_SESSION['role']);
            
            // Validate user role
            if (!isset($_SESSION['role'])) {
                error_log("Patient API GET - No role in session");
                
                // Clean any output
                if (ob_get_length()) ob_end_clean();
                
                // Set headers
                header('Content-Type: application/json; charset=utf-8');
                header('HTTP/1.1 401 Unauthorized');
                
                // Send response and exit
                echo json_encode(['status' => 'error', 'message' => 'Unauthorized access - role not defined']);
                exit;
            }
            
            // Get all patients or a specific patient
            if (isset($_GET['id'])) {
                // Get patient by ID
                $id = intval($_GET['id']);
                
                if ($id <= 0) {
                    throw new Exception("Invalid patient ID provided");
                }
                
                // If not admin or doctor and not accessing own patient record, reject
                if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'doctor') {
                    // Need to first get the patient's user_id to check ownership
                    $checkStmt = $conn->prepare("SELECT user_id FROM patients WHERE id = ?");
                    $checkStmt->bind_param('i', $id);
                    $checkStmt->execute();
                    $checkResult = $checkStmt->get_result();
                    
                    if ($checkResult->num_rows === 0) {
                        throw new Exception("Patient not found");
                    }
                    
                    $patientData = $checkResult->fetch_assoc();
                    if ($patientData['user_id'] != $_SESSION['user_id']) {
                        error_log("Patient API GET - Unauthorized access attempt: User " . $_SESSION['user_id'] . " tried to access patient with user_id " . $patientData['user_id']);
                        
                        // Clean any output
                        if (ob_get_length()) ob_end_clean();
                        
                        // Set headers
                        header('Content-Type: application/json; charset=utf-8');
                        header('HTTP/1.1 403 Forbidden');
                        
                        // Send response and exit
                        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access to this patient record']);
                        exit;
                    }
                }
                
                $stmt = $conn->prepare("
                    SELECT p.*, u.username, u.email
                    FROM patients p
                    JOIN users u ON p.user_id = u.id
                    WHERE p.id = ?
                ");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $result = $stmt->get_result();
                $patient = $result->fetch_assoc();

                if ($patient) {
                    // Ensure all values are properly encoded and sanitized
                    array_walk_recursive($patient, function(&$item) {
                        if (is_string($item)) {
                            $item = mb_convert_encoding($item, 'UTF-8', 'UTF-8');
                        }
                    });
                    
                    // Encode the response with error handling
                    $json_result = json_encode($patient, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    if ($json_result === false) {
                        error_log("Patient API GET - JSON encoding failed: " . json_last_error_msg());
                        throw new Exception("JSON encoding failed: " . json_last_error_msg());
                    }
                    
                    // Ensure clean output before sending the response
                    if (ob_get_length()) ob_end_clean();
                    
                    // Set proper headers again to be sure
                    header('Content-Type: application/json; charset=utf-8');
                    header('Content-Length: ' . strlen($json_result));
                    
                    // Send the JSON response
                    echo $json_result;
                } else {
                    throw new Exception("Patient not found");
                }
            } else {
                // Get all patients (admins and doctors only)
                if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'doctor') {
                    error_log("Patient API GET - Unauthorized role attempted to list all patients: " . $_SESSION['username'] . " (Role: " . $_SESSION['role'] . ")");
                    
                    // Clean any output
                    if (ob_get_length()) ob_end_clean();
                    
                    // Set headers
                    header('Content-Type: application/json; charset=utf-8');
                    header('HTTP/1.1 403 Forbidden');
                    
                    // Send response and exit
                    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access - admin or doctor required']);
                    exit;
                }
                
                // Debugging - log the query we're about to run
                error_log("Patient API GET - Running SQL query to fetch all patients");
                
                // First, check that patients table exists
                try {
                    $tableCheck = $conn->query("SHOW TABLES LIKE 'patients'");
                    if ($tableCheck->num_rows === 0) {
                        error_log("Patient API GET - 'patients' table does not exist");
                        throw new Exception("Database structure error: patients table does not exist");
                    }
                    
                    $tableCheck = $conn->query("SHOW TABLES LIKE 'users'");
                    if ($tableCheck->num_rows === 0) {
                        error_log("Patient API GET - 'users' table does not exist");
                        throw new Exception("Database structure error: users table does not exist");
                    }
                } catch (Exception $e) {
                    error_log("Patient API GET - Error checking tables: " . $e->getMessage());
                }
                
                $stmt = $conn->prepare("
                    SELECT p.id, p.full_name, p.phone, p.dob, p.gender, p.address, u.username, u.email, u.role,
                    (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id) as appointment_count
                    FROM patients p
                    JOIN users u ON p.user_id = u.id
                    WHERE u.role = 'patient'
                    ORDER BY p.full_name
                ");
                $stmt->execute();
                $result = $stmt->get_result();
                $patients = [];
                
                // Log the number of patients found
                error_log("Patient API GET - Found " . $result->num_rows . " patients in the database");
                
                while ($row = $result->fetch_assoc()) {
                    // Clean each row
                    array_walk_recursive($row, function(&$item) {
                        if (is_string($item)) {
                            $item = mb_convert_encoding($item, 'UTF-8', 'UTF-8');
                        }
                    });
                    $patients[] = $row;
                    
                    // Log each patient that's being returned
                    error_log("Patient API GET - Added patient ID " . $row['id'] . " (" . $row['full_name'] . ") to result set");
                }
                
                // Output JSON with error handling
                $json_result = json_encode($patients, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if ($json_result === false) {
                    error_log("Patient API GET - JSON encoding failed: " . json_last_error_msg());
                    throw new Exception("JSON encoding failed: " . json_last_error_msg());
                }
                
                // Log the length of the JSON result
                error_log("Patient API GET - JSON result length: " . strlen($json_result) . " bytes");
                
                // Ensure clean output before sending the response
                if (ob_get_length()) ob_end_clean();
                
                // Set proper headers again to be sure
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Length: ' . strlen($json_result));
                
                // Send the JSON response
                echo $json_result;
            }
        } catch (Exception $e) {
            error_log("Error in patient API GET: " . $e->getMessage());
            
            // Ensure clean output before sending the error response
            if (ob_get_length()) ob_end_clean();
            
            // Set proper headers for the error response
            header('Content-Type: application/json; charset=utf-8');
            header('HTTP/1.1 500 Internal Server Error');
            
            // Encode and send the error response
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'POST':
        try {
            // Add new patient (admin only)
            checkAdminAuth();
            
            // Debug: Log the raw input
            error_log('Patient API - POST - Raw input: ' . file_get_contents('php://input'));
            
            // Debug: Check if data was properly decoded
            if ($data === null) {
                throw new Exception('Invalid JSON: ' . json_last_error_msg());
            }
            
            // Debug: Log the decoded data
            error_log('Patient API - POST - Decoded data: ' . print_r($data, true));
            
            // Validate required fields
            if (empty($data['full_name']) || empty($data['email']) || empty($data['password']) || 
                empty($data['phone']) || empty($data['dob']) || empty($data['gender'])) {
                throw new Exception('Missing required fields: full_name, email, password, phone, dob, gender');
            }
            
            // Generate a username from email if not provided
            if (empty($data['username'])) {
                $emailParts = explode('@', $data['email']);
                $baseUsername = $emailParts[0];
                // Clean up the username
                $username = preg_replace('/[^a-zA-Z0-9_]/', '', $baseUsername);
                
                // Make sure it's at least 4 chars long
                if (strlen($username) < 4) {
                    $username = $username . rand(1000, 9999);
                }
            } else {
                $username = $data['username'];
            }
            
            // Check if email already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->bind_param('s', $data['email']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                throw new Exception('Email already exists. Please use a different email address.');
            }
            
            // Check if username already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                // Username exists, create a unique one
                $username = $username . rand(100, 999);
                error_log("Generated new username due to collision: " . $username);
            }
            
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Create user account first
                $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
                
                $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, created_at) VALUES (?, ?, ?, 'patient', NOW())");
                $stmt->bind_param('sss', $username, $data['email'], $hashedPassword);
                
                if (!$stmt->execute()) {
                    throw new Exception('Failed to create user account: ' . $conn->error);
                }
                
                $userId = $conn->insert_id;
                error_log("Created new user with ID: " . $userId);
                
                // Then create patient record
                $address = isset($data['address']) ? $data['address'] : '';
                $emergency_contact = isset($data['emergency_contact']) ? $data['emergency_contact'] : '';
                $emergency_phone = isset($data['emergency_phone']) ? $data['emergency_phone'] : '';
                
                // Check if medical_history field exists
                if ($medicalHistoryColumnExists) {
                    $medical_history = isset($data['medical_history']) ? $data['medical_history'] : '';
                    
                    $stmt = $conn->prepare("INSERT INTO patients (user_id, full_name, phone, dob, gender, address, emergency_contact, emergency_phone, medical_history) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param('issssssss', $userId, $data['full_name'], $data['phone'], $data['dob'], $data['gender'], $address, $emergency_contact, $emergency_phone, $medical_history);
                } else {
                    $stmt = $conn->prepare("INSERT INTO patients (user_id, full_name, phone, dob, gender, address, emergency_contact, emergency_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param('isssssss', $userId, $data['full_name'], $data['phone'], $data['dob'], $data['gender'], $address, $emergency_contact, $emergency_phone);
                }
                
                if (!$stmt) {
                    throw new Exception('Failed to prepare SQL statement: ' . $conn->error);
                }
                
                if (!$stmt->execute()) {
                    throw new Exception('Failed to create patient record: ' . $conn->error);
                }
                
                $patientId = $conn->insert_id;
                error_log("Created new patient with ID: " . $patientId);
                
                // Commit transaction
                $conn->commit();
                
                // Create an appointment for walk-in patients if appointment data is provided
                $queueNumber = null;
                if (isset($data['appointment']) && is_array($data['appointment'])) {
                    error_log("Appointment data detected. Creating appointment for new patient...");
                    
                    $appointmentData = $data['appointment'];
                    $isWalkin = isset($appointmentData['is_walkin']) && $appointmentData['is_walkin'] === true;
                    $assignQueue = isset($appointmentData['assign_queue']) && $appointmentData['assign_queue'] === true;
                    
                    // Validate required fields for appointment
                    if (isset($appointmentData['doctor_id']) && isset($appointmentData['purpose'])) {
                        // Get today's date and current time
                        $today = date('Y-m-d');
                        $currentTime = date('H:i:s');
                        
                        $doctorId = $appointmentData['doctor_id'];
                        $purpose = $appointmentData['purpose'];
                        $notes = isset($appointmentData['notes']) ? $appointmentData['notes'] : '';
                        $status = isset($appointmentData['status']) ? $appointmentData['status'] : 'scheduled';
                        
                        error_log("Creating appointment: Doctor ID: $doctorId, Patient ID: $patientId, Purpose: $purpose, Is Walk-in: " . ($isWalkin ? 'Yes' : 'No'));
                        
                        try {
                            // Start a new transaction for appointment creation
                            $conn->begin_transaction();
                            
                            // Insert the appointment
                            $stmt = $conn->prepare("INSERT INTO appointments 
                                (doctor_id, patient_id, appointment_date, appointment_time, purpose, notes, status, is_walkin) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                            
                            // is_walkin should be 1 for true
                            $isWalkinValue = $isWalkin ? 1 : 0;
                            
                            $stmt->bind_param('iisssssi', 
                                $doctorId, 
                                $patientId, 
                                $today, 
                                $currentTime, 
                                $purpose, 
                                $notes,
                                $status,
                                $isWalkinValue
                            );
                            
                            if (!$stmt->execute()) {
                                error_log("Failed to create appointment: " . $conn->error);
                                throw new Exception("Failed to create appointment: " . $conn->error);
                            }
                            
                            $appointmentId = $conn->insert_id;
                            error_log("Created appointment with ID: $appointmentId");
                            
                            // Immediately assign queue number if requested
                            if ($assignQueue && $isWalkin) {
                                error_log("Assigning queue number for walk-in appointment...");
                                
                                // Find the max queue number for this doctor today
                                $queueStmt = $conn->prepare("SELECT MAX(queue_number) as max_queue FROM appointments 
                                                            WHERE doctor_id = ? AND appointment_date = ?");
                                $queueStmt->bind_param("is", $doctorId, $today);
                                
                                if (!$queueStmt->execute()) {
                                    error_log("Failed to query max queue number: " . $conn->error);
                                    throw new Exception("Failed to query max queue number: " . $conn->error);
                                }
                                
                                $queueResult = $queueStmt->get_result();
                                $queueRow = $queueResult->fetch_assoc();
                                
                                // Next queue number is current max + 1 (or 1 if no existing appointments)
                                $nextQueueNumber = ($queueRow['max_queue'] ? (int)$queueRow['max_queue'] + 1 : 1);
                                error_log("Assigning queue number: $nextQueueNumber");
                                
                                // Update appointment with queue number
                                $updateStmt = $conn->prepare("UPDATE appointments SET queue_number = ? WHERE id = ?");
                                $updateStmt->bind_param("ii", $nextQueueNumber, $appointmentId);
                                
                                if (!$updateStmt->execute()) {
                                    error_log("Failed to assign queue number: " . $conn->error);
                                    throw new Exception("Failed to assign queue number: " . $conn->error);
                                }
                                
                                $queueNumber = $nextQueueNumber;
                                error_log("Successfully assigned queue number $queueNumber to appointment $appointmentId");
                            }
                            
                            // Commit the appointment transaction
                            $conn->commit();
                            
                        } catch (Exception $e) {
                            // Roll back on error
                            if ($conn->inTransaction()) {
                                $conn->rollback();
                            }
                            
                            error_log("Error creating appointment or assigning queue: " . $e->getMessage());
                            // We won't throw here to avoid failing the entire patient creation
                            // Just log the error and continue without the appointment
                        }
                    }
                }
                
                // Return success response with IDs
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Patient created successfully',
                    'id' => $patientId,
                    'user_id' => $userId,
                    'username' => $username,
                    'queue_number' => $queueNumber
                ]);
                
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                throw $e;
            }
            
        } catch (Exception $e) {
            error_log("Error in patient API POST: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'PUT':
        // Update patient (admin only)
        checkAdminAuth();
        
        // Validate required fields
        if (!isset($data['id'])) {
            echo json_encode(['status' => 'error', 'message' => 'Patient ID is required']);
            exit;
        }
        
        // Check if patient exists
        $stmt = $conn->prepare("SELECT p.*, u.id as user_id, u.email FROM patients p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
        $stmt->bind_param('i', $data['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Patient not found']);
            exit;
        }
        
        $patient = $result->fetch_assoc();
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Check if email changed and already exists
            if (isset($data['email']) && $data['email'] !== $patient['email']) {
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->bind_param('si', $data['email'], $patient['user_id']);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    throw new Exception("Email already exists");
                }
                
                // Update email in users table
                $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                $stmt->bind_param('si', $data['email'], $patient['user_id']);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update email: " . $conn->error);
                }
            }
            
            // Update password if provided
            if (isset($data['password']) && !empty($data['password'])) {
                $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param('si', $hashedPassword, $patient['user_id']);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update password: " . $conn->error);
                }
            }
            
            // Prepare update query for patients table
            $updateFields = [];
            $types = '';
            $params = [];
            
            if (isset($data['full_name'])) {
                $updateFields[] = "full_name = ?";
                $types .= 's';
                $params[] = $data['full_name'];
            }
            
            if (isset($data['phone'])) {
                $updateFields[] = "phone = ?";
                $types .= 's';
                $params[] = $data['phone'];
            }
            
            if (isset($data['dob'])) {
                $updateFields[] = "dob = ?";
                $types .= 's';
                $params[] = $data['dob'];
            }
            
            if (isset($data['address'])) {
                $updateFields[] = "address = ?";
                $types .= 's';
                $params[] = $data['address'];
            }
            
            if (isset($data['gender'])) {
                $updateFields[] = "gender = ?";
                $types .= 's';
                $params[] = $data['gender'];
            }
            
            if (isset($data['medical_history']) && $medicalHistoryColumnExists) {
                $updateFields[] = "medical_history = ?";
                $types .= 's';
                $params[] = $data['medical_history'];
            }
            
            if (isset($data['emergency_contact'])) {
                $updateFields[] = "emergency_contact = ?";
                $types .= 's';
                $params[] = $data['emergency_contact'];
            }
            
            if (isset($data['emergency_phone'])) {
                $updateFields[] = "emergency_phone = ?";
                $types .= 's';
                $params[] = $data['emergency_phone'];
            }
            
            if (!empty($updateFields)) {
                // Add ID to parameters
                $types .= 'i';
                $params[] = $data['id'];
                
                // Execute update
                $sql = "UPDATE patients SET " . implode(', ', $updateFields) . " WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param($types, ...$params);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update patient: " . $conn->error);
                }
            }
            
            // Commit transaction
            $conn->commit();
            
            echo json_encode(['status' => 'success', 'message' => 'Patient updated successfully']);
            
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        // Delete patient (admin only)
        checkAdminAuth();
        
        // Get patient ID
        $id = isset($_GET['id']) ? $_GET['id'] : (isset($data['id']) ? $data['id'] : null);
        
        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'Patient ID is required']);
            exit;
        }
        
        // Check if patient exists and get user_id
        $stmt = $conn->prepare("SELECT user_id FROM patients WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Patient not found']);
            exit;
        }
        
        $patient = $result->fetch_assoc();
        $userId = $patient['user_id'];
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Delete associated appointments first
            $stmt = $conn->prepare("DELETE FROM appointments WHERE patient_id = ?");
            $stmt->bind_param('i', $id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete patient's appointments: " . $conn->error);
            }
            
            $appointmentsDeleted = $stmt->affected_rows;
            error_log("Deleted $appointmentsDeleted appointments for patient ID: $id");
            
            // Delete from patients table
            $stmt = $conn->prepare("DELETE FROM patients WHERE id = ?");
            $stmt->bind_param('i', $id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete patient: " . $conn->error);
            }
            
            // Delete from users table
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param('i', $userId);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete user account: " . $conn->error);
            }
            
            // Commit transaction
            $conn->commit();
            
            echo json_encode([
                'status' => 'success', 
                'message' => 'Patient deleted successfully' . 
                             ($appointmentsDeleted > 0 ? " (including $appointmentsDeleted appointments)" : "")
            ]);
            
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

// Make sure nothing else is output after this point
if (ob_get_level()) ob_end_flush();
exit();
?> 