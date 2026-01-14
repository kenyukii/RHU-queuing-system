<?php
// Include configuration
require_once 'config.php';

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    // Redirect based on user role
    redirectBasedOnRole($_SESSION['role']);
} else {
    // Redirect to login page
    header("Location: login.php");
    exit();
}
?> 