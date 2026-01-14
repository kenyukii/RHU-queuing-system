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

echo "===== QUEUE NUMBER REORDERING =====\n";
echo "This script will renumber all appointments in sequential order by date and time\n\n";

// Get today's date
$today = date('Y-m-d');

// First, show current appointments
echo "Current appointments for today ($today):\n";
echo "----------------------------\n";
$query = "SELECT id, patient_id, doctor_id, queue_number, status, appointment_date, appointment_time 
          FROM appointments 
          WHERE appointment_date = ?
          ORDER BY appointment_time ASC";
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

// Now get all dates with appointments and process each date
$datesQuery = "SELECT DISTINCT appointment_date FROM appointments ORDER BY appointment_date";
$datesResult = $conn->query($datesQuery);

if ($datesResult->num_rows === 0) {
    echo "No appointments found at all\n";
    exit;
}

echo "Processing all appointment dates...\n";
echo "----------------------------\n";

while ($dateRow = $datesResult->fetch_assoc()) {
    $date = $dateRow['appointment_date'];
    echo "Processing date: $date\n";
    
    // Get all doctors for this date
    $doctorQuery = "SELECT DISTINCT doctor_id FROM appointments WHERE appointment_date = ?";
    $doctorStmt = $conn->prepare($doctorQuery);
    $doctorStmt->bind_param('s', $date);
    $doctorStmt->execute();
    $doctorResult = $doctorStmt->get_result();
    
    if ($doctorResult->num_rows === 0) {
        echo "  No doctors found for date $date (strange error)\n";
        continue;
    }
    
    // Process each doctor's appointments separately
    while ($doctorRow = $doctorResult->fetch_assoc()) {
        $doctorId = $doctorRow['doctor_id'];
        echo "  Processing doctor ID: $doctorId\n";
        
        // Step 1: Get all appointments for this doctor on this date, ordered by time
        $appQuery = "SELECT id, appointment_time, status 
                    FROM appointments 
                    WHERE doctor_id = ? AND appointment_date = ? 
                    ORDER BY appointment_time ASC";
        $appStmt = $conn->prepare($appQuery);
        $appStmt->bind_param('is', $doctorId, $date);
        $appStmt->execute();
        $appResult = $appStmt->get_result();
        
        if ($appResult->num_rows === 0) {
            echo "    No appointments found for doctor $doctorId on $date\n";
            continue;
        }
        
        // Step 2: Assign sequential queue numbers to all appointments
        $queueNumber = 1;
        
        $appointments = [];
        echo "    Appointments before reordering:\n";
        
        // Collect all appointments first
        while ($app = $appResult->fetch_assoc()) {
            // Get current queue number for reference
            $currentQueueQuery = "SELECT queue_number FROM appointments WHERE id = ?";
            $currentQueueStmt = $conn->prepare($currentQueueQuery);
            $currentQueueStmt->bind_param('i', $app['id']);
            $currentQueueStmt->execute();
            $currentQueueResult = $currentQueueStmt->get_result();
            $currentQueueRow = $currentQueueResult->fetch_assoc();
            $currentQueue = $currentQueueRow['queue_number'] ?? 'None';
            
            echo "    - Appointment ID: {$app['id']}, Time: {$app['time']}, Status: {$app['status']}, Current Queue: $currentQueue\n";
            $appointments[] = $app;
        }
        
        echo "    Reordering queue numbers...\n";
        
        // Now update all queue numbers
        $queueNumber = 1;
        foreach ($appointments as $app) {
            $updateQuery = "UPDATE appointments SET queue_number = ? WHERE id = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param('ii', $queueNumber, $app['id']);
            $updateStmt->execute();
            
            echo "    - Appointment ID: {$app['id']} → Queue Number: $queueNumber\n";
            $queueNumber++;
        }
        
        // Step 3: Update the appointment_queue table with current and next appointments
        $inProgressAppId = null;
        $nextScheduledAppId = null;
        
        // Find in-progress appointment (if any)
        $inProgressQuery = "SELECT id FROM appointments 
                          WHERE doctor_id = ? AND appointment_date = ? AND status = 'in-progress' 
                          ORDER BY queue_number ASC LIMIT 1";
        $inProgressStmt = $conn->prepare($inProgressQuery);
        $inProgressStmt->bind_param('is', $doctorId, $date);
        $inProgressStmt->execute();
        $inProgressResult = $inProgressStmt->get_result();
        
        if ($inProgressResult->num_rows > 0) {
            $inProgressRow = $inProgressResult->fetch_assoc();
            $inProgressAppId = $inProgressRow['id'];
        }
        
        // If no in-progress appointment found, find the first scheduled one instead
        if (!$inProgressAppId) {
            $scheduledQuery = "SELECT id FROM appointments 
                            WHERE doctor_id = ? AND appointment_date = ? AND status = 'scheduled' 
                            ORDER BY queue_number ASC LIMIT 1";
            $scheduledStmt = $conn->prepare($scheduledQuery);
            $scheduledStmt->bind_param('is', $doctorId, $date);
            $scheduledStmt->execute();
            $scheduledResult = $scheduledStmt->get_result();
            
            if ($scheduledResult->num_rows > 0) {
                $scheduledRow = $scheduledResult->fetch_assoc();
                $inProgressAppId = $scheduledRow['id'];
                
                // Update this appointment to in-progress if it's today
                if ($date === $today) {
                    $updateStatusQuery = "UPDATE appointments 
                                       SET status = 'in-progress', timer_started_at = NOW() 
                                       WHERE id = ?";
                    $updateStatusStmt = $conn->prepare($updateStatusQuery);
                    $updateStatusStmt->bind_param('i', $inProgressAppId);
                    $updateStatusStmt->execute();
                    
                    echo "    - Set appointment ID $inProgressAppId to in-progress (current)\n";
                }
            }
        }
        
        // Find next appointment after current
        if ($inProgressAppId) {
            // Get queue number of current appointment
            $currentQueueQuery = "SELECT queue_number FROM appointments WHERE id = ?";
            $currentQueueStmt = $conn->prepare($currentQueueQuery);
            $currentQueueStmt->bind_param('i', $inProgressAppId);
            $currentQueueStmt->execute();
            $currentQueueResult = $currentQueueStmt->get_result();
            $currentQueueRow = $currentQueueResult->fetch_assoc();
            $currentQueueNumber = $currentQueueRow['queue_number'];
            
            // Find next scheduled appointment
            $nextQuery = "SELECT id FROM appointments 
                        WHERE doctor_id = ? AND appointment_date = ? AND status = 'scheduled' 
                          AND queue_number > ? 
                        ORDER BY queue_number ASC LIMIT 1";
            $nextStmt = $conn->prepare($nextQuery);
            $nextStmt->bind_param('isi', $doctorId, $date, $currentQueueNumber);
            $nextStmt->execute();
            $nextResult = $nextStmt->get_result();
            
            if ($nextResult->num_rows > 0) {
                $nextRow = $nextResult->fetch_assoc();
                $nextScheduledAppId = $nextRow['id'];
            }
        }
        
        // Update appointment_queue table
        $upsertQueueQuery = "INSERT INTO appointment_queue
                           (doctor_id, appointment_date, current_appointment_id, next_appointment_id)
                           VALUES (?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE
                           current_appointment_id = VALUES(current_appointment_id),
                           next_appointment_id = VALUES(next_appointment_id)";
        $upsertQueueStmt = $conn->prepare($upsertQueueQuery);
        $upsertQueueStmt->bind_param('isii', $doctorId, $date, $inProgressAppId, $nextScheduledAppId);
        $upsertQueueStmt->execute();
        
        echo "    - Updated queue table: current=$inProgressAppId, next=$nextScheduledAppId\n";
    }
}

// Show final state after reordering
echo "\nFinal appointments for today ($today):\n";
echo "----------------------------\n";

$finalQuery = "SELECT id, patient_id, doctor_id, queue_number, status, appointment_date, appointment_time 
             FROM appointments 
             WHERE appointment_date = ?
             ORDER BY doctor_id, queue_number ASC";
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
echo "Queue numbers have been successfully reordered in sequential order.\n";
echo "Please refresh your queue status in the dashboard.\n";

?> 