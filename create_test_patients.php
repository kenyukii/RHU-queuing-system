<?php
// Script to create two test patients with active appointments

// Include database connection
require_once 'config.php';

// Function to generate a unique username from email
function createUniqueUsername($email) {
    global $conn;
    // Extract username from email and remove special characters
    $username = preg_replace('/[^a-zA-Z0-9]/', '', strtolower(explode('@', $email)[0]));
    
    // Check if username exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Add random numbers to make it unique
        $username = $username . rand(100, 999);
    }
    
    return $username;
}

// Set error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start transaction
$conn->begin_transaction();

try {
    // Get all doctors to assign appointments to
    $doctorsResult = $conn->query("SELECT id FROM doctors ORDER BY id LIMIT 1");
    
    if ($doctorsResult->num_rows === 0) {
        throw new Exception("No doctors found in the system. Please create a doctor first.");
    }
    
    $doctor = $doctorsResult->fetch_assoc();
    $doctorId = $doctor['id'];
    
    echo "<p>Using doctor ID: $doctorId</p>";
    
    // Create Patient 1
    $username1 = createUniqueUsername("testpatient1@example.com");
    $email1 = "testpatient1@example.com";
    $password1 = password_hash("password123", PASSWORD_DEFAULT);
    $role = "patient";
    
    // Insert user 1
    $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $username1, $email1, $password1, $role);
    $stmt->execute();
    $userId1 = $conn->insert_id;
    
    // Insert patient 1
    $fullName1 = "Test Patient One";
    $phone1 = "09123456789";
    $dob1 = "1990-05-15";
    $address1 = "123 Test Street, Sample City";
    $gender1 = "male";
    
    $stmt = $conn->prepare("INSERT INTO patients (user_id, full_name, phone, dob, address, gender) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssss", $userId1, $fullName1, $phone1, $dob1, $address1, $gender1);
    $stmt->execute();
    $patientId1 = $conn->insert_id;
    
    // Create appointment for patient 1 (today)
    $today = date("Y-m-d");
    $time1 = "10:00:00";
    $purpose1 = "Regular check-up";
    $status = "scheduled";
    
    $stmt = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, purpose, status) 
                           VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iissss", $patientId1, $doctorId, $today, $time1, $purpose1, $status);
    $stmt->execute();
    $appointmentId1 = $conn->insert_id;
    
    // Create Patient 2
    $username2 = createUniqueUsername("testpatient2@example.com");
    $email2 = "testpatient2@example.com";
    $password2 = password_hash("password123", PASSWORD_DEFAULT);
    
    // Insert user 2
    $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $username2, $email2, $password2, $role);
    $stmt->execute();
    $userId2 = $conn->insert_id;
    
    // Insert patient 2
    $fullName2 = "Test Patient Two";
    $phone2 = "09987654321";
    $dob2 = "1985-09-20";
    $address2 = "456 Sample Avenue, Test Town";
    $gender2 = "female";
    
    $stmt = $conn->prepare("INSERT INTO patients (user_id, full_name, phone, dob, address, gender) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssss", $userId2, $fullName2, $phone2, $dob2, $address2, $gender2);
    $stmt->execute();
    $patientId2 = $conn->insert_id;
    
    // Create appointment for patient 2 (tomorrow)
    $tomorrow = date("Y-m-d", strtotime("+1 day"));
    $time2 = "14:30:00";
    $purpose2 = "Follow-up consultation";
    
    $stmt = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, purpose, status) 
                           VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iissss", $patientId2, $doctorId, $tomorrow, $time2, $purpose2, $status);
    $stmt->execute();
    $appointmentId2 = $conn->insert_id;
    
    // Assign queue numbers for today's appointments
    $stmt = $conn->prepare("UPDATE appointments SET queue_number = 1 WHERE id = ?");
    $stmt->bind_param("i", $appointmentId1);
    $stmt->execute();
    
    // Commit transaction
    $conn->commit();
    
    echo "<h2>Test Patients Created Successfully!</h2>";
    echo "<p>Patient 1:</p>";
    echo "<ul>";
    echo "<li>Name: $fullName1</li>";
    echo "<li>Email: $email1</li>";
    echo "<li>Username: $username1</li>";
    echo "<li>Password: password123</li>";
    echo "<li>Appointment: Today at 10:00 AM</li>";
    echo "<li>Queue Number: 1</li>";
    echo "</ul>";
    
    echo "<p>Patient 2:</p>";
    echo "<ul>";
    echo "<li>Name: $fullName2</li>";
    echo "<li>Email: $email2</li>";
    echo "<li>Username: $username2</li>";
    echo "<li>Password: password123</li>";
    echo "<li>Appointment: Tomorrow at 2:30 PM</li>";
    echo "</ul>";
    
    echo "<p><a href='login.php'>Go to Login Page</a></p>";
    
} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    echo "<h2>Error Creating Test Patients</h2>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
}
?> 