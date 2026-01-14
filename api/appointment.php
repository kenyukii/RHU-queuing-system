<?php
// Start output buffering to prevent unwanted output
ob_start();

// Disable direct output of PHP errors - we'll handle them in JSON format
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Include the configuration file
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
    // Ensure secure cookie parameters - important for AJAX cross-site calls
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params(
        $cookieParams['lifetime'],
        '/',
        $_SERVER['HTTP_HOST'],
        isset($_SERVER['HTTPS']),
        true
    );
    session_start();
    
    // Don't regenerate ID if already initialized to avoid losing session
    if (!isset($_SESSION['initialized'])) {
        session_regenerate_id(false);
        $_SESSION['initialized'] = true;
    }
}

// Enhanced session logging for debugging
error_log("Appointment API - Session Details:");
error_log("  Session ID: " . session_id());
error_log("  User ID: " . ($_SESSION['user_id'] ?? 'not set'));
error_log("  Role: " . ($_SESSION['role'] ?? 'not set')); 
error_log("  HTTP_HOST: " . $_SERVER['HTTP_HOST']);
error_log("  SCRIPT_NAME: " . $_SERVER['SCRIPT_NAME']);
error_log("  REQUEST_URI: " . $_SERVER['REQUEST_URI']);
error_log("  HTTP_REFERER: " . ($_SERVER['HTTP_REFERER'] ?? 'not set'));
error_log("  HTTP_ORIGIN: " . ($_SERVER['HTTP_ORIGIN'] ?? 'not set'));

// Check if user is logged in
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        // Rather than exiting, return a clean JSON response
        header('HTTP/1.1 401 Unauthorized');
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access - not logged in']);
        exit;
    }
    error_log("Auth check passed for user ID: " . $_SESSION['user_id'] . ", Role: " . $_SESSION['role']);
    return $_SESSION['user_id'];
}

// Check if user is an admin
function checkAdminAuth() {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
        exit;
    }
    return $_SESSION['user_id'];
}

// Helper function to properly return JSON responses
function sendJsonResponse($data) {
    // Clean any previous output
    if (ob_get_level()) ob_end_clean();
    
    // Set proper JSON headers
    header('Content-Type: application/json; charset=utf-8');
    
    // Check if data is already a JSON string
    if (is_string($data) && (json_decode($data) !== null)) {
        echo $data;
    } else {
        // Ensure numeric indices in arrays are preserved as arrays, not objects
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    
    // Ensure no more execution after response
    exit;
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

// Disable input validation for GET requests when there's no JSON data
if ($method === 'GET' && empty(file_get_contents('php://input'))) {
    $data = []; // Initialize as empty array for GET requests with no body
} else {
    // Get request data - sanitize input
    $rawInput = file_get_contents('php://input');
    // Remove any BOM or invisible characters
    $rawInput = preg_replace('/[\x00-\x1F\x7F\xA0]/u', '', $rawInput);
    $rawInput = preg_replace('/^\xEF\xBB\xBF/', '', $rawInput); // Remove UTF-8 BOM
    
    // After require_once
    error_log('Appointment API Request - Method: ' . $_SERVER['REQUEST_METHOD'] . ', Data length: ' . strlen($rawInput));
    
    // JSON decode with better error handling
    if (!empty($rawInput)) {
        try {
            $data = json_decode($rawInput, true);
    if ($data === null && $method !== 'GET') {
                $jsonError = json_last_error_msg();
                error_log('Appointment API - Invalid JSON input: ' . substr($rawInput, 0, 100) . '... Error: ' . $jsonError);
                
                // For DELETE requests, proceed with empty data if JSON is invalid
                if ($method === 'DELETE') {
                    $data = [];
                    error_log('Proceeding with empty data array for DELETE request');
                } else {
                    // For other methods, return error
                    sendJsonResponse(['status' => 'error', 'message' => 'Invalid JSON input: ' . $jsonError]);
                }
            }
        } catch (Exception $e) {
            error_log('Appointment API - Exception parsing JSON: ' . $e->getMessage());
            $data = [];
        }
    } else {
        $data = [];
    }
    
    // Additional debugging
    error_log('Appointment API - Decoded data: ' . print_r($data, true));
}

// First, check if the ENUM for status includes 'in-progress'
try {
    // First, check if the appointments table exists
    $tableCheckQuery = "SHOW TABLES LIKE 'appointments'";
    $tableResult = $conn->query($tableCheckQuery);
    
    if ($tableResult->num_rows === 0) {
        // Table doesn't exist, create it
        $createTableQuery = "CREATE TABLE IF NOT EXISTS appointments (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            patient_id INT(11) NOT NULL,
            doctor_id INT(11) NOT NULL,
            appointment_date DATE NOT NULL,
            appointment_time TIME NOT NULL,
            purpose VARCHAR(255) NOT NULL,
            status ENUM('scheduled', 'in-progress', 'completed', 'cancelled', 'no-show', 'skipped') DEFAULT 'scheduled',
            notes TEXT DEFAULT NULL,
            queue_number INT(11) DEFAULT NULL,
            timer_started_at TIMESTAMP NULL DEFAULT NULL,
            is_notified BOOLEAN DEFAULT 0,
            is_walkin BOOLEAN DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        if (!$conn->query($createTableQuery)) {
            error_log("Failed to create appointments table: " . $conn->error);
        } else {
            error_log("Successfully created appointments table");
        }
    } else {
        // Table exists, check if we need to add queue-related columns
        $columnCheckQuery = "SHOW COLUMNS FROM appointments LIKE 'queue_number'";
        $columnResult = $conn->query($columnCheckQuery);
        
        if ($columnResult->num_rows === 0) {
            // Add queue-related columns to the existing table
            $alterTableQuery = "ALTER TABLE appointments 
                ADD COLUMN queue_number INT(11) DEFAULT NULL,
                ADD COLUMN timer_started_at TIMESTAMP NULL DEFAULT NULL,
                ADD COLUMN is_notified BOOLEAN DEFAULT 0";
            
            if (!$conn->query($alterTableQuery)) {
                error_log("Failed to add queue columns to appointments table: " . $conn->error);
            } else {
                error_log("Successfully added queue columns to appointments table");
            }
        }
        
        // Check if is_walkin column exists
        $walkinCheckQuery = "SHOW COLUMNS FROM appointments LIKE 'is_walkin'";
        $walkinResult = $conn->query($walkinCheckQuery);
        
        if ($walkinResult->num_rows === 0) {
            // Add is_walkin column
            $alterWalkinQuery = "ALTER TABLE appointments ADD COLUMN is_walkin BOOLEAN DEFAULT 0";
            
            if (!$conn->query($alterWalkinQuery)) {
                error_log("Failed to add is_walkin column to appointments table: " . $conn->error);
            } else {
                error_log("Successfully added is_walkin column to appointments table");
            }
        }
        
        // Check if 'skipped' status exists in enum
        $statusCheckQuery = "SHOW COLUMNS FROM appointments LIKE 'status'";
        $statusResult = $conn->query($statusCheckQuery);
        $statusColumn = $statusResult->fetch_assoc();
        
        if ($statusColumn && strpos($statusColumn['Type'], "'skipped'") === false) {
            // Add 'skipped' to status enum
            $alterStatusQuery = "ALTER TABLE appointments 
                MODIFY COLUMN status ENUM('scheduled', 'in-progress', 'completed', 'cancelled', 'no-show', 'skipped') DEFAULT 'scheduled'";
            
            if (!$conn->query($alterStatusQuery)) {
                error_log("Failed to update status enum in appointments table: " . $conn->error);
            } else {
                error_log("Successfully updated status enum in appointments table");
            }
        }
    }
    
    // Check if the queue table exists
    $queueCheckQuery = "SHOW TABLES LIKE 'appointment_queue'";
    $queueResult = $conn->query($queueCheckQuery);
    
    if ($queueResult->num_rows === 0) {
        // Table doesn't exist, create it
        $createQueueTableQuery = "CREATE TABLE IF NOT EXISTS appointment_queue (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            doctor_id INT(11) NOT NULL,
            appointment_date DATE NOT NULL,
            current_appointment_id INT(11) DEFAULT NULL,
            next_appointment_id INT(11) DEFAULT NULL,
            skipped_appointments TEXT DEFAULT NULL,
            last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY doctor_date (doctor_id, appointment_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        if (!$conn->query($createQueueTableQuery)) {
            error_log("Failed to create appointment_queue table: " . $conn->error);
        } else {
            error_log("Successfully created appointment_queue table");
        }
    }
    
    // Check if the patients table exists
    $patientsCheckQuery = "SHOW TABLES LIKE 'patients'";
    $patientsResult = $conn->query($patientsCheckQuery);
    
    if ($patientsResult->num_rows === 0) {
        // Table doesn't exist, create it
        $createPatientsQuery = "CREATE TABLE IF NOT EXISTS patients (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT(11) NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            dob DATE NOT NULL,
            address TEXT NOT NULL,
            gender ENUM('male', 'female', 'other') NOT NULL,
            medical_history TEXT DEFAULT NULL,
            emergency_contact VARCHAR(100) DEFAULT NULL,
            emergency_phone VARCHAR(20) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        if (!$conn->query($createPatientsQuery)) {
            error_log("Failed to create patients table: " . $conn->error);
        } else {
            error_log("Successfully created patients table");
        }
    }
    
    // Check if the doctors table exists
    $doctorsCheckQuery = "SHOW TABLES LIKE 'doctors'";
    $doctorsResult = $conn->query($doctorsCheckQuery);
    
    if ($doctorsResult->num_rows === 0) {
        // Table doesn't exist, create it
        $createDoctorsQuery = "CREATE TABLE IF NOT EXISTS doctors (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT(11) NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            specialization VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            schedule TEXT DEFAULT NULL,
            experience INT(3) DEFAULT NULL,
            qualification TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        if (!$conn->query($createDoctorsQuery)) {
            error_log("Failed to create doctors table: " . $conn->error);
        } else {
            error_log("Successfully created doctors table");
        }
    }
    
    // Now check if the status ENUM has in-progress
    $statusCheckQuery = "SHOW COLUMNS FROM appointments LIKE 'status'";
    $statusResult = $conn->query($statusCheckQuery);
    $statusColumn = $statusResult->fetch_assoc();
    
    if ($statusColumn) {
        $enumValues = $statusColumn['Type'];
        error_log("Current status column type: " . $enumValues);
        
        // If 'in-progress' is not in the ENUM, add it
        if (strpos($enumValues, 'in-progress') === false) {
            error_log("Adding 'in-progress' to appointment status options");
            $alterQuery = "ALTER TABLE appointments MODIFY COLUMN status ENUM('scheduled', 'in-progress', 'completed', 'cancelled', 'no-show') DEFAULT 'scheduled'";
            if (!$conn->query($alterQuery)) {
                error_log("Failed to update status ENUM: " . $conn->error);
            } else {
                error_log("Successfully updated appointment status options");
            }
        }
    }
} catch (Exception $e) {
    error_log("Error checking/updating database schema: " . $e->getMessage());
}

// Main API route handling
switch ($method) {
    case 'GET':
        try {
        // Log this request
        error_log("GET Appointment - Request ID: " . (isset($_GET['id']) ? $_GET['id'] : 'all'));
        
            // Check authentication
            if (!isset($_SESSION['user_id'])) {
                throw new Exception("Unauthorized access - not logged in");
            }
            
            error_log("User role: " . $_SESSION['role'] . ", User ID: " . $_SESSION['user_id']);
            
        if (isset($_GET['id'])) {
                // Get specific appointment
                $id = intval($_GET['id']);
                
                if ($id <= 0) {
                    throw new Exception("Invalid appointment ID");
                }
                
                $stmt = $conn->prepare("
                    SELECT a.*, 
                           p.full_name AS patient_name, 
                           d.full_name AS doctor_name
                                      FROM appointments a
                                      LEFT JOIN patients p ON a.patient_id = p.id
                                      LEFT JOIN doctors d ON a.doctor_id = d.id
                    WHERE a.id = ?
                ");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows === 0) {
                    throw new Exception("Appointment not found");
                }
                
            $appointment = $result->fetch_assoc();

                // If not admin, check if the user owns this appointment
                if ($_SESSION['role'] !== 'admin') {
                    $patientOwns = false;
                    $doctorOwns = false;
                    
                    // Check if patient owns the appointment
                    if ($_SESSION['role'] === 'patient') {
                        $patientQuery = $conn->prepare("SELECT id FROM patients WHERE user_id = ?");
                        $patientQuery->bind_param('i', $_SESSION['user_id']);
                        $patientQuery->execute();
                        $patientResult = $patientQuery->get_result();
                        
                        if ($patientResult->num_rows > 0) {
                            $patientData = $patientResult->fetch_assoc();
                            if ($patientData['id'] == $appointment['patient_id']) {
                                $patientOwns = true;
                            }
                        }
                    }
                    
                    // Check if doctor owns the appointment
                    if ($_SESSION['role'] === 'doctor') {
                        $doctorQuery = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
                        $doctorQuery->bind_param('i', $_SESSION['user_id']);
                        $doctorQuery->execute();
                        $doctorResult = $doctorQuery->get_result();
                        
                        if ($doctorResult->num_rows > 0) {
                            $doctorData = $doctorResult->fetch_assoc();
                            if ($doctorData['id'] == $appointment['doctor_id']) {
                                $doctorOwns = true;
                            }
                        }
                    }
                    
                    if (!$patientOwns && !$doctorOwns) {
                        throw new Exception("You don't have permission to view this appointment");
                    }
                }
                
                // Sanitize data before sending
                array_walk_recursive($appointment, function(&$item) {
                    if (is_string($item)) {
                        $item = mb_convert_encoding($item, 'UTF-8', 'UTF-8');
                    }
                });
                
                sendJsonResponse($appointment);
            } else {
                // Get all appointments
                if (!isset($_GET['id'])) {
                    if ($_SESSION['role'] === 'admin') {
                        // Admin can see all appointments
                        $stmt = $conn->prepare("SELECT a.*, a.is_walkin, p.full_name AS patient_name, d.full_name AS doctor_name, d.specialization 
                          FROM appointments a
                                            JOIN patients p ON a.patient_id = p.id 
                                            JOIN doctors d ON a.doctor_id = d.id 
                                            ORDER BY a.appointment_date DESC, a.appointment_time ASC");
                    } else if ($_SESSION['role'] === 'doctor') {
                        // Doctors can only see their appointments
                        $doctorId = null;
                        
                        // Get doctor ID from user ID
                        $userStmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
                        $userStmt->bind_param("i", $_SESSION['user_id']);
                        $userStmt->execute();
                        $result = $userStmt->get_result();
                        
                        if ($result->num_rows > 0) {
                            $doctor = $result->fetch_assoc();
                            $doctorId = $doctor['id'];
                        } else {
                            echo json_encode(['status' => 'error', 'message' => 'Doctor not found']);
                    exit;
                }
                        
                        $stmt = $conn->prepare("SELECT a.*, a.is_walkin, p.full_name AS patient_name 
                          FROM appointments a
                                            JOIN patients p ON a.patient_id = p.id 
                          WHERE a.doctor_id = ?
                                            ORDER BY a.appointment_date DESC, a.appointment_time ASC");
                        $stmt->bind_param("i", $doctorId);
                    } else if ($_SESSION['role'] === 'patient') {
                        // Patients can only see their appointments
                        $patientId = null;
                        
                        // Get patient ID from user ID
                        $userStmt = $conn->prepare("SELECT id FROM patients WHERE user_id = ?");
                        $userStmt->bind_param("i", $_SESSION['user_id']);
                        $userStmt->execute();
                        $result = $userStmt->get_result();
                        
                        if ($result->num_rows > 0) {
                            $patient = $result->fetch_assoc();
                            $patientId = $patient['id'];
                        } else {
                            echo json_encode(['status' => 'error', 'message' => 'Patient not found']);
                    exit;
                }
                        
                        $stmt = $conn->prepare("SELECT a.*, a.is_walkin, d.full_name AS doctor_name, d.specialization 
                          FROM appointments a
                          JOIN doctors d ON a.doctor_id = d.id 
                          WHERE a.patient_id = ?
                          ORDER BY a.appointment_date DESC, a.appointment_time ASC");
                        $stmt->bind_param("i", $patientId);
                    }
                    
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    $appointments = [];
                    while ($row = $result->fetch_assoc()) {
                        $appointments[] = $row;
                    }
                    
                    sendJsonResponse($appointments);
                }
                // Get specific appointment by ID
                else {
                    $id = $_GET['id'];
                    $stmt = $conn->prepare("SELECT a.*, a.is_walkin, p.full_name AS patient_name, d.full_name AS doctor_name, d.specialization 
                                        FROM appointments a 
                                        JOIN patients p ON a.patient_id = p.id 
                                        JOIN doctors d ON a.doctor_id = d.id 
                                        WHERE a.id = ?");
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                $result = $stmt->get_result();
                    
                    if ($result->num_rows > 0) {
                        sendJsonResponse($result->fetch_assoc());
                    } else {
                        sendJsonResponse(['status' => 'error', 'message' => 'Appointment not found']);
                    }
                }
            }
            
            // Queue management endpoints
            if (isset($_GET['action'])) {
                $action = $_GET['action'];
                
                switch ($action) {
                    case 'queue_status':
                        // Explicitly check authentication for queue status request
                        if (!isset($_SESSION['user_id'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Unauthorized access - not logged in']);
                        }
                        
                        // Check if required parameters are provided
                        if (!isset($_GET['doctor_id']) || !isset($_GET['date'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Missing required parameters']);
                        }
                
                        $doctorId = intval($_GET['doctor_id']);
                        $date = $_GET['date'];
                        
                        // Validate doctor_id
                        if ($doctorId <= 0) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Invalid doctor ID']);
                        }
                        
                        // Validate date format
                        $dateObj = DateTime::createFromFormat('Y-m-d', $date);
                        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
                            $date = date('Y-m-d'); // Default to today if invalid
                        }
                        
                        try {
                            // Get queue status
                            $result = getQueueStatus($conn, $doctorId, $date);
                            
                            // Ensure we return a properly formatted response with empty arrays rather than nulls
                            if (!isset($result['appointments']) || !is_array($result['appointments'])) {
                                $result['appointments'] = [];
                            }
                            
                            if (!isset($result['waiting']) || !is_array($result['waiting'])) {
                                $result['waiting'] = [];
                            }
                            
                            if (!isset($result['completed']) || !is_array($result['completed'])) {
                                $result['completed'] = [];
                            }
                            
                            if (!isset($result['skipped']) || !is_array($result['skipped'])) {
                                $result['skipped'] = [];
                            }
                            
                            // Log the response for debugging
                            error_log("Queue status response: " . json_encode($result));
                            
                            sendJsonResponse($result);
                        } catch (Exception $e) {
                            error_log("Queue status error: " . $e->getMessage());
                            sendJsonResponse([
                                'status' => 'error', 
                                'message' => 'Failed to retrieve queue status: ' . $e->getMessage(),
                                'appointments' => [],
                                'current' => null,
                                'next' => null,
                                'waiting' => [],
                                'completed' => [],
                                'skipped' => [],
                                'total_count' => 0
                            ]);
                        }
                        break;
                        
                    case 'assign_queue':
                        // Allow patients, admins and doctors to assign queue numbers
                        if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'doctor' && $_SESSION['role'] !== 'patient') {
                            sendJsonResponse(['status' => 'error', 'message' => 'Unauthorized access']);
                        }
                        
                        // Check if required parameters are provided
                        if (!isset($_GET['doctor_id']) || !isset($_GET['date'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Missing required parameters']);
                        }
                        
                        $doctorId = $_GET['doctor_id'];
                        $date = $_GET['date'];
                        
                        // Assign queue numbers
                        $result = assignQueueNumbers($conn, $doctorId, $date);
                        sendJsonResponse($result);
                        break;
                        
                    case 'next_in_queue':
                        // Only admins and doctors can get next in queue
                        if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'doctor') {
                            sendJsonResponse(['status' => 'error', 'message' => 'Unauthorized access']);
                        }
                        
                        // Check if required parameters are provided
                        if (!isset($_GET['doctor_id']) || !isset($_GET['date'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Missing required parameters']);
                        }
                        
                        $doctorId = $_GET['doctor_id'];
                        $date = $_GET['date'];
                        
                        // Get next in queue
                        $result = getNextInQueue($conn, $doctorId, $date);
                        sendJsonResponse($result);
                        break;
                        
                    case 'check_timeout':
                        // Check if required parameter is provided
                        if (!isset($_GET['appointment_id'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Missing appointment_id parameter']);
                        }
                        
                        $appointmentId = $_GET['appointment_id'];
                        
                        // Check timeout
                        $result = checkAppointmentTimeout($conn, $appointmentId);
                        sendJsonResponse($result);
                        break;
                        
                    case 'add_walkin':
                        // Allow patients, admins and doctors to add walk-in patients
                        if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'doctor' && $_SESSION['role'] !== 'patient') {
                            sendJsonResponse(['status' => 'error', 'message' => 'Unauthorized access']);
                        }
                        
                        // Check if required parameters are provided
                        if (!isset($_GET['doctor_id']) || !isset($_GET['patient_id'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Missing required parameters']);
                        }
                        
                        $doctorId = $_GET['doctor_id'];
                        $patientId = $_GET['patient_id'];
                        $notes = isset($_GET['notes']) ? $_GET['notes'] : 'Walk-in patient';
                        $purpose = isset($_GET['purpose']) ? $_GET['purpose'] : 'Walk-in consultation';
                        
                        // Add walk-in patient
                        $result = addWalkInPatient($conn, $doctorId, $patientId, $purpose, $notes);
                        sendJsonResponse($result);
                        break;
                        
                    default:
                        sendJsonResponse(['status' => 'error', 'message' => 'Invalid action']);
                }
                
                exit; // Stop further execution
            }
            } catch (Exception $e) {
            error_log("Error in appointment API GET: " . $e->getMessage());
            sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'POST':
        // Add new appointment
        $user_id = checkAuth();
        $role = $_SESSION['role'];
        
        // Debug the incoming data
        error_log("POST Appointment - Data received: " . print_r($data, true));
        
        // Handle specific actions
        if (isset($data['action']) && $data['action'] === 'add_walkin') {
            // Process walk-in registration
            if (!isset($data['doctor_id']) || !isset($data['patient_id'])) {
                sendJsonResponse(['status' => 'error', 'message' => 'Missing required parameters for walk-in']);
            }
            
            $doctorId = $data['doctor_id'];
            $patientId = $data['patient_id'];
            $notes = isset($data['notes']) ? $data['notes'] : 'Walk-in patient';
            $purpose = isset($data['purpose']) ? $data['purpose'] : 'Walk-in consultation';
            
            // Add walk-in patient
            $result = addWalkInPatient($conn, $doctorId, $patientId, $purpose, $notes);
            sendJsonResponse($result);
            exit;
        }
        
        // Regular appointment booking (non-walk-in)
        // Validate required fields
        if (!isset($data['doctor_id']) || !isset($data['patient_id']) || 
            !isset($data['appointment_date']) || !isset($data['appointment_time'])) {
            sendJsonResponse(['status' => 'error', 'message' => 'Missing required fields']);
        }
        
        // Ensure doctor_id is a valid integer
        if (!is_numeric($data['doctor_id']) || (int)$data['doctor_id'] <= 0) {
            sendJsonResponse([
                'status' => 'error', 
                'message' => 'Invalid doctor ID format', 
                'provided_id' => $data['doctor_id']
            ]);
        }
        
        // Ensure patient_id is a valid integer
        if (!is_numeric($data['patient_id']) || (int)$data['patient_id'] <= 0) {
            sendJsonResponse([
                'status' => 'error', 
                'message' => 'Invalid patient ID format', 
                'provided_id' => $data['patient_id']
            ]);
        }
        
        // Log the requested IDs
        error_log("Creating appointment with doctor ID: " . $data['doctor_id'] . " and patient ID: " . $data['patient_id']);
        
        // For admin users, no need to check permissions
        // For doctors and patients, validate they can only create appointments for themselves
        if ($role === 'doctor') {
            // Get doctor ID from the user_id
            $stmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                sendJsonResponse(['status' => 'error', 'message' => 'Doctor record not found for your user account']);
            }
            
            $doctorRow = $result->fetch_assoc();
            $loggedInDoctorId = $doctorRow['id'];
            
            if ($data['doctor_id'] != $loggedInDoctorId) {
                sendJsonResponse(['status' => 'error', 'message' => 'You can only create appointments for yourself as a doctor']);
            }
        } else if ($role === 'patient') {
            // Get patient ID from the user_id
            $stmt = $conn->prepare("SELECT id FROM patients WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                sendJsonResponse(['status' => 'error', 'message' => 'Patient record not found for your user account']);
            }
            
            $patientRow = $result->fetch_assoc();
            $loggedInPatientId = $patientRow['id'];
            
            if ($data['patient_id'] != $loggedInPatientId) {
                sendJsonResponse(['status' => 'error', 'message' => 'You can only create appointments for yourself']);
            }
        }
        
        // First, check if doctor exists in doctors table
        $stmt = $conn->prepare("SELECT d.id, d.full_name, u.username 
                               FROM doctors d 
                               JOIN users u ON d.user_id = u.id 
                               WHERE d.id = ?");
        $stmt->bind_param('i', $data['doctor_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            sendJsonResponse([
                'status' => 'error', 
                'message' => 'Doctor not found with ID ' . $data['doctor_id']
            ]);
        }
        
        $doctor = $result->fetch_assoc();
        error_log("Doctor found: " . $doctor['full_name'] . " (ID: " . $doctor['id'] . ")");
        
        // Check if patient exists in patients table
        $stmt = $conn->prepare("SELECT p.id, p.full_name, u.username 
                               FROM patients p 
                               JOIN users u ON p.user_id = u.id 
                               WHERE p.id = ?");
        $stmt->bind_param('i', $data['patient_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            sendJsonResponse([
                'status' => 'error', 
                'message' => 'Patient not found with ID ' . $data['patient_id']
            ]);
        }
        
        $patient = $result->fetch_assoc();
        error_log("Patient found: " . $patient['full_name'] . " (ID: " . $patient['id'] . ")");
        
        // Check for appointment conflicts
        $datetime = $data['appointment_date'] . ' ' . $data['appointment_time'];
        $stmt = $conn->prepare("SELECT id FROM appointments 
                              WHERE doctor_id = ? 
                              AND DATE_FORMAT(CONCAT(appointment_date, ' ', appointment_time), '%Y-%m-%d %H:%i') = ?");
        $stmt->bind_param('is', $data['doctor_id'], $datetime);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            sendJsonResponse(['status' => 'error', 'message' => 'Doctor already has an appointment at this time']);
        }
        
        // Check if doctor already has 50 patients for this date
        $countQuery = "SELECT COUNT(*) as appointment_count FROM appointments 
                     WHERE doctor_id = ? AND appointment_date = ?";
        $countStmt = $conn->prepare($countQuery);
        $countStmt->bind_param('is', $data['doctor_id'], $data['appointment_date']);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $countRow = $countResult->fetch_assoc();
        
        // Maximum 50 patients per doctor per day
        if ($countRow['appointment_count'] >= 50) {
            sendJsonResponse([
                'status' => 'error', 
                'message' => 'Cannot book appointment: Doctor has reached the daily limit of 50 patients',
                'current_count' => $countRow['appointment_count']
            ]);
        }
        
        // Set default values
        $purpose = isset($data['purpose']) ? $data['purpose'] : (isset($data['reason']) ? $data['reason'] : '');
        $notes = isset($data['notes']) ? $data['notes'] : '';
        $status = isset($data['status']) ? $data['status'] : 'pending';
        
        // Check if the table has a 'reason' or 'purpose' column
        $checkColumnsQuery = "SHOW COLUMNS FROM appointments LIKE 'reason'";
        $checkResult = $conn->query($checkColumnsQuery);
        $hasReasonColumn = $checkResult->num_rows > 0;
        
        $checkPurposeQuery = "SHOW COLUMNS FROM appointments LIKE 'purpose'";
        $checkPurposeResult = $conn->query($checkPurposeQuery);
        $hasPurposeColumn = $checkPurposeResult->num_rows > 0;
        
        // Log the column check result
        error_log("Appointment API - Table has reason column: " . ($hasReasonColumn ? 'Yes' : 'No'));
        error_log("Appointment API - Table has purpose column: " . ($hasPurposeColumn ? 'Yes' : 'No'));
        
        if ($hasReasonColumn && $hasPurposeColumn) {
            // Both columns exist - use both
            $stmt = $conn->prepare("INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, reason, purpose, notes, status) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('iissssss', 
                $data['doctor_id'], 
                $data['patient_id'], 
                $data['appointment_date'], 
                $data['appointment_time'], 
                $purpose, 
                $purpose, 
                $notes, 
                $status
            );
        } else if ($hasReasonColumn) {
            // Only reason column exists
            $stmt = $conn->prepare("INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, reason, notes, status) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('iisssss', 
                $data['doctor_id'], 
                $data['patient_id'], 
                $data['appointment_date'], 
                $data['appointment_time'], 
                $purpose, 
                $notes, 
                $status
            );
        } else if ($hasPurposeColumn) {
            // Only purpose column exists
            $stmt = $conn->prepare("INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, purpose, notes, status) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('iisssss', 
                $data['doctor_id'], 
                $data['patient_id'], 
                $data['appointment_date'], 
                $data['appointment_time'], 
                $purpose, 
                $notes, 
                $status
            );
        } else {
            // Neither column exists - use only essential fields
            $stmt = $conn->prepare("INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, notes, status) 
                                  VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('iissss', 
                $data['doctor_id'], 
                $data['patient_id'], 
                $data['appointment_date'], 
                $data['appointment_time'], 
                $notes, 
                $status
            );
        }
        
        if ($stmt->execute()) {
            sendJsonResponse([
                'status' => 'success', 
                'message' => 'Appointment created successfully', 
                'id' => $conn->insert_id
            ]);
        } else {
            sendJsonResponse(['status' => 'error', 'message' => 'Failed to create appointment: ' . $conn->error]);
        }
        break;
        
    case 'PUT':
        // Update existing appointment
        $user_id = checkAuth();
        
        // Check if we're updating status
        if (isset($_GET['action']) && $_GET['action'] === 'update_status') {
            // Validate required fields
            if (empty($data['id']) || empty($data['status'])) {
                sendJsonResponse(['status' => 'error', 'message' => 'Appointment ID and status are required']);
            }
            
            $appointmentId = $data['id'];
            $newStatus = $data['status'];
            
            // Validate status value
            $validStatuses = ['scheduled', 'in-progress', 'completed', 'cancelled', 'no-show', 'skipped'];
            if (!in_array($newStatus, $validStatuses)) {
                sendJsonResponse(['status' => 'error', 'message' => 'Invalid status value']);
            }
            
            try {
                $conn->begin_transaction();
                
                // First, check if appointment exists and get current status
                $stmt = $conn->prepare("SELECT status FROM appointments WHERE id = ?");
                $stmt->bind_param('i', $appointmentId);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows === 0) {
                    throw new Exception("Appointment not found");
                }
                
                $currentData = $result->fetch_assoc();
                $currentStatus = $currentData['status'];
                
                // Changing from scheduled to in-progress needs special handling
                if ($currentStatus === 'scheduled' && $newStatus === 'in-progress') {
                    // Start appointment timer
                    startAppointmentTimer($conn, $appointmentId);
                    
                    // Get the next patient in queue to notify (if any)
                    $appointmentData = getAppointmentData($conn, $appointmentId);
                    if ($appointmentData) {
                        $nextInQueue = getNextInQueue($conn, $appointmentData['doctor_id'], $appointmentData['appointment_date']);
                        if ($nextInQueue) {
                            notifyNextPatient($conn, $nextInQueue['id']);
                        }
                    }
                }
                
                // Update the appointment status
                $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE id = ?");
                $stmt->bind_param('si', $newStatus, $appointmentId);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update appointment status: " . $conn->error);
                }
                
                $conn->commit();
                
                sendJsonResponse([
                    'status' => 'success',
                    'message' => 'Appointment status updated successfully',
                    'appointment_id' => $appointmentId,
                    'new_status' => $newStatus
                ]);
                
            } catch (Exception $e) {
                $conn->rollback();
                sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()]);
            }
        }
        
        // Check if we have an ID
        if (empty($data['id'])) {
            // Check authorization
            checkAuth();
            
            // Ensure we have an ID
            if (!isset($data['id'])) {
                throw new Exception("Appointment ID is required");
            }
        }
        
        try {
            // Check authorization
            $user_id = checkAuth();
            
            $id = $data['id'];
            
            // Check if this is a queue management action
            if (isset($data['action'])) {
                switch ($data['action']) {
                    case 'start_appointment':
                        // Start the appointment, setting status to in-progress and starting the timer
                        $result = startAppointmentTimer($conn, $id);
                        sendJsonResponse($result);
                        break;
                        
                    case 'skip_patient':
                        // Skip this patient in the queue
                        $result = skipPatient($conn, $id);
                        sendJsonResponse($result);
                        break;
                        
                    case 'update_queue':
                        // Update the queue status
                        if (!isset($data['doctor_id']) || !isset($data['date'])) {
                            sendJsonResponse(['status' => 'error', 'message' => 'Missing required parameters']);
                        }
            
                        $doctorId = $data['doctor_id'];
                        $date = $data['date'];
                        
                        $result = getNextInQueue($conn, $doctorId, $date);
                        sendJsonResponse($result);
                        break;
                        
                    default:
                        sendJsonResponse(['status' => 'error', 'message' => 'Invalid queue action']);
                }
            exit;
        }
        
            // Regular appointment update
            // Validate data
            if (!isset($data['status'])) {
                throw new Exception("Status is required for updating appointments");
            }
            
            $status = $data['status'];
            
            // Prepare statement with only the status
            $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $status, $id);
            
            // If status is in-progress, start the timer as well
            if ($status === 'in-progress') {
                $stmt = $conn->prepare("UPDATE appointments SET status = ?, timer_started_at = CURRENT_TIMESTAMP WHERE id = ?");
                $stmt->bind_param("si", $status, $id);
            }
            
            $stmt->execute();
            
            if ($stmt->affected_rows > 0) {
                // Get the doctor_id and date for this appointment
                $query = "SELECT doctor_id, appointment_date, queue_number FROM appointments WHERE id = ?";
                $doctorStmt = $conn->prepare($query);
                $doctorStmt->bind_param("i", $id);
                $doctorStmt->execute();
                $result = $doctorStmt->get_result();
                
                if ($result->num_rows > 0) {
                    $appointmentData = $result->fetch_assoc();
                    
                    // If this appointment is now in-progress, update the queue
                    if ($status === 'in-progress') {
                        // Update the queue to set this as current and get next
                        getNextInQueue($conn, $appointmentData['doctor_id'], $appointmentData['appointment_date']);
                    }
                    
                    // If this appointment is now completed, shift queue numbers for remaining appointments
                    if ($status === 'completed') {
                        // Shift queue numbers for all appointments with higher queue numbers
                        shiftQueueNumbers($conn, $appointmentData['doctor_id'], $appointmentData['appointment_date'], $appointmentData['queue_number']);
                    }
                }
                
                sendJsonResponse(['status' => 'success', 'message' => 'Appointment updated successfully']);
            } else {
                sendJsonResponse(['status' => 'error', 'message' => 'No changes made']);
            }
        } catch (Exception $e) {
            error_log('Error updating appointment: ' . $e->getMessage());
            sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        // Delete appointment
        error_log("DELETE Appointment - Begin processing");
        
        try {
            // Get HTTP method and debugging info
            error_log("DELETE Appointment - Raw input: " . file_get_contents('php://input'));
            
        $user_id = checkAuth();
        $role = $_SESSION['role'];
        
        // Debug request info
            error_log("DELETE Appointment - Role: $role, User ID: $user_id");
            error_log("DELETE Appointment - GET params: " . print_r($_GET, true));
        
        // Get appointment ID
            $id = isset($_GET['id']) ? intval($_GET['id']) : (isset($data['id']) ? intval($data['id']) : null);
        
        if (!$id) {
                throw new Exception('Appointment ID is required');
        }
            
            error_log("DELETE Appointment - ID: $id");
        
        // Check if appointment exists and verify permissions
        if ($role === 'admin') {
            $stmt = $conn->prepare("SELECT id FROM appointments WHERE id = ?");
            $stmt->bind_param('i', $id);
        } elseif ($role === 'doctor') {
            // First get the doctor's ID from the doctors table
            $subQuery = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
            $subQuery->bind_param('i', $user_id);
            $subQuery->execute();
            $doctorResult = $subQuery->get_result();
            
            if ($doctorResult->num_rows === 0) {
                    throw new Exception('Doctor record not found for your user account');
            }
            
            $doctorRecord = $doctorResult->fetch_assoc();
            $doctor_id = $doctorRecord['id'];
            
            $stmt = $conn->prepare("SELECT id FROM appointments WHERE id = ? AND doctor_id = ?");
            $stmt->bind_param('ii', $id, $doctor_id);
        } else { // patient
            // First get the patient's ID from the patients table
            $subQuery = $conn->prepare("SELECT id FROM patients WHERE user_id = ?");
            $subQuery->bind_param('i', $user_id);
            $subQuery->execute();
            $patientResult = $subQuery->get_result();
            
            if ($patientResult->num_rows === 0) {
                    throw new Exception('Patient record not found for your user account');
            }
            
            $patientRecord = $patientResult->fetch_assoc();
            $patient_id = $patientRecord['id'];
            
            $stmt = $conn->prepare("SELECT id FROM appointments WHERE id = ? AND patient_id = ?");
            $stmt->bind_param('ii', $id, $patient_id);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
                throw new Exception('Appointment not found or access denied');
        }
        
        // Delete appointment
        $stmt = $conn->prepare("DELETE FROM appointments WHERE id = ?");
        $stmt->bind_param('i', $id);
        
        if ($stmt->execute()) {
                $response = ['status' => 'success', 'message' => 'Appointment deleted successfully'];
                sendJsonResponse($response);
                error_log("DELETE Appointment - Successfully deleted appointment ID: $id");
        } else {
                throw new Exception('Failed to delete appointment: ' . $conn->error);
            }
        } catch (Exception $e) {
            error_log("DELETE Appointment Error: " . $e->getMessage());
            header('Content-Type: application/json');
            sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;
        
    default:
        sendJsonResponse(['status' => 'error', 'message' => 'Method not allowed']);
        break;
}

// Queue Management Functions

/**
 * Assigns queue numbers to appointments for a specific doctor and date
 */
function assignQueueNumbers($conn, $doctorId, $appointmentDate) {
    try {
        // Check if this doctor already has 50 patients assigned for this date
        $countQuery = "SELECT COUNT(*) as appointment_count FROM appointments 
                       WHERE doctor_id = ? AND appointment_date = ?";
        $countStmt = $conn->prepare($countQuery);
        $countStmt->bind_param("is", $doctorId, $appointmentDate);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $countRow = $countResult->fetch_assoc();
        
        // If doctor already has 50 or more appointments for this date, return error
        if ($countRow['appointment_count'] >= 50) {
            return [
                'status' => 'error', 
                'message' => 'Daily limit reached: Doctor cannot accommodate more than 50 patients per day',
                'count' => $countRow['appointment_count']
            ];
        }
        
        // Get all scheduled appointments for the doctor on the given date
        // First-come-first-serve logic:
        // 1. First by role priority (if patient has role importance)
        // 2. Then by appointment creation time (first booked, first served)
        $query = "SELECT a.id, a.patient_id, p.user_id, a.created_at 
                  FROM appointments a
                  JOIN patients p ON a.patient_id = p.id
                  LEFT JOIN users u ON p.user_id = u.id
                  WHERE a.doctor_id = ? AND a.appointment_date = ? AND a.status = 'scheduled' 
                  ORDER BY 
                      CASE WHEN a.queue_number IS NULL OR a.queue_number = 0 THEN 1 ELSE 0 END, 
                      a.created_at ASC";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("is", $doctorId, $appointmentDate);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $queueNumber = 1;
            $totalAssigned = 0;
            $maxPatients = 50; // Maximum patients per doctor per day
            
            // Begin transaction
            $conn->begin_transaction();
            
            while ($appointment = $result->fetch_assoc()) {
                // Stop assigning queue numbers after reaching the maximum
                if ($queueNumber > $maxPatients) {
                    break;
                }
                
                $updateQuery = "UPDATE appointments SET queue_number = ? WHERE id = ?";
                $updateStmt = $conn->prepare($updateQuery);
                $updateStmt->bind_param("ii", $queueNumber, $appointment['id']);
                $updateStmt->execute();
                $updateStmt->close();
                
                $queueNumber++;
                $totalAssigned++;
            }
            
            // Commit transaction
            $conn->commit();
            
            return [
                'status' => 'success', 
                'message' => "Queue numbers assigned successfully. $totalAssigned appointments queued.",
                'count' => $totalAssigned,
                'remaining_slots' => max(0, $maxPatients - $countRow['appointment_count'])
            ];
        } else {
            // No appointments found, but still return success with 0 count
            return [
                'status' => 'success', 
                'message' => 'No scheduled appointments found to assign queue numbers', 
                'count' => 0,
                'remaining_slots' => $maxPatients
            ];
        }
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollback();
        }
        error_log("Error assigning queue numbers: " . $e->getMessage());
        return ['status' => 'error', 'message' => 'Failed to assign queue numbers: ' . $e->getMessage()];
    }
}

/**
 * Starts the appointment timer
 */
function startAppointmentTimer($conn, $appointmentId) {
    try {
        // Update appointment status to in-progress and set timer_started_at
        $query = "UPDATE appointments SET 
                status = 'in-progress', 
                timer_started_at = CURRENT_TIMESTAMP 
                WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $appointmentId);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            return ['status' => 'success', 'message' => 'Appointment timer started'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to start appointment timer'];
        }
    } catch (Exception $e) {
        error_log("Error starting appointment timer: " . $e->getMessage());
        return ['status' => 'error', 'message' => 'Failed to start appointment timer: ' . $e->getMessage()];
    }
}

/**
 * Gets the next patient in queue
 */
function getNextInQueue($conn, $doctorId, $appointmentDate) {
    try {
        // Find the current in-progress appointment
        $currentQuery = "SELECT id FROM appointments 
                        WHERE doctor_id = ? AND appointment_date = ? AND status = 'in-progress' 
                        LIMIT 1";
        $currentStmt = $conn->prepare($currentQuery);
        $currentStmt->bind_param("is", $doctorId, $appointmentDate);
        $currentStmt->execute();
        $currentResult = $currentStmt->get_result();
        
        $currentAppointmentId = null;
        if ($currentResult->num_rows > 0) {
            $currentAppointment = $currentResult->fetch_assoc();
            $currentAppointmentId = $currentAppointment['id'];
        }
        
        // Find the next scheduled appointment with the lowest queue number
        $nextQuery = "SELECT id FROM appointments 
                    WHERE doctor_id = ? AND appointment_date = ? AND status = 'scheduled' 
                    ORDER BY queue_number ASC 
                    LIMIT 1";
        $nextStmt = $conn->prepare($nextQuery);
        $nextStmt->bind_param("is", $doctorId, $appointmentDate);
        $nextStmt->execute();
        $nextResult = $nextStmt->get_result();
        
        $nextAppointmentId = null;
        if ($nextResult->num_rows > 0) {
            $nextAppointment = $nextResult->fetch_assoc();
            $nextAppointmentId = $nextAppointment['id'];
        }
        
        // Update or insert into appointment_queue
        $upsertQuery = "INSERT INTO appointment_queue 
                        (doctor_id, appointment_date, current_appointment_id, next_appointment_id) 
                        VALUES (?, ?, ?, ?) 
                        ON DUPLICATE KEY UPDATE 
                        current_appointment_id = VALUES(current_appointment_id), 
                        next_appointment_id = VALUES(next_appointment_id)";
        $upsertStmt = $conn->prepare($upsertQuery);
        $upsertStmt->bind_param("isis", $doctorId, $appointmentDate, $currentAppointmentId, $nextAppointmentId);
        $upsertStmt->execute();
        
        // Notify the next patient if there is one
        if ($nextAppointmentId) {
            notifyNextPatient($conn, $nextAppointmentId);
        }
        
        return [
            'status' => 'success',
            'current_appointment_id' => $currentAppointmentId,
            'next_appointment_id' => $nextAppointmentId
        ];
    } catch (Exception $e) {
        error_log("Error getting next in queue: " . $e->getMessage());
        return ['status' => 'error', 'message' => 'Failed to get next in queue: ' . $e->getMessage()];
    }
}

/**
 * Notifies the patient that they are next in queue
 */
function notifyNextPatient($conn, $appointmentId) {
    try {
        // Check if already notified
        $checkQuery = "SELECT a.is_notified, p.full_name, u.email 
                      FROM appointments a 
                      JOIN patients p ON a.patient_id = p.id 
                      JOIN users u ON p.user_id = u.id 
                      WHERE a.id = ?";
        $checkStmt = $conn->prepare($checkQuery);
        $checkStmt->bind_param("i", $appointmentId);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            
            // Only notify if not already notified
            if (!$row['is_notified']) {
                $patientName = $row['full_name'];
                $patientEmail = $row['email'];
                
                // Send email notification
                $subject = "RHU Health System - You're Next In Queue";
                $message = "Dear $patientName,\n\nYou are next in line for your appointment. Please proceed to the doctor's office. If you are not present when called, you may be skipped in the queue.\n\nRegards,\nRHU Health System";
                
                // In a production environment, use a proper email service
                // For now, we'll just log the notification
                error_log("Would send email to $patientEmail: $subject");
                
                // Try to send the email
                $emailSent = mail($patientEmail, $subject, $message);
                
                // Mark as notified regardless of email success (to prevent repeated attempts)
                $updateQuery = "UPDATE appointments SET is_notified = 1 WHERE id = ?";
                $updateStmt = $conn->prepare($updateQuery);
                $updateStmt->bind_param("i", $appointmentId);
                $updateStmt->execute();
                
                return ['status' => 'success', 'message' => 'Patient notified', 'email_sent' => $emailSent];
            } else {
                return ['status' => 'success', 'message' => 'Patient already notified'];
            }
        } else {
            return ['status' => 'error', 'message' => 'Appointment not found'];
        }
    } catch (Exception $e) {
        error_log("Error notifying patient: " . $e->getMessage());
        return ['status' => 'error', 'message' => 'Failed to notify patient: ' . $e->getMessage()];
    }
}

/**
 * Skips a patient in the queue
 */
function skipPatient($conn, $appointmentId) {
    try {
        // Get appointment details
        $query = "SELECT doctor_id, appointment_date, queue_number FROM appointments WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $appointmentId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $appointment = $result->fetch_assoc();
            $doctorId = $appointment['doctor_id'];
            $appointmentDate = $appointment['appointment_date'];
            $queueNumber = $appointment['queue_number'];
            
            // Update appointment status to skipped
            $updateQuery = "UPDATE appointments SET status = 'skipped' WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("i", $appointmentId);
            $updateStmt->execute();
            
            // Get the skipped appointments list
            $queueQuery = "SELECT skipped_appointments FROM appointment_queue 
                          WHERE doctor_id = ? AND appointment_date = ?";
            $queueStmt = $conn->prepare($queueQuery);
            $queueStmt->bind_param("is", $doctorId, $appointmentDate);
            $queueStmt->execute();
            $queueResult = $queueStmt->get_result();
            
            $skippedAppointments = [];
            if ($queueResult->num_rows > 0) {
                $queueRow = $queueResult->fetch_assoc();
                if ($queueRow['skipped_appointments']) {
                    $skippedAppointments = json_decode($queueRow['skipped_appointments'], true) ?: [];
                }
            }
            
            // Add current appointment to skipped list
            $skippedAppointments[] = $appointmentId;
            $skippedJson = json_encode($skippedAppointments);
            
            // Update the queue record
            $updateQueueQuery = "INSERT INTO appointment_queue 
                               (doctor_id, appointment_date, skipped_appointments) 
                               VALUES (?, ?, ?) 
                               ON DUPLICATE KEY UPDATE 
                               skipped_appointments = VALUES(skipped_appointments)";
            $updateQueueStmt = $conn->prepare($updateQueueQuery);
            $updateQueueStmt->bind_param("iss", $doctorId, $appointmentDate, $skippedJson);
            $updateQueueStmt->execute();
            
            // Shift queue numbers for appointments after the skipped one
            shiftQueueNumbers($conn, $doctorId, $appointmentDate, $queueNumber);
            
            // Get next patient
            getNextInQueue($conn, $doctorId, $appointmentDate);
            
            return ['status' => 'success', 'message' => 'Patient skipped successfully'];
        } else {
            return ['status' => 'error', 'message' => 'Appointment not found'];
        }
    } catch (Exception $e) {
        error_log("Error skipping patient: " . $e->getMessage());
        return ['status' => 'error', 'message' => 'Failed to skip patient: ' . $e->getMessage()];
    }
}

/**
 * Checks if the current appointment has timed out (30 minutes)
 */
function checkAppointmentTimeout($conn, $appointmentId) {
    try {
        $query = "SELECT timer_started_at, TIMESTAMPDIFF(MINUTE, timer_started_at, CURRENT_TIMESTAMP) as elapsed_minutes 
                 FROM appointments 
                 WHERE id = ? AND status = 'in-progress'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $appointmentId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $appointment = $result->fetch_assoc();
            $elapsedMinutes = $appointment['elapsed_minutes'];
            
            return [
                'status' => 'success',
                'elapsed_minutes' => $elapsedMinutes,
                'timed_out' => $elapsedMinutes >= 30
            ];
        } else {
            return ['status' => 'error', 'message' => 'Appointment not found or not in progress'];
        }
    } catch (Exception $e) {
        error_log("Error checking appointment timeout: " . $e->getMessage());
        return ['status' => 'error', 'message' => 'Failed to check timeout: ' . $e->getMessage()];
    }
}

/**
 * Gets the queue status for a doctor on a specific date with improved error handling
 */
function getQueueStatus($conn, $doctorId, $appointmentDate) {
    try {
        // Define maximum patients per doctor per day
        $maxPatientsPerDay = 50;
        
        // Validate input parameters
        if (!$doctorId) {
            error_log("getQueueStatus called without doctor ID");
            return [
                'status' => 'error', 
                'message' => 'Doctor ID is required for queue status',
                'appointments' => [],
                'current' => null,
                'next' => null,
                'waiting' => [],
                'completed' => [],
                'skipped' => [],
                'total_count' => 0,
                'total_waiting' => 0,
                'total_completed' => 0,
                'total_skipped' => 0,
                'max_patients' => $maxPatientsPerDay,
                'remaining_slots' => $maxPatientsPerDay,
                'estimated_wait_minutes' => 0
            ];
        }
        
        // Default to today's date if not provided
        if (!$appointmentDate) {
            $appointmentDate = date('Y-m-d');
            error_log("getQueueStatus called without date, defaulting to today: $appointmentDate");
        }
        
        // Count total appointments for this doctor and date
        $countQuery = "SELECT COUNT(*) as total_count FROM appointments 
                      WHERE doctor_id = ? AND appointment_date = ?";
        $countStmt = $conn->prepare($countQuery);
        $countStmt->bind_param("is", $doctorId, $appointmentDate);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $countData = $countResult->fetch_assoc();
        $totalAppointments = $countData['total_count'];
        $remainingSlots = max(0, $maxPatientsPerDay - $totalAppointments);
        
        // Get all appointments for the doctor on the given date with patient info
        $query = "SELECT a.id, a.patient_id, a.queue_number, a.status, a.purpose, a.timer_started_at, 
                TIMESTAMPDIFF(MINUTE, a.timer_started_at, CURRENT_TIMESTAMP) as elapsed_minutes,
                a.appointment_time, a.created_at, a.is_walkin, p.full_name as patient_name 
                FROM appointments a
                JOIN patients p ON a.patient_id = p.id
                WHERE a.doctor_id = ? AND a.appointment_date = ? 
                ORDER BY a.queue_number ASC, a.created_at ASC";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("is", $doctorId, $appointmentDate);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $appointments = [];
        $currentAppointment = null;
        $nextAppointment = null;
        $waitingAppointments = [];
        $completedAppointments = [];
        $skippedAppointments = [];
        $walkinAppointments = [];
        
        while ($row = $result->fetch_assoc()) {
            // IMPORTANT FIX: Always assign a queue number - use appointment ID if none exists
            if (!isset($row['queue_number']) || empty($row['queue_number']) || $row['queue_number'] === null) {
                // Update the database with a queue number
                $updateQuery = "UPDATE appointments SET queue_number = id WHERE id = ?";
                $updateStmt = $conn->prepare($updateQuery);
                $updateStmt->bind_param("i", $row['id']);
                $updateStmt->execute();
                
                // Set the queue number to be the appointment ID
                $row['queue_number'] = (int)$row['id'];
                error_log("Assigned queue number {$row['id']} to appointment {$row['id']}");
            } else {
                $row['queue_number'] = (int)$row['queue_number'];
            }
            
            // Ensure all other fields exist to avoid undefined issues
            $row['patient_name'] = isset($row['patient_name']) ? $row['patient_name'] : 'Unknown Patient';
            $row['purpose'] = isset($row['purpose']) ? $row['purpose'] : 'General Visit';
            $row['appointment_time'] = isset($row['appointment_time']) ? $row['appointment_time'] : '00:00:00';
            $row['status'] = isset($row['status']) ? $row['status'] : 'scheduled';
            $row['patient_id'] = isset($row['patient_id']) ? (int)$row['patient_id'] : 0;
            $row['is_walkin'] = isset($row['is_walkin']) ? (bool)$row['is_walkin'] : false;
            
            // Add indicator to patient name for walk-ins
            if ($row['is_walkin']) {
                $row['patient_name'] = $row['patient_name'] . ' (Walk-in)';
                $row['walkin_badge'] = '<span class="badge bg-info">Walk-in</span>';
                $walkinAppointments[] = $row;
            }
            
            // Add elapsed_minutes if timer_started_at is set
            if (isset($row['timer_started_at']) && $row['timer_started_at']) {
                $row['elapsed_minutes'] = (int)$row['elapsed_minutes'];
            } else {
                $row['elapsed_minutes'] = 0;
                $row['timer_started_at'] = null;
            }
            
            // Calculate estimated wait time based on position - 30 minutes per patient
            // This assumes the current patient has just started if no elapsed time
            if ($row['status'] === 'scheduled') {
                // Will be adjusted later once we know the current appointment
                $row['estimated_wait_minutes'] = $row['queue_number'] * 30;
            } else if ($row['status'] === 'in-progress') {
                $row['estimated_wait_minutes'] = 0;
            } else {
                $row['estimated_wait_minutes'] = 0; // Completed/skipped/etc.
            }
            
            // Skip appointments beyond the daily limit in waiting lists
            // Keep them in the appointments array for reference
            $appointments[] = $row;
            
            // Categorize by status
            switch ($row['status']) {
                case 'in-progress':
                    $currentAppointment = $row;
                    break;
                case 'scheduled':
                    // Only include in the active queue if within daily limit
                    if ($row['queue_number'] <= $maxPatientsPerDay) {
                        // If no next appointment is set yet, or this one has an earlier queue number
                        if ($nextAppointment === null) {
                            $nextAppointment = $row;
                        } else {
                            $waitingAppointments[] = $row;
                        }
                    }
                    break;
                case 'completed':
                    $completedAppointments[] = $row;
                    break;
                case 'skipped':
                    $skippedAppointments[] = $row;
                    break;
                default:
                    // Handle any other statuses
                    break;
            }
        }
        
        // Make sure 'waiting' doesn't include the next appointment to avoid duplication
        if ($nextAppointment !== null) {
            $waitingAppointments = array_filter($waitingAppointments, function($appt) use ($nextAppointment) {
                return $appt['id'] !== $nextAppointment['id'];
            });
        }
        
        // Sort waiting appointments by queue number, then time
        usort($waitingAppointments, function($a, $b) {
            // First sort by queue number
            if ($a['queue_number'] != $b['queue_number']) {
                return $a['queue_number'] - $b['queue_number'];
            }
            
            // If queue numbers are the same, sort by created_at timestamp (first-come-first-serve)
            return strtotime($a['created_at']) - strtotime($b['created_at']);
        });
        
        // Now adjust estimated wait times based on current appointment's elapsed time
        if ($currentAppointment) {
            $currentElapsed = $currentAppointment['elapsed_minutes'] ?? 0;
            $remainingCurrentMinutes = max(0, 30 - $currentElapsed);
            
            // Update next appointment (if exists)
            if ($nextAppointment) {
                $nextAppointment['estimated_wait_minutes'] = $remainingCurrentMinutes;
            }
            
            // Update all other waiting appointments
            $positionInLine = 1; // Start at 1 since next appointment is position 1
            foreach ($waitingAppointments as &$waitingAppointment) {
                $positionInLine++;
                $waitingAppointment['estimated_wait_minutes'] = $remainingCurrentMinutes + (($positionInLine - 1) * 30);
            }
        } else if ($nextAppointment) {
            // If no current appointment, next appointment has no wait
            $nextAppointment['estimated_wait_minutes'] = 0;
            
            // Other waiting appointments wait based on their position
            $positionInLine = 1;
            foreach ($waitingAppointments as &$waitingAppointment) {
                $waitingAppointment['estimated_wait_minutes'] = $positionInLine * 30;
                $positionInLine++;
            }
        }
        
        // Calculate totals for summary display
        $total_waiting = count($waitingAppointments) + ($nextAppointment ? 1 : 0);
        $total_completed = count($completedAppointments);
        $total_skipped = count($skippedAppointments);
        $total_walkins = count($walkinAppointments);
        
        // Calculate a reasonable estimated wait time based on number of waiting patients
        // Each patient takes approximately 30 minutes
        $estimated_wait_minutes = $total_waiting * 30;
        
        // Make sure it's a valid integer
        $estimated_wait_minutes = max(0, intval($estimated_wait_minutes));
        
        error_log("Queue status for doctor $doctorId on $appointmentDate: Found " . count($appointments) . " appointments");
        
        // Always return success with properly structured data
        return [
            'status' => 'success',
            'message' => 'Queue status retrieved successfully',
            'appointments' => $appointments,
            'current' => $currentAppointment,
            'next' => $nextAppointment,
            'waiting' => array_values($waitingAppointments), // Re-index array after filtering
            'completed' => $completedAppointments,
            'skipped' => $skippedAppointments,
            'walkins' => $walkinAppointments,
            'total_count' => count($appointments),
            'total_waiting' => $total_waiting,
            'total_completed' => $total_completed,
            'total_skipped' => $total_skipped,
            'total_walkins' => $total_walkins,
            'max_patients' => $maxPatientsPerDay,
            'remaining_slots' => $remainingSlots,
            'estimated_wait_minutes' => $estimated_wait_minutes,
            'timestamp' => date('Y-m-d H:i:s')  // Add a timestamp for debugging
        ];
    } catch (Exception $e) {
        error_log("Error getting queue status: " . $e->getMessage());
        // Return a properly structured error response with empty arrays
        return [
            'status' => 'error', 
            'message' => 'Failed to get queue status: ' . $e->getMessage(),
            'appointments' => [],
            'current' => null,
            'next' => null,
            'waiting' => [],
            'completed' => [],
            'skipped' => [],
            'walkins' => [],
            'total_count' => 0,
            'total_waiting' => 0,
            'total_completed' => 0,
            'total_skipped' => 0,
            'total_walkins' => 0,
            'max_patients' => 50,
            'remaining_slots' => 50,
            'estimated_wait_minutes' => 0
        ];
    }
}

/**
 * Adds a walk-in patient to today's queue
 */
function addWalkInPatient($conn, $doctorId, $patientId, $purpose = 'Walk-in consultation', $notes = '') {
    try {
        // Log function call for debugging
        error_log("addWalkInPatient called with doctor_id: $doctorId, patient_id: $patientId, purpose: $purpose");
        
        // Validate input parameters
        if (!is_numeric($doctorId) || !is_numeric($patientId)) {
            error_log("Invalid parameters: doctor_id must be numeric (got: $doctorId), patient_id must be numeric (got: $patientId)");
            return [
                'status' => 'error',
                'message' => 'Invalid parameters: doctor_id and patient_id must be numeric',
                'doctor_id' => $doctorId,
                'patient_id' => $patientId
            ];
        }
        
        // Get today's date
        $today = date('Y-m-d');
        $currentTime = date('H:i:s');
        error_log("Today's date: $today, Current time: $currentTime");
        
        // Check if this doctor already has 50 patients assigned for today
        $countQuery = "SELECT COUNT(*) as appointment_count FROM appointments 
                       WHERE doctor_id = ? AND appointment_date = ?";
        $countStmt = $conn->prepare($countQuery);
        $countStmt->bind_param("is", $doctorId, $today);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $countRow = $countResult->fetch_assoc();
        
        // Maximum patients per doctor per day
        $maxPatients = 50;
        $currentAppointments = (int)$countRow['appointment_count'];
        $remainingSlots = $maxPatients - $currentAppointments;
        
        error_log("Current appointment count: $currentAppointments, Remaining slots: $remainingSlots");
        
        // If doctor already has 50 or more appointments for this date, return error
        if ($currentAppointments >= $maxPatients) {
            error_log("Cannot add walk-in patient: Doctor has reached the daily limit");
            return [
                'status' => 'error', 
                'message' => 'Cannot add walk-in patient: Doctor has reached the daily limit of 50 patients',
                'current_count' => $currentAppointments,
                'remaining_slots' => 0
            ];
        }
        
        // Begin transaction
        $conn->begin_transaction();
        
        try {
            // Create a new appointment for the walk-in patient
            $stmt = $conn->prepare("INSERT INTO appointments 
                                  (doctor_id, patient_id, appointment_date, appointment_time, purpose, notes, status, is_walkin) 
                                  VALUES (?, ?, ?, ?, ?, ?, 'scheduled', 1)");
            $stmt->bind_param('iissss', 
                $doctorId, 
                $patientId, 
                $today, 
                $currentTime, 
                $purpose, 
                $notes
            );
            
            if (!$stmt->execute()) {
                error_log("Failed to add walk-in patient: " . $conn->error);
                throw new Exception("Failed to add walk-in patient: " . $conn->error);
            }
            
            $appointmentId = $conn->insert_id;
            error_log("Created walk-in appointment with ID: $appointmentId");
            
            // Now assign queue number
            $queueQuery = "SELECT MAX(queue_number) as max_queue FROM appointments 
                          WHERE doctor_id = ? AND appointment_date = ?";
            $queueStmt = $conn->prepare($queueQuery);
            $queueStmt->bind_param("is", $doctorId, $today);
            $queueStmt->execute();
            $queueResult = $queueStmt->get_result();
            $queueRow = $queueResult->fetch_assoc();
            
            $nextQueueNumber = ($queueRow['max_queue'] ? (int)$queueRow['max_queue'] + 1 : 1);
            error_log("Assigned queue number: $nextQueueNumber");
            
            // Update the appointment with the queue number
            $updateQuery = "UPDATE appointments SET queue_number = ? WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("ii", $nextQueueNumber, $appointmentId);
            
            if (!$updateStmt->execute()) {
                error_log("Failed to assign queue number: " . $conn->error);
                throw new Exception("Failed to assign queue number: " . $conn->error);
            }
            
            // Commit transaction
            $conn->commit();
            
            // Calculate remaining slots
            $remainingSlots = $maxPatients - ($currentAppointments + 1);
            
            // Return success
            return [
                'status' => 'success',
                'message' => 'Walk-in patient added successfully',
                'appointment_id' => $appointmentId,
                'queue_number' => $nextQueueNumber,
                'remaining_slots' => $remainingSlots,
                'doctor_id' => $doctorId,
                'patient_id' => $patientId,
                'appointment_date' => $today
            ];
            
        } catch (Exception $e) {
            // Rollback transaction on error
            if ($conn->inTransaction()) {
                $conn->rollback();
            }
            error_log("Error in database transaction: " . $e->getMessage());
            throw $e; // Re-throw to be caught by outer try-catch
        }
        
    } catch (Exception $e) {
        error_log("Error in addWalkInPatient: " . $e->getMessage());
        return [
            'status' => 'error',
            'message' => $e->getMessage(),
            'queue_number' => 0,
            'remaining_slots' => $remainingSlots ?? 0
        ];
    }
}

// Close connection
$conn->close();

/**
 * Get appointment data by ID
 */
function getAppointmentData($conn, $appointmentId) {
    $stmt = $conn->prepare("
        SELECT a.*, 
               p.full_name as patient_name, 
               u1.email as patient_email,
               p.phone as patient_phone,
               d.full_name as doctor_name 
        FROM appointments a
        LEFT JOIN patients p ON a.patient_id = p.id
        LEFT JOIN doctors d ON a.doctor_id = d.id
        LEFT JOIN users u1 ON p.user_id = u1.id
        WHERE a.id = ?
    ");
    $stmt->bind_param('i', $appointmentId);
    
    if (!$stmt->execute()) {
        error_log("Error getting appointment data: " . $conn->error);
        return null;
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        return null;
    }
    
    return $result->fetch_assoc();
}

/**
 * Shifts queue numbers down by 1 for all patients after the completed/skipped appointment
 * This ensures queue numbers are always consecutive without gaps
 */
function shiftQueueNumbers($conn, $doctorId, $appointmentDate, $completedQueueNumber) {
    try {
        // Start a transaction
        $conn->begin_transaction();
        
        // Get all scheduled appointments with higher queue numbers
        $query = "SELECT id, queue_number FROM appointments 
                 WHERE doctor_id = ? AND appointment_date = ? AND status = 'scheduled' 
                 AND queue_number > ? 
                 ORDER BY queue_number ASC";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("isi", $doctorId, $appointmentDate, $completedQueueNumber);
        $stmt->execute();
        $result = $stmt->get_result();
        
        // Update queue numbers (decrement by 1)
        while ($appointment = $result->fetch_assoc()) {
            $newQueueNumber = $appointment['queue_number'] - 1;
            $updateQuery = "UPDATE appointments SET queue_number = ? WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("ii", $newQueueNumber, $appointment['id']);
            $updateStmt->execute();
            $updateStmt->close();
            
            error_log("Shifted appointment ID {$appointment['id']} from queue number {$appointment['queue_number']} to {$newQueueNumber}");
        }
        
        // Update queue status
        getNextInQueue($conn, $doctorId, $appointmentDate);
        
        // Commit the transaction
        $conn->commit();
        
        return [
            'status' => 'success',
            'message' => 'Queue numbers shifted successfully'
        ];
    } catch (Exception $e) {
        // Roll back the transaction if an error occurred
        $conn->rollback();
        error_log("Error shifting queue numbers: " . $e->getMessage());
        return [
            'status' => 'error',
            'message' => 'Failed to shift queue numbers: ' . $e->getMessage()
        ];
    }
}
?>