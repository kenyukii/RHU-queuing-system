<?php
// Include database configuration
require_once 'config.php';
require_once 'vendor/autoload.php';

// Import required classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// Simple authentication - only accessible to admin
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    // Store the original URL in the session to redirect after login
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    header("Location: login.php");
    exit();
}

// Initialize message variables
$success_msg = '';
$error_msg = '';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_smtp'])) {
    // Get current config file content
    $config_file = 'config.php';
    $config_content = file_get_contents($config_file);
    
    // Process values
    $host = sanitizeInput($_POST['smtp_host']);
    $port = (int) sanitizeInput($_POST['smtp_port']);
    $secure = sanitizeInput($_POST['smtp_secure']);
    $username = sanitizeInput($_POST['smtp_username']);
    $password = sanitizeInput($_POST['smtp_password']);
    $from_name = sanitizeInput($_POST['from_name']);
    
    // Update config values using regular expressions
    $config_content = preg_replace("/define\('SMTP_HOST',\s*'[^']*'\);/", "define('SMTP_HOST', '$host');", $config_content);
    $config_content = preg_replace("/define\('SMTP_PORT',\s*\d+\);/", "define('SMTP_PORT', $port);", $config_content);
    $config_content = preg_replace("/define\('SMTP_SECURE',\s*'[^']*'\);/", "define('SMTP_SECURE', '$secure');", $config_content);
    $config_content = preg_replace("/define\('SMTP_USERNAME',\s*'[^']*'\);/", "define('SMTP_USERNAME', '$username');", $config_content);
    $config_content = preg_replace("/define\('SMTP_PASSWORD',\s*'[^']*'\);/", "define('SMTP_PASSWORD', '$password');", $config_content);
    $config_content = preg_replace("/define\('FROM_NAME',\s*'[^']*'\);/", "define('FROM_NAME', '$from_name');", $config_content);
    
    // Backup the original file
    copy($config_file, $config_file . '.bak.' . date('Y-m-d-H-i-s'));
    
    // Write updated content
    if (file_put_contents($config_file, $config_content)) {
        $success_msg = "SMTP configuration has been updated successfully!";
        
        // Force reload of the config
        require_once 'config.php';
    } else {
        $error_msg = "Failed to update configuration file. Please check file permissions.";
    }
}

// Test the email connection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_email'])) {
    $test_email = sanitizeInput($_POST['test_recipient']);
    
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->SMTPDebug = SMTP::DEBUG_OFF;
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = SMTP_AUTH;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_SECURE === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = SMTP_PORT;
        
        // Timeout settings
        $mail->Timeout = 30;
        
        // SSL settings
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );
        
        // Recipients
        $mail->setFrom(SMTP_USERNAME, FROM_NAME);
        $mail->addAddress($test_email);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Test Email from RHU System';
        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
                <h2 style='color: #28a745;'>Test Email</h2>
                <p>This is a test email from the RHU Queuing System.</p>
                <p>Your SMTP configuration is working correctly!</p>
                <p>Current configuration:</p>
                <ul>
                    <li>SMTP Host: " . SMTP_HOST . "</li>
                    <li>SMTP Port: " . SMTP_PORT . "</li>
                    <li>SMTP Security: " . SMTP_SECURE . "</li>
                </ul>
                <p>Time of test: " . date('Y-m-d H:i:s') . "</p>
            </div>
        ";
        
        if ($mail->send()) {
            $success_msg = "Test email was sent successfully to $test_email!";
        }
    } catch (Exception $e) {
        $error_msg = "Email test failed: " . $mail->ErrorInfo;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Configuration - RHU Queuing System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { 
            padding-top: 20px; 
            padding-bottom: 20px; 
            background-color: #f8f9fa;
        }
        .container { max-width: 800px; }
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        .card-header {
            background-color: #28a745;
            color: white;
            padding: 15px 20px;
            border-radius: 12px 12px 0 0;
        }
        .card-body { padding: 30px; }
        .form-control:focus {
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.25);
            border-color: #28a745;
        }
        .btn-success {
            background-color: #28a745;
            border-color: #28a745;
        }
        .btn-success:hover {
            background-color: #218838;
            border-color: #1e7e34;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4 text-center">Email Configuration</h1>
        
        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $success_msg; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo $error_msg; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-envelope me-2"></i>SMTP Settings</h4>
            </div>
            <div class="card-body">
                <form method="post" action="">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="smtp_host" class="form-label">SMTP Host</label>
                            <input type="text" class="form-control" id="smtp_host" name="smtp_host" value="<?php echo SMTP_HOST; ?>" required>
                            <div class="form-text">Example: smtp.gmail.com</div>
                        </div>
                        <div class="col-md-6">
                            <label for="smtp_port" class="form-label">SMTP Port</label>
                            <input type="number" class="form-control" id="smtp_port" name="smtp_port" value="<?php echo SMTP_PORT; ?>" required>
                            <div class="form-text">Common ports: 587 (TLS) or 465 (SSL)</div>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="smtp_secure" class="form-label">SMTP Security</label>
                            <select class="form-select" id="smtp_secure" name="smtp_secure" required>
                                <option value="tls" <?php echo (SMTP_SECURE === 'tls') ? 'selected' : ''; ?>>TLS</option>
                                <option value="ssl" <?php echo (SMTP_SECURE === 'ssl') ? 'selected' : ''; ?>>SSL</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="from_name" class="form-label">From Name</label>
                            <input type="text" class="form-control" id="from_name" name="from_name" value="<?php echo FROM_NAME; ?>" required>
                            <div class="form-text">Display name for outgoing emails</div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="smtp_username" class="form-label">SMTP Username</label>
                        <input type="email" class="form-control" id="smtp_username" name="smtp_username" value="<?php echo SMTP_USERNAME; ?>" required>
                        <div class="form-text">Usually your full email address</div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="smtp_password" class="form-label">SMTP Password</label>
                        <input type="password" class="form-control" id="smtp_password" name="smtp_password" value="<?php echo SMTP_PASSWORD; ?>" required>
                        <div class="form-text">For Gmail, use an App Password (see instructions below)</div>
                    </div>
                    
                    <div class="d-grid">
                        <button type="submit" name="update_smtp" class="btn btn-success">Update SMTP Settings</button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Test Email Configuration</h4>
            </div>
            <div class="card-body">
                <form method="post" action="">
                    <div class="mb-3">
                        <label for="test_recipient" class="form-label">Send Test Email To</label>
                        <input type="email" class="form-control" id="test_recipient" name="test_recipient" placeholder="Enter email address" required>
                    </div>
                    
                    <div class="d-grid">
                        <button type="submit" name="test_email" class="btn btn-primary">Send Test Email</button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-info-circle me-2"></i>Gmail Setup Instructions</h4>
            </div>
            <div class="card-body">
                <h5>How to Setup Gmail for SMTP:</h5>
                <ol>
                    <li>Sign in to your Gmail account</li>
                    <li>Go to your <a href="https://myaccount.google.com/" target="_blank">Google Account</a></li>
                    <li>Go to Security &gt; 2-Step Verification (enable it if not already enabled)</li>
                    <li>Scroll down to "App passwords" (or search for it)</li>
                    <li>Create a new app password (select "Mail" and "Other" as the device)</li>
                    <li>Copy the 16-character password shown and use it as your SMTP password above</li>
                </ol>
                <p class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i> Never use your regular Gmail password for SMTP authentication. 
                    Always use an App Password as described above.
                </p>
            </div>
        </div>
        
        <div class="text-center mt-4 mb-5">
            <a href="index.php" class="btn btn-outline-secondary"><i class="fas fa-home me-2"></i>Return to Home</a>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 