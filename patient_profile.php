<?php
// Include the configuration file
require_once 'config.php';

// Check if user is logged in and has patient role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    // Redirect to login page if not logged in or not a patient
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Check if patient profile already exists
$stmt = $conn->prepare("SELECT * FROM patients WHERE user_id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();
$patientExists = ($result->num_rows > 0);
$patientData = $patientExists ? $result->fetch_assoc() : null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    // Get form data
    $full_name = isset($_POST['full_name']) ? sanitizeInput($_POST['full_name']) : '';
    $phone = isset($_POST['phone']) ? sanitizeInput($_POST['phone']) : '';
    $dob = isset($_POST['dob']) ? sanitizeInput($_POST['dob']) : '';
    $address = isset($_POST['address']) ? sanitizeInput($_POST['address']) : '';
    $gender = isset($_POST['gender']) ? sanitizeInput($_POST['gender']) : '';
    $medical_history = isset($_POST['medical_history']) ? sanitizeInput($_POST['medical_history']) : null;
    $emergency_contact = isset($_POST['emergency_contact']) ? sanitizeInput($_POST['emergency_contact']) : null;
    $emergency_phone = isset($_POST['emergency_phone']) ? sanitizeInput($_POST['emergency_phone']) : null;
    
    // Validate form data
    if (empty($full_name)) {
        $error_message = "Full name is required.";
    } else if (empty($phone)) {
        $error_message = "Phone number is required.";
    } else if (empty($dob)) {
        $error_message = "Date of birth is required.";
    } else if (empty($address)) {
        $error_message = "Address is required.";
    } else if (empty($gender)) {
        $error_message = "Gender is required.";
    } else {
        // No validation errors, save/update profile
        if ($patientExists) {
            // Update existing profile
            $stmt = $conn->prepare("UPDATE patients SET full_name = ?, phone = ?, dob = ?, address = ?, gender = ?, 
                                    medical_history = ?, emergency_contact = ?, emergency_phone = ? WHERE user_id = ?");
            $stmt->bind_param('ssssssssi', $full_name, $phone, $dob, $address, $gender, 
                            $medical_history, $emergency_contact, $emergency_phone, $user_id);
        } else {
            // Create new profile
            $stmt = $conn->prepare("INSERT INTO patients (user_id, full_name, phone, dob, address, gender, 
                                    medical_history, emergency_contact, emergency_phone) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('issssssss', $user_id, $full_name, $phone, $dob, $address, $gender, 
                            $medical_history, $emergency_contact, $emergency_phone);
        }
        
        if ($stmt->execute()) {
            $success_message = "Profile saved successfully.";
            // Refresh patient data
            $stmt = $conn->prepare("SELECT * FROM patients WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $patientData = $result->fetch_assoc();
            $patientExists = true;
        } else {
            $error_message = "Failed to save profile: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Profile - RHU Health System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.2.96/css/materialdesignicons.min.css">
    <style>
        body {
            padding-top: 20px;
            background-color: #f8f9fa;
        }
        .profile-form {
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
        .profile-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .profile-header h1 {
            color: #333;
            font-weight: 700;
        }
        .profile-header p {
            color: #666;
            font-size: 1.1rem;
        }
        .required-field::after {
            content: " *";
            color: red;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="profile-form">
                    <div class="profile-header">
                        <h1>Patient Profile</h1>
                        <p>Please complete your profile information to book appointments.</p>
                    </div>
                    
                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-success"><?php echo $success_message; ?></div>
                    <?php endif; ?>
                    
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger"><?php echo $error_message; ?></div>
                    <?php endif; ?>
                    
                    <form method="post" action="patient_profile.php">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="full_name" class="form-label required-field">Full Name</label>
                                <input type="text" class="form-control" id="full_name" name="full_name" 
                                       value="<?php echo $patientExists ? htmlspecialchars($patientData['full_name']) : ''; ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label required-field">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       value="<?php echo $patientExists ? htmlspecialchars($patientData['phone']) : ''; ?>" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="dob" class="form-label required-field">Date of Birth</label>
                                <input type="date" class="form-control" id="dob" name="dob" 
                                       value="<?php echo $patientExists ? htmlspecialchars($patientData['dob']) : ''; ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="gender" class="form-label required-field">Gender</label>
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="" <?php echo !$patientExists ? 'selected' : ''; ?>>-- Select Gender --</option>
                                    <option value="male" <?php echo $patientExists && $patientData['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo $patientExists && $patientData['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo $patientExists && $patientData['gender'] === 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="address" class="form-label required-field">Address</label>
                            <textarea class="form-control" id="address" name="address" rows="2" required><?php echo $patientExists ? htmlspecialchars($patientData['address']) : ''; ?></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="medical_history" class="form-label">Medical History</label>
                            <textarea class="form-control" id="medical_history" name="medical_history" rows="3"><?php echo $patientExists && $patientData['medical_history'] ? htmlspecialchars($patientData['medical_history']) : ''; ?></textarea>
                            <div class="form-text">Include any chronic conditions, allergies, surgeries, or other medical information relevant to your care.</div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="emergency_contact" class="form-label">Emergency Contact Name</label>
                                <input type="text" class="form-control" id="emergency_contact" name="emergency_contact" 
                                       value="<?php echo $patientExists && $patientData['emergency_contact'] ? htmlspecialchars($patientData['emergency_contact']) : ''; ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="emergency_phone" class="form-label">Emergency Contact Phone</label>
                                <input type="tel" class="form-control" id="emergency_phone" name="emergency_phone" 
                                       value="<?php echo $patientExists && $patientData['emergency_phone'] ? htmlspecialchars($patientData['emergency_phone']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="d-grid gap-2 mt-4">
                            <button type="submit" name="save_profile" class="btn btn-success btn-lg">Save Profile</button>
                            <?php if ($patientExists): ?>
                                <a href="dashboard/patient-dashboard.php" class="btn btn-outline-secondary">Return to Dashboard</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 