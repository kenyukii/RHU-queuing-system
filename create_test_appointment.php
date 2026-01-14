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

// Check if we have at least one doctor
$checkDoctorQuery = "SELECT id FROM doctors LIMIT 1";
$doctorResult = $conn->query($checkDoctorQuery);

if ($doctorResult->num_rows === 0) {
    die("No doctors found in the database. Please add a doctor first.");
}

$doctorRow = $doctorResult->fetch_assoc();
$doctorId = $doctorRow['id'];

// Check if we have at least one patient
$checkPatientQuery = "SELECT id FROM patients LIMIT 1";
$patientResult = $conn->query($checkPatientQuery);

if ($patientResult->num_rows === 0) {
    die("No patients found in the database. Please add a patient first.");
}

$patientRow = $patientResult->fetch_assoc();
$patientId = $patientRow['id'];

// Create a test appointment for today
$today = date('Y-m-d');
$time = date('H:i:s');
$purpose = 'Test Appointment';
$status = 'scheduled';
$queueNumber = 1; // Assign queue number 1

// Check if this appointment already exists
$checkQuery = "SELECT id FROM appointments WHERE doctor_id = ? AND patient_id = ? AND appointment_date = ? AND status = ?";
$checkStmt = $conn->prepare($checkQuery);
$checkStmt->bind_param('iiss', $doctorId, $patientId, $today, $status);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    echo "Test appointment already exists for today.\n";
} else {
    // Insert the appointment
    $insertQuery = "INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, purpose, status, queue_number) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)";
    $insertStmt = $conn->prepare($insertQuery);
    $insertStmt->bind_param('iissssi', $doctorId, $patientId, $today, $time, $purpose, $status, $queueNumber);
    
    if ($insertStmt->execute()) {
        $appointmentId = $conn->insert_id;
        echo "Created test appointment with ID: $appointmentId\n";
        
        // Also insert into appointment_queue
        $upsertQuery = "INSERT INTO appointment_queue 
                        (doctor_id, appointment_date, next_appointment_id) 
                        VALUES (?, ?, ?) 
                        ON DUPLICATE KEY UPDATE 
                        next_appointment_id = VALUES(next_appointment_id)";
        $upsertStmt = $conn->prepare($upsertQuery);
        $upsertStmt->bind_param('isi', $doctorId, $today, $appointmentId);
        
        if ($upsertStmt->execute()) {
            echo "Updated appointment queue table successfully.\n";
        } else {
            echo "Failed to update appointment queue: " . $conn->error . "\n";
        }
    } else {
        echo "Failed to create test appointment: " . $conn->error . "\n";
    }
}

// Now also create an in-progress appointment to test current patient functionality
$inProgressStatus = 'in-progress';
$inProgressQueueNumber = 2;

// Check if an in-progress appointment already exists
$checkInProgressQuery = "SELECT id FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND status = ?";
$checkInProgressStmt = $conn->prepare($checkInProgressQuery);
$checkInProgressStmt->bind_param('iss', $doctorId, $today, $inProgressStatus);
$checkInProgressStmt->execute();
$checkInProgressResult = $checkInProgressStmt->get_result();

if ($checkInProgressResult->num_rows > 0) {
    echo "In-progress appointment already exists for today.\n";
} else {
    // Insert the in-progress appointment with a different patient
    $insertQuery = "INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, purpose, status, queue_number, timer_started_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)";
    $insertStmt = $conn->prepare($insertQuery);
    $insertStmt->bind_param('iissssi', $doctorId, $patientId, $today, $time, $purpose, $inProgressStatus, $inProgressQueueNumber);
    
    if ($insertStmt->execute()) {
        $inProgressId = $conn->insert_id;
        echo "Created in-progress appointment with ID: $inProgressId\n";
        
        // Update appointment_queue to set this as current
        $updateQueueQuery = "UPDATE appointment_queue SET current_appointment_id = ? WHERE doctor_id = ? AND appointment_date = ?";
        $updateQueueStmt = $conn->prepare($updateQueueQuery);
        $updateQueueStmt->bind_param('iis', $inProgressId, $doctorId, $today);
        
        if ($updateQueueStmt->execute()) {
            echo "Updated appointment queue with current appointment.\n";
        } else {
            echo "Failed to update queue with current appointment: " . $conn->error . "\n";
        }
    } else {
        echo "Failed to create in-progress appointment: " . $conn->error . "\n";
    }
}

// Now check the appointments we created
$query = "SELECT id, patient_id, doctor_id, queue_number, status, appointment_date, appointment_time 
          FROM appointments 
          WHERE appointment_date = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('s', $today);
$stmt->execute();
$result = $stmt->get_result();

echo "\nAppointments for today ($today):\n";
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