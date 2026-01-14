<?php
// Start output buffering to prevent any unwanted output
ob_start();
// Ensure no BOM or whitespace is sent
ob_clean();

/**
 * Medical Records API Endpoint
 * Handles fetching, creating, updating, and deleting medical records for patients
 */

// Include the configuration file
require_once '../config.php';

// Include the auth check helper
require_once 'auth_check.php';

// Set response content type to JSON
header('Content-Type: application/json');

// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Error handling to capture PHP errors and prevent them from breaking JSON output
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    error_log("PHP Error in medical_record.php: [$errno] $errstr in $errfile on line $errline");
    return true;
});

// Check if user is authenticated
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unauthorized access - not logged in'
    ]);
    exit;
}

// Helper function to sanitize output
function sanitizeOutput($data) {
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $data[$key] = sanitizeOutput($value);
        }
        return $data;
    }
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

// Get database connection
$conn = null;
if (isset($db)) {
    $conn = $db->getConnection();
} else {
    // Create a new connection if needed
    require_once '../config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
}

// Check if connection was successful
if (!$conn) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection failed'
    ]);
    exit;
}

// Get the HTTP method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : null;

// Get patient ID based on user's role
$patient_id = null;
if ($_SESSION['role'] === 'patient') {
    // For patients, use their own user ID
    $stmt = $conn->prepare("SELECT id FROM patients WHERE user_id = ?");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $patient_data = $result->fetch_assoc();
        $patient_id = $patient_data['id'];
    } else {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'Patient profile not found'
        ]);
        exit;
    }
} elseif ($_SESSION['role'] === 'doctor' || $_SESSION['role'] === 'admin') {
    // For doctors and admins, use the patient_id from query parameters
    $patient_id = isset($_GET['patient_id']) ? intval($_GET['patient_id']) : null;
    
    if (!$patient_id) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'Missing required parameter: patient_id'
        ]);
        exit;
    }
} else {
    // Unauthorized role
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unauthorized access - insufficient permissions'
    ]);
    exit;
}

// Process the request based on HTTP method
try {
    switch ($method) {
        case 'GET':
            getMedicalRecords($conn, $patient_id, $action);
            break;
            
        case 'POST':
            if ($_SESSION['role'] !== 'doctor') {
                // Clear any output buffer
                if (ob_get_length()) ob_clean();
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Only doctors can create medical records'
                ]);
                exit;
            }
            createMedicalRecord($conn, $patient_id);
            break;
            
        case 'PUT':
            if ($_SESSION['role'] !== 'doctor') {
                // Clear any output buffer
                if (ob_get_length()) ob_clean();
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Only doctors can update medical records'
                ]);
                exit;
            }
            updateMedicalRecord($conn, $patient_id);
            break;
            
        case 'DELETE':
            if ($_SESSION['role'] !== 'admin') {
                // Clear any output buffer
                if (ob_get_length()) ob_clean();
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Only administrators can delete medical records'
                ]);
                exit;
            }
            deleteMedicalRecord($conn, $patient_id);
            break;
            
        default:
            // Clear any output buffer
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(405);
            echo json_encode([
                'status' => 'error',
                'message' => 'Method not allowed'
            ]);
            break;
    }
} catch (Exception $e) {
    // Clear any output buffer
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    exit;
}

/**
 * Get medical records for a patient
 */
function getMedicalRecords($conn, $patient_id, $action = null) {
    // First check if medical_records table exists
    $tableExists = false;
    $result = $conn->query("SHOW TABLES LIKE 'medical_records'");
    if ($result && $result->num_rows > 0) {
        $tableExists = true;
    } else {
        // If table doesn't exist, return empty array with a message
        // Clear any previous output before returning JSON
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'success',
            'message' => 'Medical records feature is being set up',
            'records' => []
        ]);
        exit;
    }
    
    // Default query to get all medical records for the patient
    if ($action === 'single' && isset($_GET['record_id'])) {
        // Get a single medical record
        $record_id = intval($_GET['record_id']);
        
        $stmt = $conn->prepare("
            SELECT mr.*, 
                   d.full_name as doctor_name,
                   d.specialization as doctor_specialization
            FROM medical_records mr
            LEFT JOIN doctors d ON mr.doctor_id = d.id
            WHERE mr.id = ? AND mr.patient_id = ?
        ");
        
        $stmt->bind_param('ii', $record_id, $patient_id);
    } else {
        // Get all medical records for the patient
        $stmt = $conn->prepare("
            SELECT mr.*, 
                   d.full_name as doctor_name,
                   d.specialization as doctor_specialization
            FROM medical_records mr
            LEFT JOIN doctors d ON mr.doctor_id = d.id
            WHERE mr.patient_id = ?
            ORDER BY mr.visit_date DESC, mr.created_at DESC
        ");
        
        $stmt->bind_param('i', $patient_id);
    }
    
    // Execute the statement and handle potential SQL errors
    try {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if (!$result) {
            throw new Exception($stmt->error);
        }
        
        $records = [];
        while ($row = $result->fetch_assoc()) {
            $records[] = $row;
        }
        
        // Check if it's a single record request
        if ($action === 'single' && count($records) === 0) {
            // Clear any previous output
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Medical record not found'
            ]);
            exit;
        }
        
        // Clear any previous output
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        
        // Send the records as JSON
        echo json_encode([
            'status' => 'success',
            'records' => $records
        ]);
        exit;
    } catch (Exception $e) {
        // Clear any previous output
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Database error: ' . $e->getMessage()
        ]);
        exit;
    }
}

/**
 * Create a new medical record
 */
function createMedicalRecord($conn, $patient_id) {
    // Parse the JSON data from the request body
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid JSON data'
        ]);
        exit;
    }
    
    // Validate required fields
    $required_fields = ['visit_date', 'diagnosis', 'treatment'];
    foreach ($required_fields as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Missing required field: ' . $field
            ]);
            exit;
        }
    }
    
    // Get the doctor ID from the session
    $doctor_id = null;
    // Prepare statement to get doctor_id based on $_SESSION['user_id']
    $stmt_doctor = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
    if (!$stmt_doctor) {
        http_response_code(500); error_log("Doctor lookup prepare failed: " . $conn->error);
        echo json_encode(['status' => 'error','message' => 'Server error preparing doctor lookup.']);
        exit;
    }
    $stmt_doctor->bind_param('i', $_SESSION['user_id']);
    $stmt_doctor->execute();
    $result_doctor = $stmt_doctor->get_result();
    
    if ($result_doctor && $result_doctor->num_rows > 0) {
        $doctor_data = $result_doctor->fetch_assoc();
        $doctor_id = $doctor_data['id'];
    } else {
        http_response_code(400); // Or 404 if doctor profile is expected to always exist for a doctor role
        echo json_encode([
            'status' => 'error',
            'message' => 'Doctor profile not found for your user account.'
        ]);
        exit;
    }
    $stmt_doctor->close();
    
    // Insert the new medical record (lab_results removed)
    $stmt = $conn->prepare("
        INSERT INTO medical_records 
        (patient_id, doctor_id, visit_date, diagnosis, treatment, medication, notes, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$stmt) {
        http_response_code(500); error_log("Create record prepare failed: " . $conn->error);
        echo json_encode(['status' => 'error','message' => 'Server error preparing to create record.']);
        exit;
    }
    
    $medication = isset($data['medication']) ? $data['medication'] : '';
    $notes = isset($data['notes']) ? $data['notes'] : '';
    // lab_results is removed from here
    
    // Bind params (lab_results removed, count matches placeholders)
    $stmt->bind_param('iisssss', 
        $patient_id, 
        $doctor_id, 
        $data['visit_date'],
        $data['diagnosis'],
        $data['treatment'],
        $medication,
        $notes
    );
    
    if (!$stmt->execute()) {
        http_response_code(500);
        error_log("Create record execute failed: " . $stmt->error);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to create medical record: ' . $stmt->error
        ]);
        exit;
    }
    
    // Get the ID of the newly inserted record
    $record_id = $conn->insert_id;
    
    // Clean any existing output before sending response
    if (ob_get_length()) ob_clean();
    
    // Ensure proper content type
    header('Content-Type: application/json; charset=utf-8');
    
    // Return success response
    echo json_encode([
        'status' => 'success',
        'message' => 'Medical record created successfully',
        'id' => $record_id
    ]);
}

/**
 * Update an existing medical record
 */
function updateMedicalRecord($conn, $patient_id) {
    // Parse the JSON data from the request body
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data || !isset($data['id'])) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid JSON data or missing record ID'
        ]);
        exit;
    }
    
    $record_id = intval($data['id']);
    
    // Check if the record exists and belongs to the specified patient
    // Also, ensure the logged-in user is a doctor
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'doctor') {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Only doctors can update medical records.']);
        exit;
    }

    $stmt_check = $conn->prepare("SELECT id, doctor_id FROM medical_records WHERE id = ? AND patient_id = ?");
    if (!$stmt_check) {
        http_response_code(500); error_log("Check record prepare failed: " . $conn->error);
        echo json_encode(['status' => 'error','message' => 'Server error preparing to check record.']);
        exit;
    }
    $stmt_check->bind_param('ii', $record_id, $patient_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'Medical record not found or does not belong to the patient.'
        ]);
        exit;
    }
    // Optional: Check if the current doctor owns this record or is an admin if such logic is desired
    // $existing_record = $result_check->fetch_assoc();
    // $current_doctor_id = get_doctor_id_from_session_user_id($conn, $_SESSION['user_id']); 
    // if ($existing_record['doctor_id'] != $current_doctor_id && $_SESSION['role'] !== 'admin') { ... }
    $stmt_check->close();
    
    // Build the update query dynamically
    $updateFields = [];
    $updateValues = [];
    $types = '';
    
    // Fields that can be updated (lab_results removed)
    $allowedFields = [
        'visit_date' => 's',
        'diagnosis' => 's',
        'treatment' => 's',
        'medication' => 's',
        'notes' => 's'
        // 'lab_results' => 's' // Removed
    ];
    
    foreach ($allowedFields as $field => $type) {
        if (isset($data[$field])) {
            $updateFields[] = "$field = ?";
            $updateValues[] = $data[$field];
            $types .= $type;
        }
    }
    
    // If no fields to update
    if (empty($updateFields)) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'No fields to update'
        ]);
        exit;
    }
    
    // Add record ID and patient ID to the parameter list
    $updateValues[] = $record_id;
    $updateValues[] = $patient_id;
    $types .= 'ii';
    
    // Prepare and execute the update query
    $sql = "UPDATE medical_records SET " . implode(', ', $updateFields) . ", updated_at = NOW() WHERE id = ? AND patient_id = ?";
    $stmt = $conn->prepare($sql);
    
    // Bind parameters dynamically
    $bindParams = array($types);
    foreach ($updateValues as $key => $value) {
        $bindParams[] = &$updateValues[$key];
    }
    
    call_user_func_array(array($stmt, 'bind_param'), $bindParams);
    
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to update medical record: ' . $stmt->error
        ]);
        exit;
    }
    
    // Clean any existing output before sending response
    if (ob_get_length()) ob_clean();
    
    // Ensure proper content type
    header('Content-Type: application/json; charset=utf-8');
    
    // Return success response
    echo json_encode([
        'status' => 'success',
        'message' => 'Medical record updated successfully'
    ]);
}

/**
 * Delete a medical record
 */
function deleteMedicalRecord($conn, $patient_id) {
    // Get the record ID from query parameters
    if (!isset($_GET['record_id'])) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'Missing required parameter: record_id'
        ]);
        exit;
    }
    
    $record_id = intval($_GET['record_id']);
    
    // Check if the record exists and belongs to the specified patient
    $stmt = $conn->prepare("SELECT * FROM medical_records WHERE id = ? AND patient_id = ?");
    $stmt->bind_param('ii', $record_id, $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'Medical record not found or does not belong to the patient'
        ]);
        exit;
    }
    
    // Delete the record
    $stmt = $conn->prepare("DELETE FROM medical_records WHERE id = ? AND patient_id = ?");
    $stmt->bind_param('ii', $record_id, $patient_id);
    
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to delete medical record: ' . $stmt->error
        ]);
        exit;
    }
    
    // Return success response
    echo json_encode([
        'status' => 'success',
        'message' => 'Medical record deleted successfully'
    ]);
} 