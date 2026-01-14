<?php
// Include the configuration file
require_once '../config.php';

// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    // Ensure secure cookie parameters 
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params(
        $cookieParams['lifetime'],
        '/',
        $_SERVER['HTTP_HOST'],
        isset($_SERVER['HTTPS']),
        true
    );
    session_start();
    
    // Don't regenerate ID if already initialized to avoid losing session
    if (!isset($_SESSION['initialized'])) {
        session_regenerate_id(false);
        $_SESSION['initialized'] = true;
    }
}

// Log dashboard access for debugging
error_log("Patient dashboard access attempt - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));

// Check if user is logged in and has patient role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    // Log unauthorized access attempt
    error_log("Unauthorized patient dashboard access - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));
    
    // Redirect to login page if not logged in or not a patient
    header("Location: ../login.php");
    exit();
}

// Get patient info
$patient_id = $_SESSION['user_id'];
$patient_username = $_SESSION['username'];

// Get patient data from database
$patient_data = null;
$conn = null;

if (isset($db)) {
    $conn = $db->getConnection();
} else if (isset($conn)) {
    // Use existing connection
} else {
    // Create a new connection if needed
    require_once '../config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
}

if ($conn) {
    $stmt = $conn->prepare("SELECT p.* FROM patients p JOIN users u ON p.user_id = u.id WHERE u.id = ?");
    $stmt->bind_param('i', $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $patient_data = $result->fetch_assoc();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - RHU Health System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.2.96/css/materialdesignicons.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
        }
        .sidebar {
            background-color: #4CAF50;
            color: white;
            height: 100vh;
            position: fixed;
            width: 250px;
            left: 0;
            top: 0;
            z-index: 1000;
            padding-top: 20px;
        }
        .sidebar-header {
            padding: 0 20px 20px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
        }
        .sidebar .nav-link {
            color: white;
            opacity: 0.8;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            transition: all 0.3s;
        }
        .sidebar .nav-link i {
            margin-right: 10px;
            font-size: 1.1rem;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            opacity: 1;
            background-color: rgba(255,255,255,0.1);
        }
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        .dashboard-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 0;
            margin-bottom: 20px;
        }
        .dashboard-header img {
            height: 60px;
            width: auto;
        }
        .dashboard-header h1 {
            margin: 0;
            font-size: 1.8rem;
        }
        .stats-card {
            border-radius: 8px;
            padding: 20px;
            color: white;
            height: 100%;
        }
        .stats-card h3 {
            margin-bottom: 15px;
            font-size: 1.2rem;
            font-weight: 500;
        }
        .stats-card .number {
            font-size: 3rem;
            font-weight: 700;
            margin-bottom: 15px;
        }
        .stats-card .view-link {
            color: white;
            text-decoration: none;
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            background-color: rgba(255,255,255,0.2);
            font-size: 0.9rem;
        }
        .blue-card {
            background-color: #2196F3;
        }
        .teal-card {
            background-color: #00BCD4;
        }
        .alert-box {
            background-color: #e8f5e9;
            border-left: 4px solid #4CAF50;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        .next-appointment-box {
            background-color: #f0f7ff;
            border: 1px solid rgba(33, 150, 243, 0.2);
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .next-appointment-box h3 {
            color: #1565C0;
            margin-top: 0;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }
        .next-appointment-box h3 i {
            margin-right: 10px;
        }
        .next-appointment-box .appointment-details {
            border-top: 1px solid rgba(0,0,0,0.1);
            padding-top: 15px;
            margin-top: 10px;
        }
        .queue-status-box {
            background-color: #e0f7fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .queue-status-box h3 {
            color: #00838F;
            margin-top: 0;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            margin-bottom: 20px;
        }
        .queue-status-box h3 i {
            margin-right: 10px;
        }
        .queue-card {
            background-color: white;
            border-radius: 6px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .queue-card h5 {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 10px;
        }
        .queue-card .number {
            font-size: 2.5rem;
            font-weight: 700;
            color: #333;
        }
        .queue-card .timer {
            font-size: 2.5rem;
            font-weight: 700;
            color: #FF9800;
        }
        .queue-card .timer-label {
            color: #FF9800;
            font-size: 0.8rem;
        }
        .progress {
            height: 8px;
            margin: 10px 0;
        }
        .waiting-time-box {
            background-color: white;
            border-radius: 6px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            margin-top: 15px;
        }
        .waiting-time-box h5 {
            font-size: 1rem;
            color: #333;
            margin-bottom: 10px;
        }
        .waiting-time-box .timer {
            font-size: 2.5rem;
            font-weight: 700;
            color: #333;
        }
        .queue-btn {
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 0.9rem;
        }
        .header-logo {
            width: 60px;
            height: 60px;
            object-fit: contain;
            border-radius: 50%;
            background-color: white;
            padding: 3px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>RHU Patient</h3>
            <p class="mb-0"><?php echo htmlspecialchars($_SESSION['username']); ?></p>
        </div>
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link active" href="#dashboard-section" id="dashboard-nav">
                    <i class="mdi mdi-view-dashboard"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#appointments-section" id="appointments-nav">
                    <i class="mdi mdi-calendar"></i> Appointments
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#book-appointment-section" id="book-appointment-nav">
                    <i class="mdi mdi-calendar-plus"></i> Book Appointment
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#profile-section" id="profile-nav">
                    <i class="mdi mdi-account"></i> Profile
                </a>
            </li>
            <li class="nav-item mt-5">
                <a class="nav-link" href="../logout.php">
                    <i class="mdi mdi-logout"></i> Logout
                </a>
            </li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Alerts container -->
        <div id="alerts-container"></div>
        
        <!-- Dashboard Section -->
        <div id="dashboard-section">
            <!-- Header with logos -->
            <div class="dashboard-header">
                <img src="../logo/rhu_pangantucan_logo.jpg" alt="RHU Logo" class="header-logo">
                <h1>Patient Dashboard</h1>
                <img src="../logo/Department_of_Health_(DOH)_PHL(1).png" alt="DOH Logo" class="header-logo">
            </div>
            
            <p>Welcome to the RHU Health System patient dashboard, <?php echo htmlspecialchars($_SESSION['username']); ?>.</p>
            
            <!-- Dashboard Stats -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="stats-card blue-card">
                        <h3>Upcoming Appointments</h3>
                        <div class="number" id="upcoming-appointments-count">1</div>
                        <a href="#appointments-section" class="view-link" id="view-details-link">
                            <i class="mdi mdi-eye"></i> View Details
                        </a>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="stats-card teal-card">
                        <h3>Completed Visits</h3>
                        <div class="number" id="completed-visits-count">0</div>
                        <a href="#appointments-section" class="view-link" id="view-history-link">
                            <i class="mdi mdi-history"></i> View History
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Today's Appointment Alert -->
            <div class="alert-box" id="today-appointment-alert">
                <div class="d-flex align-items-center">
                    <i class="mdi mdi-calendar-check me-2" style="font-size: 1.5rem; color: #4CAF50;"></i>
                    <strong>Your appointment is TODAY!</strong> Your queue status is being monitored in real-time.
                </div>
            </div>
            
            <!-- Next Appointment Box -->
            <div class="next-appointment-box" id="next-appointment-box">
                <h3><i class="mdi mdi-calendar-clock"></i> Your Next Appointment</h3>
                <div class="appointment-details" id="next-appointment-details">
                    <p>You have an appointment with <strong class="doctor-name">Dr. john jay servento</strong> on <strong class="appointment-date">May 18, 2025</strong> at <strong class="appointment-time">9:45 AM</strong> for <strong class="appointment-purpose-display">arthritis</strong>.</p>
                    <div>
                        <button class="btn btn-sm btn-outline-primary me-2" id="view-details-btn">
                            <i class="mdi mdi-eye"></i> View Details
                        </button>
                        <button class="btn btn-sm btn-outline-danger" id="cancel-appointment-btn">
                            <i class="mdi mdi-cancel"></i> Cancel
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Queue Status Box -->
            <div class="queue-status-box" id="queue-status-box">
                <h3><i class="mdi mdi-account-multiple"></i> Appointment Queue Status</h3>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <div class="queue-card">
                            <h5>Your Queue Number</h5>
                            <div class="number" id="your-queue-number">1</div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="queue-card">
                            <h5>Current Patient</h5>
                            <div class="number" id="current-queue-number">-</div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="queue-card">
                            <h5>Estimated Wait</h5>
                            <div class="timer" id="estimated-wait-time">00:10:59</div>
                            <div class="timer-label">minutes</div>
                        </div>
                    </div>
                </div>
                

                
                <div class="waiting-time-box" id="waiting-time-box">
                    <h5>Your Waiting Time</h5>
                    <div class="timer" id="waiting-time-display">00:19:00</div>
                    <div class="progress">
                        <div id="waiting-progress" class="progress-bar bg-info progress-bar-striped progress-bar-animated" role="progressbar" style="width: 30%" aria-valuenow="30" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>
                
                <div class="d-flex justify-content-end mt-3">
                    <button class="btn btn-outline-primary queue-btn me-2" id="assign-queue-btn">
                        <i class="mdi mdi-numeric"></i> Assign Queue Number
                    </button>
                    <button class="btn btn-outline-info queue-btn" id="refresh-queue-btn">
                        <i class="mdi mdi-refresh"></i> Refresh Status
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Appointments Section -->
        <div id="appointments-section" class="d-none">
            <div class="row mb-4">
                <div class="col">
                    <h2>Appointments</h2>
                    <p>View and manage all your appointments with RHU Health System.</p>
                </div>
            </div>
            
            <!-- Appointments List -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Your Appointments</h5>
                    <a href="#book-appointment-section" class="btn btn-sm btn-success">
                        <i class="mdi mdi-plus"></i> New Appointment
                    </a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>Doctor</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Purpose</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="appointments-table-body">
                                <tr>
                                    <td colspan="6" class="text-center">Loading appointments...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Book Appointment Section -->
        <div id="book-appointment-section" class="d-none">
            <div class="row mb-4">
                <div class="col">
                    <h2>Book an Appointment</h2>
                    <p>Schedule an appointment with one of our healthcare professionals.</p>
                </div>
            </div>
            
            <!-- Appointment Form -->
            <div class="card mb-3">
                <div class="card-header">
                    <h5>Appointment Details</h5>
                </div>
                <div class="card-body">
                    <form id="appointment-form">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="doctor-select" class="form-label">Select Doctor</label>
                                <select id="doctor-select" class="form-select" required>
                                    <option value="">Choose a doctor</option>
                                    <!-- Will be populated dynamically -->
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="appointment-date" class="form-label">Appointment Date</label>
                                <input type="date" id="appointment-date" class="form-control" required>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="available-times" class="form-label">Available Times</label>
                                <select id="available-times" class="form-select" required>
                                    <option value="">Select date first</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="appointment-purpose" class="form-label">Purpose</label>
                                <input type="text" id="appointment-purpose" class="form-control" placeholder="Reason for visit" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="appointment-notes" class="form-label">Additional Notes</label>
                            <textarea id="appointment-notes" class="form-control" rows="3" placeholder="Any additional information for the doctor"></textarea>
                        </div>
                        <div class="text-end">
                            <button type="reset" id="reset-form-btn" class="btn btn-secondary me-2">
                                <i class="mdi mdi-refresh"></i> Reset
                            </button>
                            <button type="submit" id="book-appointment-btn" class="btn btn-primary">
                                <i class="mdi mdi-calendar-check"></i> Book Appointment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Walk-in Registration -->
            <div class="card border-0">
                <div class="card-header text-white" style="background-color: #00bcd4;">
                    <h5><i class="mdi mdi-alert-circle-outline"></i> Need urgent medical attention?</h5>
                </div>
                <div class="card-body" style="background-color: #e0f7fa;">
                    <div class="row">
                        <div class="col-md-8">
                            <h5>Join Today's Queue as a Walk-in Patient</h5>
                            <p>Register as a walk-in patient to join today's queue without booking a specific time slot.</p>
                            <ul>
                                <li>Join the queue immediately</li>
                                <li>First-come-first-serve basis</li>
                                <li>No need to select a specific time</li>
                            </ul>
                        </div>
                        <div class="col-md-4">
                            <form id="walkin-form">
                                <div class="mb-3">
                                    <label for="walkin-doctor-select" class="form-label">Select Doctor</label>
                                    <select id="walkin-doctor-select" class="form-select" required>
                                        <option value="">Choose a doctor</option>
                                        <!-- Doctors will be populated dynamically -->
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="walkin-purpose" class="form-label">Reason for Visit</label>
                                    <input type="text" id="walkin-purpose" class="form-control" placeholder="Brief reason" required>
                                </div>
                                <!-- Add hidden patient ID field -->
                                <input type="hidden" id="walkin-patient-id-hidden" value="<?php echo htmlspecialchars($patient_data['id'] ?? ''); ?>">
                                <button type="submit" class="btn btn-info w-100" id="walkin-register-btn">
                                    <i class="mdi mdi-account-plus"></i> Register as Walk-in
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Profile Section -->
        <div id="profile-section" class="d-none">
            <div class="row mb-4">
                <div class="col">
                    <h2>My Profile</h2>
                    <p>View and update your personal information.</p>
                </div>
            </div>
            
            <!-- Personal Information -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Personal Information</h5>
                    <button class="btn btn-sm btn-primary" id="edit-profile-btn">
                        <i class="mdi mdi-pencil"></i> Edit
                    </button>
                </div>
                <div class="card-body">
                    <form id="profile-form">
                                        <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="profile-name">Full Name</label>
                        <input type="text" class="form-control" id="profile-name" value="<?php echo htmlspecialchars($patient_data['full_name'] ?? ''); ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile-email">Email</label>
                        <input type="email" class="form-control" id="profile-email" value="<?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?>" disabled>
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="profile-phone">Phone Number</label>
                        <input type="tel" class="form-control" id="profile-phone" value="<?php echo htmlspecialchars($patient_data['phone'] ?? ''); ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile-dob">Date of Birth</label>
                        <input type="date" class="form-control" id="profile-dob" value="<?php echo htmlspecialchars($patient_data['dob'] ?? ''); ?>" disabled>
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="profile-gender">Gender</label>
                        <select class="form-select" id="profile-gender" disabled>
                            <option value="male" <?php echo (isset($patient_data['gender']) && $patient_data['gender'] === 'male') ? 'selected' : ''; ?>>Male</option>
                            <option value="female" <?php echo (isset($patient_data['gender']) && $patient_data['gender'] === 'female') ? 'selected' : ''; ?>>Female</option>
                            <option value="other" <?php echo (isset($patient_data['gender']) && $patient_data['gender'] === 'other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile-address">Address</label>
                        <textarea class="form-control" id="profile-address" rows="1" disabled><?php echo htmlspecialchars($patient_data['address'] ?? ''); ?></textarea>
                    </div>
                </div>
                        <div class="d-flex mt-3" id="profile-buttons" style="display: none !important;">
                            <button type="button" class="btn btn-primary" id="save-profile-btn">
                                <i class="mdi mdi-content-save"></i> Save Changes
                            </button>
                            <button type="button" class="btn btn-secondary ms-2" id="cancel-edit-btn">
                                <i class="mdi mdi-cancel"></i> Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Change Password -->
            <div class="card">
                <div class="card-header">
                    <h5>Change Password</h5>
                </div>
                <div class="card-body">
                    <form id="password-form">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="password-current" class="form-label">Current Password</label>
                                <input type="password" class="form-control" id="password-current" required>
                            </div>
                            <div class="col-md-4">
                                <label for="password-new" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="password-new" required>
                            </div>
                            <div class="col-md-4">
                                <label for="password-confirm" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="password-confirm" required>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary" id="change-password-btn">
                                <i class="mdi mdi-lock-reset"></i> Change Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Medical Records Section START (Moved Here) -->
            <div class="card mt-4" id="medical-records-patient-section">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Your Medical Records</h5>
                    <button class="btn btn-sm btn-primary" id="print-all-patient-records-btn">
                        <i class="mdi mdi-printer"></i> Print All Records
                    </button>
                </div>
                <div class="card-body">
                    <div id="patient-medical-records-alert"></div> <!-- Typo fixed here -->
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Doctor</th>
                                    <th>Diagnosis</th>
                                    <!-- <th>Treatment</th> -->
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="patient-medical-records-table-body">
                                <tr>
                                    <td colspan="4" class="text-center">Loading medical records...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <!-- Medical Records Section END -->

        </div> <!-- End of #profile-section -->
        
        <!-- Appointment Detail Modal -->
        <div class="modal fade" id="appointment-detail-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Appointment Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="text-center mb-3">
                            <img src="../assets/images/doctor-placeholder.jpg" alt="Doctor" class="modal-profile-image" id="modal-doctor-image">
                            <h5 class="mt-2" id="modal-doctor-name">Dr. John Doe</h5>
                            <p class="text-muted" id="modal-doctor-specialization">Cardiologist</p>
                        </div>
                        <div class="row">
                            <div class="col-6">
                                <p><strong>Date:</strong> <span id="modal-appointment-date"></span></p>
                            </div>
                            <div class="col-6">
                                <p><strong>Time:</strong> <span id="modal-appointment-time"></span></p>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-6">
                                <p><strong>Status:</strong> <span id="modal-appointment-status"></span></p>
                            </div>
                            <div class="col-6">
                                <p><strong>Purpose:</strong> <span id="modal-appointment-purpose"></span></p>
                            </div>
                        </div>
                        <div class="mb-3">
                            <p><strong>Notes:</strong></p>
                            <p id="modal-appointment-notes"></p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-danger" id="modal-cancel-btn">Cancel Appointment</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- View Medical Record Modal -->
        <div class="modal fade" id="view-patient-medical-record-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="view-patient-medical-record-modal-title">Medical Record Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="view-patient-medical-record-modal-body">
                        <!-- Content will be populated by JavaScript -->
                        <p>Loading details...</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-success" id="print-single-patient-record-btn">
                            <i class="mdi mdi-printer"></i> Print This Record
                        </button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

    </div>
    
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    // Global variables
    let currentAppointments = [];
    let filteredAppointments = [];
    let currentAppointmentId = null;
    let allDoctors = [];
    let queuePollingInterval = null;
    let patientId = null;
    let lastQueueData = null;
    let lastQueueTimestamp = null;
    let queueTimers = {}; // Store all patient timers
    let globalTimerInterval = null; // Single timer for all updates
    const PATIENT_SLOT_MINUTES = 30; // Each patient gets 30 minutes
    const MAX_QUEUE_SIZE = 50; // Maximum 50 patients in queue
    
    // Initialize dashboard
    $(document).ready(function() {
        console.log('Patient dashboard initializing...');
        
        // Initialize patient ID from PHP
        window.patientId = <?php echo json_encode($patient_data['id'] ?? null); ?>;
        console.log('Patient ID initialized as:', window.patientId);
        
        // First try to restore from localStorage
        restoreQueueData();
        
        // Then try to load from server as backup (in case of logout/login)
        loadQueueDataFromServer();
        
        // Get patient ID
        getPatientId().then(() => {
            // Load initial data
            fetchAppointments();
            fetchDoctors();
        });
        
        // Set up navigation
        setupNavigation();
        
        // Set up event listeners
        setupEventListeners();
        
        // Setup session checking
        setupSessionCheck();
        
        // Register unload event to save data
        $(window).on('beforeunload', function() {
            saveQueueData();
        });
        
        // Initialize global timer for all countdown updates
        initializeGlobalTimer();
    });
    
    // Setup periodic session check
    function setupSessionCheck() {
        // Check session validity every 5 minutes
        setInterval(checkSession, 5 * 60 * 1000);
    }
    
    // Check if session is still valid
    function checkSession() {
        $.ajax({
            url: '../api/session_check.php',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                if (response.status !== 'success' || !response.is_logged_in) {
                    // Session expired, show alert and redirect
                    showAlert('Your session has expired. Please log in again.', 'warning');
                    setTimeout(() => {
                        window.location.href = '../login.php';
                    }, 2000);
                }
            },
            error: function() {
                // On error, we don't necessarily want to redirect
                console.warn('Failed to check session status');
            }
        });
    }
    
    // Get patient ID from user ID
    async function getPatientId() {
        return new Promise((resolve, reject) => {
            // For demo purposes, we'll use a fake API call
            // In a real app, you should have an endpoint to get the patient ID
            setTimeout(() => {
                // We'll extract patient ID from the first appointment when they load
                resolve();
            }, 100);
        });
    }
    
    // Helper function to remove BOM and clean JSON text
    function cleanJsonText(text) {
        // Remove BOM if present
        if (text.charCodeAt(0) === 0xFEFF) {
            text = text.slice(1);
        }
        // Remove any non-printable characters
        text = text.replace(/[\x00-\x1F\x7F-\x9F]/g, '');
        return text.trim();
    }
    
    // Navigation setup
    function setupNavigation() {
        // Handle sidebar navigation
        $('.nav-link').click(function(e) {
            e.preventDefault();
            
            // Get the target section
            const targetId = $(this).attr('href');
            
            // If this is the logout link, handle it differently
            if (targetId === '../logout.php') {
                window.location.href = targetId;
                return;
            }
            
            // Update active class
            $('.nav-link').removeClass('active');
            $(this).addClass('active');
            
            // Hide all sections and show target
            $('.main-content > div[id$="-section"]').addClass('d-none');
            $(targetId).removeClass('d-none');
            
            // Save last active section to localStorage
            localStorage.setItem('patientLastSection', targetId);
            
            // If profile section is shown, fetch medical records
            if (targetId === '#profile-section') {
                fetchPatientMedicalRecords();
            }
        });
        
        // Handle dashboard book now button
        $('#dashboard-book-now').click(function(e) {
            e.preventDefault();
            $('#book-appointment-nav').click();
        });
        
        // Restore last active section if exists
        const lastSection = localStorage.getItem('patientLastSection');
        if (lastSection) {
            $(`a[href="${lastSection}"]`).click();
        }
    }
    
    // Set up all event listeners
    function setupEventListeners() {
        // Appointment form submission
        $('#appointment-form').submit(function(e) {
            e.preventDefault();
            bookAppointment();
        });
        
        // Walk-in registration form submission
        $('#walkin-form').submit(function(e) {
            e.preventDefault();
            registerWalkIn();
        });
        
        // Walk-in register now button click
        $('#walkin-register-now').click(function(e) {
            e.preventDefault();
            // Navigate to the book appointment section
            $('#book-appointment-nav').click();
            // Scroll to the walk-in registration card
            setTimeout(() => {
                const walkInCard = $('.card-header:contains("Walk-in Registration")').closest('.card');
                if (walkInCard.length) {
                    $('html, body').animate({
                        scrollTop: walkInCard.offset().top - 20
                    }, 500);
                }
            }, 300);
        });
        
        // Reset appointment form
        $('#reset-form-btn').click(function() {
            $('#appointment-form')[0].reset();
            $('#available-times').html('<option value="">Select date first</option>');
        });
        
        // Date change for available times
        $('#appointment-date').change(function() {
            const selectedDate = $(this).val();
            const selectedDoctor = $('#doctor-select').val();
            
            if (selectedDate && selectedDoctor) {
                loadAvailableTimes(selectedDoctor, selectedDate);
            }
        });
        
        // Doctor change for available times
        $('#doctor-select').change(function() {
            const selectedDoctor = $(this).val();
            const selectedDate = $('#appointment-date').val();
            
            if (selectedDate && selectedDoctor) {
                loadAvailableTimes(selectedDoctor, selectedDate);
            }
        });
        
        // Dashboard queue refresh button
        $('#dashboard-refresh-queue').click(function() {
            refreshQueueStatus();
        });
        
        // Dashboard view queue details button
        $('#dashboard-view-queue').click(function() {
            // Show the detailed queue status section
            $('#queue-status-alert').removeClass('d-none');
            $('html, body').animate({
                scrollTop: $('#queue-status-alert').offset().top - 20
            }, 500);
        });
        
        // Handle "Use current date/time" checkbox
        $('#use-current-datetime').change(function() {
            const useCurrentDateTime = $(this).is(':checked');
            
            // Toggle disabled state of date and time fields
            $('#appointment-date, #available-times').prop('disabled', useCurrentDateTime);
            
            if (useCurrentDateTime) {
                // Show message about immediate booking
                if (!$('#immediate-booking-msg').length) {
                    $('<div id="immediate-booking-msg" class="alert alert-info mt-2">' +
                      '<i class="mdi mdi-information-outline me-2"></i>' +
                      'Your appointment will be scheduled for today and you will immediately join the queue.' +
                      '</div>').insertAfter('#use-current-datetime').closest('.form-check');
                }
            } else {
                // Remove message if exists
                $('#immediate-booking-msg').remove();
            }
        });
        
        // Profile edit button
        $('#edit-profile-btn').click(function() {
            enableProfileForm(true);
        });
        
        // Profile cancel button
        $('#cancel-edit-btn').click(function() {
            enableProfileForm(false);
        });
        
        // Profile save button
        $('#save-profile-btn').click(function() {
            saveProfileChanges();
        });
        
        // Password form submission
        $('#password-form').submit(function(e) {
            e.preventDefault();
            changePassword();
        });
        
        // Filter appointments
        $('#apply-filter-btn').click(function() {
            applyAppointmentFilters();
        });
        
        // Reset filters
        $('#reset-filter-btn').click(function() {
            resetAppointmentFilters();
        });
        
        // Cancel appointment from modal
        $('#modal-cancel-btn').click(function() {
            if (currentAppointmentId) {
                cancelAppointment(currentAppointmentId);
            }
        });
        
        // Refresh queue status
        $('#refresh-queue-btn').click(function() {
            const nextAppointment = getNextScheduledAppointment();
            if (nextAppointment) {
                checkQueueStatus(nextAppointment.doctor_id, nextAppointment.appointment_date, nextAppointment.id);
            }
        });
        
        // Assign queue number
        $('#assign-queue-btn').click(function() {
            const nextAppointment = getNextScheduledAppointment();
            if (nextAppointment) {
                const today = new Date().toISOString().split('T')[0];
                if (nextAppointment.appointment_date === today) {
                    // Show loading indicator
                    $(this).html('<i class="spinner-border spinner-border-sm"></i> Assigning...').prop('disabled', true);
                    
                    // Call the assign queue API
                    assignQueueNumber(nextAppointment.doctor_id, today, nextAppointment.id);
                } else {
                    showAlert('Queue numbers can only be assigned for today\'s appointments', 'warning');
                }
            } else {
                showAlert('No scheduled appointments found for today', 'warning');
            }
        });
        
        // Add window focus/blur event listeners for better state handling
        $(window).on('focus', function() {
            console.log('Window focused - refreshing queue data');
            // Only refresh if we have appointment data
            if (lastQueueData && currentAppointmentId) {
                const appointment = lastQueueData.appointments.find(a => a.id == currentAppointmentId);
                if (appointment && appointment.doctor_id) {
                    const today = new Date().toISOString().split('T')[0];
                    // Check if appointment date is today before refreshing
                    if (appointment.appointment_date === today || !appointment.appointment_date) {
                        // refreshQueueStatus(); // Keep this commented or ensure it doesn't cause issues
                    }
                }
            }
        });
        
        // Handle beforeunload events to ensure data is saved
        $(window).on('beforeunload', function() {
            saveQueueData();
            
            // Also save to PHP session via AJAX
            saveQueueDataToServer();
        });
        
        // Add visibility change event listener (for mobile tab switching)
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'visible') {
                console.log('Page visibility changed to visible - refreshing queue data');
                if (lastQueueData && currentAppointmentId) {
                    setTimeout(refreshQueueStatus, 1000);
                }
            } else {
                // Save data when page is hidden
                saveQueueData();
            }
        });
        
        $('#print-all-patient-records-btn').click(function() {
            printAllPatientMedicalRecords();
        });
    }
    
    // Show alert message
    function showAlert(message, type = 'success', autoclose = true) {
        const id = 'alert-' + Date.now();
        const alertHtml = `
            <div id="${id}" class="alert alert-${type} alert-dismissible fade show" role="alert">
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
        
        $('#alerts-container').append(alertHtml);
        
        if (autoclose) {
            setTimeout(() => {
                $(`#${id}`).fadeOut(500, function() {
                    $(this).remove();
                });
            }, 5000);
        }
    }
    
    // Format date for display
    function formatDate(dateStr) {
        const date = new Date(dateStr);
        return date.toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    }
    
    // Format time for display (12-hour format)
    function formatTime(timeStr) {
        const [hours, minutes] = timeStr.split(':');
        const hour = parseInt(hours);
        const ampm = hour >= 12 ? 'PM' : 'AM';
        const hour12 = hour % 12 || 12;
        return `${hour12}:${minutes} ${ampm}`;
    }
    
    // Get status badge HTML
    function getStatusBadge(status) {
        let badgeClass = '';
        switch(status.toLowerCase()) {
            case 'scheduled':
                badgeClass = 'bg-primary';
                break;
            case 'completed':
                badgeClass = 'bg-success';
                break;
            case 'cancelled':
                badgeClass = 'bg-danger';
                break;
            case 'no-show':
                badgeClass = 'bg-warning';
                break;
            case 'in-progress':
                badgeClass = 'bg-info';
                break;
            default:
                badgeClass = 'bg-secondary';
        }
        
        return `<span class="badge ${badgeClass}">${status}</span>`;
    }
    
    // Fetch appointments from the server
    function fetchAppointments() {
        // Return a Promise to allow for .then() chaining
        return new Promise((resolve, reject) => {
            $.ajax({
                url: '../api/appointment.php',
                type: 'GET',
                dataType: 'json',
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    console.log('Appointments fetched:', response);
                    
                    if (!Array.isArray(response)) {
                        console.error('Invalid appointments response:', response);
                        showAlert('Failed to load appointments data', 'danger');
                        reject(new Error('Invalid appointments response'));
                        return;
                    }
                    
                    // Debug: Check for walk-in appointments
                    const walkInAppointments = response.filter(appointment => 
                        appointment.is_walkin === 1 || 
                        appointment.is_walkin === '1' || 
                        appointment.is_walkin === true
                    );
                    console.log(`Found ${walkInAppointments.length} walk-in appointments:`, walkInAppointments);
                    
                    currentAppointments = response;
                    filteredAppointments = [...currentAppointments];
                    
                    // Update UI elements
                    updateAppointmentsUI(currentAppointments);
                    updateDashboardStats();
                    updateNextAppointmentAlert();
                    
                    // Set up queue polling if we have appointments
                    setupQueuePolling();
                    
                    // Resolve the promise with the appointments data
                    resolve(response);
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching appointments:', error);
                    showAlert('Failed to load appointments. Please try again later.', 'danger');
                    
                    // Clear appointment tables
                    $('#appointments-table-body').html('<tr><td colspan="6" class="text-center text-danger">Failed to load appointments</td></tr>');
                    $('#recent-appointments-table').html('<tr><td colspan="5" class="text-center text-danger">Failed to load appointments</td></tr>');
                    
                    // Reject the promise with the error
                    reject(error);
                }
            });
        });
    }
    
    // Update the appointments UI
    function updateAppointmentsUI(appointments) {
        // Sort appointments by date and time (upcoming first)
        appointments.sort(function(a, b) {
            let dateA = new Date(a.appointment_date + 'T' + a.appointment_time);
            let dateB = new Date(b.appointment_date + 'T' + b.appointment_time);
            return dateA - dateB;
        });
        
        // Update main appointments table
        updateAppointmentsTable(appointments);
        
        // Update recent appointments on dashboard
        updateRecentAppointmentsTable(appointments.slice(0, 5));
    }
    
    // Update the main appointments table
    function updateAppointmentsTable(appointments) {
        const tableBody = $('#appointments-table-body');
        
        if (!appointments || appointments.length === 0) {
            tableBody.html('<tr><td colspan="6" class="text-center">No appointments found. Book your first appointment now!</td></tr>');
            return;
        }
        
        let tableContent = '';
        
        appointments.forEach(function(appointment) {
            const formattedDate = formatDate(appointment.appointment_date);
            const formattedTime = formatTime(appointment.appointment_time);
            const statusBadge = getStatusBadge(appointment.status);
            
            // Add walk-in badge if this is a walk-in appointment
            const walkInBadge = (appointment.is_walkin === 1 || appointment.is_walkin === '1' || appointment.is_walkin === true) 
                ? '<span class="badge bg-info ms-1">Walk-in</span>' 
                : '';
            
            const canCancel = appointment.status === 'scheduled';
            
            tableContent += `
                <tr>
                    <td>${appointment.doctor_name || 'Unknown'}</td>
                    <td>${formattedDate}</td>
                    <td>${formattedTime}</td>
                    <td>${appointment.purpose || 'General Visit'} ${walkInBadge}</td>
                    <td>${statusBadge}</td>
                    <td>
                        <button class="btn btn-sm btn-primary" onclick="viewAppointmentDetails(${appointment.id})">
                            <i class="mdi mdi-eye"></i>
                        </button>
                        ${canCancel ? `
                        <button class="btn btn-sm btn-danger" onclick="cancelAppointment(${appointment.id})">
                            <i class="mdi mdi-calendar-remove"></i>
                        </button>
                        ` : ''}
                    </td>
                </tr>
            `;
        });
        
        tableBody.html(tableContent);
    }
    
    // Update the recent appointments table on dashboard
    function updateRecentAppointmentsTable(appointments) {
        const tableBody = $('#recent-appointments-table');
        
        if (!appointments || appointments.length === 0) {
            tableBody.html('<tr><td colspan="5" class="text-center">No appointments found. Book your first appointment now!</td></tr>');
            return;
        }
        
        let tableContent = '';
        
        appointments.forEach(function(appointment) {
            const formattedDate = formatDate(appointment.appointment_date);
            const formattedTime = formatTime(appointment.appointment_time);
            const statusBadge = getStatusBadge(appointment.status);
            
            // Add walk-in badge if this is a walk-in appointment
            const walkInBadge = (appointment.is_walkin === 1 || appointment.is_walkin === '1' || appointment.is_walkin === true) 
                ? '<span class="badge bg-info ms-1">Walk-in</span>' 
                : '';
            
            tableContent += `
                <tr>
                    <td>${appointment.doctor_name || 'Unknown'}</td>
                    <td>${formattedDate}</td>
                    <td>${formattedTime}</td>
                    <td>${appointment.purpose || 'General Visit'} ${walkInBadge}</td>
                    <td>${statusBadge}</td>
                </tr>
            `;
        });
        
        tableBody.html(tableContent);
    }
    
    // Update dashboard statistics
    function updateDashboardStats() {
        // Count upcoming appointments
        const upcomingAppointments = currentAppointments.filter(a => 
            a.status === 'scheduled' && new Date(a.appointment_date) >= new Date().setHours(0,0,0,0)
        );
        
        // Count completed visits
        const completedVisits = currentAppointments.filter(a => 
            a.status === 'completed'
        );
        
        // Update the dashboard counters
        $('#upcoming-appointments-count').text(upcomingAppointments.length);
        $('#completed-visits-count').text(completedVisits.length);
    }
    
    // Update next appointment alert
    function updateNextAppointmentAlert() {
        // Find the next scheduled appointment
        const today = new Date().setHours(0,0,0,0);
        const upcomingAppointments = currentAppointments.filter(a => 
            a.status === 'scheduled' && new Date(a.appointment_date) >= today
        );
        
        if (upcomingAppointments.length === 0) {
            $('#next-appointment-alert').addClass('d-none');
            return;
        }
        
        // Sort by date and time
        upcomingAppointments.sort(function(a, b) {
            let dateA = new Date(a.appointment_date + 'T' + a.appointment_time);
            let dateB = new Date(b.appointment_date + 'T' + b.appointment_time);
            return dateA - dateB;
        });
        
        const nextAppointment = upcomingAppointments[0];
        
        // Update the alert content
        const formattedDate = formatDate(nextAppointment.appointment_date);
        const formattedTime = formatTime(nextAppointment.appointment_time);
        
        $('#next-appointment-info').html(`
            You have an appointment with <strong>Dr. ${nextAppointment.doctor_name || 'Unknown'}</strong>
            on <strong>${formattedDate}</strong> at <strong>${formattedTime}</strong>
            for <strong>${nextAppointment.purpose || 'General Visit'}</strong>.
        `);
        
        // Set the view and cancel buttons
        $('#view-appointment-btn').off('click').on('click', function() {
            viewAppointmentDetails(nextAppointment.id);
        });
        
        $('#cancel-appointment-btn').off('click').on('click', function() {
            cancelAppointment(nextAppointment.id);
        });
        
        // Show the alert
        $('#next-appointment-alert').removeClass('d-none');
    }
    
    // View appointment details
    function viewAppointmentDetails(appointmentId) {
        // Find the appointment
        const appointment = currentAppointments.find(a => a.id == appointmentId);
        
        if (!appointment) {
            showAlert('Appointment not found', 'danger');
            return;
        }
        
        // Store current appointment ID
        currentAppointmentId = appointmentId;
        
        // Update modal content
        $('#modal-doctor-name').text(`Dr. ${appointment.doctor_name || 'Unknown'}`);
        $('#modal-doctor-specialization').text(appointment.specialization || 'General Practitioner');
        $('#modal-appointment-date').text(formatDate(appointment.appointment_date));
        $('#modal-appointment-time').text(formatTime(appointment.appointment_time));
        $('#modal-appointment-status').html(getStatusBadge(appointment.status));
        $('#modal-appointment-purpose').text(appointment.purpose || 'General Visit');
        $('#modal-appointment-notes').text(appointment.notes || 'No additional notes');
        
        // Add walk-in indicator if this is a walk-in appointment
        if (appointment.is_walkin === 1 || appointment.is_walkin === '1' || appointment.is_walkin === true) {
            $('#modal-appointment-purpose').append(' <span class="badge bg-info ms-1">Walk-in</span>');
        }
        
        // Show/hide cancel button based on status
        if (appointment.status === 'scheduled') {
            $('#modal-cancel-btn').show();
        } else {
            $('#modal-cancel-btn').hide();
        }
        
        // Show the modal
        const modal = new bootstrap.Modal(document.getElementById('appointment-detail-modal'));
        modal.show();
    }
    
    // Cancel appointment
    function cancelAppointment(appointmentId) {
        if (confirm('Are you sure you want to cancel this appointment?')) {
            $.ajax({
                url: '../api/appointment.php',
                type: 'PUT',
                contentType: 'application/json',
                data: JSON.stringify({
                    id: appointmentId,
                    status: 'cancelled'
                }),
                success: function(response) {
                    console.log('Cancel appointment response:', response);
                    
                    // Check if response indicates error
                    if (response.status === 'error') {
                        showAlert('Error: ' + response.message, 'danger');
                        return;
                    }
                    
                    showAlert('Appointment cancelled successfully', 'success');
                    
                    // Close modal if open
                    const modal = bootstrap.Modal.getInstance(document.getElementById('appointment-detail-modal'));
                    if (modal) {
                        modal.hide();
                    }
                    
                    // Refresh appointments
                    fetchAppointments();
                },
                error: function(xhr, status, error) {
                    console.error('Error cancelling appointment:', error);
                    showAlert('Failed to cancel appointment: ' + error, 'danger');
                }
            });
        }
    }
    
    // Apply appointment filters
    function applyAppointmentFilters() {
        const statusFilter = $('#status-filter').val();
        const dateFromFilter = $('#date-from-filter').val();
        const dateToFilter = $('#date-to-filter').val();
        
        // Filter appointments
        filteredAppointments = currentAppointments.filter(function(appointment) {
            // Status filter
            if (statusFilter !== 'all' && appointment.status !== statusFilter) {
                return false;
            }
            
            // Date range filter
            if (dateFromFilter && appointment.appointment_date < dateFromFilter) {
                return false;
            }
            
            if (dateToFilter && appointment.appointment_date > dateToFilter) {
                return false;
            }
            
            return true;
        });
        
        // Update UI with filtered appointments
        updateAppointmentsTable(filteredAppointments);
    }
    
    // Reset appointment filters
    function resetAppointmentFilters() {
        $('#status-filter').val('all');
        $('#date-from-filter').val('');
        $('#date-to-filter').val('');
        
        // Reset filteredAppointments
        filteredAppointments = [...currentAppointments];
        
        // Update UI
        updateAppointmentsTable(filteredAppointments);
    }
    
    // Fetch available doctors
    function fetchDoctors() {
        $.ajax({
            url: '../api/doctor.php',
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                console.log('Doctors fetched:', response);
                
                if (!Array.isArray(response)) {
                    console.error('Invalid doctors response:', response);
                    showAlert('Failed to load doctors data', 'danger');
                    return;
                }
                
                allDoctors = response;
                
                // Populate doctor select dropdown
                populateDoctorSelect(response);
            },
            error: function(xhr, status, error) {
                console.error('Error fetching doctors:', error);
                showAlert('Failed to load doctors. Please try again later.', 'danger');
                
                // Add a default error option
                $('#doctor-select').html('<option value="">Error loading doctors</option>');
            }
        });
    }
    
    // Populate doctor select dropdown
    function populateDoctorSelect(doctors) {
        const doctorSelect = $('#doctor-select');
        doctorSelect.html('<option value="">Choose a doctor</option>');
        
        // Also populate the walk-in doctor select
        const walkinDoctorSelect = $('#walkin-doctor-select');
        walkinDoctorSelect.html('<option value="">Choose a doctor</option>');
        
        if (!doctors || doctors.length === 0) {
            doctorSelect.append('<option value="" disabled>No doctors available</option>');
            walkinDoctorSelect.append('<option value="" disabled>No doctors available</option>');
            return;
        }
        
        doctors.forEach(function(doctor) {
            const option = $('<option></option>')
                .attr('value', doctor.id)
                .text(`Dr. ${doctor.full_name}${doctor.specialization ? ` (${doctor.specialization})` : ''}`);
            
            doctorSelect.append(option);
            
            // Clone for walk-in select
            const walkinOption = option.clone();
            walkinDoctorSelect.append(walkinOption);
        });
    }
    
    // Load available times for doctor and date
    function loadAvailableTimes(doctorId, date) {
        // In a real app, you would fetch available times from the server
        // For now, we'll simulate with sample times
        const availableTimesSelect = $('#available-times');
        availableTimesSelect.html('<option value="">Loading available times...</option>');
        
        setTimeout(function() {
            // Generate time slots from 9 AM to 5 PM in 30-minute intervals
            const timeSlots = [];
            for (let hour = 9; hour < 17; hour++) {
                for (let minute = 0; minute < 60; minute += 30) {
                    const formattedHour = hour.toString().padStart(2, '0');
                    const formattedMinute = minute.toString().padStart(2, '0');
                    timeSlots.push(`${formattedHour}:${formattedMinute}`);
                }
            }
            
            // Simulate some booked times by removing random slots
            const availableTimes = timeSlots.filter(() => Math.random() > 0.3);
            
            if (availableTimes.length === 0) {
                availableTimesSelect.html('<option value="" disabled>No available times on selected date</option>');
                return;
            }
            
            availableTimesSelect.html('<option value="">Select a time</option>');
            
            availableTimes.forEach(function(time) {
                const option = $('<option></option>')
                    .attr('value', time)
                    .text(formatTime(time));
                
                availableTimesSelect.append(option);
            });
        }, 500);
    }
    
    // Book a new appointment
    function bookAppointment() {
        const doctorId = $('#doctor-select').val();
        const purpose = $('#appointment-purpose').val();
        let date = $('#appointment-date').val();
        let time = $('#available-times').val();
        const notes = $('#appointment-notes').val();
        const useCurrentDateTime = $('#use-current-datetime').is(':checked');
        
        // If use current date/time is checked, set to current values
        if (useCurrentDateTime) {
            const now = new Date();
            date = now.toISOString().split('T')[0]; // Current date in YYYY-MM-DD format
            
            // Round current time to nearest 30 min slot
            let hours = now.getHours();
            let minutes = now.getMinutes() >= 30 ? 30 : 0;
            
            // If after hours (after 5pm), set to next day 9am
            if (hours >= 17) {
                const tomorrow = new Date();
                tomorrow.setDate(tomorrow.getDate() + 1);
                date = tomorrow.toISOString().split('T')[0];
                hours = 9;
                minutes = 0;
            } else if (hours < 9) {
                // If before hours (before 9am), set to 9am
                hours = 9;
                minutes = 0;
            }
            
            time = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}`;
        }
        
        // Validate required fields
        if (!doctorId || !purpose || !date || !time) {
            showAlert('Please fill in all required fields', 'danger');
            return;
        }
        
        // Get patient ID from hidden field or global variable
        const patientId = window.patientId || $('#patient-id-hidden').val();
        
        // Create appointment data
        const appointmentData = {
            patient_id: patientId, // Explicitly include patient_id
            doctor_id: doctorId,
            appointment_date: date,
            appointment_time: time,
            purpose: purpose,
            notes: notes || '', // Ensure notes is never null/undefined
            status: 'scheduled',
            request_immediate: useCurrentDateTime // Flag for immediate processing
        };
        
        // Verify all required fields are present
        const requiredFields = ['patient_id', 'doctor_id', 'appointment_date', 'appointment_time', 'purpose'];
        const missingFields = requiredFields.filter(field => !appointmentData[field]);
        
        if (missingFields.length > 0) {
            console.error('Missing required fields:', missingFields);
            showAlert('Cannot book appointment: Missing required fields: ' + missingFields.join(', '), 'danger');
            $('#book-appointment-btn').prop('disabled', false);
            return;
        }
        
        console.log('Booking appointment:', appointmentData);
        
        // Show loading
        $('#book-appointment-btn').prop('disabled', true).html('<i class="spinner-border spinner-border-sm"></i> Booking...');
        
        // Submit to API
        $.ajax({
            url: '../api/appointment.php',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(appointmentData),
            success: function(response) {
                console.log('Book appointment response:', response);
                
                // Reset button
                $('#book-appointment-btn').prop('disabled', false).html('<i class="mdi mdi-calendar-check"></i> Book Appointment');
                
                // Check if response indicates error
                if (response.status === 'error') {
                    showAlert('Error: ' + response.message, 'danger');
                    return;
                }
                
                // Extract appointment ID from response
                let appointmentId = null;
                if (response.appointment_id) {
                    appointmentId = response.appointment_id;
                } else if (response.id) {
                    appointmentId = response.id;
                }
                
                showAlert('Appointment booked successfully!', 'success');
                
                // Reset form
                $('#appointment-form')[0].reset();
                $('#available-times').html('<option value="">Select date first</option>');
                
                // Refresh appointments
                try {
                    // Call fetchAppointments which now returns a Promise
                    fetchAppointments()
                        .then(() => {
                            // If it's today's appointment, immediately assign queue number
                            if (appointmentId && (useCurrentDateTime || date === new Date().toISOString().split('T')[0])) {
                                assignQueueNumber(doctorId, date, appointmentId);
                            }
                        })
                        .catch(err => {
                            console.warn('Failed to refresh appointments after booking:', err);
                            // If we have the appointment ID, we can still assign queue number even if refresh failed
                            if (appointmentId && (useCurrentDateTime || date === new Date().toISOString().split('T')[0])) {
                                assignQueueNumber(doctorId, date, appointmentId);
                            }
                        });
                } catch (err) {
                    console.error('Error refreshing appointments:', err);
                    // Still try to assign queue number if possible
                    if (appointmentId && (useCurrentDateTime || date === new Date().toISOString().split('T')[0])) {
                        assignQueueNumber(doctorId, date, appointmentId);
                    }
                }
                
                // Show confirmation with option to view queue status
                Swal.fire({
                    title: 'Appointment Booked!',
                    html: `
                        <p>Your appointment has been successfully booked.</p>
                        <p><strong>Date:</strong> ${formatDate(date)}<br>
                        <strong>Time:</strong> ${formatTime(time)}</p>
                        ${useCurrentDateTime ? '<p>You have been added to today\'s queue.</p>' : ''}
                    `,
                    icon: 'success',
                    showCancelButton: true,
                    confirmButtonText: 'View Queue Status',
                    cancelButtonText: 'View Appointments',
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Navigate to dashboard and show queue status
                        $('#dashboard-nav').click();
                        if (appointmentId && (useCurrentDateTime || date === new Date().toISOString().split('T')[0])) {
                            // Trigger queue check
                            setTimeout(() => checkQueueStatus(doctorId, date, appointmentId), 500);
                        }
                    } else {
                        // Switch to appointments section
                        $('#appointments-nav').click();
                    }
                });
            },
            error: function(xhr, status, error) {
                console.error('Error booking appointment:', error);
                console.log('XHR status:', status);
                console.log('XHR object:', xhr);
                
                let errorMsg = error;
                
                // Try to parse response JSON if available
                try {
                    if (xhr.responseText) {
                        const errorData = JSON.parse(xhr.responseText);
                        if (errorData && errorData.message) {
                            errorMsg = errorData.message;
                        }
                    }
                } catch (e) {
                    console.warn('Could not parse error response JSON:', e);
                }
                
                // Display detailed error message
                showAlert('Failed to book appointment: ' + errorMsg, 'danger', false);
                
                // Debug information in console
                console.debug('Appointment data sent:', appointmentData);
                
                // Reset button
                $('#book-appointment-btn').prop('disabled', false).html('<i class="mdi mdi-calendar-check"></i> Book Appointment');
            }
        });
    }
    
    // Assign queue number to the appointment
    function assignQueueNumber(doctorId, date, appointmentId) {
        console.log(`Assigning queue number for doctor ${doctorId} on ${date} for appointment ${appointmentId}`);
        
        // Show loading indicator
        $('#queue-status-info').html(`
            <div class="text-center my-3">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Assigning queue number...</p>
            </div>
        `);
        
        // Show queue status alert if not already visible
        $('#queue-status-alert').removeClass('d-none');
        
        $.ajax({
            url: `../api/appointment.php?action=assign_queue&doctor_id=${doctorId}&date=${date}`,
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                console.log('Queue assignment response:', response);
                
                // Reset assign queue button
                $('#assign-queue-btn').html('<i class="mdi mdi-numeric"></i> Assign Queue Number').prop('disabled', false);
                
                // Check if response indicates error
                if (response.status === 'error') {
                    showAlert('Error assigning queue number: ' + response.message, 'danger');
                    return;
                }
                
                // Show success message
                showAlert('Queue number assigned successfully!', 'success');
                
                // Now check the queue status to get queue number
                checkQueueStatus(doctorId, date, appointmentId);
            },
            error: function(xhr, status, error) {
                console.error('Error assigning queue number:', error);
                
                // Reset assign queue button
                $('#assign-queue-btn').html('<i class="mdi mdi-numeric"></i> Assign Queue Number').prop('disabled', false);
                
                // Show error message
                showAlert('Failed to assign queue number: ' + error, 'danger');
                
                // Still try to refresh queue status
                setTimeout(() => {
                    checkQueueStatus(doctorId, date, appointmentId);
                }, 1000);
            }
        });
    }
    

    
    // Enable/disable profile form for editing
    function enableProfileForm(enable) {
        // Toggle form field disabled state
        $('#profile-form input, #profile-form select, #profile-form textarea').prop('disabled', !enable);
        
        // Show/hide action buttons
        if (enable) {
            $('#profile-buttons').show();
            $('#edit-profile-btn').hide();
        } else {
            $('#profile-buttons').hide();
            $('#edit-profile-btn').show();
        }
    }
    
    // Save profile changes
    function saveProfileChanges() {
        // Get form data
        const profileData = {
            full_name: $('#profile-name').val(),
            phone: $('#profile-phone').val(),
            address: $('#profile-address').val(),
            gender: $('#profile-gender').val(),
            emergency_contact: $('#profile-emergency-contact').val(),
            emergency_phone: $('#profile-emergency-phone').val(),
            medical_history: $('#profile-medical-history').val()
        };
        
        console.log('Saving profile changes:', profileData);
        
        // Show loading
        $('#save-profile-btn').prop('disabled', true).html('<i class="spinner-border spinner-border-sm"></i> Saving...');
        
        // Submit to API
        $.ajax({
            url: '../api/patient.php',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify(profileData),
            success: function(response) {
                console.log('Save profile response:', response);
                
                // Reset button
                $('#save-profile-btn').prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Changes');
                
                // Check if response indicates error
                if (response.status === 'error') {
                    showAlert('Error: ' + response.message, 'danger');
                    return;
                }
                
                showAlert('Profile updated successfully!', 'success');
                
                // Disable form editing
                enableProfileForm(false);
            },
            error: function(xhr, status, error) {
                console.error('Error saving profile:', error);
                showAlert('Failed to save profile changes: ' + error, 'danger');
                
                // Reset button
                $('#save-profile-btn').prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Changes');
            }
        });
    }
    
    // Change password
    function changePassword() {
        const currentPassword = $('#password-current').val();
        const newPassword = $('#password-new').val();
        const confirmPassword = $('#password-confirm').val();
        
        // Validate passwords
        if (!currentPassword || !newPassword || !confirmPassword) {
            showAlert('Please fill in all password fields', 'danger');
            return;
        }
        
        if (newPassword !== confirmPassword) {
            showAlert('New passwords do not match', 'danger');
            return;
        }
        
        if (newPassword.length < 6) {
            showAlert('New password must be at least 6 characters long', 'danger');
            return;
        }
        
        // Prepare data
        const passwordData = {
            current_password: currentPassword,
            new_password: newPassword
        };
        
        console.log('Changing password...');
        
        // Show loading
        $('#change-password-btn').prop('disabled', true).html('<i class="spinner-border spinner-border-sm"></i> Changing...');
        
        // Submit to API
        $.ajax({
            url: '../api/change_password.php',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(passwordData),
            success: function(response) {
                console.log('Change password response:', response);
                
                // Reset button
                $('#change-password-btn').prop('disabled', false).html('<i class="mdi mdi-lock-reset"></i> Change Password');
                
                // Check if response indicates error
                if (response.status === 'error') {
                    showAlert('Error: ' + response.message, 'danger');
                    return;
                }
                
                showAlert('Password changed successfully!', 'success');
                
                // Reset form
                $('#password-form')[0].reset();
            },
            error: function(xhr, status, error) {
                console.error('Error changing password:', error);
                showAlert('Failed to change password: ' + error, 'danger');
                
                // Reset button
                $('#change-password-btn').prop('disabled', false).html('<i class="mdi mdi-lock-reset"></i> Change Password');
            }
        });
    }
    
    // Find the next scheduled appointment
    function getNextScheduledAppointment() {
        const today = new Date().toISOString().split('T')[0];
        
        // Filter to find upcoming scheduled appointments
        const upcomingAppointments = currentAppointments.filter(appointment => 
            appointment.status === 'scheduled' && 
            appointment.appointment_date >= today
        );
        
        // Sort by date and time
        upcomingAppointments.sort((a, b) => {
            const dateA = new Date(`${a.appointment_date}T${a.appointment_time}`);
            const dateB = new Date(`${b.appointment_date}T${b.appointment_time}`);
            return dateA - dateB;
        });
        
        // Return the next appointment or null if none
        return upcomingAppointments.length > 0 ? upcomingAppointments[0] : null;
    }
    
    // Check queue status for an appointment
    function checkQueueStatus(doctorId, appointmentDate, appointmentId) {
        console.log(`Checking queue status for doctor ${doctorId} on ${appointmentDate} for appointment ${appointmentId}`);
    
        if (!doctorId || !appointmentDate || !appointmentId) {
            console.error('Missing required parameters for queue status check');
            return;
        }
        
        // Defensive check - ensure doctor ID is a number
        doctorId = parseInt(doctorId);
        if (isNaN(doctorId) || doctorId <= 0) {
            console.error('Invalid doctor ID for queue status: ' + doctorId);
            return;
        }
        
        // Always show queue status alert while loading
        $('#queue-status-alert').removeClass('d-none');
        $('#queue-status-info').html(`
            <div class="text-center my-3">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Fetching queue status...</p>
            </div>
        `);
        
        // First check if the appointment is already completed before doing anything else
        $.ajax({
            url: `../api/appointment.php?action=get_appointment&id=${appointmentId}`,
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache'
            },
            success: function(appointmentData) {
                console.log('Appointment status check:', appointmentData);
                
                // If appointment is already completed or cancelled, skip queue assignment
                if (appointmentData && (appointmentData.status === 'completed' || appointmentData.status === 'cancelled')) {
                    console.log('Appointment is already completed or cancelled');
                    
                    // Just get queue status directly
                    getQueueStatus(doctorId, appointmentDate, appointmentId);
                    return;
                }
                
                // Continue with normal queue assignment
                const assignQueueUrl = `../api/appointment.php?action=assign_queue&doctor_id=${encodeURIComponent(doctorId)}&date=${encodeURIComponent(appointmentDate)}`;
                console.log('Assigning queue numbers first:', assignQueueUrl);
                
                // Call assign_queue first, then get queue status
                $.ajax({
                    url: assignQueueUrl,
                    type: 'GET',
                    dataType: 'json',
                    timeout: 10000, // 10 second timeout
                    headers: {
                        'Cache-Control': 'no-cache',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(assignResponse) {
                        console.log('Queue number assignment response:', assignResponse);
                        
                        // Now that queue numbers have been assigned, get the queue status
                        getQueueStatus(doctorId, appointmentDate, appointmentId);
                    },
                    error: function(xhr, status, error) {
                        console.error('Error assigning queue numbers:', error);
                        // Continue to queue status even if assignment fails
                        getQueueStatus(doctorId, appointmentDate, appointmentId);
                    }
                });
            },
            error: function(xhr, status, error) {
                console.error('Error checking appointment status:', error);
                // Continue with normal flow on error
                getQueueStatus(doctorId, appointmentDate, appointmentId);
            }
        });
    }
    
    // Get queue status after queue numbers are assigned
    function getQueueStatus(doctorId, appointmentDate, appointmentId, cacheBuster = null) {
        // Construct the URL with proper encoding
        let queueUrl = `../api/appointment.php?action=queue_status&doctor_id=${encodeURIComponent(doctorId)}&date=${encodeURIComponent(appointmentDate)}`;
        
        // Always add cache busting parameter
        queueUrl += `&_=${cacheBuster || new Date().getTime()}`;
        
        console.log('Fetching queue status from:', queueUrl);
        
        // Remove any previous refresh indicators
        $('.refresh-indicator').remove();
        
        // First, ensure the queue status info exists and is visible
        if ($('#queue-status-info').length === 0 || $('#queue-status-info').hasClass('d-none')) {
            $('#queue-status-alert').removeClass('d-none');
            $('#queue-status-info').removeClass('d-none').html(`
                <div class="text-center my-3">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Fetching queue status...</p>
                </div>
            `);
        }
        
        // Set a safety timeout to prevent UI freezing
        let ajaxTimeoutId = setTimeout(() => {
            console.warn('Queue status request timed out');
            $('.refresh-indicator').remove();
            
            // Add a timeout message but don't disrupt existing display
            $('#queue-status-box').append(`
                <div class="alert alert-warning mt-2">
                    <i class="mdi mdi-clock-alert"></i> Request timed out. 
                    <button class="btn btn-sm btn-outline-primary" onclick="refreshQueueStatus()">
                        Try Again
                    </button>
                </div>
            `);
        }, 20000); // 20 second safety timeout
        
        $.ajax({
            url: queueUrl,
            type: 'GET',
            dataType: 'json',
            timeout: 15000, // 15 second timeout
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                // Clear safety timeout
                clearTimeout(ajaxTimeoutId);
                
                // Remove refresh indicators
                $('.refresh-indicator').remove();
                
                console.log('Queue status response:', response);
                
                // Process the response
                if (response === null || response === undefined) {
                    console.error('Null or undefined response received');
                    $('#queue-status-alert').removeClass('d-none');
                    $('#queue-status-info').html(`
                        <div class="alert alert-warning">
                            <i class="mdi mdi-alert-circle me-2"></i>
                            Could not get queue status: Empty response received
                            <button class="btn btn-sm btn-outline-primary float-end" onclick="refreshQueueStatus()">
                                Retry
                            </button>
                        </div>
                    `);
                    return;
                }
                
                // Process the response through our specialized function
                processQueueResponse(response, appointmentId);
            },
            error: function(xhr, status, error) {
                // Clear safety timeout
                clearTimeout(ajaxTimeoutId);
                
                // Remove refresh indicators
                $('.refresh-indicator').remove();
                
                console.error('Error checking queue status:', error);
                
                // Add a less intrusive error message
                if ($('#queue-status-box').length > 0) {
                    $('#queue-status-box').append(`
                        <div class="alert alert-warning mt-2">
                            <i class="mdi mdi-alert-circle"></i> Error fetching queue data. 
                            <button class="btn btn-sm btn-outline-primary" onclick="refreshQueueStatus()">
                                Try Again
                            </button>
                        </div>
                    `);
                } else {
                    $('#queue-status-info').html(`
                        <div class="alert alert-warning">
                            <i class="mdi mdi-alert-circle me-2"></i>
                            Error checking queue status: ${error || 'Connection failed'}
                            <button class="btn btn-sm btn-outline-primary float-end" onclick="refreshQueueStatus()">
                                Retry
                            </button>
                        </div>
                    `);
                }
            }
        });
    }
    
    // Process queue response data
    function processQueueResponse(response, appointmentId) {
        console.log('Raw queue status response:', response);
        
        // Handle array responses (transform to standardized format)
        if (Array.isArray(response)) {
            console.log('Response is an array of appointments, converting to proper structure');
            const appointments = response;
            response = {
                status: 'success',
                appointments: appointments,
                waiting: appointments.filter(a => a && a.status === 'scheduled'),
                completed: appointments.filter(a => a && a.status === 'completed'),
                skipped: appointments.filter(a => a && a.status === 'skipped'),
                current: null,
                next: null
            };
            
            // Find current appointment in queue (in-progress)
            response.current = appointments.find(a => a && a.status === 'in-progress');
            
            // Find next appointment if there's a current one
            if (response.current) {
                const currentQueueNumber = parseInt(response.current.queue_number || '0');
                response.next = appointments.find(a => 
                    a && a.status === 'scheduled' && 
                    parseInt(a.queue_number || '0') === currentQueueNumber + 1
                );
            }
        }
        
        // Make sure all required properties exist
        if (!response.appointments) response.appointments = [];
        if (!response.waiting) response.waiting = [];
        if (!response.completed) response.completed = [];
        if (!response.skipped) response.skipped = [];
        
        console.log('Processed queue status response:', response);
        
        // Update the UI with the processed data
        updateQueueStatusUI(response, appointmentId);
    }
    
    // Refresh the queue status
    function refreshQueueStatus() {
        console.log('Manually refreshing queue status');
        
        // Find next scheduled appointment first
        const nextAppointment = getNextScheduledAppointment();
        
        // If we have a scheduled appointment for today
        if (nextAppointment) {
            const today = new Date().toISOString().split('T')[0];
            if (nextAppointment.appointment_date === today) {
                // Show refreshing indicator
                $('#queue-status-box h3').append(' <i class="mdi mdi-refresh mdi-spin text-primary refresh-indicator"></i>');
                
                // Use a unique cache buster
                const cacheBuster = new Date().getTime();
                
                // Perform the refresh
                checkQueueStatus(nextAppointment.doctor_id, nextAppointment.appointment_date, nextAppointment.id, cacheBuster);
                return;
            }
        }
        
        // If no next appointment, try to use stored data
        if (lastQueueData && currentAppointmentId) {
            const appointment = lastQueueData.appointments.find(a => a.id == currentAppointmentId);
            if (appointment && appointment.doctor_id) {
                const today = new Date().toISOString().split('T')[0];
                const appointmentDate = appointment.appointment_date || today;
                
                // Show refreshing indicator
                $('#queue-status-box h3').append(' <i class="mdi mdi-refresh mdi-spin text-primary refresh-indicator"></i>');
                
                // Use a unique cache buster
                const cacheBuster = new Date().getTime();
                
                // Perform the refresh
                checkQueueStatus(appointment.doctor_id, appointmentDate, currentAppointmentId, cacheBuster);
                return;
            }
        }
        
        // If we couldn't find appointment data, show an error
        showAlert('Could not refresh queue status: No appointment found for today', 'warning');
    }
    
    // Update queue status UI
    function updateQueueStatusUI(queueData, yourAppointmentId) {
        console.log('Updating queue status UI with data:', queueData);
        console.log('Looking for appointment ID:', yourAppointmentId);
        
        // Save data for persistence
        lastQueueData = queueData;
        currentAppointmentId = yourAppointmentId;
        
        // Validate queue data structure
        if (!queueData || typeof queueData !== 'object') {
            console.error('Invalid queue data received');
            $('#queue-status-alert').removeClass('d-none');
            $('#queue-status-info').html(`
                <div class="alert alert-warning">
                    <i class="mdi mdi-alert-circle me-2"></i>
                    Invalid queue data format received. Please try refreshing.
                    <button class="btn btn-sm btn-outline-primary float-end" onclick="refreshQueueStatus()">
                        Refresh
                    </button>
                </div>
            `);
            
            // Hide dashboard queue card or show error state
            updateDashboardQueueUI(null, null);
            return;
        }
        
        // Make sure we have appointments array
        if (!queueData.appointments || !Array.isArray(queueData.appointments)) {
            console.error('No appointments array in queue data');
            queueData.appointments = [];
        }
        
        // Find your appointment in the queue
        const yourAppointment = queueData.appointments.find(a => a && a.id == yourAppointmentId);
        
        // IMPORTANT: If appointment is completed, hide queue display or show completion message
        if (yourAppointment && (yourAppointment.status === 'completed' || yourAppointment.status === 'cancelled')) {
            console.log('Appointment is completed or cancelled - updating UI to reflect this');
            
            // Show a completion message instead of queue status
            $('#queue-status-info').html(`
                <div class="alert alert-success">
                    <i class="mdi mdi-check-circle me-2"></i>
                    <strong>Appointment Completed!</strong> Your appointment has been marked as completed.
                    <button class="btn btn-primary btn-sm float-end mt-1" onclick="$('#book-appointment-nav').click();">
                        Book New Appointment
                    </button>
                </div>
            `);
            
            // Hide the waiting timer section and clear timers
            $('#your-waiting-section').addClass('d-none');
            window.waitingTimerStarted = false;
            window.waitingStartTime = null;
            
            // Clear any countdown timers for this appointment
            if (queueTimers[yourAppointmentId]) {
                delete queueTimers[yourAppointmentId];
            }
            
            // Save the updated state
            saveQueueData();
            
            return; // Stop further processing for completed appointments
        }
        
        // DIRECT FIX: Immediately set estimated wait time from API
        if (queueData && queueData.estimated_wait_minutes !== undefined) {
            // Make sure it's a valid number
            const parsedMinutes = parseInt(queueData.estimated_wait_minutes);
            if (!isNaN(parsedMinutes) && parsedMinutes >= 0) {
                console.log('DIRECT FIX: Setting estimated wait time immediately to', parsedMinutes);
                $('#estimated-wait-time').text(parsedMinutes);
                $('#direct-wait-display').text('Estimated: ' + parsedMinutes + ' minutes');
            } else {
                console.log('DIRECT FIX: Invalid estimated wait time value:', queueData.estimated_wait_minutes);
                $('#direct-wait-display').text('Using default estimate');
            }
        }
        
        // Clean up any old timers for appointments no longer in the queue
        cleanupQueueTimers();
        
        // Get queue capacity information
        const maxPatients = queueData.max_patients || 50;
        const remainingSlots = queueData.remaining_slots !== undefined ? queueData.remaining_slots : maxPatients;
        const usedSlots = maxPatients - remainingSlots;
        const capacityPercentage = Math.min(100, Math.floor((usedSlots / maxPatients) * 100));
        
        // Debug logging to diagnose why appointment might not be found
        console.log('Available appointment IDs:', queueData.appointments.map(a => a.id));
        
        // FIX: Force display even if appointment not found
        if (!yourAppointment && queueData.appointments.length > 0) {
            console.log('Your appointment not found in queue data, but displaying queue info anyway');
            console.log('Queue data contains appointments:', queueData.appointments.length);
            console.log('First appointment in queue:', queueData.appointments[0]);
            
            // If we can't find the exact appointment, just use the first one
            // This ensures we at least show queue data
            const firstAppointment = queueData.appointments[0];
            const dummyAppointment = {
                id: yourAppointmentId,
                queue_number: "?",
                status: "scheduled", // Change to scheduled to ensure waiting timer works
                patient_name: "You",
                appointment_time: "",
                purpose: "",
                doctor_id: firstAppointment.doctor_id
            };
            
            // Add to appointments array
            queueData.appointments.push(dummyAppointment);
            
            // Also update waiting array to include this appointment
            queueData.waiting.push(dummyAppointment);
            
            // Use this appointment for display
            const yourApp = dummyAppointment;
            
            // Show alert about the queue status issue
            showAlert('Your appointment was not found in the queue data, but queue information is still being displayed.', 'info');
        } else if (!yourAppointment) {
            // Your appointment might not be in today's queue
            console.log('Your appointment not found in queue data');
            $('#queue-status-alert').addClass('d-none');
            showAlert('Your appointment was not found in today\'s queue. If you have an appointment today, please contact the clinic.', 'warning');
            
            // Hide dashboard queue card or show error state
            updateDashboardQueueUI(null, null);
            return;
        }
        
        // Update the main dashboard queue UI with the data
        updateDashboardQueueUI(queueData, yourAppointment);
        
        // Show the queue status alert
        $('#queue-status-alert').removeClass('d-none');
        
        // Reset the content to show the queue cards
        $('#queue-status-info').html(`
            <div class="row">
                <div class="col-md-4">
                    <div class="card bg-light mb-2">
                        <div class="card-body p-2 text-center">
                            <h6 class="mb-1">Your Queue Number</h6>
                            <span id="your-queue-number" class="display-4">-</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-light mb-2">
                        <div class="card-body p-2 text-center">
                            <h6 class="mb-1">Current Patient</h6>
                            <span id="current-queue-number" class="display-4">-</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-light mb-2">
                        <div class="card-body p-2 text-center">
                            <h6 class="mb-1">Estimated Wait</h6>
                            <span id="estimated-wait-time" class="display-4">-</span>
                            <small class="d-block text-muted">minutes</small>
                            <!-- DIRECT FIX: Add a span to ensure wait time is visible in all cases -->
                            <span id="direct-wait-display" class="text-muted small"></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Current session progress -->
            <div id="current-session-section" class="mt-2 d-none">
                <p class="mb-1">Current session in progress:</p>
                <div class="progress mb-2" style="height: 15px;">
                    <div id="session-progress" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%"></div>
                </div>
                <div class="d-flex justify-content-between">
                    <small>0 min</small>
                    <small>Time elapsed: <span id="session-time-elapsed">0</span> min</small>
                    <small>30 min</small>
                </div>
            </div>
            
            <!-- Daily Queue Limit Information -->
            <div class="card bg-light mt-3">
                <div class="card-body p-2">
                    <h6 class="mb-1 text-center">Daily Queue Status</h6>
                    <div class="d-flex justify-content-between align-items-center">
                        <span>Available slots:</span>
                        <span id="remaining-slots" class="badge bg-primary">${remainingSlots} of ${maxPatients}</span>
                    </div>
                    <div class="progress mt-2" style="height: 10px;">
                        <div id="queue-capacity-progress" class="progress-bar ${capacityPercentage > 80 ? 'bg-danger' : capacityPercentage > 60 ? 'bg-warning' : 'bg-success'}" 
                             role="progressbar" style="width: ${capacityPercentage}%"></div>
                    </div>
                    <small class="d-block text-muted text-center mt-1">Each doctor can see a maximum of 50 patients per day</small>
                </div>
            </div>
            
            <!-- Your waiting timer section -->
            <div id="your-waiting-section" class="mt-3 d-none">
                <div class="card border-primary">
                    <div class="card-body">
                        <h6 class="card-title text-center">Your Waiting Time</h6>
                        <div class="text-center">
                            <span id="waiting-time-display" class="display-6">00:00:00</span>
                        </div>
                        <div class="progress mt-2" style="height: 10px;">
                            <div id="waiting-progress" class="progress-bar bg-info progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                        </div>
                    </div>
                </div>
            </div>
        `);
        
        try {
            // Debug what we're working with
            console.log('Your appointment data:', yourAppointment);
            console.log('Queue data current:', queueData.current);
            
            // DIRECT FIX: Ensure all values display correctly
            
            // 1. Your Queue Number
            let queueNumber = yourAppointment && yourAppointment.queue_number ? yourAppointment.queue_number : '-';
            $('#your-queue-number').text(queueNumber);
            console.log('Setting your queue number to:', queueNumber);
            
            // If not dash or number, convert to string
            if (queueNumber !== '-' && isNaN(queueNumber)) {
                $('#your-queue-number').text(String(queueNumber));
            }
            
            // If appointment queue number is missing, show a special indicator
            if (yourAppointment && (!yourAppointment.queue_number || yourAppointment.queue_number === null)) {
                // Try to manually assign it from the appointment ID as a fallback
                const fallbackQueueNumber = yourAppointment.id;
                $('#your-queue-number').text(fallbackQueueNumber);
                console.log('Using appointment ID as fallback queue number:', fallbackQueueNumber);
            }
            
            // If appointment is in progress, show a special indicator
            if (yourAppointment && yourAppointment.status === 'in-progress') {
                $('#your-queue-number').html('<span class="badge bg-success">In Progress</span>');
            }
            
            // 2. Current Patient Number - IMPROVED
            if (queueData.current && queueData.current.queue_number) {
                console.log('Current patient queue number:', queueData.current.queue_number);
                // Add patient name to make it clearer who is being served
                const currentPatientName = queueData.current.patient_name || '';
                const displayName = currentPatientName.length > 15 ? 
                    currentPatientName.substring(0, 12) + '...' : currentPatientName;
                    
                const currentPatientHTML = `<span class="d-block">${queueData.current.queue_number}</span>` + 
                    (displayName ? `<small class="d-block text-muted">${displayName}</small>` : '');
                    
                $('#current-queue-number').html(currentPatientHTML);
            } else if (queueData.current && queueData.current.id) {
                // Fallback: if current exists but no queue number, use id
                console.log('Current patient has no queue number, using ID:', queueData.current.id);
                $('#current-queue-number').text(queueData.current.id);
            } else if (queueData.appointments && queueData.appointments.length > 0) {
                // Last resort: find any in-progress appointment
                const inProgressAppt = queueData.appointments.find(a => a && a.status === 'in-progress');
                if (inProgressAppt && inProgressAppt.queue_number) {
                    console.log('Using in-progress appointment from array:', inProgressAppt.queue_number);
                    $('#current-queue-number').text(inProgressAppt.queue_number);
                } else {
                    console.log('No current patient found - using default');
                    $('#current-queue-number').text('-');
                }
            } else {
                console.log('No current patient found - using default');
                $('#current-queue-number').text('-');
            }
            
            // 3. Calculate estimated wait time - GREATLY IMPROVED
            console.log('Calculating wait time...');
            
            // Flag to track if we've set the wait time
            let waitTimeSet = false;
            
            // If you're the current patient
            if (yourAppointment && queueData.current && yourAppointment.id === queueData.current.id) {
                $('#estimated-wait-time').html('<span class="badge bg-success">Now</span>');
                waitTimeSet = true;
                
                // Clear any existing countdown for this appointment
                if (queueTimers[yourAppointmentId]) {
                    queueTimers[yourAppointmentId].endTime = new Date().getTime();
                    updatePatientCountdown(yourAppointmentId);
                }
            }
            // If you're next in line
            else if (yourAppointment && queueData.next && yourAppointment.id === queueData.next.id) {
                console.log('You are the next patient');
                
                // Use server-provided estimated wait time if available
                let estimatedMinutes = 15; // default fallback
                
                if (yourAppointment.estimated_wait_minutes !== undefined) {
                    // Validate that it's a number
                    const parsedMinutes = parseInt(yourAppointment.estimated_wait_minutes);
                    if (!isNaN(parsedMinutes) && parsedMinutes >= 0) {
                        estimatedMinutes = parsedMinutes;
                        console.log(`Using server-provided wait time: ${estimatedMinutes} minutes`);
                    } else {
                        console.log(`Invalid server-provided wait time (${yourAppointment.estimated_wait_minutes}), using default of ${estimatedMinutes} minutes`);
                    }
                } else if (queueData.current && queueData.current.elapsed_minutes !== undefined) {
                    const elapsedMin = parseInt(queueData.current.elapsed_minutes);
                    estimatedMinutes = Math.max(5, 30 - elapsedMin);
                    console.log(`Calculated wait time from elapsed minutes: ${estimatedMinutes} minutes`);
                }
                
                // Initialize or update countdown timer
                initializePatientCountdown(yourAppointmentId, estimatedMinutes);
                
                // Create custom display for "next" status
                $('#estimated-wait-time').html(`<span id="countdown-${yourAppointmentId}">Calculating...</span> <span class="badge bg-warning ms-2">Next</span>`);
                waitTimeSet = true;
            } 
            // For all other patients in the queue
            else if (yourAppointment && yourAppointment.status === 'scheduled') {
                // Use server-provided wait time if available
                let estimatedWaitMinutes;
                
                if (yourAppointment.estimated_wait_minutes !== undefined) {
                    // Validate that it's a number
                    const parsedMinutes = parseInt(yourAppointment.estimated_wait_minutes);
                    if (!isNaN(parsedMinutes) && parsedMinutes >= 0) {
                        estimatedWaitMinutes = parsedMinutes;
                        console.log(`Using server-provided wait time: ${estimatedWaitMinutes} minutes`);
                    } else {
                        // Fallback to a reasonable value
                        estimatedWaitMinutes = 30; // Default to 30 minutes
                        console.log(`Invalid server-provided wait time (${yourAppointment.estimated_wait_minutes}), using default of ${estimatedWaitMinutes} minutes`);
                    }
                } else {
                    // Fallback calculation if server doesn't provide this
                    estimatedWaitMinutes = calculateEstimatedWaitTime(queueData, yourAppointmentId);
                }
                
                if (estimatedWaitMinutes >= 0) {
                    // Initialize or update countdown timer
                    initializePatientCountdown(yourAppointmentId, estimatedWaitMinutes);
                    
                    // Create countdown display
                    $('#estimated-wait-time').html(`<span id="countdown-${yourAppointmentId}">Calculating...</span>`);
                    
                    waitTimeSet = true;
                }
            }
            
            // If we couldn't set wait time by any of the above methods
            if (!waitTimeSet) {
                $('#estimated-wait-time').text('-');
            }
        } catch (e) {
            console.error('Error updating queue numbers:', e);
            // Fallback to simple display on error
            $('#your-queue-number').text('-');
            $('#current-queue-number').text('-');
            $('#estimated-wait-time').text('-');
        }
        
        // Update current session progress if there is one
        if (queueData.current && queueData.current.elapsed_minutes !== null && queueData.current.elapsed_minutes !== undefined) {
            $('#current-session-section').removeClass('d-none');
            
            // Calculate progress percentage (out of 30 minutes)
            const elapsedMinutes = parseInt(queueData.current.elapsed_minutes);
            const progressPercent = Math.min(100, (elapsedMinutes / 30) * 100);
            
            // Update the progress bar
            $('#session-progress').css('width', `${progressPercent}%`);
            $('#session-time-elapsed').text(elapsedMinutes);
            
            // Change color based on time
            if (elapsedMinutes >= 25) { // Near 30 minutes
                $('#session-progress').removeClass('bg-success bg-warning').addClass('bg-danger');
            } else if (elapsedMinutes >= 15) { // Half way
                $('#session-progress').removeClass('bg-success bg-danger').addClass('bg-warning');
            } else {
                $('#session-progress').removeClass('bg-warning bg-danger').addClass('bg-success');
            }
        } else {
            $('#current-session-section').addClass('d-none');
        }
        
        // Setup waiting timer if you're in the queue and not currently being served
        if (yourAppointment && yourAppointment.status === 'scheduled' && yourAppointment.queue_number) {
            $('#your-waiting-section').removeClass('d-none');
            
            // If this is the first time, initialize the waiting timer
            if (!window.waitingTimerStarted) {
                window.waitingTimerStarted = true;
                
                // Only set a new start time if we don't already have one
                if (!window.waitingStartTime) {
                    window.waitingStartTime = new Date();
                }
                
                // We don't need to start the timer here - it's managed by the global timer
                updateWaitingTimer(); // Update immediately
                
                // Save the timer state immediately
                saveQueueData();
            }
        } else {
            $('#your-waiting-section').addClass('d-none');
            
            // Clear the timer if not waiting
            if (window.waitingTimerInterval) {
                clearInterval(window.waitingTimerInterval);
                window.waitingTimerInterval = null;
            }
            
            window.waitingTimerStarted = false;
            
            // Save the updated timer state
            saveQueueData();
        }
        
        // FINAL FAILSAFE: Make absolutely sure the estimated wait time is displayed
        setTimeout(function() {
            if (queueData && queueData.estimated_wait_minutes !== undefined) {
                // Validate the number
                const parsedMinutes = parseInt(queueData.estimated_wait_minutes);
                if (!isNaN(parsedMinutes) && parsedMinutes >= 0) {
                    var currentValue = $('#estimated-wait-time').text();
                    if (currentValue === '-' || currentValue === '') {
                        console.log('FINAL FAILSAFE: Estimated wait time was not set properly. Setting now to:', parsedMinutes);
                        $('#estimated-wait-time').text(parsedMinutes);
                        $('#direct-wait-display').text('Estimated: ' + parsedMinutes + ' minutes (failsafe)');
                    }
                } else {
                    // Use a reasonable default
                    const defaultMinutes = 15;
                    console.log('FINAL FAILSAFE: Invalid estimated wait time value:', queueData.estimated_wait_minutes, 'Using default:', defaultMinutes);
                    $('#estimated-wait-time').text(defaultMinutes);
                    $('#direct-wait-display').text('Est: ' + defaultMinutes + ' min (default)');
                }
            }
        }, 1000);
        
        console.log('Queue data saved to localStorage');
        // Update localStorage after any queue status change
        saveQueueData();
    }
    
    // Update the waiting timer display
    function updateWaitingTimer() {
        if (!window.waitingStartTime) {
            window.waitingStartTime = new Date();
        }
        
        const now = new Date();
        const elapsed = now - window.waitingStartTime;
        
        // Convert to hours, minutes, seconds
        const hours = Math.floor(elapsed / 3600000);
        const minutes = Math.floor((elapsed % 3600000) / 60000);
        const seconds = Math.floor((elapsed % 60000) / 1000);
        
        // Format as HH:MM:SS
        const timeString = 
            hours.toString().padStart(2, '0') + ':' +
            minutes.toString().padStart(2, '0') + ':' +
            seconds.toString().padStart(2, '0');
        
        // Update display
        $('#waiting-time-display').text(timeString);
        
        // Update progress bar (based on 2 hours max wait)
        const maxWaitMs = 2 * 60 * 60 * 1000; // 2 hours in milliseconds
        const progressPercent = Math.min(100, (elapsed / maxWaitMs) * 100);
        $('#waiting-progress').css('width', `${progressPercent}%`);
        
        // Change color based on waiting time
        if (elapsed > 60 * 60 * 1000) { // Over 1 hour
            $('#waiting-progress').removeClass('bg-info bg-warning').addClass('bg-danger');
        } else if (elapsed > 30 * 60 * 1000) { // Over 30 minutes
            $('#waiting-progress').removeClass('bg-info bg-danger').addClass('bg-warning');
        } else {
            $('#waiting-progress').removeClass('bg-warning bg-danger').addClass('bg-info');
        }
    }
    
    // Setup queue polling
    function setupQueuePolling() {
        console.log('Setting up queue polling');
        
        // Clear existing interval if any
        if (queuePollingInterval) {
            clearInterval(queuePollingInterval);
            queuePollingInterval = null;
        }
        
        // Find next scheduled appointment
        const nextAppointment = getNextScheduledAppointment();
        
        // Don't reset waiting timer variables anymore unless there's no stored timing
        if (!window.waitingTimerStarted || !window.waitingStartTime) {
            window.waitingTimerStarted = false;
            window.waitingStartTime = null;
        }
        
        if (nextAppointment && 
            nextAppointment.doctor_id && 
            nextAppointment.appointment_date && 
            nextAppointment.id) {
            
            // If appointment is today, start polling for queue updates
            const today = new Date().toISOString().split('T')[0];
            
            if (nextAppointment.appointment_date === today) {
                console.log(`Setting up queue polling for appointment ID ${nextAppointment.id} with doctor ${nextAppointment.doctor_id}`);
                
                // Show queue status alert immediately even before data loads
                $('#queue-status-alert').removeClass('d-none');
                $('#queue-status-info').html(`
                    <div class="text-center my-3">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Initializing queue status...</p>
                    </div>
                `);
                
                try {
                    // Initial check with error handling
                    checkQueueStatus(nextAppointment.doctor_id, nextAppointment.appointment_date, nextAppointment.id);
                    
                    // Start polling every 30 seconds
                    queuePollingInterval = setInterval(() => {
                        try {
                            checkQueueStatus(nextAppointment.doctor_id, nextAppointment.appointment_date, nextAppointment.id);
                        } catch (e) {
                            console.error('Error in queue polling interval:', e);
                        }
                    }, 30000); // 30 seconds
                    
                    console.log('Queue polling started successfully');
                } catch (e) {
                    console.error('Error setting up queue polling:', e);
                    $('#queue-status-info').html(`
                        <div class="alert alert-danger">
                            <i class="mdi mdi-alert-circle me-2"></i>
                            Error setting up queue status: ${e.message}
                            <button class="btn btn-sm btn-outline-primary float-end" onclick="setupQueuePolling()">
                                Retry
                            </button>
                        </div>
                    `);
                }
                
                // Also update the dashboard summary to show appointment is today
                $('#next-appointment-alert .alert').addClass('border-primary border-3');
                $('#next-appointment-alert').prepend(`
                    <div class="alert alert-success mb-2">
                        <i class="mdi mdi-calendar-today me-2"></i>
                        <strong>Your appointment is TODAY!</strong> Your queue status is being monitored in real-time.
                    </div>
                `);
            } else {
                // Hide queue status for future appointments
                $('#queue-status-alert').addClass('d-none');
            }
        } else {
            // No upcoming appointments, hide queue status
            $('#queue-status-alert').addClass('d-none');
        }
    }
    
    // Register as walk-in patient
    function registerWalkIn() {
        const doctorId = $('#walkin-doctor-select').val();
        const purpose = $('#walkin-purpose').val();
        
        // Validate required fields
        if (!doctorId || !purpose) {
            showAlert('Please fill in all required fields for walk-in registration', 'danger');
            return;
        }
        
        // Get patient ID from hidden field or global variable
        const patientId = window.patientId || $('#walkin-patient-id-hidden').val();
        
        if (!patientId) {
            showAlert('Patient ID not found. Please refresh the page and try again.', 'danger');
            return;
        }
        
        // Log registration parameters
        console.log('Walk-in registration with params:', { doctorId, patientId, purpose });
        
        // Show loading
        $('#walkin-register-btn').prop('disabled', true).html('<i class="spinner-border spinner-border-sm"></i> Registering...');
        
        // Call the add_walkin API - changed from GET to POST method for more reliable submission
        $.ajax({
            url: '../api/appointment.php',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({
                action: 'add_walkin',
                doctor_id: doctorId,
                patient_id: patientId,
                purpose: purpose
            }),
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                console.log('Walk-in registration response:', response);
                
                // Reset button
                $('#walkin-register-btn').prop('disabled', false).html('<i class="mdi mdi-account-plus"></i> Register as Walk-in');
                
                // Check if response indicates error
                if (response.status === 'error') {
                    showAlert('Error: ' + response.message, 'danger');
                    return;
                }
                
                // Success alert
                showAlert('Walk-in registration successful! You have been added to today\'s queue.', 'success');
                
                // Reset form
                $('#walkin-form')[0].reset();
                
                // Refresh appointments
                fetchAppointments().then(() => {
                    // Check queue status and immediately establish timers
                    if (response.appointment_id) {
                        setTimeout(() => {
                            const today = new Date().toISOString().split('T')[0];
                            checkQueueStatus(doctorId, today, response.appointment_id);
                            
                            // Store this walk-in appointment ID so it persists through refreshes
                            localStorage.setItem('lastWalkinAppointment', response.appointment_id);
                            localStorage.setItem('lastWalkinDoctorId', doctorId);
                            localStorage.setItem('lastWalkinDate', today);
                        }, 500);
                    }
                });
                
                // Show confirmation with queue details
                Swal.fire({
                    title: 'Walk-in Registration Successful!',
                    html: `
                        <p>You have been added to today's queue.</p>
                        <p><strong>Queue Number:</strong> ${response.queue_number || 'Will be assigned'}</p>
                        <p><strong>Remaining Slots:</strong> ${response.remaining_slots !== undefined ? response.remaining_slots : '—'} of 50</p>
                    `,
                    icon: 'success',
                    showCancelButton: true,
                    confirmButtonText: 'View Queue Status',
                    cancelButtonText: 'OK',
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Navigate to dashboard and show queue status
                        $('#dashboard-nav').click();
                        if (response.appointment_id) {
                            setTimeout(() => checkQueueStatus(doctorId, new Date().toISOString().split('T')[0], response.appointment_id), 500);
                        }
                    }
                });
            },
            error: function(xhr, status, error) {
                console.error('Error registering as walk-in:', error);
                console.error('XHR response:', xhr.responseText);
                console.error('XHR status:', xhr.status);
                
                // Reset button
                $('#walkin-register-btn').prop('disabled', false).html('<i class="mdi mdi-account-plus"></i> Register as Walk-in');
                
                // Try to parse response JSON if available
                let errorMsg = error;
                try {
                    if (xhr.responseText) {
                        const errorData = JSON.parse(xhr.responseText);
                        if (errorData && errorData.message) {
                            errorMsg = errorData.message;
                        }
                    }
                } catch (e) {
                    console.warn('Could not parse error response JSON:', e);
                }
                
                // Show error
                showAlert('Failed to register as walk-in: ' + errorMsg, 'danger');
            }
        });
    }
    
    // Update the dashboard queue card UI
    function updateDashboardQueueUI(queueData, yourAppointment) {
        // Check if we have valid queue data
        if (!queueData || !yourAppointment) {
            // Show an error or empty state
            $('#queue-status-dashboard-card').addClass('border-danger');
            $('#dashboard-your-queue').text('-');
            $('#dashboard-current-queue').text('-');
            $('#dashboard-wait-time').text('-');
            $('#dashboard-queue-doctor').text('Not Available');
            $('#dashboard-queue-status').text('Not Queued');
            $('#dashboard-available-slots').text('-');
            $('#dashboard-capacity-bar').css('width', '0%').removeClass('bg-success bg-warning bg-danger');
            return;
        }
        
        // Reset any error state
        $('#queue-status-dashboard-card').removeClass('border-danger');
        
        // Get a doctor from the appointment
        const doctorName = yourAppointment.doctor_name || 'Unknown';
        $('#dashboard-queue-doctor').text(`Dr. ${doctorName}`);
        
        // Set your queue number
        let queueNumber = yourAppointment.queue_number || '-';
        if (yourAppointment.status === 'in-progress') {
            $('#dashboard-your-queue').html('<span class="badge bg-success">Now Serving</span>');
        } else {
            $('#dashboard-your-queue').text(queueNumber);
        }
        
        // Set current queue number
        if (queueData.current && queueData.current.queue_number) {
            $('#dashboard-current-queue').text(queueData.current.queue_number);
        } else {
            $('#dashboard-current-queue').text('-');
        }
        
        // Calculate and set estimated wait time
        let waitTime = '-';
        let waitTimeSet = false;
        
        // If you're the current patient
        if (yourAppointment && queueData.current && yourAppointment.id === queueData.current.id) {
            $('#dashboard-wait-time').html('<span class="badge bg-success">Now</span>');
            waitTimeSet = true;
        }
        // If you're next in line
        else if (yourAppointment && queueData.next && yourAppointment.id === queueData.next.id) {
            $('#dashboard-wait-time').html('<span class="badge bg-warning">Next</span>');
            waitTimeSet = true;
        } 
        // Calculate based on queue position if queue numbers available
        else if (yourAppointment && 
                 yourAppointment.queue_number && 
                 queueData.current && 
                 queueData.current.queue_number) {
            
            try {
                const yourQueueNum = parseInt(yourAppointment.queue_number);
                const currentQueueNum = parseInt(queueData.current.queue_number);
                
                if (!isNaN(yourQueueNum) && !isNaN(currentQueueNum) && yourQueueNum > currentQueueNum) {
                    const positionDiff = yourQueueNum - currentQueueNum;
                    const estimatedWait = Math.max(0, (positionDiff - 1) * 30);
                    
                    $('#dashboard-wait-time').text(estimatedWait);
                    waitTime = estimatedWait;
                    waitTimeSet = true;
                }
            } catch (e) {
                console.error('Error calculating wait time for dashboard:', e);
            }
        }
        
        if (!waitTimeSet) {
            $('#dashboard-wait-time').text('-');
        }
        
        // Set appointment status
        if (yourAppointment.status) {
            let statusText = yourAppointment.status.charAt(0).toUpperCase() + yourAppointment.status.slice(1);
            let statusClass = '';
            
            switch(yourAppointment.status) {
                case 'scheduled':
                    statusClass = 'text-primary';
                    break;
                case 'in-progress':
                    statusClass = 'text-success';
                    statusText = 'In Progress';
                    break;
                case 'completed':
                    statusClass = 'text-info';
                    break;
                case 'cancelled':
                    statusClass = 'text-danger';
                    break;
                case 'no-show':
                    statusClass = 'text-warning';
                    statusText = 'No-Show';
                    break;
            }
            
            $('#dashboard-queue-status').text(statusText).removeClass('text-primary text-success text-info text-danger text-warning').addClass(statusClass);
        } else {
            $('#dashboard-queue-status').text('Unknown').removeClass('text-primary text-success text-info text-danger text-warning');
        }
        
        // Set available slots info
        const maxPatients = queueData.max_patients || 50;
        const remainingSlots = queueData.remaining_slots !== undefined ? queueData.remaining_slots : maxPatients;
        const usedSlots = maxPatients - remainingSlots;
        const capacityPercentage = Math.min(100, Math.floor((usedSlots / maxPatients) * 100));
        
        $('#dashboard-available-slots').text(`${remainingSlots} of ${maxPatients}`);
        
        // Update capacity bar color based on percentage
        $('#dashboard-capacity-bar').css('width', `${capacityPercentage}%`);
        if (capacityPercentage > 80) {
            $('#dashboard-capacity-bar').removeClass('bg-success bg-warning').addClass('bg-danger');
        } else if (capacityPercentage > 60) {
            $('#dashboard-capacity-bar').removeClass('bg-success bg-danger').addClass('bg-warning');
        } else {
            $('#dashboard-capacity-bar').removeClass('bg-warning bg-danger').addClass('bg-success');
        }
        
        // Add event handlers for dashboard queue buttons
        $('#dashboard-refresh-queue').off('click').on('click', function() {
            refreshQueueStatus();
        });
        
        $('#dashboard-view-queue').off('click').on('click', function() {
            // Show the detailed queue status section
            $('#queue-status-alert').removeClass('d-none');
            $('html, body').animate({
                scrollTop: $('#queue-status-alert').offset().top - 20
            }, 500);
        });
    }
    
    // Save queue data to localStorage before page unload
    function saveQueueData() {
        // Save only if we have queue data and an appointment ID
        if (lastQueueData && lastQueueData.appointments && lastQueueData.appointments.length > 0) {
            try {
                // Create data object to store
                const storageData = {
                    queueData: lastQueueData,
                    yourAppointmentId: currentAppointmentId,
                    timestamp: new Date().getTime(),
                    waitingStartTime: window.waitingStartTime ? window.waitingStartTime.getTime() : null,
                    waitingTimerStarted: window.waitingTimerStarted || false,
                    queueTimers: queueTimers // Save all countdown timers
                };
                
                // Save to localStorage
                localStorage.setItem('patientQueueData', JSON.stringify(storageData));
                console.log('Queue data saved to localStorage');
            } catch (e) {
                console.error('Error saving queue data to localStorage:', e);
            }
        }
    }
    
    // Restore queue data from localStorage on page load
    function restoreQueueData() {
        try {
            const storedDataStr = localStorage.getItem('patientQueueData');
            if (!storedDataStr) {
                console.log('No saved queue data found in localStorage');
                
                // Check if there's a last walk-in appointment that needs to be restored
                const lastWalkinId = localStorage.getItem('lastWalkinAppointment');
                const lastWalkinDoctorId = localStorage.getItem('lastWalkinDoctorId');
                const lastWalkinDate = localStorage.getItem('lastWalkinDate');
                
                if (lastWalkinId && lastWalkinDoctorId && lastWalkinDate) {
                    console.log('Found last walk-in appointment, will restore it');
                    
                    // Check if it's still today
                    const today = new Date().toISOString().split('T')[0];
                    if (lastWalkinDate === today) {
                        // Set a timeout to check this walk-in status after appointments load
                        setTimeout(() => {
                            checkQueueStatus(lastWalkinDoctorId, today, lastWalkinId);
                        }, 3000);
                    } else {
                        // Clear outdated walk-in data
                        localStorage.removeItem('lastWalkinAppointment');
                        localStorage.removeItem('lastWalkinDoctorId');
                        localStorage.removeItem('lastWalkinDate');
                    }
                }
                
                return;
            }
            
            const storedData = JSON.parse(storedDataStr);
            console.log('Retrieved stored queue data:', storedData);
            
            // Check if data is still valid (not older than 4 hours)
            const currentTime = new Date().getTime();
            const storedTime = storedData.timestamp;
            const fourHours = 4 * 60 * 60 * 1000; // milliseconds
            
            if (currentTime - storedTime > fourHours) {
                console.log('Stored queue data is too old (>4 hours), discarding');
                localStorage.removeItem('patientQueueData');
                return;
            }
            
            // Restore the queue data and appointment ID
            lastQueueData = storedData.queueData;
            currentAppointmentId = storedData.yourAppointmentId;
            lastQueueTimestamp = storedData.timestamp;
            
            // Restore queue timers
            if (storedData.queueTimers) {
                queueTimers = storedData.queueTimers;
                
                // Adjust end times based on elapsed time since data was saved
                const elapsedSinceSave = currentTime - storedData.timestamp;
                
                // For each timer, adjust the endTime to account for elapsed time
                for (const appointmentId in queueTimers) {
                    // Only adjust if not completed
                    if (queueTimers[appointmentId].endTime > storedData.timestamp) {
                        // Keep the same amount of remaining time
                        const originalRemaining = queueTimers[appointmentId].endTime - storedData.timestamp;
                        queueTimers[appointmentId].endTime = currentTime + originalRemaining;
                        queueTimers[appointmentId].lastUpdated = currentTime;
                    }
                }
                
                console.log('Restored queue timers with adjusted end times');
            }
            
            // Restore timer state if it was active
            if (storedData.waitingTimerStarted && storedData.waitingStartTime) {
                window.waitingTimerStarted = true;
                
                // Calculate the correct start time by preserving the elapsed time
                const savedStartTime = storedData.waitingStartTime;
                const correctedStartTime = savedStartTime;
                
                window.waitingStartTime = new Date(correctedStartTime);
                console.log('Restored waiting timer with start time:', window.waitingStartTime);
                
                // Start the timer - this is now handled by the global timer
                if (window.waitingTimerInterval) {
                    clearInterval(window.waitingTimerInterval);
                    window.waitingTimerInterval = null;
                }
                
                updateWaitingTimer(); // Update immediately
            }
            
            // Update UI with restored data if available
            if (lastQueueData && currentAppointmentId) {
                console.log('Restoring queue UI from saved data');
                // Add an indicator that this is restored data
                lastQueueData.isRestoredData = true;
                
                // Find your appointment in the restored data
                const restoredAppointment = lastQueueData.appointments.find(a => a.id == currentAppointmentId);
                
                if (restoredAppointment) {
                    updateQueueStatusUI(lastQueueData, currentAppointmentId);
                    
                    // Still fetch fresh data soon after page load
                    setTimeout(() => {
                        if (restoredAppointment && restoredAppointment.doctor_id) {
                            const today = new Date().toISOString().split('T')[0];
                            checkQueueStatus(restoredAppointment.doctor_id, today, currentAppointmentId);
                        }
                    }, 3000);
                } else {
                    console.log('Restored appointment not found in saved queue data');
                }
            }
        } catch (e) {
            console.error('Error restoring queue data from localStorage:', e);
        }
    }
    
    // Initialize global timer that updates all patient countdowns
    function initializeGlobalTimer() {
        // Clear any existing timers
        if (globalTimerInterval) {
            clearInterval(globalTimerInterval);
        }
        
        // Create a single interval that updates all timers every second
        globalTimerInterval = setInterval(function() {
            updateAllQueueTimers();
        }, 1000);
        
        console.log('Global queue timer initialized');
    }
    
    // Update all queue timers
    function updateAllQueueTimers() {
        // Update the waiting timer if it's active
        if (window.waitingTimerStarted && window.waitingStartTime) {
            updateWaitingTimer();
        }
        
        // Update individual patient countdown timers
        for (const appointmentId in queueTimers) {
            updatePatientCountdown(appointmentId);
        }
    }
    
    // Calculate estimated wait time for a patient based on queue position
    function calculateEstimatedWaitTime(queueData, appointmentId) {
        // Default to zero if data is missing
        if (!queueData || !queueData.appointments || !appointmentId) {
            return 0;
        }
        
        const appointment = queueData.appointments.find(a => a.id == appointmentId);
        if (!appointment || !appointment.queue_number) {
            return 0;
        }
        
        // Get current appointment in progress
        const currentAppointment = queueData.current;
        const currentQueueNumber = currentAppointment?.queue_number ? parseInt(currentAppointment.queue_number) : 0;
        const patientQueueNumber = parseInt(appointment.queue_number);
        
        // If already being served, return 0
        if (appointment.status === 'in-progress') {
            return 0;
        }
        
        // If no current appointment or invalid numbers
        if (currentQueueNumber <= 0 || isNaN(patientQueueNumber)) {
            // Fallback calculation based purely on queue number
            return patientQueueNumber * PATIENT_SLOT_MINUTES;
        }
        
        // Calculate positions from current
        const positionsFromCurrent = Math.max(0, patientQueueNumber - currentQueueNumber);
        
        // If current appointment has elapsed minutes, account for that
        let remainingCurrentMinutes = PATIENT_SLOT_MINUTES;
        if (currentAppointment && currentAppointment.elapsed_minutes) {
            remainingCurrentMinutes = Math.max(0, PATIENT_SLOT_MINUTES - parseInt(currentAppointment.elapsed_minutes));
        }
        
        // Calculate total estimated wait
        // First patient in line waits for remainder of current appointment
        // Everyone else waits that + (their position - 1) * slot time
        const estimatedWait = positionsFromCurrent === 0 ? 
            0 : // Already being served
            (positionsFromCurrent === 1 ? 
                remainingCurrentMinutes : // Next in line
                remainingCurrentMinutes + ((positionsFromCurrent - 1) * PATIENT_SLOT_MINUTES) // Further back
            );
        
        console.log(`Calculated wait time based on queue position: ${Math.max(0, Math.round(estimatedWait)) || 0}`);
        
        // DIRECT FIX: Ensure we always return a valid number
        return Math.max(0, Math.round(estimatedWait)) || 0;
    }
    
    // Initialize or update countdown timer for a specific patient
    function initializePatientCountdown(appointmentId, estimatedMinutes) {
        if (!appointmentId || estimatedMinutes <= 0) {
            return;
        }
        
        // Create timer data structure if it doesn't exist
        if (!queueTimers[appointmentId]) {
            const now = new Date();
            
            queueTimers[appointmentId] = {
                appointmentId: appointmentId,
                startTime: now.getTime(),
                endTime: now.getTime() + (estimatedMinutes * 60 * 1000),
                estimatedMinutes: estimatedMinutes,
                lastUpdated: now.getTime()
            };
            
            // Create UI element if needed
            if ($(`#countdown-${appointmentId}`).length === 0) {
                // If this is for the current user's appointment
                if (appointmentId == currentAppointmentId) {
                    $('#estimated-wait-time').html(`<span id="countdown-${appointmentId}">Calculating...</span>`);
                }
            }
            
            console.log(`Initialized countdown for appointment ${appointmentId}: ${estimatedMinutes} minutes`);
        } else {
            // Update existing timer if estimate has changed
            const existingEstimate = queueTimers[appointmentId].estimatedMinutes;
            if (existingEstimate !== estimatedMinutes) {
                const now = new Date().getTime();
                queueTimers[appointmentId].endTime = now + (estimatedMinutes * 60 * 1000);
                queueTimers[appointmentId].estimatedMinutes = estimatedMinutes;
                queueTimers[appointmentId].lastUpdated = now;
                
                console.log(`Updated countdown for appointment ${appointmentId}: ${estimatedMinutes} minutes`);
            }
        }
        
        // Update UI immediately
        updatePatientCountdown(appointmentId);
    }
    
    // Update the countdown display for a specific patient
    function updatePatientCountdown(appointmentId) {
        const timerData = queueTimers[appointmentId];
        if (!timerData) return;
        
        const now = new Date().getTime();
        const remainingMs = Math.max(0, timerData.endTime - now);
        const isCompleted = remainingMs <= 0;
        
        // Calculate hours, minutes, seconds
        const hours = Math.floor(remainingMs / (1000 * 60 * 60));
        const minutes = Math.floor((remainingMs % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((remainingMs % (1000 * 60)) / 1000);
        
        // Format display
        const timeString = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        
        // Update UI element if it exists
        const $countdown = $(`#countdown-${appointmentId}`);
        if ($countdown.length > 0) {
            $countdown.text(isCompleted ? "Ready" : timeString);
            
            // Update color based on time remaining
            if (isCompleted) {
                $countdown.removeClass('text-danger text-warning').addClass('text-success');
            } else if (remainingMs < 10 * 60 * 1000) { // Less than 10 minutes
                $countdown.removeClass('text-success text-warning').addClass('text-danger');
            } else if (remainingMs < 30 * 60 * 1000) { // Less than 30 minutes
                $countdown.removeClass('text-success text-danger').addClass('text-warning');
            } else {
                $countdown.removeClass('text-danger text-warning').addClass('text-success');
            }
        }
        
        // If this is your appointment and it's displayed in the dashboard stats
        if (appointmentId == currentAppointmentId) {
            const $dashboardWait = $('#dashboard-wait-time');
            if ($dashboardWait.length > 0) {
                if (isCompleted) {
                    $dashboardWait.html('<span class="badge bg-success">Ready</span>');
                } else {
                    let displayText = timeString;
                    // For longer times, simplify to HH:MM
                    if (hours > 0 || minutes > 0) {
                        displayText = `${hours > 0 ? hours + 'h ' : ''}${minutes}m`;
                    }
                    $dashboardWait.text(displayText);
                }
            }
        }
    }
    
    // Cleanup when the queue changes or a user is no longer in queue
    function cleanupQueueTimers() {
        // If we have queue data and appointments
        if (lastQueueData && lastQueueData.appointments && Array.isArray(lastQueueData.appointments)) {
            const currentAppointmentIds = lastQueueData.appointments.map(a => a.id.toString());
            
            // Remove timers for appointments no longer in the queue
            for (const timerAppointmentId in queueTimers) {
                if (!currentAppointmentIds.includes(timerAppointmentId.toString())) {
                    console.log(`Removing timer for appointment ${timerAppointmentId} - no longer in queue`);
                    delete queueTimers[timerAppointmentId];
                }
            }
            
            // Also check for completed appointments
            lastQueueData.appointments.forEach(appointment => {
                if (appointment.status === 'completed' || appointment.status === 'cancelled') {
                    if (queueTimers[appointment.id]) {
                        console.log(`Removing timer for appointment ${appointment.id} - ${appointment.status}`);
                        delete queueTimers[appointment.id];
                    }
                }
            });
        }
    }
    
    // Save queue data to server via AJAX for logout persistence
    function saveQueueDataToServer() {
        // Only save if we have queue data
        if (!lastQueueData || !currentAppointmentId) return;
        
        const serverData = {
            action: 'save_queue_data',
            queue_data: lastQueueData,
            appointment_id: currentAppointmentId,
            timer_data: {
                waiting_start_time: window.waitingStartTime ? window.waitingStartTime.getTime() : null,
                waiting_timer_started: window.waitingTimerStarted || false,
                queue_timers: queueTimers
            },
            timestamp: new Date().getTime()
        };
        
        // Use a synchronous request to ensure it completes before page unload
        $.ajax({
            url: '../api/session_data.php',
            type: 'POST',
            async: false, // Make synchronous for page unload
            contentType: 'application/json',
            data: JSON.stringify(serverData),
            success: function(response) {
                console.log('Queue data saved to server session');
            },
            error: function(xhr, status, error) {
                console.error('Failed to save queue data to server:', error);
            }
        });
    }

    // Load queue data from server session (as backup to localStorage)
    function loadQueueDataFromServer() {
        $.ajax({
            url: '../api/session_data.php?action=load_queue_data',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                console.log('Queue data response from server:', response);
                
                if (response.status === 'success' && response.data) {
                    const serverData = response.data;
                    
                    // If localStorage already has newer data, don't use server data
                    const localData = localStorage.getItem('patientQueueData');
                    if (localData) {
                        try {
                            const parsedLocalData = JSON.parse(localData);
                            if (parsedLocalData.timestamp > serverData.timestamp) {
                                console.log('localStorage data is newer than server data, using localStorage');
                                return;
                            }
                        } catch (e) {
                            console.error('Error parsing localStorage data:', e);
                        }
                    }
                    
                    console.log('Using queue data from server session');
                    
                    // Restore data from server
                    lastQueueData = serverData.queue_data;
                    currentAppointmentId = serverData.appointment_id;
                    
                    // Restore timer data
                    if (serverData.timer_data) {
                        if (serverData.timer_data.waiting_start_time) {
                            window.waitingStartTime = new Date(serverData.timer_data.waiting_start_time);
                        }
                        window.waitingTimerStarted = serverData.timer_data.waiting_timer_started || false;
                        
                        // Restore queue timers if available
                        if (serverData.timer_data.queue_timers) {
                            queueTimers = serverData.timer_data.queue_timers;
                            
                            // Adjust end times based on elapsed time
                            const currentTime = new Date().getTime();
                            const elapsedSinceSave = currentTime - serverData.timestamp;
                            
                            for (const appointmentId in queueTimers) {
                                // Only adjust if not completed
                                if (queueTimers[appointmentId].endTime > serverData.timestamp) {
                                    // Keep the same amount of remaining time
                                    const originalRemaining = queueTimers[appointmentId].endTime - serverData.timestamp;
                                    queueTimers[appointmentId].endTime = currentTime + originalRemaining;
                                    queueTimers[appointmentId].lastUpdated = currentTime;
                                }
                            }
                        }
                    }
                    
                    // Update UI with restored data
                    if (lastQueueData && currentAppointmentId) {
                        const appointment = lastQueueData.appointments.find(a => a.id == currentAppointmentId);
                        if (appointment) {
                            updateQueueStatusUI(lastQueueData, currentAppointmentId);
                            
                            // Refresh data after restoration
                            if (appointment.doctor_id) {
                                const today = new Date().toISOString().split('T')[0];
                                setTimeout(() => {
                                    // checkQueueStatus(appointment.doctor_id, today, currentAppointmentId); // Keep this commented or ensure no issues
                                }, 2000);
                            }
                        }
                    }
                    
                    // Save to localStorage as well to keep them in sync
                    saveQueueData();
                }
            },
            error: function(xhr, status, error) {
                console.error('Failed to load queue data from server:', error);
            }
        });
    }

    // Fetch Patient Medical Records
    function fetchPatientMedicalRecords() {
        console.log('Fetching patient medical records...');
        $('#patient-medical-records-table-body').html('<tr><td colspan="4" class="text-center">Loading medical records...</td></tr>');
        
        $.ajax({
            url: '../api/medical_record.php', // API endpoint for patient's own records
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                console.log('Patient medical records fetched:', response);
                if (response.status === 'success' && response.records) {
                    updatePatientMedicalRecordsTable(response.records);
                } else if (Array.isArray(response)) { // Fallback for direct array response
                     updatePatientMedicalRecordsTable(response);
                } else {
                     $('#patient-medical-records-table-body').html('<tr><td colspan="4" class="text-center">No medical records found or error loading records.</td></tr>');
                     showAlert(response.message || 'Could not load medical records.', 'warning');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error fetching patient medical records:', error);
                $('#patient-medical-records-table-body').html('<tr><td colspan="4" class="text-center text-danger">Failed to load medical records. Please try again later.</td></tr>');
                showAlert('Failed to load medical records.', 'danger');
            }
        });
    }

    function updatePatientMedicalRecordsTable(records) {
        const tableBody = $('#patient-medical-records-table-body');
        tableBody.empty();

        if (!records || records.length === 0) {
            tableBody.html('<tr><td colspan="4" class="text-center">No medical records found.</td></tr>');
            return;
        }

        // Sort records by date, newest first
        records.sort((a, b) => new Date(b.visit_date) - new Date(a.visit_date));

        records.forEach(function(record) {
            const formattedDate = formatDate(record.visit_date || new Date());
            const doctorName = record.doctor_name || 'N/A';
            const diagnosis = record.diagnosis || 'N/A';
            // const treatment = record.treatment || 'N/A'; // Treatment column removed for brevity, shown in details

            const row = `<tr>
                            <td>${formattedDate}</td>
                            <td>Dr. ${doctorName}</td>
                            <td>${diagnosis}</td>
                            <td>
                                <button class="btn btn-sm btn-primary" onclick="viewPatientMedicalRecordDetails(${record.id})">
                                    <i class="mdi mdi-eye"></i> View
                                </button>
                            </td>
                         </tr>`;
            tableBody.append(row);
        });
    }

    function viewPatientMedicalRecordDetails(recordId) {
        console.log('Viewing patient medical record ID:', recordId);
        $('#view-patient-medical-record-modal-body').html('<p class="text-center">Loading details...</p>');
        const modal = new bootstrap.Modal(document.getElementById('view-patient-medical-record-modal'));
        modal.show();

        $.ajax({
            url: `../api/medical_record.php?action=single&record_id=${recordId}`,
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                console.log('Single medical record fetched:', response);
                 let record;
                if (response.status === 'success' && response.records && response.records.length > 0) {
                    record = response.records[0];
                } else if (response.id) { // Fallback for direct record object
                    record = response;
                } else {
                    $('#view-patient-medical-record-modal-body').html('<p class="text-danger text-center">Could not load record details.</p>');
                    showAlert(response.message || 'Error loading record details.', 'danger');
                    return;
                }

                const modalBody = $('#view-patient-medical-record-modal-body');
                modalBody.empty(); // Clear previous content

                modalBody.append(`<h5>Visit on: ${formatDate(record.visit_date || new Date())}</h5>`);
                modalBody.append(`<p><strong>Doctor:</strong> Dr. ${record.doctor_name || 'N/A'} (${record.doctor_specialization || 'General'})</p>`);
                modalBody.append(`<hr>`);
                modalBody.append(`<h6>Diagnosis:</h6><p><pre>${record.diagnosis || 'N/A'}</pre></p>`);
                modalBody.append(`<h6>Treatment:</h6><p><pre>${record.treatment || 'N/A'}</pre></p>`);
                
                if (record.medication) {
                    modalBody.append(`<h6>Medication:</h6><p><pre>${record.medication}</pre></p>`);
                }
                if (record.notes) {
                    modalBody.append(`<h6>Additional Notes:</h6><p><pre>${record.notes}</pre></p>`);
                }
                
                // Setup print button for this specific modal
                $('#print-single-patient-record-btn').off('click').on('click', function() {
                    printSinglePatientMedicalRecordModal(record);
                });

            },
            error: function(xhr, status, error) {
                console.error('Error fetching single medical record:', error);
                 $('#view-patient-medical-record-modal-body').html('<p class="text-danger text-center">Failed to load record details. Please try again.</p>');
                showAlert('Failed to load record details.', 'danger');
            }
        });
    }

    function printAllPatientMedicalRecords() {
        const tableBody = document.getElementById('patient-medical-records-table-body');
        if (!tableBody || tableBody.rows.length === 0 || (tableBody.rows.length === 1 && tableBody.rows[0].cells[0].innerText.toLowerCase().includes('loading'))) {
            showAlert('No medical records to print.', 'info');
            return;
        }

        let tableHtml = '<thead><tr><th>Date</th><th>Doctor</th><th>Diagnosis</th></tr></thead><tbody>';
        Array.from(tableBody.rows).forEach(row => {
            // Skip the "Actions" column for printing
            tableHtml += `<tr><td>${row.cells[0].innerText}</td><td>${row.cells[1].innerText}</td><td>${row.cells[2].innerText}</td></tr>`;
        });
        tableHtml += '</tbody>';

        const printContents = `
            <div style="text-align:center;">
                <img src="../logo/rhu_pangantucan_logo.jpg" alt="RHU Logo" style="height:50px; vertical-align:middle;">
                <h2 style="display:inline-block; margin-left:10px; vertical-align:middle;">Patient Medical Records</h2>
                <img src="../logo/Department_of_Health_(DOH)_PHL(1).png" alt="DOH Logo" style="height:50px; float:right; vertical-align:middle;">
            </div>
            <hr>
            <p><strong>Patient:</strong> <?php echo htmlspecialchars($patient_username); ?></p>
            <p><strong>Date Printed:</strong> ${new Date().toLocaleDateString()}</p>
            <table border="1" style="width:100%; border-collapse:collapse; margin-top:15px;">${tableHtml}</table>
        `;
        
        const printWindow = window.open('', '_blank');
        printWindow.document.write('<html><head><title>Medical Records</title>');
        printWindow.document.write('<style>body{font-family:Arial,sans-serif;padding:15px;} table{font-size:12px;} pre{white-space:pre-wrap; word-wrap:break-word;}</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(printContents);
        printWindow.document.write('</body></html>');
        printWindow.document.close();
        printWindow.onload = function() {
            printWindow.focus();
            printWindow.print();
            printWindow.close();
        };
    }

    function printSinglePatientMedicalRecordModal(record) {
        if (!record) {
            showAlert('No record data to print.', 'warning');
            return;
        }

        let printContent = `
            <div style="text-align:center;">
                <img src="../logo/rhu_pangantucan_logo.jpg" alt="RHU Logo" style="height:50px; vertical-align:middle;">
                <h2 style="display:inline-block; margin-left:10px; vertical-align:middle;">Medical Record Details</h2>
                <img src="../logo/Department_of_Health_(DOH)_PHL(1).png" alt="DOH Logo" style="height:50px; float:right; vertical-align:middle;">
            </div>
            <hr>
            <p><strong>Patient:</strong> <?php echo htmlspecialchars($patient_username); ?></p>
            <p><strong>Date Printed:</strong> ${new Date().toLocaleDateString()}</p>
            <hr>
            <h4>Visit on: ${formatDate(record.visit_date || new Date())}</h4>
            <p><strong>Doctor:</strong> Dr. ${record.doctor_name || 'N/A'} (${record.doctor_specialization || 'General'})</p>
            <br>
            <h5>Diagnosis:</h5>
            <pre>${record.diagnosis || 'N/A'}</pre>
            <h5>Treatment:</h5>
            <pre>${record.treatment || 'N/A'}</pre>
        `;
        if (record.medication) {
            printContent += `<h5>Medication:</h5><pre>${record.medication}</pre>`;
        }
        if (record.notes) {
            printContent += `<h5>Additional Notes:</h5><pre>${record.notes}</pre>`;
        }

        const printWindow = window.open('', '_blank');
        printWindow.document.write('<html><head><title>Medical Record</title>');
        printWindow.document.write('<style>body{font-family:Arial,sans-serif;padding:15px;} pre{white-space:pre-wrap; word-wrap:break-word; border:1px solid #eee; padding:5px; background-color:#f9f9f9;}</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(printContent);
        printWindow.document.write('</body></html>');
        printWindow.document.close();
        printWindow.onload = function() {
            printWindow.focus();
            printWindow.print();
            printWindow.close();
        };
    }

    </script>
</body>
</html> 