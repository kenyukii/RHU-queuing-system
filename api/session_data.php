<?php
// Start output buffering to prevent unwanted output
ob_start();

// Include the configuration file
require_once '../config.php';

// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    // Ensure secure cookie parameters 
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

// Log access for debugging
error_log("Session data API access - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set'));

// Function to validate session
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        $response = [
            'status' => 'error',
            'message' => 'Unauthorized access - not logged in'
        ];
        sendJsonResponse($response);
        exit;
    }
    return $_SESSION['user_id'];
}

// Helper function to send JSON responses
function sendJsonResponse($data) {
    if (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Set CORS headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// For preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Get the request method
$method = $_SERVER['REQUEST_METHOD'];

// Check if user is logged in
$userId = checkAuth();

// Handle GET requests - Retrieving data
if ($method === 'GET') {
    $action = $_GET['action'] ?? '';
    
    // Load queue data
    if ($action === 'load_queue_data') {
        if (isset($_SESSION['queue_data'])) {
            $response = [
                'status' => 'success',
                'message' => 'Queue data retrieved from session',
                'data' => $_SESSION['queue_data']
            ];
        } else {
            $response = [
                'status' => 'error',
                'message' => 'No queue data found in session'
            ];
        }
        
        sendJsonResponse($response);
    }
}
// Handle POST requests - Saving data
else if ($method === 'POST') {
    // Get the JSON data from the request body
    $input = file_get_contents('php://input');
    
    // Try to decode it
    $data = json_decode($input, true);
    if (!$data) {
        sendJsonResponse([
            'status' => 'error',
            'message' => 'Invalid JSON data'
        ]);
    }
    
    $action = $data['action'] ?? '';
    
    // Save queue data
    if ($action === 'save_queue_data') {
        // Store queue data in session
        $_SESSION['queue_data'] = [
            'queue_data' => $data['queue_data'] ?? null,
            'appointment_id' => $data['appointment_id'] ?? null,
            'timer_data' => $data['timer_data'] ?? null,
            'timestamp' => $data['timestamp'] ?? time() * 1000,
            'user_id' => $userId
        ];
        
        $response = [
            'status' => 'success',
            'message' => 'Queue data saved to session'
        ];
        
        sendJsonResponse($response);
    }
}

// Default response for unhandled requests
sendJsonResponse([
    'status' => 'error',
    'message' => 'Invalid request method or action'
]);
?> 