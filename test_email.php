<?php
// For CLI mode, don't check for admin access
$is_cli = (php_sapi_name() === 'cli');

// Only check for admin access in web mode, not CLI
if (!$is_cli) {
    // Start session before any output
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
    // Include configuration after session start
    require_once 'config.php';
    
    // This page is for testing email sending functionality
    // Restrict access to admins in production
    if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            die("Access denied. Only administrators can access this page.");
        }
    }
} else {
    // In CLI mode, just include the config
    require_once 'config.php';
}

// Include PHPMailer autoloader
require_once 'vendor/autoload.php';

// Use PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

$result = '';
$error = '';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_test'])) {
    $test_email = sanitizeInput($_POST['test_email']);
    
    if (!filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address format.";
    } else {
        try {
            // Create a new PHPMailer instance
            $mail = new PHPMailer(true);
            
            // Server settings
            $mail->SMTPDebug = SMTP::DEBUG_SERVER; // Enable detailed debug output
            $mail->Debugoutput = function($str, $level) use (&$result) {
                $result .= htmlspecialchars($str) . "<br>\n";
            };
            
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = SMTP_AUTH;
            $mail->Username = SMTP_USERNAME;
            $mail->Password = SMTP_PASSWORD;
            $mail->SMTPSecure = SMTP_SECURE === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = SMTP_PORT;
            
            // Set longer timeout
            $mail->Timeout = 60;
            
            // SSL settings for development environments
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
            $mail->Subject = 'RHU System - Test Email';
            $mail->Body = '
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 5px; }
                    .header { background-color: #28a745; color: white; padding: 10px; text-align: center; border-radius: 5px 5px 0 0; margin-bottom: 20px; }
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="header">
                        <h2>Test Email from RHU System</h2>
                    </div>
                    <p>Hello,</p>
                    <p>This is a test email from the RHU Queuing System.</p>
                    <p>If you received this email, it means your email configuration is working correctly!</p>
                    <p>Current configuration:</p>
                    <ul>
                        <li>SMTP Host: ' . SMTP_HOST . '</li>
                        <li>SMTP Port: ' . SMTP_PORT . '</li>
                        <li>SMTP Security: ' . SMTP_SECURE . '</li>
                    </ul>
                    <p>Time of test: ' . date('Y-m-d H:i:s') . '</p>
                    <p>Best regards,<br>RHU System Team</p>
                </div>
            </body>
            </html>';
            
            $mail->AltBody = "Hello,\n\nThis is a test email from the RHU System.\n\nIf you received this email, it means your email configuration is working correctly!\n\nTime of test: " . date('Y-m-d H:i:s');
            
            // Send the email
            $mail->send();
            $result .= "<div class='alert alert-success'>Test email was sent successfully to $test_email!</div>";
            
        } catch (Exception $e) {
            $error = "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
        }
    }
} else if ($is_cli) {
    // If running from command line, test with a predefined address
    try {
        // Display CLI mode message
        echo "Running in CLI mode - Testing email configuration...\n";
        
        // Define test recipient for CLI mode
        $test_email = SMTP_USERNAME; // Send to the same address as the sender
        
        // Create a new PHPMailer instance
        $mail = new PHPMailer(true);
        
        // Server settings - show debug output
        $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = SMTP_AUTH;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_SECURE === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = SMTP_PORT;
        
        // Set longer timeout
        $mail->Timeout = 60;
        
        // SSL settings for development environments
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
        $mail->Subject = 'RHU System - CLI Test Email';
        $mail->Body = "
        <html>
        <body>
            <h2>Test Email from RHU System (CLI)</h2>
            <p>Hello,</p>
            <p>This is a test email sent from the command line interface.</p>
            <p>If you received this email, it means your email configuration is working correctly!</p>
            <p>Time of test: " . date('Y-m-d H:i:s') . "</p>
        </body>
        </html>";
        
        $mail->AltBody = "This is a test email sent from the command line interface. Time: " . date('Y-m-d H:i:s');
        
        // Send the email
        $mail->send();
        echo "Message sent successfully to $test_email\n";
        
        // Exit after CLI test
        exit(0);
    } catch (Exception $e) {
        echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}\n";
        exit(1);
    }
}

// Get current SMTP settings
$current_settings = [
    'host' => SMTP_HOST,
    'port' => SMTP_PORT,
    'secure' => SMTP_SECURE,
    'username' => SMTP_USERNAME,
    'password' => '••••••••••••' // Don't show actual password
];

// Only show HTML interface in web mode
if (!$is_cli):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Test - RHU System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; }
        .debug-output { 
            background-color: #f8f9fa; 
            border: 1px solid #dee2e6; 
            border-radius: 4px; 
            padding: 15px; 
            margin-top: 20px; 
            font-family: monospace;
            font-size: 12px;
            max-height: 300px;
            overflow: auto;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4">Email Functionality Test</h1>
        
        <?php if (!empty($error)): ?>
        <div class="alert alert-danger">
            <?php echo $error; ?>
        </div>
        <?php endif; ?>
        
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                Current Email Configuration
            </div>
            <div class="card-body">
                <table class="table">
                    <tr>
                        <th>SMTP Host:</th>
                        <td><?php echo $current_settings['host']; ?></td>
                    </tr>
                    <tr>
                        <th>SMTP Port:</th>
                        <td><?php echo $current_settings['port']; ?></td>
                    </tr>
                    <tr>
                        <th>Security:</th>
                        <td><?php echo $current_settings['secure']; ?></td>
                    </tr>
                    <tr>
                        <th>Username:</th>
                        <td><?php echo $current_settings['username']; ?></td>
                    </tr>
                    <tr>
                        <th>Password:</th>
                        <td><?php echo $current_settings['password']; ?></td>
                    </tr>
                    <tr>
                        <th>Environment:</th>
                        <td><?php echo defined('ENVIRONMENT') ? ENVIRONMENT : 'not defined'; ?></td>
                    </tr>
                </table>
            </div>
        </div>
        
        <div class="card mb-4">
            <div class="card-header bg-success text-white">
                Send Test Email
            </div>
            <div class="card-body">
                <form method="post">
                    <div class="mb-3">
                        <label for="test_email" class="form-label">Recipient Email Address:</label>
                        <input type="email" id="test_email" name="test_email" class="form-control" 
                               placeholder="Enter email address to test" required
                               value="<?php echo isset($_POST['test_email']) ? htmlspecialchars($_POST['test_email']) : ''; ?>">
                    </div>
                    <button type="submit" name="send_test" class="btn btn-success">Send Test Email</button>
                </form>
            </div>
        </div>
        
        <?php if (!empty($result)): ?>
        <h3>Debug Output:</h3>
        <div class="debug-output">
            <?php echo $result; ?>
        </div>
        <?php endif; ?>
        
        <div class="mt-4">
            <a href="login.php" class="btn btn-secondary">Back to Login</a>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; // End of HTML interface ?> 