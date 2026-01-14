<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'queuing_system');

// Create database connection
try {
    $conn = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD);
    
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    
    // Create database if it doesn't exist
    $sql = "CREATE DATABASE IF NOT EXISTS " . DB_NAME;
    if ($conn->query($sql) === TRUE) {
        echo "<p>Database created successfully or already exists.</p>";
    } else {
        throw new Exception("Error creating database: " . $conn->error);
    }
    
    // Select the database
    $conn->select_db(DB_NAME);
    
    // Create users table
    $sql = "CREATE TABLE IF NOT EXISTS users (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        email VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin', 'doctor', 'patient') NOT NULL,
        reset_token VARCHAR(64) DEFAULT NULL,
        reset_token_expiry DATETIME DEFAULT NULL,
        google_id VARCHAR(100) DEFAULT NULL,
        is_google_account TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($sql) === TRUE) {
        echo "<p>Users table created successfully.</p>";
    } else {
        throw new Exception("Error creating users table: " . $conn->error);
    }
    
    // Create patients table
    $sql = "CREATE TABLE IF NOT EXISTS patients (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT(11) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        dob DATE NOT NULL,
        address TEXT NOT NULL,
        gender ENUM('male', 'female', 'other') NOT NULL,
        medical_history TEXT DEFAULT NULL,
        emergency_contact VARCHAR(100) DEFAULT NULL,
        emergency_phone VARCHAR(20) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($sql) === TRUE) {
        echo "<p>Patients table created successfully.</p>";
    } else {
        throw new Exception("Error creating patients table: " . $conn->error);
    }
    
    // Create doctors table
    $sql = "CREATE TABLE IF NOT EXISTS doctors (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT(11) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        specialization VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        schedule TEXT DEFAULT NULL,
        experience INT(3) DEFAULT NULL,
        qualification TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($sql) === TRUE) {
        echo "<p>Doctors table created successfully.</p>";
    } else {
        throw new Exception("Error creating doctors table: " . $conn->error);
    }
    
    // Create appointments table
    $sql = "CREATE TABLE IF NOT EXISTS appointments (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        patient_id INT(11) NOT NULL,
        doctor_id INT(11) NOT NULL,
        appointment_date DATE NOT NULL,
        appointment_time TIME NOT NULL,
        purpose VARCHAR(255) NOT NULL,
        status ENUM('scheduled', 'completed', 'cancelled', 'no-show', 'in-progress') DEFAULT 'scheduled',
        notes TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($sql) === TRUE) {
        echo "<p>Appointments table created successfully.</p>";
    } else {
        throw new Exception("Error creating appointments table: " . $conn->error);
    }
    
    // Create login_attempts table
    $sql = "CREATE TABLE IF NOT EXISTS login_attempts (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL,
        ip_address VARCHAR(45) NOT NULL,
        attempts INT(3) NOT NULL DEFAULT 1,
        last_attempt DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX (username, ip_address)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($sql) === TRUE) {
        echo "<p>Login attempts table created successfully.</p>";
    } else {
        throw new Exception("Error creating login attempts table: " . $conn->error);
    }
    
    // Create verification_codes table
    $sql = "CREATE TABLE IF NOT EXISTS verification_codes (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT(11) NOT NULL,
        code VARCHAR(10) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        is_used TINYINT(1) DEFAULT 0,
        attempts INT(3) DEFAULT 0,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if ($conn->query($sql) === TRUE) {
        echo "<p>Verification codes table created successfully.</p>";
    } else {
        throw new Exception("Error creating verification codes table: " . $conn->error);
    }
    
    // Create default admin user if it doesn't exist
    $admin_username = "admin";
    $admin_email = "admin@example.com";
    $admin_password = password_hash("admin123", PASSWORD_BCRYPT);
    $admin_role = "admin";
    
    // Check if admin exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
    $stmt->bind_param("ss", $admin_username, $admin_email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Admin doesn't exist, create it
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $admin_username, $admin_email, $admin_password, $admin_role);
        
        if ($stmt->execute()) {
            echo "<p>Default admin user created with credentials:</p>";
            echo "<ul>";
            echo "<li>Username: admin</li>";
            echo "<li>Password: admin123</li>";
            echo "<li>Role: Admin</li>";
            echo "</ul>";
            echo "<p><strong>Please change the admin password after first login!</strong></p>";
        } else {
            throw new Exception("Error creating default admin user: " . $stmt->error);
        }
    } else {
        echo "<p>Admin user already exists.</p>";
    }
    
    echo "<p>Database setup completed successfully.</p>";
    echo "<p><a href='login.php'>Go to Login</a></p>";
    
} catch (Exception $e) {
    die("<h2>Setup Error:</h2><p>" . $e->getMessage() . "</p>");
}
?> 