<?php
// Include the configuration file
require_once 'config.php';

// Get connection from existing config
$conn = null;
if (isset($db)) {
    $conn = $db->getConnection();
} else {
    // If config doesn't provide a connection, try to create one
    require_once 'config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
}

if (!$conn) {
    die("Database connection failed");
}

// Check for appointments today
$today = date('Y-m-d');
$query = "SELECT id, patient_id, doctor_id, queue_number, status, appointment_date, appointment_time 
          FROM appointments 
          WHERE appointment_date = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param('s', $today);
$stmt->execute();
$result = $stmt->get_result();

echo "Appointments for today ($today):\n";
echo "----------------------------\n";

if ($result->num_rows === 0) {
    echo "No appointments found for today\n";
} else {
    while ($row = $result->fetch_assoc()) {
        echo "ID: {$row['id']}, Patient: {$row['patient_id']}, Doctor: {$row['doctor_id']}, " .
             "Queue: " . ($row['queue_number'] ? $row['queue_number'] : 'None') . ", " .
             "Status: {$row['status']}, Time: {$row['appointment_time']}\n";
    }
}

// Check the appointment_queue table
echo "\nAppointment Queue Data:\n";
echo "----------------------\n";

$queueQuery = "SELECT * FROM appointment_queue WHERE appointment_date = ?";
$queueStmt = $conn->prepare($queueQuery);
$queueStmt->bind_param('s', $today);
$queueStmt->execute();
$queueResult = $queueStmt->get_result();

if ($queueResult->num_rows === 0) {
    echo "No queue data found for today\n";
} else {
    while ($row = $queueResult->fetch_assoc()) {
        echo "Doctor: {$row['doctor_id']}, " .
             "Current Appointment: " . ($row['current_appointment_id'] ? $row['current_appointment_id'] : 'None') . ", " .
             "Next Appointment: " . ($row['next_appointment_id'] ? $row['next_appointment_id'] : 'None') . "\n";
    }
}
?> 