<?php
// Start output buffering to prevent unwanted output
ob_start();

// Ensure session is started with the same parameters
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
    
    // Don't regenerate ID if already initialized
    if (!isset($_SESSION['initialized'])) {
        session_regenerate_id(false);
        $_SESSION['initialized'] = true;
    }
}

// Set response headers
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Log debugging information
error_log("Session Check API - Session ID: " . session_id());
error_log("  User ID: " . ($_SESSION['user_id'] ?? 'not set'));
error_log("  Role: " . ($_SESSION['role'] ?? 'not set'));

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);

// Craft the response
$response = [
    'status' => 'success',
    'is_logged_in' => $isLoggedIn,
    'user_role' => $_SESSION['role'] ?? null,
    'timestamp' => date('Y-m-d H:i:s')
];

// Send the response
echo json_encode($response);
exit;
?> 