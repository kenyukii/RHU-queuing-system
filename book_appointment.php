<?php
// Include the configuration file
require_once 'config.php';

// Check if user is logged in and has patient role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    // Redirect to login page if not logged in or not a patient
    header("Location: login.php");
    exit();
}

// Get patient info from database
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT id FROM patients WHERE user_id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

// If patient record doesn't exist, redirect to profile page
if ($result->num_rows === 0) {
    echo "<div class='alert alert-warning'>You need to complete your patient profile first.</div>";
    // Use JavaScript redirect instead of header() to preserve the session
    echo "<script>
        setTimeout(function() {
            window.location.href = 'patient_profile.php';
        }, 3000);
    </script>";
    exit();
}

$patientRecord = $result->fetch_assoc();
$patient_id = $patientRecord['id'];

// Handle form submission
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment'])) {
    // Validate the form
    $doctor_id = isset($_POST['doctor_id']) ? intval($_POST['doctor_id']) : 0;
    $appointment_date = isset($_POST['appointment_date']) ? $_POST['appointment_date'] : '';
    $appointment_time = isset($_POST['appointment_time']) ? $_POST['appointment_time'] : '';
    $purpose = isset($_POST['purpose']) ? $_POST['purpose'] : '';
    
    if ($doctor_id <= 0) {
        $error_message = "Please select a doctor.";
    } else if (empty($appointment_date)) {
        $error_message = "Please select an appointment date.";
    } else if (empty($appointment_time)) {
        $error_message = "Please select an appointment time.";
    } else if (empty($purpose)) {
        $error_message = "Please provide a purpose for your appointment.";
    } else {
        // No validation errors, create appointment
        $data = [
            'doctor_id' => $doctor_id,
            'patient_id' => $patient_id,
            'appointment_date' => $appointment_date,
            'appointment_time' => $appointment_time,
            'purpose' => $purpose
        ];
        
        // Use the API endpoint to create the appointment
        $ch = curl_init('http://' . $_SERVER['HTTP_HOST'] . '/rhu/api/appointment.php');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        
        // Important: Pass the current session cookie
        curl_setopt($ch, CURLOPT_COOKIE, session_name() . '=' . session_id());
        
        // Debug errors
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        // Check for curl errors
        if(curl_errno($ch)) {
            $error_message = "Curl error: " . curl_error($ch);
            error_log($error_message);
        }
        
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if ($status === 200 && isset($result['status']) && $result['status'] === 'success') {
            $success_message = "Appointment booked successfully. You will be redirected to your dashboard.";
            // Use a JavaScript redirect instead of header() to preserve the session
            echo "<script>
                setTimeout(function() {
                    window.location.href = 'dashboard/patient-dashboard.php';
                }, 3000);
            </script>";
        } else {
            $error_message = isset($result['message']) ? $result['message'] : "Failed to book appointment. Please try again.";
            if (!isset($result['message']) && $response) {
                error_log("API Response: " . $response);
                $error_message .= " (Server response: " . substr($response, 0, 100) . "...)";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment - RHU Health System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.2.96/css/materialdesignicons.min.css">
    <style>
        body {
            padding-top: 20px;
            background-color: #f8f9fa;
        }
        .booking-form {
            max-width: 800px;
            margin: 0 auto;
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            padding: 30px;
        }
        .form-label {
            font-weight: 500;
        }
        .btn-success {
            background-color: #4caf50;
            border-color: #4caf50;
        }
        .booking-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .booking-header h1 {
            color: #333;
            font-weight: 700;
        }
        .booking-header p {
            color: #666;
            font-size: 1.1rem;
        }
        .time-slot-btn {
            width: 100%;
            margin-bottom: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 40px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="booking-form">
                    <div class="booking-header">
                        <h1>Book an Appointment</h1>
                        <p>Book your appointment with our healthcare professionals. Select a doctor, date, and time that works for you.</p>
                    </div>
                    
                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-success"><?php echo $success_message; ?></div>
                    <?php endif; ?>
                    
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger"><?php echo $error_message; ?></div>
                    <?php endif; ?>
                    
                    <form method="post" action="book_appointment.php">
                        <div class="mb-3">
                            <label for="doctor_id" class="form-label">Select Doctor</label>
                            <select class="form-select" id="doctor_id" name="doctor_id" required>
                                <option value="">-- Select a Doctor --</option>
                                <?php
                                // Fetch doctors from the API
                                $ch = curl_init('http://' . $_SERVER['HTTP_HOST'] . '/rhu/api/doctor.php');
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($ch, CURLOPT_COOKIE, session_name() . '=' . session_id());
                                
                                // Debug errors
                                curl_setopt($ch, CURLOPT_VERBOSE, true);
                                
                                $response = curl_exec($ch);
                                $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                                
                                // Check for curl errors
                                if(curl_errno($ch)) {
                                    error_log("Curl error fetching doctors: " . curl_error($ch));
                                }
                                
                                curl_close($ch);
                                
                                $doctors = json_decode($response, true);
                                if (is_array($doctors)) {
                                    foreach ($doctors as $doctor) {
                                        echo '<option value="' . $doctor['id'] . '">' . 
                                            htmlspecialchars($doctor['full_name']) . ' (' . 
                                            htmlspecialchars($doctor['specialization']) . ')</option>';
                                    }
                                } else {
                                    error_log("Failed to parse doctors list: " . substr($response, 0, 500));
                                }
                                ?>
                            </select>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="appointment_date" class="form-label">Appointment Date</label>
                                <input type="date" class="form-control" id="appointment_date" name="appointment_date" 
                                       min="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="appointment_time" class="form-label">Appointment Time</label>
                                <select class="form-select" id="appointment_time" name="appointment_time" required>
                                    <option value="">-- Select Time --</option>
                                    <?php
                                    // Generate time slots from 8:00 AM to 5:00 PM with 30-minute intervals
                                    $start = strtotime('8:00 AM');
                                    $end = strtotime('5:00 PM');
                                    $interval = 30 * 60; // 30 minutes in seconds
                                    
                                    for ($time = $start; $time <= $end; $time += $interval) {
                                        $timeStr = date('h:i A', $time);
                                        echo '<option value="' . date('H:i:s', $time) . '">' . $timeStr . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label for="purpose" class="form-label">Purpose of Visit</label>
                            <textarea class="form-control" id="purpose" name="purpose" rows="3" placeholder="Please describe the reason for your appointment" required></textarea>
                        </div>
                        
                        <div class="d-grid">
                            <button type="submit" name="book_appointment" class="btn btn-success btn-lg">Book Appointment</button>
                        </div>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="dashboard/patient-dashboard.php" class="btn btn-link">Return to Dashboard</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
    $(document).ready(function() {
        // Function to check appointment availability
        $('#doctor_id, #appointment_date, #appointment_time').change(function() {
            const doctorId = $('#doctor_id').val();
            const appointmentDate = $('#appointment_date').val();
            const appointmentTime = $('#appointment_time').val();
            
            // Only check availability if all fields are filled
            if (doctorId && appointmentDate && appointmentTime) {
                // Here you could add an AJAX call to check if the selected time slot is available
                // This would require adding an API endpoint for checking availability
                console.log("Checking availability for Doctor ID:", doctorId, "on", appointmentDate, "at", appointmentTime);
            }
        });
    });
    </script>
</body>
</html> 