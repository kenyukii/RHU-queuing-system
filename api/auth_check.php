<?php
// A simple API endpoint to check if the user is authenticated

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set JSON content type
header('Content-Type: application/json');

// Check if user is logged in
if (isset($_SESSION['user_id'])) {
    echo json_encode([
        'status' => 'success',
        'message' => 'Authenticated',
        'user_id' => $_SESSION['user_id'],
        'role' => $_SESSION['role'] ?? 'unknown'
    ]);
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Not authenticated'
    ]);
} 