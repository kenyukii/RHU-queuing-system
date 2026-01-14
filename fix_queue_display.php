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

// First, show current appointments
$today = date('Y-m-d');
echo "Current appointments for today ($today):\n";
echo "----------------------------\n";

$query = "SELECT id, patient_id, doctor_id, queue_number, status, appointment_date, appointment_time 
          FROM appointments 
          WHERE appointment_date = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('s', $today);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "No appointments found for today\n\n";
} else {
    while ($row = $result->fetch_assoc()) {
        echo "ID: {$row['id']}, Patient: {$row['patient_id']}, Doctor: {$row['doctor_id']}, " .
             "Queue: " . ($row['queue_number'] ? $row['queue_number'] : 'None') . ", " .
             "Status: {$row['status']}, Time: {$row['appointment_time']}\n";
    }
    echo "\n";
}

// Check queue table
echo "Current queue data:\n";
echo "----------------------------\n";
$queueQuery = "SELECT * FROM appointment_queue";
$queueResult = $conn->query($queueQuery);

if ($queueResult->num_rows === 0) {
    echo "No queue data found\n\n";
} else {
    while ($row = $queueResult->fetch_assoc()) {
        echo "Doctor: {$row['doctor_id']}, Date: {$row['appointment_date']}, " .
             "Current: " . ($row['current_appointment_id'] ?? 'None') . ", " .
             "Next: " . ($row['next_appointment_id'] ?? 'None') . "\n";
    }
    echo "\n";
}

// Now perform fixes:
// 1. Make sure all appointments have queue numbers
echo "Assigning queue numbers to appointments without them...\n";
$updateQuery = "UPDATE appointments 
               SET queue_number = id 
               WHERE queue_number IS NULL OR queue_number = 0";
$conn->query($updateQuery);
echo "Done.\n\n";

// 2. Ensure there's at least one in-progress appointment
echo "Checking for in-progress appointments...\n";
$checkInProgressQuery = "SELECT id FROM appointments 
                        WHERE appointment_date = ? AND status = 'in-progress'";
$inProgressStmt = $conn->prepare($checkInProgressQuery);
$inProgressStmt->bind_param('s', $today);
$inProgressStmt->execute();
$inProgressResult = $inProgressStmt->get_result();

if ($inProgressResult->num_rows === 0) {
    echo "No in-progress appointments found. Setting the first scheduled appointment to in-progress...\n";
    
    // Find first scheduled appointment
    $findScheduledQuery = "SELECT id FROM appointments 
                         WHERE appointment_date = ? AND status = 'scheduled' 
                         ORDER BY queue_number ASC, appointment_time ASC LIMIT 1";
    $scheduledStmt = $conn->prepare($findScheduledQuery);
    $scheduledStmt->bind_param('s', $today);
    $scheduledStmt->execute();
    $scheduledResult = $scheduledStmt->get_result();
    
    if ($scheduledResult->num_rows > 0) {
        $appointmentRow = $scheduledResult->fetch_assoc();
        $appointmentId = $appointmentRow['id'];
        
        // Update to in-progress
        $updateStatusQuery = "UPDATE appointments 
                            SET status = 'in-progress', timer_started_at = NOW()
                            WHERE id = ?";
        $updateStmt = $conn->prepare($updateStatusQuery);
        $updateStmt->bind_param('i', $appointmentId);
        $updateStmt->execute();
        
        echo "Set appointment ID $appointmentId to in-progress.\n";
        
        // Also update appointment_queue table
        $doctorQuery = "SELECT doctor_id FROM appointments WHERE id = ?";
        $doctorStmt = $conn->prepare($doctorQuery);
        $doctorStmt->bind_param('i', $appointmentId);
        $doctorStmt->execute();
        $doctorResult = $doctorStmt->get_result();
        
        if ($doctorResult->num_rows > 0) {
            $doctorRow = $doctorResult->fetch_assoc();
            $doctorId = $doctorRow['doctor_id'];
            
            $updateQueueQuery = "INSERT INTO appointment_queue 
                              (doctor_id, appointment_date, current_appointment_id) 
                              VALUES (?, ?, ?)
                              ON DUPLICATE KEY UPDATE
                              current_appointment_id = VALUES(current_appointment_id)";
            $queueStmt = $conn->prepare($updateQueueQuery);
            $queueStmt->bind_param('isi', $doctorId, $today, $appointmentId);
            $queueStmt->execute();
            
            echo "Updated queue table for doctor $doctorId on $today.\n";
        }
    } else {
        echo "No scheduled appointments found.\n";
    }
} else {
    echo "In-progress appointments already exist. No changes made.\n";
}

// 3. Ensure there's a 'next' appointment in queue if there's a current one
echo "\nUpdating 'next' appointment in queue...\n";
$updateNextQuery = "
SELECT aq.doctor_id, aq.appointment_date, aq.current_appointment_id, a.queue_number as current_queue
FROM appointment_queue aq
JOIN appointments a ON aq.current_appointment_id = a.id
WHERE aq.current_appointment_id IS NOT NULL";
$nextResult = $conn->query($updateNextQuery);

while ($row = $nextResult->fetch_assoc()) {
    $doctorId = $row['doctor_id'];
    $date = $row['appointment_date'];
    $currentId = $row['current_appointment_id'];
    $currentQueue = $row['current_queue'];
    
    echo "Processing doctor $doctorId on $date (current: $currentId, queue: $currentQueue)...\n";
    
    // Find next appointment (next queue number after current)
    $findNextQuery = "SELECT id, queue_number FROM appointments
                    WHERE doctor_id = ? AND appointment_date = ? AND status = 'scheduled'
                    AND queue_number > ?
                    ORDER BY queue_number ASC LIMIT 1";
    $nextStmt = $conn->prepare($findNextQuery);
    $nextStmt->bind_param('isi', $doctorId, $date, $currentQueue);
    $nextStmt->execute();
    $nextAppResult = $nextStmt->get_result();
    
    $nextId = null;
    if ($nextAppResult->num_rows > 0) {
        $nextRow = $nextAppResult->fetch_assoc();
        $nextId = $nextRow['id'];
        echo "Found next appointment ID: $nextId (queue: {$nextRow['queue_number']})\n";
    } else {
        echo "No next appointment found.\n";
    }
    
    // Update the queue table
    $updateNextInQueueQuery = "UPDATE appointment_queue
                            SET next_appointment_id = ?
                            WHERE doctor_id = ? AND appointment_date = ?";
    $updateNextStmt = $conn->prepare($updateNextInQueueQuery);
    $updateNextStmt->bind_param('iis', $nextId, $doctorId, $date);
    $updateNextStmt->execute();
    
    echo "Updated next appointment in queue for doctor $doctorId on $date to " . ($nextId ?? 'NULL') . "\n";
}

// Show final state after fixes
echo "\nFinal appointments after fixes:\n";
echo "----------------------------\n";

$finalQuery = "SELECT id, patient_id, doctor_id, queue_number, status, appointment_date, appointment_time 
             FROM appointments 
             WHERE appointment_date = ?";
$finalStmt = $conn->prepare($finalQuery);
$finalStmt->bind_param('s', $today);
$finalStmt->execute();
$finalResult = $finalStmt->get_result();

if ($finalResult->num_rows === 0) {
    echo "No appointments found for today\n\n";
} else {
    while ($row = $finalResult->fetch_assoc()) {
        echo "ID: {$row['id']}, Patient: {$row['patient_id']}, Doctor: {$row['doctor_id']}, " .
             "Queue: " . ($row['queue_number'] ? $row['queue_number'] : 'None') . ", " .
             "Status: {$row['status']}, Time: {$row['appointment_time']}\n";
    }
    echo "\n";
}

// Check final queue table
echo "Final queue data:\n";
echo "----------------------------\n";
$finalQueueResult = $conn->query("SELECT * FROM appointment_queue");

if ($finalQueueResult->num_rows === 0) {
    echo "No queue data found\n\n";
} else {
    while ($row = $finalQueueResult->fetch_assoc()) {
        echo "Doctor: {$row['doctor_id']}, Date: {$row['appointment_date']}, " .
             "Current: " . ($row['current_appointment_id'] ?? 'None') . ", " .
             "Next: " . ($row['next_appointment_id'] ?? 'None') . "\n";
    }
    echo "\n";
}

// Success message
echo "Queue numbers should now be fixed. Please refresh your queue status in the dashboard.\n";

?> 