<?php
// Include configuration
require_once 'config.php';

// Check if user is already logged in or Google auth is complete
if (isset($_SESSION['user_id']) || (isset($_SESSION['auth_complete']) && $_SESSION['auth_complete'] === true)) {
    // If auth_complete flag is set, ensure we have the required session variables
    if (isset($_SESSION['auth_complete']) && !isset($_SESSION['user_id'])) {
        // Something went wrong with the auth process
        unset($_SESSION['auth_complete']);
        $_SESSION['error'] = "Authentication process was incomplete. Please try again.";
    } else {
        // Redirect based on user role or directly to patient dashboard for Google auth
        if (isset($_SESSION['role'])) {
            redirectBasedOnRole($_SESSION['role']);
        } else {
            // Default to patient dashboard if somehow role is missing
            header("Location: dashboard/patient-dashboard.php");
            exit();
        }
    }
}

// Handle password reset
$showResetForm = false;
$resetToken = '';

if (isset($_GET['action']) && $_GET['action'] === 'reset' && isset($_GET['token'])) {
    $resetToken = sanitizeInput($_GET['token']);
    
    // Verify token is valid
    $stmt = $conn->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_token_expiry > NOW()");
    $stmt->bind_param("s", $resetToken);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $showResetForm = true;
    } else {
        $_SESSION['error'] = "Invalid or expired reset token.";
    }
}

// Debug information for Google OAuth
$debugGoogleOAuth = isset($_SESSION['debug_google_auth_url']) ? $_SESSION['debug_google_auth_url'] : null;
if ($debugGoogleOAuth) {
    unset($_SESSION['debug_google_auth_url']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RHU Queuing System</title>
    <!-- Bootstrap CSS from CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome from CDN -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Sign-In API -->
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .auth-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .auth-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            width: 480px;
            max-width: 100%;
        }
        .auth-header {
            background-color: #28a745;
            color: white;
            padding: 20px 15px;
            text-align: center;
        }
        .auth-logo {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .header-logo {
            width: 100px;
            height: 100px;
            object-fit: contain;
            border-radius: 50%;
            background-color: white;
            padding: 3px;
            margin: 0 10px;
        }
        .auth-header p {
            font-size: 14px;
            margin: 0;
        }
        .auth-title {
            font-size: 22px;
            font-weight: 600;
            margin: 0;
            padding: 15px 0;
            letter-spacing: 0.5px;
        }
        .auth-form {
            display: none;
            padding: 30px;
        }
        .auth-form.active {
            display: block;
        }
        .form-control {
            border-radius: 8px;
            padding: 12px 15px;
            height: auto;
            border: 1px solid #ced4da;
            margin-bottom: 15px;
        }
        .form-control:focus {
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.25);
            border-color: #28a745;
        }
        .form-select {
            border-radius: 8px;
            padding: 12px 15px;
            height: auto;
            border: 1px solid #ced4da;
            margin-bottom: 15px;
        }
        .form-select:focus {
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.25);
            border-color: #28a745;
        }
        .btn-primary {
            background-color: #28a745;
            border-color: #28a745;
            border-radius: 8px;
            padding: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .btn-primary:hover, .btn-primary:focus {
            background-color: #218838;
            border-color: #218838;
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.25);
        }
        .toggle-auth {
            cursor: pointer;
            color: #28a745;
            text-decoration: underline;
            font-weight: 500;
        }
        .toggle-auth:hover {
            text-decoration: none;
        }
        .auth-divider {
            margin: 20px 0;
            position: relative;
            text-align: center;
        }
        .auth-divider span {
            background-color: #fff;
            padding: 0 15px;
            position: relative;
            z-index: 1;
            color: #6c757d;
        }
        .auth-divider:before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background-color: #dee2e6;
            z-index: 0;
        }
        .alert {
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        label {
            font-weight: 500;
            margin-bottom: 8px;
            color: #495057;
        }
        .google-btn {
            background-color: #ffffff;
            color: #555;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 12px;
            width: 100%;
            max-width: 100%;
            height: auto;
            margin: 0 0 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            font-weight: 500;
            font-size: 16px;
        }
        .google-btn img {
            width: 24px;
            height: 24px;
            margin-right: 12px;
            padding: 0;
            object-fit: contain;
        }
        .google-btn:hover {
            background-color: #f8f8f8;
            box-shadow: 0 1px 5px rgba(0,0,0,0.2);
            transform: translateY(-1px);
        }
        /* Hide the reCAPTCHA test message */
        .grecaptcha-badge + div {
            display: none !important;
        }
        /* Additional selector to hide testing warning */
        .recaptcha-checkbox-container [style*="color: rgb(255, 0, 0)"],
        .g-recaptcha div[style*="color: rgb(255, 0, 0)"],
        .g-recaptcha div[style*="color: red"],
        .g-recaptcha div.rc-anchor-alert,
        .g-recaptcha .rc-anchor-container > div[style*="color: red"] {
            display: none !important;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <div class="d-flex align-items-center justify-content-between">
                    <img src="logo/rhu_pangantucan_logo.jpg" alt="RHU Logo" class="header-logo">
                    <div class="text-center">
                        <p class="mb-0 auth-title">Rural Health Unit Management System</p>
                    </div>
                    <img src="logo/Department_of_Health_(DOH)_PHL(1).png" alt="DOH Logo" class="header-logo">
                </div>
            </div>
            <div class="card-body p-0">
                <!-- Message Alerts -->
                <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php 
                    // Check if the message contains the verification code
                    if (strpos($_SESSION['message'], '<strong>') !== false) {
                        echo '<div class="text-center">';
                        echo '<h6 class="mb-2">Email Delivery Issue</h6>';
                        echo $_SESSION['message']; 
                        echo '<div class="mt-2 small">Please use the code displayed above.</div>';
                        echo '</div>';
                    } else {
                        echo $_SESSION['message']; 
                    }
                    unset($_SESSION['message']); 
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>
                
                <!-- Display debug information if available -->
                <?php if (isset($debugGoogleOAuth)): ?>
                <div class="alert alert-info mx-4 mt-4">
                    Debug Google OAuth URL: <a href="<?php echo $debugGoogleOAuth; ?>" target="_blank">Click here to try direct Google login</a>
                </div>
                <?php endif; ?>
                
                <!-- Login Form -->
                <div id="loginFormContainer" class="auth-form <?php echo (!$showResetForm) ? 'active' : ''; ?>">
                    <h5 class="text-center mb-4">Login to Your Account</h5>
                    <form id="loginForm" method="POST" action="auth.php">
                        <input type="hidden" name="login" value="1">
                        <div class="mb-3">
                            <label for="loginRole"><i class="fas fa-user-tag me-2"></i>Select Role:</label>
                            <select id="loginRole" name="role" class="form-select" required>
                                <option value="doctor">Doctor</option>
                                <option value="patient">Patient</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="loginUsername"><i class="fas fa-user me-2"></i>Username:</label>
                            <input type="text" id="loginUsername" name="username" class="form-control" placeholder="Enter your username" required>
                        </div>
                        <div class="mb-3">
                            <label for="loginPassword"><i class="fas fa-lock me-2"></i>Password:</label>
                            <input type="password" id="loginPassword" name="password" class="form-control" placeholder="Enter your password" required>
                        </div>
                        
                        <!-- reCAPTCHA -->
                        <div class="mb-3">
                            <div class="g-recaptcha" data-sitekey="<?php echo RECAPTCHA_SITE_KEY; ?>" data-callback="enableLoginButton"></div>
                        </div>
                        
                        <button type="submit" id="loginButton" class="btn btn-primary w-100" disabled>Login</button>
                        
                        <div class="auth-divider">
                            <span>OR</span>
                        </div>
                        
                        <!-- Role-specific Google Sign-In Buttons -->
                        <a href="auth.php?action=google_login&role=patient" id="googlePatientBtn" class="google-btn mb-2">
                            <img src="logo/google logo.png" alt="Google">
                            Sign in with Google
                        </a>
                        <a href="auth.php?action=google_login&role=doctor" id="googleDoctorBtn" class="google-btn mb-2">
                            <img src="logo/google logo.png" alt="Google">
                            Sign in with Google
                        </a>
                        <a href="auth.php?action=google_login&role=admin" id="googleAdminBtn" class="google-btn mb-3">
                            <img src="logo/google logo.png" alt="Google">
                            Sign in with Google
                        </a>
                        
                        <div class="text-center mt-3">
                            <span class="toggle-auth" onclick="toggleAuthForms()">New patient? Create an account</span>
                        </div>
                        <div class="text-center mt-2">
                            <span class="toggle-auth" onclick="showForgotPassword()">Forgot your password?</span>
                        </div>
                    </form>
                </div>

                <!-- Patient Signup Form -->
                <div id="signupFormContainer" class="auth-form">
                    <h5 class="text-center mb-4">Patient Registration</h5>
                    <form id="signupForm" method="POST" action="auth.php">
                        <input type="hidden" name="signup" value="1">
                        <div class="mb-3">
                            <label for="fullName"><i class="fas fa-user me-2"></i>Full Name:</label>
                            <input type="text" id="fullName" name="fullName" class="form-control" placeholder="Enter your full name" required>
                        </div>
                        <div class="mb-3">
                            <label for="email"><i class="fas fa-envelope me-2"></i>Email:</label>
                            <input type="email" id="email" name="email" class="form-control" placeholder="Enter your email address" required>
                        </div>
                        <div class="mb-3">
                            <label for="phone"><i class="fas fa-phone me-2"></i>Phone Number:</label>
                            <input type="tel" id="phone" name="phone" class="form-control" placeholder="Enter your phone number" required>
                        </div>
                        <div class="mb-3">
                            <label for="dob"><i class="fas fa-calendar me-2"></i>Date of Birth:</label>
                            <input type="date" id="dob" name="dob" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label for="address"><i class="fas fa-home me-2"></i>Address:</label>
                            <textarea id="address" name="address" class="form-control" rows="2" placeholder="Enter your address" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="gender"><i class="fas fa-venus-mars me-2"></i>Gender:</label>
                            <select id="gender" name="gender" class="form-select" required>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="username"><i class="fas fa-user-circle me-2"></i>Username:</label>
                            <input type="text" id="username" name="username" class="form-control" placeholder="Choose a username" required>
                        </div>
                        <div class="mb-3">
                            <label for="password"><i class="fas fa-lock me-2"></i>Password:</label>
                            <input type="password" id="password" name="password" class="form-control" placeholder="Choose a password (min. 8 characters)" required>
                        </div>
                        <div class="mb-3">
                            <label for="confirmPassword"><i class="fas fa-lock me-2"></i>Confirm Password:</label>
                            <input type="password" id="confirmPassword" name="confirmPassword" class="form-control" placeholder="Confirm your password" required>
                        </div>
                        
                        <!-- reCAPTCHA -->
                        <div class="mb-3">
                            <div class="g-recaptcha" data-sitekey="<?php echo RECAPTCHA_SITE_KEY; ?>" data-callback="enableSignupButton"></div>
                        </div>
                        
                        <button type="submit" id="signupButton" class="btn btn-primary w-100" disabled>Register as Patient</button>
                        
                        <div class="auth-divider">
                            <span>OR</span>
                        </div>
                        
                        <div class="text-center mt-3">
                            <span class="toggle-auth" onclick="toggleAuthForms()">Already have an account? Log in</span>
                        </div>
                    </form>
                </div>
                
                <!-- Forgot Password Form -->
                <div id="forgotPasswordFormContainer" class="auth-form">
                    <h5 class="text-center mb-4">Forgot Password</h5>
                    <p class="text-muted text-center mb-4">Enter your email address below and we'll send you a verification code to reset your password.</p>
                    <form id="forgotPasswordForm" method="POST" action="auth.php">
                        <input type="hidden" name="forgot_password" value="1">
                        <div class="mb-3">
                            <label for="forgotEmail"><i class="fas fa-envelope me-2"></i>Email Address:</label>
                            <input type="email" id="forgotEmail" name="email" class="form-control" placeholder="Enter your registered email" required>
                        </div>
                        <div class="mb-3">
                            <label for="forgotRole"><i class="fas fa-user-tag me-2"></i>Account Type:</label>
                            <select id="forgotRole" name="role" class="form-select" required>
                                <option value="doctor">Doctor</option>
                                <option value="patient">Patient</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 mb-3">Send Reset Code</button>
                        <div class="text-center">
                        <span class="toggle-auth" onclick="showLoginForm()">Back to Login</span>
                    </div>
                    </form>
                </div>
                
                <!-- Reset Password Form -->
                <div id="resetPasswordFormContainer" class="auth-form <?php echo ($showResetForm) ? 'active' : ''; ?>">
                    <h5 class="text-center mb-4">Reset Your Password</h5>
                    <form id="resetPasswordForm" method="POST" action="auth.php">
                        <input type="hidden" name="reset_password" value="1">
                        <input type="hidden" name="token" value="<?php echo $resetToken; ?>">
                        <div class="mb-3">
                            <label for="newPassword"><i class="fas fa-lock me-2"></i>New Password:</label>
                            <input type="password" id="newPassword" name="password" class="form-control" placeholder="Enter new password (min. 8 characters)" required>
                        </div>
                        <div class="mb-3">
                            <label for="confirmNewPassword"><i class="fas fa-lock me-2"></i>Confirm New Password:</label>
                            <input type="password" id="confirmNewPassword" name="confirmPassword" class="form-control" placeholder="Confirm new password" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Reset Password</button>
                    </form>
                </div>
                
                <!-- Verification Code Form -->
                <div id="verificationFormContainer" class="auth-form">
                    <h5 class="text-center mb-4">Enter Verification Code</h5>
                    <p class="text-muted text-center mb-4">We've sent a verification code to your email. Please enter it below to complete your login.</p>
                    <form id="verificationForm" method="POST" action="auth.php">
                        <input type="hidden" name="verify_code" value="1">
                        <div class="mb-3">
                            <label for="verificationCode"><i class="fas fa-key me-2"></i>Verification Code:</label>
                            <input type="text" id="verificationCode" name="code" class="form-control" placeholder="Enter the 6-digit code" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Verify</button>
                        <div class="text-center mt-3">
                            <a href="auth.php?action=resend_code" class="text-decoration-none">Didn't receive the code? Resend</a>
                        </div>
                        <div class="text-center mt-2">
                            <span class="toggle-auth" onclick="showLoginForm()">Back to Login</span>
                        </div>
                    </form>
                </div>
                
                <!-- Password Reset Verification Form -->
                <div id="passwordResetVerificationFormContainer" class="auth-form">
                    <h5 class="text-center mb-4">Reset Your Password</h5>
                    <p class="text-muted text-center mb-4">Enter the verification code sent to your email and set your new password.</p>
                    
                    <?php if (isset($_SESSION['pwd_reset_user_id']) && isset($_SESSION['pwd_reset_email'])): ?>
                    <div class="alert alert-info">
                        <?php 
                        // Look up the latest code for this user
                        $debug_user_id = $_SESSION['pwd_reset_user_id'];
                        $debug_sql = "SELECT id, code, expires_at, is_used FROM verification_codes WHERE user_id = $debug_user_id AND purpose = 'password_reset' ORDER BY id DESC LIMIT 1";
                        $debug_result = $conn->query($debug_sql);
                        
                        // Show code info only in development mode or if there was an email error
                        $show_code = (defined('ENVIRONMENT') && ENVIRONMENT === 'development') || 
                                    (isset($_SESSION['error']) && strpos($_SESSION['error'], 'Failed to send verification code') !== false);
                                    
                        if ($debug_result && $debug_result->num_rows > 0) {
                            $debug_row = $debug_result->fetch_assoc();
                            $expires_at = strtotime($debug_row['expires_at']);
                            $now = time();
                            $time_left = $expires_at - $now;
                            
                            if ($show_code) {
                                echo "<div class='code-display-box'>";
                            echo "<p>Your verification code: <strong style='font-size: 1.2em; letter-spacing: 2px;'>" . $debug_row['code'] . "</strong></p>";
                            echo "<p>This code will expire in: <strong>" . ($time_left > 0 ? gmdate("i:s", $time_left) . " minutes" : "Expired") . "</strong></p>";
                                echo "<p style='font-weight: bold; color: #28a745;'>Copy this code to the field below.</p>";
                                echo "</div>";
                            } else {
                                echo "<p>Please enter the verification code sent to your email.</p>";
                            }
                        } else {
                            echo "<p>No verification code found. Please request a new one.</p>";
                        }

                        // Clear any "Failed to send" error messages as we're displaying the code directly on screen
                        if (isset($_SESSION['error']) && strpos($_SESSION['error'], 'Failed to send verification code') !== false) {
                            echo "<p style='color: #dc3545;'><i class='fas fa-info-circle'></i> Note: The system couldn't send an email, but you can use the code shown above.</p>";
                            unset($_SESSION['error']);
                        }
                        ?>
                    </div>
                    <?php endif; ?>
                    
                    <form id="passwordResetVerificationForm" method="POST" action="auth.php">
                        <input type="hidden" name="reset_verification" value="1">
                        
                        <!-- Verification Code -->
                        <div class="mb-3">
                            <label for="resetCode"><i class="fas fa-key me-2"></i>Verification Code:</label>
                            <input type="text" id="resetCode" name="reset_code" class="form-control" placeholder="Enter the 6-digit code" required>
                        </div>
                        
                        <!-- New Password Fields -->
                        <div class="mb-3">
                            <label for="resetNewPassword"><i class="fas fa-lock me-2"></i>New Password:</label>
                            <input type="password" id="resetNewPassword" name="new_password" class="form-control" placeholder="Enter your new password (min. 8 characters)" required minlength="8">
                        </div>
                        
                        <div class="mb-3">
                            <label for="resetConfirmPassword"><i class="fas fa-lock me-2"></i>Confirm New Password:</label>
                            <input type="password" id="resetConfirmPassword" name="confirm_password" class="form-control" placeholder="Confirm your new password" required minlength="8">
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100">Reset Password</button>
                        
                        <div class="text-center mt-3">
                            <a href="auth.php?action=resend_reset_code" class="text-decoration-none">Didn't receive the code? Resend</a>
                        </div>
                        <div class="text-center mt-2">
                            <span class="toggle-auth" onclick="showLoginForm()">Back to Login</span>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- reCAPTCHA -->
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <script>
        // Enable login button after reCAPTCHA verification
        function enableLoginButton() {
            document.getElementById('loginButton').removeAttribute('disabled');
        }
        
        // Enable signup button after reCAPTCHA verification
        function enableSignupButton() {
            document.getElementById('signupButton').removeAttribute('disabled');
        }
        
        // Enable forgot password button after reCAPTCHA verification
        function enableForgotPasswordButton() {
            document.getElementById('forgotPasswordButton').removeAttribute('disabled');
        }
        
        // Toggle Google Sign In button based on selected role
        document.addEventListener('DOMContentLoaded', function() {
            const roleSelect = document.getElementById('loginRole');
            const googlePatientBtn = document.getElementById('googlePatientBtn');
            const googleDoctorBtn = document.getElementById('googleDoctorBtn');
            const googleAdminBtn = document.getElementById('googleAdminBtn');
            
            // Initial display based on default role
            updateGoogleButtons(roleSelect.value);
            
            // Update on role change
            roleSelect.addEventListener('change', function() {
                updateGoogleButtons(this.value);
            });
            
            function updateGoogleButtons(role) {
                // Show only the button matching the selected role
                googlePatientBtn.style.display = role === 'patient' ? 'flex' : 'none';
                googleDoctorBtn.style.display = role === 'doctor' ? 'flex' : 'none';
                googleAdminBtn.style.display = role === 'admin' ? 'flex' : 'none';
                
                // Add a title attribute to show which role this is for
                googlePatientBtn.title = "Sign in as Patient with Google";
                googleDoctorBtn.title = "Sign in as Doctor with Google";
                googleAdminBtn.title = "Sign in as Admin with Google";
            }
        });
        
        function toggleAuthForms() {
            const loginForm = document.getElementById('loginFormContainer');
            const signupForm = document.getElementById('signupFormContainer');
            
            loginForm.classList.toggle('active');
            signupForm.classList.toggle('active');
        }
        
        function showForgotPassword() {
            document.getElementById('loginFormContainer').classList.remove('active');
            document.getElementById('signupFormContainer').classList.remove('active');
            document.getElementById('resetPasswordFormContainer').classList.remove('active');
            document.getElementById('verificationFormContainer').classList.remove('active');
            document.getElementById('passwordResetVerificationFormContainer').classList.remove('active');
            document.getElementById('forgotPasswordFormContainer').classList.add('active');
        }
        
        function showLoginForm() {
            document.getElementById('forgotPasswordFormContainer').classList.remove('active');
            document.getElementById('signupFormContainer').classList.remove('active');
            document.getElementById('resetPasswordFormContainer').classList.remove('active');
            document.getElementById('verificationFormContainer').classList.remove('active');
            document.getElementById('passwordResetVerificationFormContainer').classList.remove('active');
            document.getElementById('loginFormContainer').classList.add('active');
        }
        
        <?php if (isset($_SESSION['show_verification'])): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('loginFormContainer').classList.remove('active');
            document.getElementById('signupFormContainer').classList.remove('active');
            document.getElementById('forgotPasswordFormContainer').classList.remove('active');
            document.getElementById('resetPasswordFormContainer').classList.remove('active');
            document.getElementById('passwordResetVerificationFormContainer').classList.remove('active');
            document.getElementById('verificationFormContainer').classList.add('active');
        });
        <?php unset($_SESSION['show_verification']); endif; ?>
        
        <?php if (isset($_SESSION['show_pwd_reset_verification'])): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('loginFormContainer').classList.remove('active');
            document.getElementById('signupFormContainer').classList.remove('active');
            document.getElementById('forgotPasswordFormContainer').classList.remove('active');
            document.getElementById('resetPasswordFormContainer').classList.remove('active');
            document.getElementById('verificationFormContainer').classList.remove('active');
            document.getElementById('passwordResetVerificationFormContainer').classList.add('active');
            
            // Add debug info to the page
            console.log('Password reset verification form should be displayed now');
            <?php if (isset($_SESSION['pwd_reset_user_id'])): ?>
            console.log('Reset user ID is set: <?php echo $_SESSION['pwd_reset_user_id']; ?>');
            <?php else: ?>
            console.log('Warning: Reset user ID is not set!');
            <?php endif; ?>
            
            <?php if (isset($_SESSION['pwd_reset_email'])): ?>
            console.log('Reset email is set: <?php echo $_SESSION['pwd_reset_email']; ?>');
            <?php else: ?>
            console.log('Warning: Reset email is not set!');
            <?php endif; ?>
        });
        <?php endif; ?>

        // Modify the script to validate password match
        document.addEventListener('DOMContentLoaded', function() {
            // ... existing code ...
            
            // Add password match validation for reset form
            const resetNewPassword = document.getElementById('resetNewPassword');
            const resetConfirmPassword = document.getElementById('resetConfirmPassword');
            const resetForm = document.getElementById('passwordResetVerificationForm');
            
            if (resetForm) {
                resetForm.addEventListener('submit', function(event) {
                    if (resetNewPassword.value !== resetConfirmPassword.value) {
                        event.preventDefault();
                        alert('Passwords do not match!');
                    }
                });
            }
        });
    </script>
    
    <!-- Bootstrap JS and dependencies from CDN -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 