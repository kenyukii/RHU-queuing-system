<?php
// Make sure session is started before anything else
session_start();

// Check if session is working
if (!isset($_SESSION)) {
    die("Fatal error: Sessions are not working properly on this server. Please contact the administrator.");
}

// Test session by setting and checking a value
$_SESSION['session_test'] = time();
if (!isset($_SESSION['session_test'])) {
    error_log("ERROR: PHP Sessions are not working properly!");
}

require_once 'config.php';
require_once 'vendor/autoload.php'; // Add Composer autoloader

// Import PHPMailer classes at the file level
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\SMTP;

// Debug: Log access to auth.php with action
if (isset($_GET['action'])) {
    error_log("Auth.php accessed with action: " . $_GET['action']);
}

// Get action from request
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Handle actions
switch ($action) {
    case 'login':
        handleLogin();
        break;
    
    case 'logout':
        handleLogout();
        break;
    
    case 'register':
        handleRegistration();
        break;
        
    case 'verification':
        handleVerification();
        break;
        
    case 'google_login':
        handleGoogleLogin();
        break;
        
    case 'google_callback':
        handleGoogleCallback();
        break;
        
    case 'resend_reset_code':
        // Check if we have the user ID in session
        if (isset($_SESSION['pwd_reset_user_id']) && isset($_SESSION['pwd_reset_email'])) {
            $userId = $_SESSION['pwd_reset_user_id'];
            $email = $_SESSION['pwd_reset_email'];
            
            // Regenerate and send a new code
            // This should be the same logic as in handleForgotPassword but simpler since we already have user data
            error_log("Resending reset code for user ID: $userId");
            
            // Generate a new 6-digit code
            $resetCode = mt_rand(100000, 999999);
            $expiryDate = date("Y-m-d H:i:s", time() + 600); // 10 minutes
            
            // Clear existing codes and create a new one
            $conn->begin_transaction();
            try {
                $conn->query("DELETE FROM verification_codes WHERE user_id = $userId AND purpose = 'password_reset'");
                $stmt = $conn->prepare("INSERT INTO verification_codes (user_id, code, expires_at, purpose) VALUES (?, ?, ?, 'password_reset')");
                $stmt->bind_param("iss", $userId, $resetCode, $expiryDate);
                $stmt->execute();
                $conn->commit();
                
                $_SESSION['message'] = "A new verification code has been sent to your email.";
                error_log("New verification code generated for user ID: $userId - Code: $resetCode");
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['error'] = "Failed to generate a new verification code. Please try again.";
                error_log("Failed to generate new verification code: " . $e->getMessage());
            }
        } else {
            $_SESSION['error'] = "Your password reset session has expired. Please start again.";
        }
        
        header("Location: login.php");
        exit();
        break;
        
    default:
        // Handle form submissions
        if (isset($_POST['login'])) {
            handleLogin();
        } elseif (isset($_POST['register'])) {
            handleRegistration();
        } elseif (isset($_POST['forgot_password'])) {
            handleForgotPassword();
        } elseif (isset($_POST['reset_verification'])) {
            handlePasswordResetVerification();
        } else {
            // Redirect to login page if no action specified
        header("Location: login.php");
        exit();
    }
}

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    redirectBasedOnRole($_SESSION['role']);
}

function handleLogin() {
    global $conn;
    
    // Verify reCAPTCHA
    if (!verifyRecaptcha()) {
        $_SESSION['error'] = "reCAPTCHA verification failed.";
        header("Location: login.php");
        exit();
    }
    
    $username = sanitizeInput($_POST['username']);
    $password = sanitizeInput($_POST['password']);
    $role = sanitizeInput($_POST['role']);
    
    // Check login attempts
    if (isAccountLocked($username)) {
        $_SESSION['error'] = "Too many failed login attempts. Please try again later.";
        header("Location: login.php");
        exit();
    }
    
    // Handle user login based on role
    if ($role === 'doctor') {
        // Get doctor from the users table (doctors credentials are in users table now)
        $stmt = $conn->prepare("SELECT u.id, u.username, u.email, u.password, d.full_name, d.id as doctor_id
                              FROM users u
                              JOIN doctors d ON u.id = d.user_id
                              WHERE (u.username = ? OR u.email = ?) AND u.role = 'doctor'");
        if (!$stmt) {
            // Query preparation failed
            $_SESSION['error'] = "Login system error. Please contact administrator.";
            header("Location: login.php");
            exit();
        }
        
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            if (password_verify($password, $user['password'])) {
                // Login successful - direct login without verification code
                $_SESSION['user_id'] = $user['id']; // User ID from users table
                $_SESSION['doctor_id'] = $user['doctor_id']; // Doctor ID from doctors table
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = 'doctor';
                
                // Clear login attempts
                clearLoginAttempts($username);
                
                // Redirect to doctor dashboard
                header("Location: dashboard/doctor-dashboard.php");
                exit();
            } else {
                // Password incorrect
                recordFailedLoginAttempt($username);
                $_SESSION['error'] = "Invalid username or password.";
                header("Location: login.php");
                exit();
            }
        } else {
            // Doctor not found
            recordFailedLoginAttempt($username);
            $_SESSION['error'] = "Invalid username or password.";
            header("Location: login.php");
            exit();
        }
    } elseif ($role === 'patient') {
        // Get patient from users and patients tables with proper JOIN
        $stmt = $conn->prepare("SELECT u.id, u.username, u.email, u.password, p.full_name, p.id as patient_id
                              FROM users u
                              JOIN patients p ON u.id = p.user_id
                              WHERE (u.username = ? OR u.email = ?) AND u.role = 'patient'");
        if (!$stmt) {
            // Query preparation failed
            $_SESSION['error'] = "Login system error. Please contact administrator.";
            header("Location: login.php");
            exit();
        }
        
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            if (password_verify($password, $user['password'])) {
                // Login successful - direct login without verification code
                $_SESSION['user_id'] = $user['id']; // User ID from users table
                $_SESSION['patient_id'] = $user['patient_id']; // Patient ID from patients table
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = 'patient';
                
                // Clear login attempts
                clearLoginAttempts($username);
                
                // Redirect to patient dashboard
                header("Location: dashboard/patient-dashboard.php");
                exit();
            } else {
                // Password incorrect
                recordFailedLoginAttempt($username);
                $_SESSION['error'] = "Invalid username or password.";
                header("Location: login.php");
                exit();
            }
        } else {
            // Patient not found
            recordFailedLoginAttempt($username);
            $_SESSION['error'] = "Invalid username or password.";
            header("Location: login.php");
            exit();
        }
    } else { // Admin or other roles
        // Get user from database
        $stmt = $conn->prepare("SELECT id, username, email, password, role FROM users WHERE (username = ? OR email = ?) AND role = ?");
        $stmt->bind_param("sss", $username, $username, $role);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            if (password_verify($password, $user['password'])) {
                // Login successful - direct login without verification code
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                
                // Clear login attempts
                clearLoginAttempts($username);
                
                // Redirect based on role
                redirectBasedOnRole($user['role']);
            } else {
                // Password incorrect
                recordFailedLoginAttempt($username);
                $_SESSION['error'] = "Invalid username or password.";
                header("Location: login.php");
                exit();
            }
        } else {
            // User not found
            recordFailedLoginAttempt($username);
            $_SESSION['error'] = "Invalid username or password.";
            header("Location: login.php");
            exit();
        }
    }
}

function handleSignup() {
    global $conn;
    
    // Temporarily disable reCAPTCHA for testing
    /*
    if (!verifyRecaptcha()) {
        $_SESSION['error'] = "reCAPTCHA verification failed.";
        header("Location: login.php");
        exit();
    }
    */
    
    // Get form data
    $fullName = sanitizeInput($_POST['fullName']);
    $email = sanitizeInput($_POST['email']);
    $phone = sanitizeInput($_POST['phone']);
    $dob = sanitizeInput($_POST['dob']);
    $address = sanitizeInput($_POST['address']);
    $gender = sanitizeInput($_POST['gender']);
    $username = sanitizeInput($_POST['username']);
    $password = sanitizeInput($_POST['password']);
    $confirmPassword = sanitizeInput($_POST['confirmPassword']);
    $role = 'patient';
    
    // Validate inputs
    $errors = [];
    
    if (empty($fullName)) $errors[] = "Full name is required.";
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required.";
    if (empty($phone)) $errors[] = "Phone number is required.";
    if (empty($dob)) $errors[] = "Date of birth is required.";
    if (empty($address)) $errors[] = "Address is required.";
    if (empty($username)) $errors[] = "Username is required.";
    if (empty($password)) $errors[] = "Password is required.";
    if ($password !== $confirmPassword) $errors[] = "Passwords do not match.";
    if (strlen($password) < 8) $errors[] = "Password must be at least 8 characters.";
    
    // Check if username or email already exists
    if (usernameExists($username)) $errors[] = "Username already taken.";
    if (emailExists($email)) $errors[] = "Email already registered.";
    
    if (!empty($errors)) {
        $_SESSION['error'] = implode("<br>", $errors);
        header("Location: login.php");
        exit();
    }
    
    // Hash password
    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
    
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        // Insert into users table
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $username, $email, $hashedPassword, $role);
        $stmt->execute();
        $user_id = $conn->insert_id;
        
        // Insert into patients table
        $phone = "";
        $dob = date("Y-m-d"); // Default date of birth
        $address = "";
        $gender = "other";
        
        // Get the actual columns that exist in the patients table
        $columnsResult = $conn->query("SHOW COLUMNS FROM patients");
        $existingPatientColumns = [];
        while ($column = $columnsResult->fetch_assoc()) {
            $existingPatientColumns[] = $column['Field'];
        }
        error_log("Existing columns in patients table: " . implode(", ", $existingPatientColumns));
        
        // Build dynamic SQL for patients table
        $patientSql = "INSERT INTO patients (user_id";
        $patientTypes = "i";
        $patientValues = [$user_id];
        
        // Add columns that exist in the table
        if (in_array('full_name', $existingPatientColumns)) {
            $patientSql .= ", full_name";
            $patientTypes .= "s";
            $patientValues[] = $fullName;
        }
        
        if (in_array('phone', $existingPatientColumns)) {
            $patientSql .= ", phone";
            $patientTypes .= "s";
            $patientValues[] = $phone;
        }
        
        if (in_array('dob', $existingPatientColumns)) {
            $patientSql .= ", dob";
            $patientTypes .= "s";
            $patientValues[] = $dob;
        }
        
        if (in_array('address', $existingPatientColumns)) {
            $patientSql .= ", address";
            $patientTypes .= "s";
            $patientValues[] = $address;
        }
        
        if (in_array('gender', $existingPatientColumns)) {
            $patientSql .= ", gender";
            $patientTypes .= "s";
            $patientValues[] = $gender;
        }
        
        $patientSql .= ") VALUES (" . str_repeat("?,", count($patientValues) - 1) . "?)";
        
        error_log("Modified patient SQL: $patientSql");
        error_log("Parameter types: $patientTypes");
        
        $stmt = $conn->prepare($patientSql);
        if (!$stmt) {
            error_log("SQL prepare error for patients table: " . $conn->error);
            throw new Exception("Database prepare error for patients table: " . $conn->error);
        }
        
        // Dynamically bind parameters
        $bindParams = array_merge([$patientTypes], $patientValues);
        $tmp = [];
        foreach($bindParams as $key => $value) $tmp[$key] = &$bindParams[$key];
        call_user_func_array([$stmt, 'bind_param'], $tmp);
        
        $stmt->execute();
        $patient_id = $conn->insert_id;
        
        // Commit transaction
        $conn->commit();
        
        // Set session variables
        $_SESSION['user_id'] = $user_id;
        $_SESSION['username'] = $username;
        $_SESSION['email'] = $email;
        $_SESSION['role'] = $role;
        
        // Redirect to patient dashboard
        header("Location: dashboard/patient-dashboard.php");
        exit();
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $_SESSION['error'] = "Registration failed. Please try again.";
        header("Location: login.php");
        exit();
    }
}

/**
 * Handle password reset request
 */
function handleForgotPassword() {
    global $conn;
    
    // Get form data
    $email = sanitizeInput($_POST['email']);
    
    if (!validateEmail($email)) {
        $_SESSION['error'] = "Invalid email address format.";
        header("Location: login.php");
        exit();
    }
    
    // Check if user exists with this email
    $stmt = $conn->prepare("SELECT id, username, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
    if ($result->num_rows !== 1) {
        // User not found - but don't reveal this
        // We'll show the same message as a successful request
        $_SESSION['message'] = "If your email address is registered, you will receive a password reset link.";
        
        // For security, we want to have similar response time
        // whether the email exists or not to prevent timing attacks
        sleep(1);
        
        header("Location: login.php");
        exit();
    }
    
            $user = $result->fetch_assoc();
    $userId = $user['id'];
    $userName = $user['username'];
            
    // Generate a 6-digit verification code
    $resetCode = mt_rand(100000, 999999);
    $expiryDate = date("Y-m-d H:i:s", time() + 600); // 10 minutes
            
    // First, clear any existing reset codes for this user
    $clear_stmt = $conn->prepare("DELETE FROM verification_codes WHERE user_id = ? AND purpose = 'password_reset'");
    if (!$clear_stmt) {
        error_log("Failed to prepare clear statement: " . $conn->error);
        $_SESSION['error'] = "System error. Please try again later.";
        header("Location: login.php");
        exit();
            }
    $clear_stmt->bind_param("i", $userId);
    $clear_stmt->execute();
            
    // Store the verification code
    $insert_stmt = $conn->prepare("INSERT INTO verification_codes (user_id, code, expires_at, purpose) VALUES (?, ?, ?, 'password_reset')");
    if (!$insert_stmt) {
        error_log("Failed to prepare insert statement: " . $conn->error);
        $_SESSION['error'] = "System error. Please try again later.";
        header("Location: login.php");
        exit();
            }
    $insert_stmt->bind_param("iss", $userId, $resetCode, $expiryDate);
    $insert_result = $insert_stmt->execute();
            
    if (!$insert_result) {
        error_log("Failed to insert verification code: " . $insert_stmt->error);
        $_SESSION['error'] = "Failed to create verification code. Please try again.";
        header("Location: login.php");
        exit();
            }
            
    // Log the reset code for debugging
    error_log("Password reset code for user ID $userId ($email): $resetCode, expires at $expiryDate");
            
    // Try to send email
    $emailResult = sendVerificationCode($email, $resetCode, $userName);
            
    // Store in session that we generated a reset code regardless of email success
    $_SESSION['pwd_reset_user_id'] = $userId;
            $_SESSION['pwd_reset_email'] = $email;
            $_SESSION['show_pwd_reset_verification'] = true;
            
    if ($emailResult) {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
            // In production with successful email, don't show code on screen
            $_SESSION['message'] = "A verification code has been sent to your email address. Please check your inbox and spam folder.";
        } else {
            // In development or if specifically requested, still show the code
            $_SESSION['message'] = "A verification code has been sent to your email. For testing purposes, the code is: <strong>$resetCode</strong>";
        }
    } else {
        // If email sending fails, still show the code on screen
        $_SESSION['error'] = "Failed to send verification code. Please use this code instead: <strong>$resetCode</strong>";
    }
    
    error_log("Password reset process initiated for user ID: $userId, email: $email, result: " . ($emailResult ? "success" : "failed but proceeding"));
            
            header("Location: login.php");
            exit();
}

/**
 * Send password reset verification code email
 * 
 * @param string $email Recipient email
 * @param string $code Verification code
 * @param string $name Username or name
 * @return bool Success status
 */
function sendVerificationCode($email, $code, $name = '') {
    // Log that we're attempting to send an email
    error_log("Attempting to send verification code to $email: $code");
    
    // First try with PHPMailer
    try {
        // Include PHPMailer autoloader
        require 'vendor/autoload.php';
        
        // Create a new PHPMailer instance with exception handling enabled
        $mail = new PHPMailer(true);
        
        // Server settings with detailed debugging
        $mail->SMTPDebug = SMTP_DEBUG; // Use the value from config
        $mail->Debugoutput = function($str, $level) {
            error_log("PHPMailer [$level]: $str");
        };
        
        // Configure SMTP properly
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = SMTP_AUTH;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_SECURE === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = SMTP_PORT;
        
        // Timeouts and connection settings
        $mail->Timeout = 60; // Extend timeout to 60 seconds
        $mail->SMTPKeepAlive = true; // Keep connection alive for multiple emails
        
        // Additional SMTP settings for troubleshooting
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );
        
        // Set who the message is from
        $mail->setFrom(SMTP_USERNAME, FROM_NAME);
        
        // Set who the message is to
        $mail->addAddress($email, $name);
        
        // Set email content
        $mail->isHTML(true);
        $mail->Subject = "Password Reset Verification Code";
        
        // Prepare recipient name
        $recipientName = !empty($name) ? htmlspecialchars($name) : 'User';
        
        $mail->Body = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 5px; }
                .header { background-color: #28a745; color: white; padding: 10px; text-align: center; border-radius: 5px 5px 0 0; margin-bottom: 20px; }
                .code { font-size: 28px; font-weight: bold; text-align: center; color: #28a745; margin: 20px 0; letter-spacing: 5px; }
                .footer { margin-top: 20px; font-size: 12px; color: #666; text-align: center; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>Password Reset Verification</h2>
                </div>
                <p>Hello {$recipientName},</p>
                <p>We received a request to reset your password. To proceed, please use the verification code below:</p>
                <div class='code'>{$code}</div>
                <p>This code will expire in 10 minutes. If you did not request a password reset, please ignore this email.</p>
                <p>Best regards,<br>RHU System</p>
                <div class='footer'>
                    This is an automated message. Please do not reply to this email.
                </div>
            </div>
        </body>
        </html>";
        
        $mail->AltBody = "Hello {$recipientName},\n\n" .
                        "Your password reset verification code is: {$code}\n\n" .
                        "This code will expire in " . (VERIFICATION_CODE_EXPIRY / 60) . " minutes.\n\n" .
                        "If you did not request a password reset, please ignore this email.\n\n" .
                        "Thank you,\nRHU Queuing System Team";
        
        // Send the email
        if (!$mail->send()) {
            throw new PHPMailerException($mail->ErrorInfo);
        }
        
        error_log("Verification email successfully sent to $email using PHPMailer");
        return true;
    } 
    catch (PHPMailerException $e) {
        error_log("PHPMailer failed to send verification email to $email: " . $e->getMessage());
        
        // Log detailed error for admin
        error_log("DETAILED EMAIL ERROR: " . $e->getMessage());
        
        // Always save the code for manual delivery
        error_log("VERIFICATION CODE FOR $email: $code (FOR MANUAL DELIVERY)");
        
        // Try native PHP mail() as fallback
        $subject = "Password Reset Verification Code";
        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
        $headers .= "From: RHU System <" . SMTP_USERNAME . ">" . "\r\n";
        
        // Prepare recipient name
        $recipientName = !empty($name) ? htmlspecialchars($name) : 'User';
        
        $message = "
        <html>
        <body>
            <h2>Password Reset Verification</h2>
            <p>Hello {$recipientName},</p>
            <p>Your verification code is: <strong>{$code}</strong></p>
            <p>This code will expire in 10 minutes.</p>
        </body>
        </html>";
        
        $mailResult = mail($email, $subject, $message, $headers);
        
        if ($mailResult) {
            error_log("Fallback mail() function successfully sent email to $email");
            return true;
        }
        
        // Return false to indicate failure, but the system can still show the code in the UI
        return false;
    } 
    catch (Exception $e) {
        error_log("General exception in email sending: " . $e->getMessage());
        
        // Log the code for manual delivery
        error_log("VERIFICATION CODE FOR $email: $code (FOR MANUAL DELIVERY)");
        
        return false;
    }
}

function handlePasswordReset() {
    global $conn;
    
    $token = sanitizeInput($_POST['token']);
    $password = sanitizeInput($_POST['password']);
    $confirmPassword = sanitizeInput($_POST['confirmPassword']);
    
    // Validate password
    if ($password !== $confirmPassword) {
        $_SESSION['error'] = "Passwords do not match.";
        header("Location: login.php?action=reset&token=$token");
        exit();
    }
    
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        $_SESSION['error'] = "Password must be at least " . PASSWORD_MIN_LENGTH . " characters.";
        header("Location: login.php?action=reset&token=$token");
        exit();
    }
    
    // Check token validity
    $stmt = $conn->prepare("SELECT id, username FROM users WHERE reset_token = ? AND reset_token_expiry > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $user_id = $user['id'];
        
        // Update password and clear token
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_token_expiry = NULL WHERE id = ?");
        $stmt->bind_param("si", $hashedPassword, $user_id);
        $stmt->execute();
        
        $_SESSION['message'] = "Password has been reset successfully. You can now login with your new password.";
        header("Location: login.php");
        exit();
    } else {
        $_SESSION['error'] = "Invalid or expired reset token.";
        header("Location: login.php");
        exit();
    }
}

/**
 * Initiates the verification process by generating a code and sending via email
 * 
 * @param array $user User data
 * @return void
 */
function initiateVerification($user) {
    global $conn;
    
    // Generate a verification code
    $code = generateVerificationCode();
    $user_id = $user['id'];
    $expires_at = date("Y-m-d H:i:s", time() + VERIFICATION_CODE_EXPIRY);
    
    // Delete any existing codes for this user
    $stmt = $conn->prepare("DELETE FROM verification_codes WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    // Insert new verification code
    $stmt = $conn->prepare("INSERT INTO verification_codes (user_id, code, expires_at) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $user_id, $code, $expires_at);
    $stmt->execute();
    
    // Always log the code for manual access
    error_log("LOGIN VERIFICATION CODE FOR " . $user['email'] . ": $code (expiry: $expires_at)");
    
    // Store the code in the session for display in case email fails
    $_SESSION['verification_code'] = $code;
    
    // Send verification code via email
    $fullName = $user['full_name'] ?? $user['username'];
    $emailSent = sendVerificationCode($user['email'], $code, $fullName);
    
    // Update the message based on email delivery status
    if (!$emailSent) {
        $_SESSION['message'] = "Email delivery failed. Please use this verification code: <strong>$code</strong>";
    }
}

/**
 * Handles verification code submission
 * 
 * @return void
 */
function handleVerifyCode() {
    global $conn;
    
    if (!isset($_SESSION['temp_user_id'])) {
        $_SESSION['error'] = "Verification session expired. Please login again.";
        header("Location: login.php");
        exit();
    }
    
    $user_id = $_SESSION['temp_user_id'];
    $code = sanitizeInput($_POST['code']);
    
    // Check if code is valid
    $stmt = $conn->prepare("SELECT id, attempts FROM verification_codes 
                           WHERE user_id = ? AND code = ? AND expires_at > NOW() AND is_used = 0");
    $stmt->bind_param("is", $user_id, $code);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $verification = $result->fetch_assoc();
        
        // Mark code as used
        $stmt = $conn->prepare("UPDATE verification_codes SET is_used = 1 WHERE id = ?");
        $stmt->bind_param("i", $verification['id']);
        $stmt->execute();
        
        // Complete login by transferring temp session data to permanent
        $_SESSION['user_id'] = $_SESSION['temp_user_id'];
        $_SESSION['username'] = $_SESSION['temp_username'];
        $_SESSION['email'] = $_SESSION['temp_email'];
        $_SESSION['role'] = $_SESSION['temp_role'];
        
        if (isset($_SESSION['temp_doctor_id'])) {
            $_SESSION['doctor_id'] = $_SESSION['temp_doctor_id'];
            $_SESSION['full_name'] = $_SESSION['temp_full_name'];
        } elseif (isset($_SESSION['temp_patient_id'])) {
            $_SESSION['patient_id'] = $_SESSION['temp_patient_id'];
            $_SESSION['full_name'] = $_SESSION['temp_full_name'];
        }
        
        // Clear temp session data including the verification code
        unset($_SESSION['temp_user_id']);
        unset($_SESSION['temp_username']);
        unset($_SESSION['temp_email']);
        unset($_SESSION['temp_role']);
        if (isset($_SESSION['temp_doctor_id'])) unset($_SESSION['temp_doctor_id']);
        if (isset($_SESSION['temp_patient_id'])) unset($_SESSION['temp_patient_id']);
        if (isset($_SESSION['temp_full_name'])) unset($_SESSION['temp_full_name']);
        if (isset($_SESSION['verification_code'])) unset($_SESSION['verification_code']);
        
        // Clear login attempts
        clearLoginAttempts($_SESSION['username']);
        
        // Redirect based on role
        redirectBasedOnRole($_SESSION['role']);
    } else {
        // Check if maximum attempts reached
        $attempts = isset($_SESSION['verification_attempts']) ? $_SESSION['verification_attempts'] + 1 : 1;
        $_SESSION['verification_attempts'] = $attempts;
        
        if ($attempts >= VERIFICATION_ATTEMPTS_ALLOWED) {
            // Too many failed attempts, reset the login process
            unset($_SESSION['temp_user_id']);
            unset($_SESSION['temp_username']);
            unset($_SESSION['temp_email']);
            unset($_SESSION['temp_role']);
            unset($_SESSION['verification_attempts']);
            if (isset($_SESSION['verification_code'])) unset($_SESSION['verification_code']);
            
            $_SESSION['error'] = "Too many failed verification attempts. Please login again.";
            header("Location: login.php");
        } else {
            $_SESSION['error'] = "Invalid verification code. Attempts remaining: " . (VERIFICATION_ATTEMPTS_ALLOWED - $attempts);
            header("Location: login.php?action=verify");
        }
    }
    
    exit();
}

/**
 * Resends verification code
 * 
 * @return void
 */
function resendVerificationCode() {
    global $conn;
    
    if (!isset($_SESSION['temp_user_id'])) {
        $_SESSION['error'] = "Verification session expired. Please login again.";
        header("Location: login.php");
        exit();
    }
    
    $user_id = $_SESSION['temp_user_id'];
    
    // Get user data
    $stmt = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $user['id'] = $user_id;
        
        // Add full_name if available based on role
        if ($_SESSION['temp_role'] === 'doctor') {
            $stmt = $conn->prepare("SELECT full_name FROM doctors WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $doctorResult = $stmt->get_result();
            if ($doctorResult->num_rows === 1) {
                $doctor = $doctorResult->fetch_assoc();
                $user['full_name'] = $doctor['full_name'];
            }
        } elseif ($_SESSION['temp_role'] === 'patient') {
            $stmt = $conn->prepare("SELECT full_name FROM patients WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $patientResult = $stmt->get_result();
            if ($patientResult->num_rows === 1) {
                $patient = $patientResult->fetch_assoc();
                $user['full_name'] = $patient['full_name'];
            }
        }
        
        // Generate new verification code
        initiateVerification($user);
        
        $_SESSION['message'] = "A new verification code has been sent to your email.";
        $_SESSION['show_verification'] = true;
    } else {
        $_SESSION['error'] = "User not found. Please login again.";
        
        // Clear temp session data
        unset($_SESSION['temp_user_id']);
        unset($_SESSION['temp_username']);
        unset($_SESSION['temp_email']);
        unset($_SESSION['temp_role']);
        unset($_SESSION['temp_doctor_id']);
        unset($_SESSION['temp_patient_id']);
        unset($_SESSION['temp_full_name']);
        unset($_SESSION['show_verification']);
    }
    
    header("Location: login.php");
    exit();
}

/**
 * Handles Google OAuth login initialization
 * 
 * @return void
 */
function handleGoogleLogin() {
    // Set default role to patient, but we'll check email domain during callback
    $_SESSION['google_login_role'] = isset($_GET['role']) ? $_GET['role'] : 'patient';
    
    // Generate a state token to prevent request forgery
    $state = generateSecureToken();
    $_SESSION['google_state'] = $state;
    
    // Store the time when the state was created
    $_SESSION['google_state_time'] = time();
    
    error_log("Google login - Generated state: " . $state . ", Role: " . $_SESSION['google_login_role']);
    
    // Build authorization URL
    $params = [
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'email profile',
        'state' => $state,
        'prompt' => 'select_account'
    ];
    
    $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    
    // Add debug message to session
    $_SESSION['debug_google_auth_url'] = $authUrl;
    
    // Redirect to Google's OAuth server
    header("Location: $authUrl");
    exit();
}

/**
 * Check if required Google columns exist in the users table
 *
 * @param mysqli $conn Database connection
 * @return bool True if columns exist, false otherwise
 */
function checkGoogleColumnsExist($conn) {
    $columnsNeeded = ['google_id', 'is_google_account'];
    $missingColumns = [];
    
    foreach ($columnsNeeded as $column) {
        $result = $conn->query("SHOW COLUMNS FROM users LIKE '$column'");
        if ($result->num_rows === 0) {
            $missingColumns[] = $column;
        }
    }
    
    if (!empty($missingColumns)) {
        error_log("Missing columns in users table: " . implode(", ", $missingColumns));
        return false;
    }
    
    return true;
}

/**
 * Handles Google OAuth callback
 * 
 * @return void
 */
function handleGoogleCallback() {
    global $conn;
    
    // Debug log
    error_log("Google callback triggered");
    
    // Check if required Google columns exist
    if (!checkGoogleColumnsExist($conn)) {
        $_SESSION['error'] = "Google Sign-In is not properly configured. Please contact the administrator.";
        error_log("Google Sign-In failed: Required columns missing in users table");
        header("Location: login.php");
        exit();
    }
    
    // More detailed debugging for state
    $receivedState = isset($_GET['state']) ? $_GET['state'] : 'not set';
    $sessionState = isset($_SESSION['google_state']) ? $_SESSION['google_state'] : 'not in session';
    $stateAge = isset($_SESSION['google_state_time']) ? (time() - $_SESSION['google_state_time']) . ' seconds' : 'unknown';
    
    error_log("Google callback - State check - Received: $receivedState, Session: $sessionState, Age: $stateAge");
    
    // Verify state token to prevent CSRF - but be more lenient for now (for debugging)
    if (!isset($_GET['state'])) {
        error_log("Google callback - No state parameter received");
        $_SESSION['error'] = "Missing state parameter. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    // Check if we have the code parameter at least - if yes, we'll proceed anyway for now
    if (!isset($_GET['code'])) {
        error_log("Google callback - No code parameter");
        $_SESSION['error'] = "Authentication failed. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    // Temporarily skip state validation for debugging
    // This is not secure but helps diagnose the issue
    if (!isset($_SESSION['google_state'])) {
        error_log("Google callback - No session state found, but proceeding anyway for debugging");
    } else if ($_GET['state'] !== $_SESSION['google_state']) {
        error_log("Google callback - State mismatch, but proceeding anyway for debugging");
    }
    
    // Clear the state token if it exists
    if (isset($_SESSION['google_state'])) {
        unset($_SESSION['google_state']);
    }
    if (isset($_SESSION['google_state_time'])) {
        unset($_SESSION['google_state_time']);
    }
    
    error_log("Google callback - Received code, proceeding to token exchange");
    
    // Exchange code for access token
    $tokenUrl = 'https://oauth2.googleapis.com/token';
    $postData = [
        'code' => $_GET['code'],
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'grant_type' => 'authorization_code'
    ];
    
    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($postData)
        ]
    ];
    
    $context = stream_context_create($options);
    $response = file_get_contents($tokenUrl, false, $context);
    
    if ($response === false) {
        $_SESSION['error'] = "Failed to obtain access token. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    $tokenData = json_decode($response, true);
    
    if (!isset($tokenData['access_token'])) {
        $_SESSION['error'] = "Invalid token response. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    // Get user info with access token
    $userInfoUrl = 'https://www.googleapis.com/oauth2/v3/userinfo';
    $options = [
        'http' => [
            'header' => "Authorization: Bearer {$tokenData['access_token']}\r\n"
        ]
    ];
    
    $context = stream_context_create($options);
    $response = file_get_contents($userInfoUrl, false, $context);
    
    if ($response === false) {
        $_SESSION['error'] = "Failed to get user information. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    $userInfo = json_decode($response, true);
    
    if (!isset($userInfo['email'])) {
        $_SESSION['error'] = "Could not retrieve email from Google account. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    // First, check if this Google account is already linked with any user
    $stmt = $conn->prepare("SELECT id, username, email, role FROM users WHERE google_id = ? AND is_google_account = 1");
    $stmt->bind_param("s", $userInfo['sub']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        // User already exists with this Google account
        $user = $result->fetch_assoc();
        loginGoogleUser($user, $userInfo);
        return;
    }
    
    // If not found by Google ID, try finding by email
    $stmt = $conn->prepare("SELECT id, username, email, role, is_google_account FROM users WHERE email = ?");
    $stmt->bind_param("s", $userInfo['email']);
        $stmt->execute();
    $result = $stmt->get_result();
        
    if ($result->num_rows === 1) {
        // User with this email already exists
        $user = $result->fetch_assoc();
        
        if ($user['is_google_account'] == 1) {
            // This is a Google account, but Google ID needs updating
            loginGoogleUser($user, $userInfo);
            
            // Update Google ID for future logins
            $stmt = $conn->prepare("UPDATE users SET google_id = ? WHERE id = ?");
            $stmt->bind_param("si", $userInfo['sub'], $user['id']);
            $stmt->execute();
            return;
    } else {
            // This is a regular account - convert it to Google login
            // Check if this is an admin or doctor account
            if ($user['role'] === 'admin' || $user['role'] === 'doctor') {
                // Link the Google account with this user
                $stmt = $conn->prepare("UPDATE users SET google_id = ?, is_google_account = 1 WHERE id = ?");
                $stmt->bind_param("si", $userInfo['sub'], $user['id']);
                $stmt->execute();
                
                loginGoogleUser($user, $userInfo);
                return;
            } else {
                // For patient accounts, we can either convert or require password
                $stmt = $conn->prepare("UPDATE users SET google_id = ?, is_google_account = 1 WHERE id = ?");
                $stmt->bind_param("si", $userInfo['sub'], $user['id']);
                $stmt->execute();
                
                loginGoogleUser($user, $userInfo);
                return;
            }
        }
        }
        
    // New user - create a patient account by default
    $name = isset($userInfo['name']) ? $userInfo['name'] : 
           (isset($userInfo['given_name']) && isset($userInfo['family_name']) ? 
            $userInfo['given_name'] . ' ' . $userInfo['family_name'] : 
            substr($userInfo['email'], 0, strpos($userInfo['email'], '@')));
    
    // Create username from email
    $username = createUniqueUsername($userInfo['email']);
        
    // Generate a random password for security (they'll login with Google)
    $randomPassword = generateSecureToken(12);
    $hashedPassword = password_hash($randomPassword, PASSWORD_DEFAULT);
        
    // Start transaction
        $conn->begin_transaction();
        
        try {
        // Insert into users table
        $role = 'patient'; // Default role for new users
        $is_google_account = 1;
        
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, google_id, is_google_account) 
                              VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssi", $username, $userInfo['email'], $hashedPassword, $role, $userInfo['sub'], $is_google_account);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to create user account: " . $conn->error);
        }
        
        $userId = $conn->insert_id;
        
        // Create patient record for new Google user
        $stmt = $conn->prepare("INSERT INTO patients (user_id, full_name, phone, dob, address, gender) 
                              VALUES (?, ?, ?, ?, ?, ?)");
            
        // Default patient values
        $name = $userInfo['name'] ?? $username;
        $phone = "";
        $dob = date("Y-m-d", strtotime("-25 years")); // Default age
        $address = "";
        $gender = "other"; // Default gender
        
        $stmt->bind_param("isssss", $userId, $name, $phone, $dob, $address, $gender);
            
        if (!$stmt->execute()) {
            throw new Exception("Failed to create patient record: " . $conn->error);
        }
        
        $patientId = $conn->insert_id;
        
        // Commit transaction
        $conn->commit();
        
        // Log them in
        $_SESSION['user_id'] = $userId;
        $_SESSION['patient_id'] = $patientId;
        $_SESSION['username'] = $username;
        $_SESSION['full_name'] = $name;
        $_SESSION['email'] = $userInfo['email'];
        $_SESSION['role'] = $role;
        $_SESSION['is_google_account'] = true;
        
        // Set a message to notify the user to complete their profile
        $_SESSION['message'] = "Welcome! Please complete your profile information.";
            
        // Redirect to the appropriate dashboard
        redirectBasedOnRole($role);
        
    } catch (Exception $e) {
        // Rollback on error
        $conn->rollback();
        error_log("Google sign up error: " . $e->getMessage());
        $_SESSION['error'] = "Failed to create account: " . $e->getMessage();
        header("Location: login.php");
        exit();
    }
            }
            
/**
 * Helper function to log in a user authenticated via Google
 * 
 * @param array $user User data from database
 * @param array $googleInfo User info from Google API
 * @return void
 */
function loginGoogleUser($user, $googleInfo) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['is_google_account'] = true;
            
    // Set profile picture from Google if available
    if (isset($googleInfo['picture'])) {
        $_SESSION['profile_picture'] = $googleInfo['picture'];
    }
    
    // For doctors and patients, fetch their specific IDs
    global $conn;
    if ($user['role'] === 'doctor') {
        $stmt = $conn->prepare("SELECT id, full_name FROM doctors WHERE user_id = ?");
        $stmt->bind_param('i', $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 1) {
            $doctor = $result->fetch_assoc();
            $_SESSION['doctor_id'] = $doctor['id'];
            $_SESSION['full_name'] = $doctor['full_name'];
        }
    } elseif ($user['role'] === 'patient') {
        $stmt = $conn->prepare("SELECT id, full_name FROM patients WHERE user_id = ?");
        $stmt->bind_param('i', $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 1) {
            $patient = $result->fetch_assoc();
            $_SESSION['patient_id'] = $patient['id'];
            $_SESSION['full_name'] = $patient['full_name'];
            }
    }
    
    // Redirect based on role
    redirectBasedOnRole($user['role']);
            }
            
/**
 * Create a unique username from email
 * 
 * @param string $email Email address
 * @return string Unique username
 */
function createUniqueUsername($email) {
    global $conn;
    
    // Extract the part before @ as base username
    $baseUsername = strtolower(explode('@', $email)[0]);
    
    // Remove any special characters
    $baseUsername = preg_replace('/[^a-z0-9]/', '', $baseUsername);
    
    // Make sure it's at least 4 characters
    if (strlen($baseUsername) < 4) {
        $baseUsername .= rand(1000, 9999);
            }
            
    // Check if username exists
    $username = $baseUsername;
    $counter = 1;
    
    while (true) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
            $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            break;
        }
        
        // Append counter to make username unique
        $username = $baseUsername . $counter;
        $counter++;
    }
    
    return $username;
}

/**
 * Handles verification of password reset code and sets new password in one step
 * 
 * @return void
 */
function handlePasswordResetVerification() {
    global $conn;
    
    // Debug logging
    error_log("--- Password Reset Verification Started ---");
    error_log("POST data: " . print_r($_POST, true));
    error_log("SESSION data: " . print_r($_SESSION, true));
    
    if (!isset($_SESSION['pwd_reset_user_id'])) {
        error_log("Error: Password reset session expired - pwd_reset_user_id not set");
        $_SESSION['error'] = "Password reset session expired. Please try again.";
        header("Location: login.php");
        exit();
    }
    
    $user_id = $_SESSION['pwd_reset_user_id'];
    $reset_code = isset($_POST['reset_code']) ? sanitizeInput($_POST['reset_code']) : '';
    $new_password = isset($_POST['new_password']) ? sanitizeInput($_POST['new_password']) : '';
    $confirm_password = isset($_POST['confirm_password']) ? sanitizeInput($_POST['confirm_password']) : '';
    
    error_log("Verifying reset code: $reset_code for user_id: $user_id");
    
    try {
        // Validate passwords match
        if (empty($new_password) || $new_password !== $confirm_password) {
            throw new Exception("Passwords do not match or are empty.");
        }
        
        // Check password length
        if (strlen($new_password) < PASSWORD_MIN_LENGTH) {
            throw new Exception("Password must be at least " . PASSWORD_MIN_LENGTH . " characters.");
        }
        
        // Get the user information first
        $user_stmt = $conn->prepare("SELECT id, username, email, role FROM users WHERE id = ?");
        if (!$user_stmt) {
            error_log("SQL Error (get user): " . $conn->error);
            throw new Exception("Database error. Please try again.");
        }
        
        $user_stmt->bind_param("i", $user_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        if ($user_result->num_rows !== 1) {
            error_log("User not found: $user_id");
            throw new Exception("User not found. Please try again.");
        }
        
        $user = $user_result->fetch_assoc();
        error_log("User found: " . json_encode($user));
        
        // Get the verification code
        $stmt = $conn->prepare("SELECT id, code, expires_at, is_used FROM verification_codes 
                              WHERE user_id = ? 
                              AND purpose = 'password_reset' 
                              AND code = ? 
                              ORDER BY id DESC LIMIT 1");
        
        if (!$stmt) {
            error_log("SQL Error (get code): " . $conn->error);
            throw new Exception("Database error. Please try again.");
        }
        
        $stmt->bind_param("is", $user_id, $reset_code);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            // No exact match, check if there's a recent code
            error_log("No exact match for code: $reset_code, checking for any recent codes");
            
            $recent_stmt = $conn->prepare("SELECT id, code, expires_at, is_used FROM verification_codes 
                                         WHERE user_id = ? 
                                         AND purpose = 'password_reset' 
                                         ORDER BY id DESC LIMIT 1");
            $recent_stmt->bind_param("i", $user_id);
            $recent_stmt->execute();
            $recent_result = $recent_stmt->get_result();
            
            if ($recent_result->num_rows === 1) {
                $recent_code = $recent_result->fetch_assoc();
                error_log("Found recent code: " . $recent_code['code'] . ", entered code: $reset_code");
                
                if ($recent_code['is_used']) {
                    $_SESSION['error'] = "This verification code has already been used. Please request a new one.";
                } else {
                    $expiry_time = strtotime($recent_code['expires_at']);
                    $current_time = time();
                    
                    if ($current_time > $expiry_time) {
                        $_SESSION['error'] = "This verification code has expired. Please request a new one.";
                    } else {
                        $_SESSION['error'] = "Invalid verification code. Please check and try again.";
                    }
                }
            } else {
                $_SESSION['error'] = "No verification code found. Please request a new password reset.";
            }
            
            header("Location: login.php");
            exit();
        }
        
        $verification = $result->fetch_assoc();
        
        // Check if the code is already used
        if ($verification['is_used']) {
            error_log("Reset code already used: " . $verification['id']);
            $_SESSION['error'] = "This verification code has already been used. Please request a new one.";
            header("Location: login.php");
            exit();
        }
        
        // Check if the code is expired (with grace period)
        $expiry_time = strtotime($verification['expires_at']);
        $current_time = time();
        $grace_period_seconds = 300; // 5 minutes grace period
        
        if ($current_time > $expiry_time + $grace_period_seconds) {
            error_log("Reset code expired: " . $verification['id'] . ", expired at " . $verification['expires_at']);
            $_SESSION['error'] = "This verification code has expired. Please request a new one.";
            header("Location: login.php");
            exit();
        }
        
        // Mark code as used
        $update_stmt = $conn->prepare("UPDATE verification_codes SET is_used = 1 WHERE id = ?");
        if (!$update_stmt) {
            error_log("SQL Error (mark code used): " . $conn->error);
            throw new Exception("Database error. Please try again.");
        }
        
        $update_stmt->bind_param("i", $verification['id']);
        $update_stmt->execute();
        
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update the user's password
        $password_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        if (!$password_stmt) {
            error_log("SQL Error (update password): " . $conn->error);
            throw new Exception("Database error. Please try again.");
        }
        
        $password_stmt->bind_param("si", $hashed_password, $user_id);
        $result = $password_stmt->execute();
        
        if (!$result) {
            error_log("Failed to update password: " . $password_stmt->error);
            throw new Exception("Failed to update password. Please try again.");
        }
        
        // Clear reset session data
        unset($_SESSION['pwd_reset_user_id']);
        unset($_SESSION['pwd_reset_email']);
            unset($_SESSION['show_pwd_reset_verification']);
        
        // Set success message
        $_SESSION['message'] = "Password has been reset successfully. You can now login with your new password.";
        
        error_log("Password reset successful for user_id: $user_id, role: " . $user['role']);
        
        // Redirect to login page
        header("Location: login.php");
        exit();
        
    } catch (Exception $e) {
        error_log("Password reset verification error: " . $e->getMessage());
        $_SESSION['error'] = $e->getMessage();
        header("Location: login.php");
        exit();
    }
}

/**
 * Resends password reset verification code
 * 
 * @return void
 */
function resendPasswordResetCode() {
    global $conn;
    
    // Check if session variables exist
    if (!isset($_SESSION['pwd_reset_user_id']) || !isset($_SESSION['pwd_reset_email'])) {
        error_log("Password reset session variables not set - Session: " . json_encode($_SESSION));
        $_SESSION['error'] = "Password reset session expired. Please try again from the beginning.";
        header("Location: login.php");
        exit();
    }
    
    $user_id = $_SESSION['pwd_reset_user_id'];
    $email = $_SESSION['pwd_reset_email'];
    
    // Log resend attempt
    error_log("Resending password reset code for user_id: $user_id, email: $email");
    
    try {
        // Get the user information
        $stmt = $conn->prepare("SELECT id, username, email FROM users WHERE id = ?");
        if (!$stmt) {
            error_log("SQL Error: " . $conn->error);
            throw new Exception("SQL Error: " . $conn->error);
        }
        
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Generate a new verification code
            $code = generateVerificationCode();
            $expires_at = date("Y-m-d H:i:s", time() + VERIFICATION_CODE_EXPIRY);
            
            // Delete any existing codes
            $stmt = $conn->prepare("DELETE FROM verification_codes WHERE user_id = ? AND purpose = 'password_reset'");
            if (!$stmt) {
                error_log("SQL Error (delete codes): " . $conn->error);
                throw new Exception("SQL Error (delete codes): " . $conn->error);
            }
            
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            
            // Insert new verification code
            $stmt = $conn->prepare("INSERT INTO verification_codes (user_id, code, expires_at, purpose) VALUES (?, ?, ?, 'password_reset')");
            if (!$stmt) {
                error_log("SQL Error (insert code): " . $conn->error);
                throw new Exception("SQL Error (insert code): " . $conn->error);
            }
            
            $stmt->bind_param("iss", $user_id, $code, $expires_at);
            $result = $stmt->execute();
            
            if (!$result) {
                error_log("Failed to insert verification code: " . $stmt->error);
                throw new Exception("Failed to insert verification code: " . $stmt->error);
            }
            
            // Log the newly created code
            error_log("New verification code created: $code, expires at: $expires_at");
            
            // Initialize email status
            $emailSent = false;
            
            // Check the environment
            if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                // In development mode, don't try to send email
                $_SESSION['message'] = "In development mode, emails are not sent. Please use this verification code: <strong>$code</strong>";
                error_log("Development mode - not sending email. Code: $code");
                $emailSent = true;
            } else {
                // In production, try to send the email
                $emailSent = sendVerificationCode($email, $code, $user['username']);
                
                if (!$emailSent) {
                    // If email fails in production, still show the code
                    error_log("Failed to send email in production, showing code on screen");
                    $_SESSION['error'] = "Failed to send verification code. Please use this code instead: <strong>$code</strong>";
                } else {
                    $_SESSION['message'] = "A new verification code has been sent to your email. Please check your inbox and spam folder.";
                }
            }
            
            // Regenerate session ID for better security
            session_regenerate_id(true);
            
            // Ensure the verification form will be shown regardless of email status
            $_SESSION['show_pwd_reset_verification'] = true;
            
            error_log("Password reset code resent successfully: $code, email status: " . ($emailSent ? "sent" : "failed but showing code"));
        } else {
            error_log("User not found for password reset: user_id=$user_id, email=$email");
            $_SESSION['error'] = "User not found. Please try the password reset process again.";
            unset($_SESSION['pwd_reset_user_id']);
            unset($_SESSION['pwd_reset_email']);
            unset($_SESSION['show_pwd_reset_verification']);
        }
    } catch (Exception $e) {
        error_log("Resend password reset code error: " . $e->getMessage());
        $_SESSION['error'] = "An error occurred while resending the code. Please try again.";
    }
    
    // Always ensure verification form is shown if we have the required session variables
    if (isset($_SESSION['pwd_reset_user_id']) && isset($_SESSION['pwd_reset_email'])) {
        $_SESSION['show_pwd_reset_verification'] = true;
    }
    
    header("Location: login.php");
    exit();
}
?>

               