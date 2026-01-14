<?php
// Test file for testing the walk-in API endpoint

// Include config file for database connection
require_once 'config.php';

// Find a doctor and patient to use for testing
$doctorQuery = "SELECT id FROM doctors LIMIT 1";
$doctorResult = $conn->query($doctorQuery);
$doctorId = $doctorResult->fetch_assoc()['id'] ?? 1;

$patientQuery = "SELECT id FROM patients LIMIT 1";
$patientResult = $conn->query($patientQuery);
$patientId = $patientResult->fetch_assoc()['id'] ?? 1;

echo "=== Testing Walk-in API Endpoint ===\n";
echo "Using doctor ID: $doctorId\n";
echo "Using patient ID: $patientId\n\n";

// Simulate API call parameters
$purpose = "API Test walk-in";

// Count appointments before the API call
$beforeQuery = "SELECT COUNT(*) as count FROM appointments WHERE doctor_id = ? AND patient_id = ? AND is_walkin = 1";
$beforeStmt = $conn->prepare($beforeQuery);
$beforeStmt->bind_param("ii", $doctorId, $patientId);
$beforeStmt->execute();
$beforeResult = $beforeStmt->get_result();
$beforeCount = $beforeResult->fetch_assoc()['count'];

echo "Current walk-in appointments: $beforeCount\n\n";

// Testing direct function call
echo "Testing direct function call to addWalkInPatient...\n";

// Include the API file to access the function
require_once 'api/appointment.php';

// Call the addWalkInPatient function directly
$result = addWalkInPatient($conn, $doctorId, $patientId, $purpose);

echo "Function result: " . json_encode($result, JSON_PRETTY_PRINT) . "\n\n";

// Count appointments after the API call
$afterQuery = "SELECT COUNT(*) as count FROM appointments WHERE doctor_id = ? AND patient_id = ? AND is_walkin = 1";
$afterStmt = $conn->prepare($afterQuery);
$afterStmt->bind_param("ii", $doctorId, $patientId);
$afterStmt->execute();
$afterResult = $afterStmt->get_result();
$afterCount = $afterResult->fetch_assoc()['count'];

echo "Walk-in appointments after API call: $afterCount\n";
echo "Difference: " . ($afterCount - $beforeCount) . " appointments added\n\n";

// Check if appointment was added
if ($afterCount > $beforeCount) {
    echo "SUCCESS: Walk-in appointment was added to the database.\n";
    
    // Get the latest appointment
    $latestQuery = "SELECT * FROM appointments WHERE doctor_id = ? AND patient_id = ? AND is_walkin = 1 ORDER BY id DESC LIMIT 1";
    $latestStmt = $conn->prepare($latestQuery);
    $latestStmt->bind_param("ii", $doctorId, $patientId);
    $latestStmt->execute();
    $latestResult = $latestStmt->get_result();
    $appointment = $latestResult->fetch_assoc();
    
    echo "\nLatest walk-in appointment details:\n";
    echo "ID: " . $appointment['id'] . "\n";
    echo "Date: " . $appointment['appointment_date'] . "\n";
    echo "Time: " . $appointment['appointment_time'] . "\n";
    echo "Purpose: " . $appointment['purpose'] . "\n";
    echo "Status: " . $appointment['status'] . "\n";
    echo "Is Walk-in: " . $appointment['is_walkin'] . "\n";
    echo "Queue Number: " . $appointment['queue_number'] . "\n";
} else {
    echo "FAILURE: No walk-in appointment was added to the database.\n";
}

// Close connection
$conn->close();
?> 