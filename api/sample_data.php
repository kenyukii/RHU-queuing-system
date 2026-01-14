<?php
/**
 * Sample Data Generator
 * This script checks if required tables exist and creates sample data
 */

// Include the configuration file
require_once '../config.php';

// Set content type to text for browser output
header('Content-Type: text/plain');

// Check if running in CLI or browser
$isCli = (php_sapi_name() === 'cli');

// Output function that works in both CLI and browser
function output($message) {
    global $isCli;
    if ($isCli) {
        echo $message . PHP_EOL;
    } else {
        echo $message . "<br>";
    }
}

output("Starting sample data check...");

// Get database connection
$conn = null;
if (isset($db)) {
    $conn = $db->getConnection();
} else {
    // Create a new connection if needed
    require_once '../config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
}

// Check if connection was successful
if (!$conn) {
    output("Error: Database connection failed");
    exit;
}

// Check if medical_records table exists
$tableExists = false;
$result = $conn->query("SHOW TABLES LIKE 'medical_records'");
if ($result && $result->num_rows > 0) {
    $tableExists = true;
    output("✓ Medical records table exists");
} else {
    output("✗ Medical records table does not exist");
}

// Create medical_records table if it doesn't exist
if (!$tableExists) {
    output("Creating medical_records table...");
    
    // Read the SQL file
    $sqlFile = '../sql/medical_records.sql';
    if (file_exists($sqlFile)) {
        $sql = file_get_contents($sqlFile);
        
        // Split into individual statements
        $statements = explode(';', $sql);
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if (!empty($statement)) {
                if ($conn->query($statement)) {
                    output("✓ Executed SQL statement successfully");
                } else {
                    output("✗ Error executing SQL statement: " . $conn->error);
                }
            }
        }
    } else {
        output("✗ Error: SQL file not found");
    }
}

// Check if we have sample data
$result = $conn->query("SELECT COUNT(*) as count FROM medical_records");
if ($result) {
    $row = $result->fetch_assoc();
    $recordCount = $row['count'];
    output("Found {$recordCount} medical records in the database");
    
    // If we don't have any records, try to insert sample data
    if ($recordCount == 0) {
        output("No medical records found. Creating sample data...");
        
        // First, verify we have patients and doctors
        $result = $conn->query("SELECT COUNT(*) as count FROM patients");
        $patientCount = 0;
        if ($result) {
            $row = $result->fetch_assoc();
            $patientCount = $row['count'];
        }
        
        $result = $conn->query("SELECT COUNT(*) as count FROM doctors");
        $doctorCount = 0;
        if ($result) {
            $row = $result->fetch_assoc();
            $doctorCount = $row['count'];
        }
        
        if ($patientCount == 0 || $doctorCount == 0) {
            output("✗ Error: Cannot create sample data - need at least one patient and one doctor");
        } else {
            // Create sample medical records
            $sql = "
                INSERT INTO medical_records (patient_id, doctor_id, visit_date, diagnosis, treatment, medication, notes, created_at)
                SELECT 
                    (SELECT id FROM patients ORDER BY id LIMIT 1) as patient_id,
                    (SELECT id FROM doctors ORDER BY id LIMIT 1) as doctor_id,
                    DATE_SUB(CURDATE(), INTERVAL 30 DAY) as visit_date,
                    'Common cold with mild fever' as diagnosis,
                    'Rest and increased fluid intake' as treatment,
                    'Paracetamol 500mg as needed for fever' as medication,
                    'Patient advised to return if symptoms worsen' as notes,
                    NOW() as created_at
            ";
            
            if ($conn->query($sql)) {
                output("✓ Created first sample medical record");
                
                // Add another record for the same patient
                $sql = "
                    INSERT INTO medical_records (patient_id, doctor_id, visit_date, diagnosis, treatment, medication, notes, created_at)
                    SELECT 
                        (SELECT id FROM patients ORDER BY id LIMIT 1) as patient_id,
                        (SELECT id FROM doctors ORDER BY id LIMIT 1) as doctor_id,
                        DATE_SUB(CURDATE(), INTERVAL 7 DAY) as visit_date,
                        'Follow-up for common cold, improved condition' as diagnosis,
                        'Continue rest and monitoring' as treatment,
                        'No medication needed' as medication,
                        'Patient has recovered well' as notes,
                        NOW() as created_at
                ";
                
                if ($conn->query($sql)) {
                    output("✓ Created second sample medical record");
                } else {
                    output("✗ Error creating second sample record: " . $conn->error);
                }
            } else {
                output("✗ Error creating sample record: " . $conn->error);
            }
        }
    }
} else {
    output("✗ Error checking record count: " . $conn->error);
}

output("Sample data check completed!");
?> 