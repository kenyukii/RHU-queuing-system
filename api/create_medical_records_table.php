<?php
// Script to create the medical_records table
// Include database connection
require_once '../config.php';

// If database connection already exists from config.php, use it
if (!isset($conn) || !$conn) {
    // Otherwise try to load the database class
    if (file_exists('../config/database.php')) {
        require_once '../config/database.php';
        $db = new Database();
        $conn = $db->getConnection();
    } else {
        die('Database configuration not found');
    }
}

// Check if table exists
$tableExists = $conn->query("SHOW TABLES LIKE 'medical_records'")->num_rows > 0;

if (!$tableExists) {
    // Create the medical_records table
    $sql = "CREATE TABLE `medical_records` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `patient_id` INT(11) NOT NULL,
        `doctor_id` INT(11) NOT NULL,
        `visit_date` DATE NOT NULL,
        `diagnosis` TEXT NOT NULL,
        `treatment` TEXT NOT NULL,
        `medication` TEXT NULL DEFAULT NULL,
        `notes` TEXT NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        INDEX `fk_patient_idx` (`patient_id`),
        INDEX `fk_doctor_idx` (`doctor_id`),
        CONSTRAINT `fk_medical_records_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_medical_records_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";
    
    if ($conn->query($sql) === TRUE) {
        $message = "Medical records table created successfully!";
        $status = "success";
    } else {
        $message = "Error creating table: " . $conn->error;
        $status = "danger";
    }
} else {
    $message = "Medical records table already exists.";
    $status = "info";
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h3>RHU Database Setup</h3>
            </div>
            <div class="card-body">
                <div class="alert alert-<?php echo $status; ?>">
                    <?php echo $message; ?>
                </div>
                
                <div class="mt-3">
                    <a href="../dashboard/doctor-dashboard.php" class="btn btn-primary">Return to Doctor Dashboard</a>
                    <a href="../dashboard/admin-dashboard.php" class="btn btn-secondary ms-2">Return to Admin Dashboard</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html> 