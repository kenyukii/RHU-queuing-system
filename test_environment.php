<?php
// Include configuration
require_once 'config.php';

// This page is for system administrators only
// Restrict access in production
if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
    session_start();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        die("Access denied. Only administrators can access this page.");
    }
}

$message = '';
$error = '';
$current_env = defined('ENVIRONMENT') ? ENVIRONMENT : 'not defined';

// Process environment toggle request
if (isset($_POST['toggle_env'])) {
    // Get config file contents
    $config_file = 'config.php';
    $config_contents = file_get_contents($config_file);
    
    if ($config_contents === false) {
        $error = "Failed to read config file. Check file permissions.";
    } else {
        // Determine new environment value
        $new_env = ($current_env === 'production') ? 'development' : 'production';
        
        // Replace the ENVIRONMENT definition in the config file
        $pattern = "/define\('ENVIRONMENT',\s*'[^']*'\);/";
        $replacement = "define('ENVIRONMENT', '$new_env');";
        $new_contents = preg_replace($pattern, $replacement, $config_contents);
        
        // Backup the original file
        $backup_file = $config_file . '.bak.' . date('Y-m-d-H-i-s');
        if (copy($config_file, $backup_file)) {
            // Write the modified contents back to the config file
            if (file_put_contents($config_file, $new_contents)) {
                $message = "Environment successfully changed from '$current_env' to '$new_env'.";
                $current_env = $new_env; // Update current environment
            } else {
                $error = "Failed to write to config file. Check file permissions.";
            }
        } else {
            $error = "Failed to create backup of config file.";
        }
    }
}

// Check important PHP settings
$php_settings = [
    'PHP Version' => phpversion(),
    'display_errors' => ini_get('display_errors'),
    'error_reporting' => ini_get('error_reporting'),
    'memory_limit' => ini_get('memory_limit'),
    'max_execution_time' => ini_get('max_execution_time'),
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'post_max_size' => ini_get('post_max_size'),
    'allow_url_fopen' => ini_get('allow_url_fopen'),
    'mail.add_x_header' => ini_get('mail.add_x_header'),
    'SMTP' => ini_get('SMTP'),
    'smtp_port' => ini_get('smtp_port')
];

// Check email configuration
$email_config = [
    'SMTP Host' => defined('SMTP_HOST') ? SMTP_HOST : 'Not defined',
    'SMTP Port' => defined('SMTP_PORT') ? SMTP_PORT : 'Not defined',
    'SMTP Secure' => defined('SMTP_SECURE') ? SMTP_SECURE : 'Not defined',
    'SMTP Auth' => defined('SMTP_AUTH') ? (SMTP_AUTH ? 'Yes' : 'No') : 'Not defined',
    'SMTP Debug' => defined('SMTP_DEBUG') ? SMTP_DEBUG : 'Not defined',
    'From Email' => defined('FROM_EMAIL') ? FROM_EMAIL : 'Not defined',
    'From Name' => defined('FROM_NAME') ? FROM_NAME : 'Not defined'
];

// Check database configuration
$db_config = [
    'DB Host' => defined('DB_HOST') ? DB_HOST : 'Not defined',
    'DB Name' => defined('DB_NAME') ? DB_NAME : 'Not defined',
    'DB User' => defined('DB_USERNAME') ? DB_USERNAME : 'Not defined',
    'DB Password' => defined('DB_PASSWORD') ? '********' : 'Not defined'
];

// Get server information
$server_info = [
    'Server OS' => php_uname(),
    'Server Software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'Server IP' => $_SERVER['SERVER_ADDR'] ?? 'Unknown',
    'Server Time' => date('Y-m-d H:i:s'),
    'Document Root' => $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown'
];

// Function to check if path is writable
function is_path_writable($path) {
    return is_writable($path) ? 'Yes' : 'No';
}

// Check directory write permissions
$directory_permissions = [
    'Web Root' => is_path_writable('.'),
    'Config File' => is_path_writable('config.php'),
    'Log Directory' => is_path_writable('logs')
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Environment Settings - RHU System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; }
        .env-badge {
            font-size: 1rem;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            margin-left: 10px;
        }
        .env-production { background-color: #dc3545; color: white; }
        .env-development { background-color: #28a745; color: white; }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4">
            Environment Settings
            <span class="env-badge <?php echo 'env-' . $current_env; ?>">
                <?php echo strtoupper($current_env); ?>
            </span>
        </h1>
        
        <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
        
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                Toggle Environment Mode
            </div>
            <div class="card-body">
                <p class="mb-3">
                    <strong>Current Environment:</strong> <?php echo strtoupper($current_env); ?>
                </p>
                
                <ul>
                    <li><strong>Development Mode:</strong> Displays verification codes directly on screen, debugging information enabled.</li>
                    <li><strong>Production Mode:</strong> Sends emails to users, minimal debugging information shown.</li>
                </ul>
                
                <form method="post" onsubmit="return confirm('Are you sure you want to change the environment mode? This could affect system behavior.');">
                    <button type="submit" name="toggle_env" class="btn btn-warning">
                        Switch to <?php echo ($current_env === 'production') ? 'DEVELOPMENT' : 'PRODUCTION'; ?> Mode
                    </button>
                </form>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        Email Configuration
                    </div>
                    <div class="card-body">
                        <table class="table table-striped">
                            <?php foreach ($email_config as $key => $value): ?>
                            <tr>
                                <th><?php echo htmlspecialchars($key); ?>:</th>
                                <td><?php echo htmlspecialchars($value); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </table>
                        <a href="test_email.php" class="btn btn-outline-success">Test Email Sending</a>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        Database Configuration
                    </div>
                    <div class="card-body">
                        <table class="table table-striped">
                            <?php foreach ($db_config as $key => $value): ?>
                            <tr>
                                <th><?php echo htmlspecialchars($key); ?>:</th>
                                <td><?php echo htmlspecialchars($value); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card mb-4">
            <div class="card-header bg-secondary text-white">
                PHP Settings
            </div>
            <div class="card-body">
                <table class="table table-striped">
                    <?php foreach ($php_settings as $key => $value): ?>
                    <tr>
                        <th><?php echo htmlspecialchars($key); ?>:</th>
                        <td><?php echo htmlspecialchars($value); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">
                        Server Information
                    </div>
                    <div class="card-body">
                        <table class="table table-striped">
                            <?php foreach ($server_info as $key => $value): ?>
                            <tr>
                                <th><?php echo htmlspecialchars($key); ?>:</th>
                                <td><?php echo htmlspecialchars($value); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-danger text-white">
                        Directory Permissions
                    </div>
                    <div class="card-body">
                        <table class="table table-striped">
                            <?php foreach ($directory_permissions as $key => $value): ?>
                            <tr>
                                <th><?php echo htmlspecialchars($key); ?>:</th>
                                <td><?php echo htmlspecialchars($value); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="mt-4">
            <a href="login.php" class="btn btn-secondary">Back to Login</a>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 