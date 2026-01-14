<?php
// Include configuration
require_once 'config.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Log logout for debugging
error_log("User logout - " . ($_SESSION['username'] ?? 'unknown') . " (ID: " . ($_SESSION['user_id'] ?? 'not set') . ")");

// Store current session ID for cleanup
$current_session_id = session_id();

// Clear all session variables
$_SESSION = array();

// Get cookie parameters
$params = session_get_cookie_params();

// Kill session cookie with the same parameters it was set with
setcookie(session_name(), '', time() - 42000,
    $params["path"], $params["domain"],
    $params["secure"], $params["httponly"]
);

// PHP 8.0 doesn't support the SameSite parameter as 8th argument
// So we'll just delete the cookies without that parameter

// Destroy session
session_destroy();

// Clear any possible auth cookies
setcookie('auth_token', '', time() - 3600, '/');
setcookie('user_id', '', time() - 3600, '/');
setcookie('PHPSESSID', '', time() - 3600, '/');

// Redirect to login page with cache-busting parameter
header("Location: login.php?logged_out=" . time());
exit();
?> 