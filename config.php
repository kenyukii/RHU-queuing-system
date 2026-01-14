<?php
// Set PHP timezone to match the server's timezone
date_default_timezone_set('Asia/Manila'); // Philippines timezone

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'queuing_system');

// Environment setting
define('ENVIRONMENT', 'production'); // Options: 'development', 'production'

// reCAPTCHA configuration
define('RECAPTCHA_SITE_KEY', '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI');
define('RECAPTCHA_SECRET_KEY', '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe');

// Email configuration for password reset
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls'); // tls or ssl
// NOTE: Set these to your own SMTP credentials in a local-only, non-committed config file.
// These placeholders are safe to commit and will not work in production until replaced at runtime.
define('SMTP_USERNAME', 'your-smtp-username'); // e.g. your Gmail address
define('SMTP_PASSWORD', 'your-smtp-app-password'); // e.g. Gmail App Password (do NOT commit real value)
define('SMTP_AUTH', true);
define('SMTP_DEBUG', 2); // Set to 2 for detailed debugging (0 for production)
define('FROM_EMAIL', 'kenthjoshalegrado78@gmail.com');
define('FROM_NAME', 'RHU Queuing System');

// Google OAuth configuration
// NOTE: Replace these placeholders with real values using environment variables or a local config.
// Do NOT commit real Google OAuth credentials to version control.
define('GOOGLE_CLIENT_ID', 'your-google-oauth-client-id');
define('GOOGLE_CLIENT_SECRET', 'your-google-oauth-client-secret');
define('GOOGLE_REDIRECT_URI', 'http://localhost/rhu/auth.php?action=google_callback');

// Verification code settings
define('VERIFICATION_CODE_LENGTH', 6);
define('VERIFICATION_CODE_EXPIRY', 600); // 10 minutes in seconds
define('VERIFICATION_ATTEMPTS_ALLOWED', 3);

// Security settings
define('RESET_TOKEN_EXPIRY', 3600); // 1 hour in seconds
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_ATTEMPTS_TIMEFRAME', 1800); // 30 minutes in seconds
define('PASSWORD_MIN_LENGTH', 8);
define('SESSION_TIMEOUT', 1800); // 30 minutes

// Start secure session
if (session_status() == PHP_SESSION_NONE) {
    // PHP 8.0 doesn't support the SameSite parameter in an array
    session_set_cookie_params(
        SESSION_TIMEOUT,
        '/',
        $_SERVER['HTTP_HOST'],
        isset($_SERVER['HTTPS']),
        true
    );
    session_start();
    
    // Initialize the session if needed and regenerate ID to prevent fixation
    if (!isset($_SESSION['initialized'])) {
        session_regenerate_id(true);
        $_SESSION['initialized'] = true;
        $_SESSION['last_activity'] = time(); // Track last activity time
    }
    
    // Check session timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        // Session expired, clear it
        session_unset();
        session_destroy();
        // Restart session
        session_start();
        session_regenerate_id(true);
        $_SESSION['initialized'] = true;
        $_SESSION['timeout_msg'] = "Your session has expired due to inactivity.";
    }
    
    // Update last activity time
    $_SESSION['last_activity'] = time();
}

// Create database connection with error handling
try {
    $conn = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4"); // Support for full Unicode
} catch (Exception $e) {
    error_log($e->getMessage());
    die("System temporarily unavailable. Please try again later.");
}

/**
 * Sanitizes input data to prevent XSS and SQL injection
 * 
 * @param mixed $data The input data to sanitize
 * @return string The sanitized data
 */
function sanitizeInput($data) {
    global $conn;
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    $data = trim($data);
    $data = stripslashes($data);
    $data = $conn->real_escape_string($data);
    return htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Validates email format
 * 
 * @param string $email The email to validate
 * @return bool True if valid, false otherwise
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Checks if username already exists
 * 
 * @param string $username The username to check
 * @return bool True if exists, false otherwise
 */
function usernameExists($username) {
    global $conn;
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0;
}

/**
 * Checks if email already exists
 * 
 * @param string $email The email to check
 * @return bool True if exists, false otherwise
 */
function emailExists($email) {
    global $conn;
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0;
}

/**
 * Verifies reCAPTCHA response
 * 
 * @return bool True if verification passed, false otherwise
 */
function verifyRecaptcha() {
    if (!isset($_POST['g-recaptcha-response'])) {
        return false;
    }
    
    $recaptchaResponse = $_POST['g-recaptcha-response'];
    $ip = $_SERVER['REMOTE_ADDR'];
    
    $url = "https://www.google.com/recaptcha/api/siteverify";
    $data = [
        'secret' => RECAPTCHA_SECRET_KEY,
        'response' => $recaptchaResponse,
        'remoteip' => $ip
    ];
    
    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data)
        ]
    ];
    
    $context = stream_context_create($options);
    $result = file_get_contents($url, false, $context);
    
    if ($result === false) {
        error_log("reCAPTCHA verification failed to connect");
        return false;
    }
    
    $response = json_decode($result);
    return $response->success ?? false;
}

/**
 * Checks if account is locked due to too many failed attempts
 * 
 * @param string $username The username to check
 * @return bool True if locked, false otherwise
 */
function isAccountLocked($username) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'];
    $timeAgo = date("Y-m-d H:i:s", time() - LOGIN_ATTEMPTS_TIMEFRAME);
    
    $stmt = $conn->prepare("SELECT attempts FROM login_attempts 
                           WHERE username = ? AND ip_address = ? AND last_attempt > ?");
    $stmt->bind_param("sss", $username, $ip, $timeAgo);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $attempts = $result->fetch_assoc()['attempts'];
        return $attempts >= MAX_LOGIN_ATTEMPTS;
    }
    
    return false;
}

/**
 * Records a failed login attempt
 * 
 * @param string $username The attempted username
 */
function recordFailedLoginAttempt($username) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'];
    
    // Check if attempt record exists
    $stmt = $conn->prepare("SELECT id, attempts FROM login_attempts 
                           WHERE username = ? AND ip_address = ?");
    $stmt->bind_param("ss", $username, $ip);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        // Update existing record
        $row = $result->fetch_assoc();
        $newAttempts = $row['attempts'] + 1;
        $stmt = $conn->prepare("UPDATE login_attempts 
                               SET attempts = ?, last_attempt = NOW() 
                               WHERE id = ?");
        $stmt->bind_param("ii", $newAttempts, $row['id']);
    } else {
        // Create new record
        $newAttempts = 1;
        $stmt = $conn->prepare("INSERT INTO login_attempts 
                               (ip_address, username, attempts) 
                               VALUES (?, ?, ?)");
        $stmt->bind_param("ssi", $ip, $username, $newAttempts);
    }
    
    $stmt->execute();
}

/**
 * Clears login attempts for a user
 * 
 * @param string $username The username to clear attempts for
 */
function clearLoginAttempts($username) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'];
    
    $stmt = $conn->prepare("DELETE FROM login_attempts 
                           WHERE username = ? AND ip_address = ?");
    $stmt->bind_param("ss", $username, $ip);
    $stmt->execute();
}

/**
 * Redirects user to appropriate dashboard based on role
 * 
 * @param string $role The user role
 */
function redirectBasedOnRole($role) {
    switch ($role) {
        case 'admin':
            header("Location: dashboard/admin-dashboard.php");
            break;
        case 'doctor':
            header("Location: dashboard/doctor-dashboard.php");
            break;
        case 'patient':
            header("Location: dashboard/patient-dashboard.php");
            break;
        default:
            // If role is unknown, logout for security
            session_destroy();
            header("Location: login.php?error=invalid_role");
            break;
    }
    exit();
}

/**
 * Generates a secure random token
 * 
 * @param int $length Length of the token
 * @return string The generated token
 */
function generateSecureToken($length = 32) {
    return bin2hex(random_bytes($length));
}

/**
 * Generates a numeric verification code
 * 
 * @param int $length Length of the code
 * @return string The generated verification code
 */
function generateVerificationCode($length = VERIFICATION_CODE_LENGTH) {
    error_log("Generating verification code of length $length");
    
    // Try multiple methods for better reliability
    $code = '';
    
    // Method 1: Using random_bytes (most secure)
    try {
        if (function_exists('random_bytes')) {
            $bytes = random_bytes(ceil($length / 2));
            $hex = bin2hex($bytes);
            $code = substr(preg_replace('/[^0-9]/', '', $hex), 0, $length);
            if (strlen($code) == $length) {
                error_log("Generated verification code using random_bytes");
                return $code;
            }
        }
    } catch (Exception $e) {
        error_log("random_bytes failed: " . $e->getMessage());
    }
    
    // Method 2: Using openssl_random_pseudo_bytes
    if (function_exists('openssl_random_pseudo_bytes')) {
        try {
            $bytes = openssl_random_pseudo_bytes(ceil($length / 2));
            $hex = bin2hex($bytes);
            $code = substr(preg_replace('/[^0-9]/', '', $hex), 0, $length);
            if (strlen($code) == $length) {
                error_log("Generated verification code using openssl_random_pseudo_bytes");
                return $code;
            }
        } catch (Exception $e) {
            error_log("openssl_random_pseudo_bytes failed: " . $e->getMessage());
        }
    }
    
    // Method 3: Using mt_rand
    if (function_exists('mt_rand')) {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= mt_rand(0, 9);
        }
        if (strlen($code) == $length) {
            error_log("Generated verification code using mt_rand");
            return $code;
        }
    }
    
    // Method 4: Using random_int
    if (function_exists('random_int')) {
        try {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= random_int(0, 9);
            }
            if (strlen($code) == $length) {
                error_log("Generated verification code using random_int");
                return $code;
            }
        } catch (Exception $e) {
            error_log("random_int failed: " . $e->getMessage());
        }
    }
    
    // Method 5: Last resort fallback to rand
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= rand(0, 9);
    }
    error_log("Generated verification code using rand (last resort)");
    return $code;
}

/**
 * Sends a verification code via email
 * 
 * @param string $email Recipient email
 * @param string $code Verification code
 * @param string $name Recipient name
 * @return bool True if sent successfully, false otherwise
 */
// This function is now defined in auth.php to avoid duplication
// function sendVerificationCode($email, $code, $name = '') {
//     $subject = "Your Verification Code";
//     $message = "Hello " . ($name ? $name : '') . ",\n\n";
//     $message .= "Your verification code for logging in to the RHU Queuing System is: $code\n\n";
//     $message .= "This code will expire in 10 minutes.\n\n";
//     $message .= "If you didn't request this code, please ignore this email.";
    
//     $headers = "From: " . FROM_NAME . " <" . FROM_EMAIL . ">\r\n";
//     $headers .= "Reply-To: " . FROM_EMAIL . "\r\n";
//     $headers .= "X-Mailer: PHP/" . phpversion();
    
//     return mail($email, $subject, $message, $headers);
// }

/**
 * Sends a password reset email
 * 
 * @param string $email The recipient email
 * @param string $token The reset token
 * @return bool True if sent successfully, false otherwise
 */
function sendResetEmail($email, $token) {
    $resetLink = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . 
                "/login.php?action=reset&token=$token";
    
    $subject = "Password Reset Request";
    $message = "Hello,\n\nYou requested a password reset. Please click the following link to reset your password:\n\n" .
              "$resetLink\n\nThis link will expire in 1 hour.\n\n" .
              "If you didn't request this, please ignore this email.";
    
    $headers = "From: " . FROM_NAME . " <" . FROM_EMAIL . ">\r\n" .
               "Reply-To: " . FROM_EMAIL . "\r\n" .
               "X-Mailer: PHP/" . phpversion();
    
    return mail($email, $subject, $message, $headers);
}

/**
 * Gets user info based on email
 * 
 * @param string $email User email
 * @return array|false User info or false if not found
 */
function getUserByEmail($email) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT id, username, email, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        return $result->fetch_assoc();
    }
    
    return false;
}
?>
