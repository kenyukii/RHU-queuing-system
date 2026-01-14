<?php
// Test file for testing walk-in patient registration

// Include database connection
require_once 'config.php';

// Function to simulate the addWalkInPatient function
function testAddWalkInPatient($conn, $doctorId, $patientId, $purpose = 'Test walk-in') {
    try {
        // Get today's date
        $today = date('Y-m-d');
        $currentTime = date('H:i:s');
        
        echo "Starting test with doctor_id=$doctorId, patient_id=$patientId, purpose=$purpose\n";
        echo "Today's date: $today, Current time: $currentTime\n\n";
        
        // Begin transaction
        $conn->begin_transaction();
        
        // Create a new appointment for the walk-in patient
        $stmt = $conn->prepare("INSERT INTO appointments 
                              (doctor_id, patient_id, appointment_date, appointment_time, purpose, notes, status, is_walkin) 
                              VALUES (?, ?, ?, ?, ?, 'Test walk-in', 'scheduled', 1)");
        $stmt->bind_param('iisss', 
            $doctorId, 
            $patientId, 
            $today, 
            $currentTime, 
            $purpose
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to add walk-in patient: " . $conn->error);
        }
        
        $appointmentId = $conn->insert_id;
        echo "Created appointment with ID: $appointmentId\n";
        
        // Now assign queue number
        $queueQuery = "SELECT MAX(queue_number) as max_queue FROM appointments 
                      WHERE doctor_id = ? AND appointment_date = ?";
        $queueStmt = $conn->prepare($queueQuery);
        $queueStmt->bind_param("is", $doctorId, $today);
        $queueStmt->execute();
        $queueResult = $queueStmt->get_result();
        $queueRow = $queueResult->fetch_assoc();
        
        $nextQueueNumber = ($queueRow['max_queue'] ? (int)$queueRow['max_queue'] + 1 : 1);
        echo "Next queue number: $nextQueueNumber\n";
        
        // Update the appointment with the queue number
        $updateQuery = "UPDATE appointments SET queue_number = ? WHERE id = ?";
        $updateStmt = $conn->prepare($updateQuery);
        $updateStmt->bind_param("ii", $nextQueueNumber, $appointmentId);
        
        if (!$updateStmt->execute()) {
            throw new Exception("Failed to assign queue number: " . $conn->error);
        }
        
        echo "Updated appointment with queue number: $nextQueueNumber\n";
        
        // Commit transaction
        $conn->commit();
        
        echo "Transaction committed successfully\n";
        
        // Now read back the appointment to verify it was saved
        $selectQuery = "SELECT * FROM appointments WHERE id = ?";
        $selectStmt = $conn->prepare($selectQuery);
        $selectStmt->bind_param("i", $appointmentId);
        $selectStmt->execute();
        $result = $selectStmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            echo "\nVerification - Appointment data retrieved from database:\n";
            echo "ID: " . $row['id'] . "\n";
            echo "Doctor ID: " . $row['doctor_id'] . "\n";
            echo "Patient ID: " . $row['patient_id'] . "\n";
            echo "Date: " . $row['appointment_date'] . "\n";
            echo "Time: " . $row['appointment_time'] . "\n";
            echo "Purpose: " . $row['purpose'] . "\n";
            echo "Status: " . $row['status'] . "\n";
            echo "Is Walk-in: " . $row['is_walkin'] . "\n";
            echo "Queue Number: " . $row['queue_number'] . "\n";
        } else {
            echo "ERROR: Could not retrieve the appointment data!\n";
        }
        
        return true;
        
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollback();
            echo "Transaction rolled back due to error\n";
        }
        echo "Error: " . $e->getMessage() . "\n";
        return false;
    }
}

// Get first doctor and patient from the database for testing
$doctorQuery = "SELECT id FROM doctors LIMIT 1";
$doctorResult = $conn->query($doctorQuery);
$doctorId = $doctorResult->fetch_assoc()['id'] ?? 1;

$patientQuery = "SELECT id FROM patients LIMIT 1";
$patientResult = $conn->query($patientQuery);
$patientId = $patientResult->fetch_assoc()['id'] ?? 1;

echo "=== Testing Walk-in Patient Registration ===\n";
echo "Found doctor ID: $doctorId\n";
echo "Found patient ID: $patientId\n\n";

// Run the test
$success = testAddWalkInPatient($conn, $doctorId, $patientId, "Test walk-in appointment");

echo "\n=== Test " . ($success ? "PASSED" : "FAILED") . " ===\n";

// Close connection
$conn->close();
?> 