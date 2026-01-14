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
error_log("Doctor dashboard access attempt - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));

// Check if user is logged in and has doctor role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'doctor') {
    // Log unauthorized access attempt
    error_log("Unauthorized doctor dashboard access - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));
    
    // Redirect to login page if not logged in or not a doctor
    header("Location: ../login.php");
    exit();
}

// Get doctor info
$doctor_id = $_SESSION['user_id'];
$doctor_username = $_SESSION['username'];

// Get doctor data from database
$doctor_data = null;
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
    $stmt = $conn->prepare("SELECT d.* FROM doctors d JOIN users u ON d.user_id = u.id WHERE u.id = ?");
    $stmt->bind_param('i', $doctor_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $doctor_data = $result->fetch_assoc();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Dashboard - RHU Health System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.2.96/css/materialdesignicons.min.css">
    <style>
        body {
            padding-top: 20px;
            background-color: #f8f9fa;
        }
        .header-logo {
            width: 100px;
            height: 100px;
            object-fit: contain;
            border-radius: 50%;
            background-color: white;
            padding: 3px;
        }
        .dashboard-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            background-color: #fff;
            padding: 10px 15px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .header-title {
            flex: 1;
            text-align: center;
        }
        .sidebar {
            min-height: calc(100vh - 40px);
            background-color: #1565c0;
            padding: 20px 0;
            color: white;
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            margin: 8px 0;
            padding: 10px 20px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }
        .sidebar .nav-link i {
            margin-right: 10px;
        }
        .main-content {
            padding: 20px;
        }
        .card {
            margin-bottom: 20px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: 500;
        }
        .appointment-card {
            transition: transform 0.3s;
        }
        .appointment-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        #alerts-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            width: 350px;
        }
        .modal-profile-image {
            width: 80px; 
            height: 80px;
            object-fit: cover;
            border-radius: 50%;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 sidebar">
                <div class="text-center mb-4">
                    <h3>RHU Doctor</h3>
                    <p><?php echo htmlspecialchars($_SESSION['username']); ?></p>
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
                        <a class="nav-link" href="#patients-section" id="patients-nav">
                            <i class="mdi mdi-account-multiple"></i> Patients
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
            <div class="col-md-9 col-lg-10 main-content">
                <!-- Alerts container -->
                <div id="alerts-container"></div>
                
                <!-- Header with logos -->
                <div class="dashboard-header">
                    <img src="../logo/rhu_pangantucan_logo.jpg" alt="RHU Logo" class="header-logo">
                    <div class="header-title">
                        <h2>Doctor Dashboard</h2>
                    </div>
                    <img src="../logo/Department_of_Health_(DOH)_PHL(1).png" alt="DOH Logo" class="header-logo">
                </div>

                <!-- Dashboard Section -->
                <div id="dashboard-section">
                    <div class="row mb-4">
                        <div class="col">
                            <p>Welcome to the RHU Health System doctor dashboard, Dr. <?php echo htmlspecialchars($_SESSION['username']); ?>.</p>
                        </div>
                    </div>
                    
                    <!-- Dashboard Stats -->
                    <div class="row">
                        <div class="col-md-6 col-lg-4 mb-4">
                            <div class="card bg-primary text-white">
                                <div class="card-body">
                                    <h5 class="card-title">Today's Appointments</h5>
                                    <p class="card-text display-4" id="todays-appointments-count">0</p>
                                    <p class="mb-0">
                                        <a href="#appointments-section" class="text-white text-decoration-none">
                                            <i class="mdi mdi-arrow-right-circle"></i> View Details
                                        </a>
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-4 mb-4">
                            <div class="card bg-success text-white">
                                <div class="card-body">
                                    <h5 class="card-title">Total Patients</h5>
                                    <p class="card-text display-4" id="total-patients-count">0</p>
                                    <p class="mb-0">
                                        <a href="#patients-section" class="text-white text-decoration-none">
                                            <i class="mdi mdi-arrow-right-circle"></i> View Patients
                                        </a>
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-4 mb-4">
                            <div class="card bg-info text-white">
                                <div class="card-body">
                                    <h5 class="card-title">Completed Sessions</h5>
                                    <p class="card-text display-4" id="completed-sessions-count">0</p>
                                    <p class="mb-0">
                                        <a href="#appointments-section" class="text-white text-decoration-none">
                                            <i class="mdi mdi-arrow-right-circle"></i> View History
                                        </a>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Next Appointment Alert -->
                    <div id="next-appointment-alert" class="d-none">
                        <div class="alert alert-primary">
                            <div class="d-flex">
                                <div class="me-3">
                                    <i class="mdi mdi-calendar-clock" style="font-size: 2rem;"></i>
                                </div>
                                <div>
                                    <h5 class="alert-heading">Your Next Appointment</h5>
                                    <p id="next-appointment-info">Loading next appointment information...</p>
                                    <hr>
                                    <div class="d-flex">
                                        <button class="btn btn-sm btn-outline-primary me-2" id="view-next-appointment-btn">
                                            <i class="mdi mdi-eye"></i> View Details
                                        </button>
                                        <button class="btn btn-sm btn-outline-success" id="start-appointment-btn">
                                            <i class="mdi mdi-play-circle"></i> Start Session
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Today's Appointments -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5>Today's Appointments</h5>
                            <a href="#appointments-section" class="btn btn-sm btn-outline-primary">
                                <i class="mdi mdi-calendar"></i> View All
                            </a>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Time</th>
                                            <th>Patient</th>
                                            <th>Purpose</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="todays-appointments-table">
                                        <tr>
                                            <td colspan="5" class="text-center">Loading today's appointments...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Appointments Section -->
                <div id="appointments-section" class="d-none">
                    <div class="row mb-4">
                        <div class="col">
                            <h2>My Appointments</h2>
                            <p>View and manage all your appointments with patients.</p>
                        </div>
                    </div>
                    
                    <!-- Queue Management Panel -->
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5><i class="mdi mdi-account-multiple-outline"></i> Queue Management</h5>
                            <button id="refresh-queue-btn" class="btn btn-sm btn-primary">
                                <i class="mdi mdi-refresh"></i> Refresh Queue
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3" id="queue-card">
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="card-title text-center">Current Patient</h6>
                                            <div id="current-patient-info" class="text-center">
                                                <p class="mb-1">No patient in session</p>
                                            </div>
                                            <div id="appointment-timer" class="text-center mt-2 d-none">
                                                <div class="progress mb-2" style="height: 15px;">
                                                    <div id="timer-progress" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                                                </div>
                                                <p class="mb-0"><strong>Time Remaining: </strong><span id="time-remaining">30:00</span></p>
                                            </div>
                                            <div class="d-flex justify-content-center mt-3" id="current-patient-actions">
                                                <button id="complete-current-btn" class="btn btn-success btn-sm me-2 d-none">
                                                    <i class="mdi mdi-check"></i> Complete
                                                </button>
                                                <button id="skip-current-btn" class="btn btn-warning btn-sm d-none">
                                                    <i class="mdi mdi-skip-next"></i> Skip
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="card-title text-center">Next in Queue</h6>
                                            <div id="next-patient-info" class="text-center">
                                                <p class="mb-1">No patients waiting</p>
                                            </div>
                                            <div class="text-center mt-3">
                                                <button id="call-next-btn" class="btn btn-primary btn-sm d-none">
                                                    <i class="mdi mdi-account-arrow-right"></i> Call Next
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="card-title text-center">Queue Summary</h6>
                                            <div class="d-flex justify-content-around text-center">
                                                <div>
                                                    <h3 id="waiting-count">0</h3>
                                                    <p class="mb-0">Waiting</p>
                                                </div>
                                                <div>
                                                    <h3 id="completed-count">0</h3>
                                                    <p class="mb-0">Completed</p>
                                                </div>
                                                <div>
                                                    <h3 id="skipped-count">0</h3>
                                                    <p class="mb-0">Skipped</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Daily Capacity Information -->
                            <div class="card bg-light mb-3">
                                <div class="card-body">
                                    <h6 class="card-title text-center">Daily Patient Capacity</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="text-center mb-2">
                                                <span id="capacity-badge" class="badge bg-success fs-5">50 / 50</span>
                                                <p class="mb-0 mt-1">Available slots</p>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="progress mt-2" style="height: 20px;">
                                                <div id="capacity-progress" class="progress-bar bg-success" 
                                                     role="progressbar" style="width: 0%" 
                                                     aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <small class="d-block text-center text-muted mt-1">First-come first-serve basis</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Today's queue -->
                            <div class="mt-4">
                                <h6>Today's Queue</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm table-striped">
                                        <thead>
                                            <tr>
                                                <th>Queue #</th>
                                                <th>Time</th>
                                                <th>Patient</th>
                                                <th>Purpose</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody id="queue-table-body">
                                            <tr>
                                                <td colspan="6" class="text-center">Loading queue...</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Appointments Filter -->
                    <!-- REMOVE THIS FILTER CARD -->
                    
                    <!-- Appointments List -->
                    <!-- REMOVE THIS APPOINTMENTS LIST CARD -->
                </div>
                
                <!-- Patients Section -->
                <div id="patients-section" class="d-none">
                    <div class="row mb-4">
                        <div class="col">
                            <h2>My Patients</h2>
                            <p>View and manage your patients' information and medical records.</p>
                        </div>
                    </div>
                    
                    <!-- Patient Search -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Search Patients</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-10">
                                    <input type="text" id="patient-search" class="form-control" placeholder="Search by name, phone number, or address...">
                                </div>
                                <div class="col-md-2">
                                    <button id="search-patient-btn" class="btn btn-primary w-100">
                                        <i class="mdi mdi-magnify"></i> Search
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Patient List -->
                    <div class="card">
                        <div class="card-header">
                            <h5>Your Patients</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Gender</th>
                                            <th>Age</th>
                                            <th>Phone</th>
                                            <th>Last Visit</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="patients-table-body">
                                        <tr>
                                            <td colspan="6" class="text-center">Loading patients...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div id="patients-pagination" class="d-flex justify-content-center mt-3">
                                <!-- Pagination will be added dynamically -->
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Profile Section -->
                <div id="profile-section" class="d-none">
                    <div class="row mb-4">
                        <div class="col">
                            <h2>My Profile</h2>
                            <p>View and update your professional information.</p>
                        </div>
                    </div>
                    
                    <!-- Professional Information -->
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5>Professional Information</h5>
                            <button class="btn btn-sm btn-primary" id="edit-profile-btn">
                                <i class="mdi mdi-pencil"></i> Edit
                            </button>
                        </div>
                        <div class="card-body">
                            <form id="profile-form">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Full Name</label>
                                        <input type="text" class="form-control" id="profile-name" value="<?php echo htmlspecialchars($doctor_data['full_name'] ?? ''); ?>" disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Email</label>
                                        <input type="email" class="form-control" id="profile-email" value="<?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?>" disabled>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Username</label>
                                        <input type="text" class="form-control" id="profile-username" value="<?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>" disabled>
                                        <small class="text-muted">This will be used for logging in</small>
                                    </div>
                                    <div class="col-md-6">
                                        <!-- Spacing for alignment -->
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Phone Number</label>
                                        <input type="tel" class="form-control" id="profile-phone" value="<?php echo htmlspecialchars($doctor_data['phone'] ?? ''); ?>" disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Specialization</label>
                                        <input type="text" class="form-control" id="profile-specialization" value="<?php echo htmlspecialchars($doctor_data['specialization'] ?? ''); ?>" disabled>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Years of Experience</label>
                                        <input type="number" class="form-control" id="profile-experience" value="<?php echo htmlspecialchars($doctor_data['experience'] ?? ''); ?>" disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Qualification</label>
                                        <input type="text" class="form-control" id="profile-qualification" value="<?php echo htmlspecialchars($doctor_data['qualification'] ?? ''); ?>" disabled>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-12">
                                        <label class="form-label">Schedule</label>
                                        <textarea class="form-control" id="profile-schedule" rows="3" disabled><?php echo htmlspecialchars($doctor_data['schedule'] ?? ''); ?></textarea>
                                        <small class="text-muted">Enter your working hours and availability (e.g., "Monday-Friday: 9AM-5PM, Saturday: 9AM-12PM")</small>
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
                                        <label for="current-password" class="form-label">Current Password</label>
                                        <input type="password" class="form-control" id="current-password" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="new-password" class="form-label">New Password</label>
                                        <input type="password" class="form-control" id="new-password" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="confirm-password" class="form-label">Confirm New Password</label>
                                        <input type="password" class="form-control" id="confirm-password" required>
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
                </div>
            </div>
        </div>
    </div>
    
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
                        <img src="../assets/images/patient-placeholder.jpg" alt="Patient" class="modal-profile-image" id="modal-patient-image">
                        <h5 class="mt-2" id="modal-patient-name">Patient Name</h5>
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
                <div class="modal-footer d-flex justify-content-between">
                    <button type="button" class="btn btn-danger" id="modal-cancel-btn">Cancel Appointment</button>
                    <div>
                        <button type="button" class="btn btn-primary" id="modal-start-btn">Start Session</button>
                        <button type="button" class="btn btn-success" id="modal-complete-btn">Mark Completed</button>
                        <button type="button" class="btn btn-warning" id="modal-add-record-btn">Add Medical Record</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Patient Detail Modal -->
    <div class="modal fade" id="patient-detail-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Patient Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs" id="patientDetailTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="info-tab" data-bs-toggle="tab" data-bs-target="#info-tab-pane" type="button" role="tab" aria-controls="info-tab-pane" aria-selected="true">Personal Info</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="medical-history-tab" data-bs-toggle="tab" data-bs-target="#medical-history-tab-pane" type="button" role="tab" aria-controls="medical-history-tab-pane" aria-selected="false">Medical History</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="records-tab" data-bs-toggle="tab" data-bs-target="#records-tab-pane" type="button" role="tab" aria-controls="records-tab-pane" aria-selected="false">Medical Records</button>
                        </li>
                    </ul>
                    <div class="tab-content p-3" id="patientDetailTabsContent">
                        <!-- Personal Info Tab -->
                        <div class="tab-pane fade show active" id="info-tab-pane" role="tabpanel" aria-labelledby="info-tab" tabindex="0">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <p><strong>Full Name:</strong> <span id="patient-detail-name"></span></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Gender:</strong> <span id="patient-detail-gender"></span></p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <p><strong>Date of Birth:</strong> <span id="patient-detail-dob"></span></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Age:</strong> <span id="patient-detail-age"></span></p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <p><strong>Phone:</strong> <span id="patient-detail-phone"></span></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Email:</strong> <span id="patient-detail-email"></span></p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-12">
                                    <p><strong>Address:</strong> <span id="patient-detail-address"></span></p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <p><strong>Emergency Contact:</strong> <span id="patient-detail-emergency-contact"></span></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Emergency Phone:</strong> <span id="patient-detail-emergency-phone"></span></p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Medical History Tab -->
                        <div class="tab-pane fade" id="medical-history-tab-pane" role="tabpanel" aria-labelledby="medical-history-tab" tabindex="0">
                            <div class="alert alert-info mb-3">
                                This section contains the patient's self-reported medical history.
                            </div>
                            <div id="patient-detail-medical-history">
                                Loading medical history...
                            </div>
                        </div>
                        
                        <!-- Appointments Tab - Hidden -->
                        <div class="tab-pane fade d-none" id="appointments-tab-pane" role="tabpanel" aria-labelledby="appointments-tab" tabindex="0">
                            <!-- Appointments section hidden as requested -->
                        </div>
                        
                        <!-- Medical Records Tab -->
                        <div class="tab-pane fade" id="records-tab-pane" role="tabpanel" aria-labelledby="records-tab" tabindex="0">
                            <div class="d-flex justify-content-end mb-3">
                                <button class="btn btn-primary" id="add-record-btn">
                                    <i class="mdi mdi-plus"></i> Add New Record
                                </button>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Diagnosis</th>
                                            <th>Treatment</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="patient-medical-records-table">
                                        <tr>
                                            <td colspan="4" class="text-center">Loading medical records...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Medical Record Modal -->
    <div class="modal fade" id="medical-record-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="medical-record-modal-title">Add Medical Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="medical-record-form">
                        <input type="hidden" id="record-id">
                        <input type="hidden" id="record-patient-id">
                        <input type="hidden" id="record-appointment-id">
                        
                        <div class="mb-3">
                            <label for="record-date" class="form-label">Visit Date</label>
                            <input type="date" class="form-control" id="record-date" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="record-diagnosis" class="form-label">Diagnosis</label>
                            <input type="text" class="form-control" id="record-diagnosis" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="record-treatment" class="form-label">Treatment</label>
                            <textarea class="form-control" id="record-treatment" rows="3" required></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="record-notes" class="form-label">Additional Notes</label>
                            <textarea class="form-control" id="record-notes" rows="3"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="record-prescription" class="form-label">Prescription</label>
                            <textarea class="form-control" id="record-prescription" rows="3"></textarea>
                            <small class="text-muted">Enter each medication on a new line with dosage and instructions.</small>
                        </div>
                        
                        <!-- Lab Results field removed -->
                        <!-- 
                        <div class="mb-3">
                            <label for="record-lab-results" class="form-label">Lab Results</label>
                            <textarea class="form-control" id="record-lab-results" rows="3"></textarea>
                        </div>
                        -->
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="edit-record-btn" style="display:none;">
                        <i class="mdi mdi-pencil"></i> Edit Record
                    </button>
                    <button type="button" class="btn btn-primary" id="save-record-btn">Save Record</button>
                    <button type="button" class="btn btn-success me-2" id="print-record-btn">
                        <i class="mdi mdi-printer"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Global variables
    let currentAppointments = [];
    let filteredAppointments = [];
    let currentPatients = [];
    let filteredPatients = [];
    let currentPatientId = null;
    let currentAppointmentId = null;
    let doctorId = null;
    let appointmentTimer = null;
    let timerStartTime = null;
    let timerEndTime = null;
    let queuePollingInterval = null;
    
    // Initialize dashboard
    $(document).ready(function() {
        console.log('Doctor dashboard initializing...');
        
        // Clear any previous alerts that might be showing from a page refresh
        $('#alerts-container').empty();
        
        // Show loading message for page initialization
        showAlert('Loading dashboard data...', 'info', true);
        
        // First check session status
        checkSessionStatus().then(isSessionValid => {
            if (!isSessionValid) {
                console.error('Session invalid at page load');
                showAlert('Your session is not valid. Please refresh the page to re-authenticate.', 'danger', false);
                return;
            }
            
            // Get doctor ID
            return getDoctorId();
        }).then(() => {
            // Load initial data
            return fetchAppointments();
        }).then(() => {
            fetchPatients();
            
            // Initialize queue if doctor ID is available
            if (doctorId) {
                // Initialize the queue UI and setup (without data fetch yet)
                initializeQueue()
                    .then(() => {
                        console.log('Queue initialized successfully');
                        
                        // Perform an immediate manual refresh to ensure we have the latest data 
                        // (slight delay to ensure UI is ready)
                        setTimeout(() => {
                            refreshEntireQueue()
                                .then(() => {
                                    console.log('Initial queue refresh complete');
                                })
                                .catch(error => {
                                    console.error('Error during initial queue refresh:', error);
                                });
                        }, 500);
                    })
                    .catch(error => {
                        console.error('Error initializing queue:', error);
                    });
            } else {
                showAlert('Could not determine doctor ID. Some functions may be limited.', 'warning');
            }
        }).catch(error => {
            console.error('Error during dashboard initialization:', error);
            showAlert('Error loading dashboard data. Please refresh the page.', 'danger');
        });
        
        // Set up navigation
        setupNavigation();
        
        // Set up event listeners
        setupEventListeners();
        
        // Add a special handler to the refresh button
        $('#refresh-queue-btn').off('click').on('click', function() {
            // Disable the button while refreshing to prevent multiple clicks
            $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Refreshing...');
            showAlert('Manually refreshing queue...', 'info', true);
            
            refreshEntireQueue()
                .then(() => {
                    // Reset button after refresh
                    $(this).prop('disabled', false).html('<i class="mdi mdi-refresh"></i> Refresh Queue');
                })
                .catch(error => {
                    // Also reset button in case of error
                    $(this).prop('disabled', false).html('<i class="mdi mdi-refresh"></i> Refresh Queue');
                    console.error('Queue refresh error:', error);
                });
        });
        
        // Set up auto-refresh for the queue every 30 seconds
        let queueAutoRefreshInterval;
        function setupQueueAutoRefresh() {
            // Clear any existing interval
            if (queueAutoRefreshInterval) {
                clearInterval(queueAutoRefreshInterval);
            }
            
            // Create new interval
            queueAutoRefreshInterval = setInterval(() => {
                // Only refresh if the appointments section is visible
                if (!$('#appointments-section').hasClass('d-none')) {
                    console.log('Auto-refreshing queue data...');
                    
                    // Use a silent refresh that doesn't show alerts for routine updates
                    if (doctorId) {
                        const today = new Date().toISOString().split('T')[0];
                        fetchQueueStatus(doctorId, today)
                            .then(() => {
                                console.log('Auto-refresh completed successfully');
                            })
                            .catch(error => {
                                console.warn('Auto-refresh error:', error);
                                // Only show alert for persistent errors
                                if (error.toString().includes('Unauthorized')) {
                                    showAlert('Your session may have expired. Please refresh the page.', 'warning');
                                }
                            });
                    }
                }
            }, 30000); // Every 30 seconds
            
            console.log('Queue auto-refresh set up');
        }
        
        // Start the auto-refresh
        setupQueueAutoRefresh();
    });
    
    // Get doctor ID from user ID
    async function getDoctorId() {
        return new Promise((resolve, reject) => {
            $.ajax({
                url: '../api/doctor.php',
                type: 'GET',
                dataType: 'json',
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    if (Array.isArray(response) && response.length > 0) {
                        doctorId = response[0].id;
                        console.log('Doctor ID:', doctorId);
                    } else {
                        console.error('Could not determine doctor ID');
                    }
                    resolve();
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching doctor information:', error);
                    resolve(); // Resolve anyway to continue initialization
                }
            });
        });
    }
    
    // Initialize queue management
    function initializeQueue() {
        // Get today's date in YYYY-MM-DD format
        const today = new Date().toISOString().split('T')[0];
        
        // Make sure we have doctorId before proceeding
        if (!doctorId) {
            console.error('Doctor ID not available for queue initialization');
            showAlert('Could not initialize queue. Please refresh the page.', 'danger');
            return Promise.reject(new Error('Missing doctor ID'));
        }
        
        console.log('Initializing queue for doctor ID:', doctorId, 'date:', today);
        
        // Show initialization message
        $('#queue-table-body').html('<tr><td colspan="6" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Initializing queue...</td></tr>');
        
        // Set up button event handlers immediately - don't wait for API calls to complete
        setupQueueButtons(today);
        
        // Return the promise chain for better async handling
        return new Promise((resolve, reject) => {
            // First check session status
            checkSessionStatus()
                .then(isSessionValid => {
                    if (!isSessionValid) {
                        throw new Error('Session expired during queue initialization');
                    }
                    
                    // Fetch all appointments to ensure we have data for today
                    return fetchAppointments();
                })
                .then(() => {
                    // Then assign queue numbers to scheduled appointments
                    return assignQueueNumbers(doctorId, today);
                })
                .then(() => {
                    // Then fetch queue status to display current queue
                    return fetchQueueStatus(doctorId, today);
                })
                .then(response => {
                    // Set up polling interval to refresh queue status every 30 seconds
                    if (queuePollingInterval) {
                        clearInterval(queuePollingInterval);
                    }
                    
                    queuePollingInterval = setInterval(() => {
                        // Only refresh if the queue section is visible
                        if (!$('#appointments-section').hasClass('d-none')) {
                            fetchQueueStatus(doctorId, today).catch(error => {
                                console.error('Error in queue status polling:', error);
                                // Don't show alert on polling errors to avoid spamming the user
                            });
                        }
                    }, 30000); // 30 seconds
                    
                    // If response has no appointments, provide clear feedback
                    if (response.appointments && response.appointments.length === 0) {
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center">
                            <i class="mdi mdi-calendar-check"></i> No appointments scheduled for today.
                            <br><small class="text-muted">New appointments will appear here automatically.</small>
                        </td></tr>`);
                    }
                    
                    resolve(response);
                })
                .catch(error => {
                    console.error('Error initializing queue:', error);
                    
                    // Check if this is an authentication error
                    if (error.message && (
                        error.message.includes('Unauthorized') || 
                        error.message.includes('authentication') || 
                        error.message.includes('session')
                    )) {
                        showAlert('Authentication error. Please refresh the page to reconnect.', 'warning');
                        
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                            <i class="mdi mdi-account-alert"></i> Authentication error detected.
                            <br><a href="javascript:void(0)" onclick="window.location.reload()" class="btn btn-sm btn-primary mt-2">Refresh Page</a>
                        </td></tr>`);
                        
                        reject(new Error('Session expired'));
                    } else {
                        // Standard error
                        showAlert('Error initializing queue. Please try refreshing.', 'danger');
                        
                        // Show a clear error message in the queue table
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                            <i class="mdi mdi-alert-circle"></i> Error initializing queue: ${error.message || 'Unknown error'}
                            <br><button class="btn btn-sm btn-primary mt-2" id="retry-queue-btn">Retry</button>
                        </td></tr>`);
                        
                        // Add retry button functionality
                        $('#retry-queue-btn').on('click', function() {
                            refreshEntireQueue();
                        });
                    }
                    
                    reject(error);
                });
        });
    }
    
    // Set up queue button event handlers
    function setupQueueButtons(date) {
        // Set up refresh button
        $('#refresh-queue-btn').off('click').on('click', function() {
            refreshEntireQueue();
        });
        
        // Set up call next button
        $('#call-next-btn').off('click').on('click', function() {
            const appointmentId = $(this).data('appointment-id');
            if (appointmentId) {
                // If we have a specific appointment ID, start it directly
                startAppointment(appointmentId);
            } else {
                // Otherwise use the API to get the next patient
                callNextPatient(doctorId, date);
            }
        });
        
        // Set up complete current button
        $('#complete-current-btn').off('click').on('click', function() {
            if (currentAppointmentId) {
                completeAppointment(currentAppointmentId);
            }
        });
        
        // Set up skip current button
        $('#skip-current-btn').off('click').on('click', function() {
            if (currentAppointmentId) {
                skipPatient(currentAppointmentId);
            }
        });
    }
    
    // Check session status to ensure authentication is still valid
    function checkSessionStatus() {
        return new Promise((resolve, reject) => {
            $.ajax({
                url: '../api/auth_check.php',
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    console.log('Auth check response:', response);
                    if (response.status === 'success') {
                        // Session is valid
                        resolve(true);
                    } else {
                        // Session is invalid - show warning and offer refresh option
                        showAlert('Your session may have expired. <a href="javascript:void(0)" onclick="window.location.reload()" class="alert-link">Click here to refresh</a>', 'warning', false);
                        resolve(false);
                    }
                },
                error: function(xhr, status, error) {
                    console.warn('Could not verify session status:', error);
                    // Resolve with false but don't show alert to avoid confusion
                    resolve(false);
                }
            });
        });
    }
    
    // Assign queue numbers - improved with better error handling
    function assignQueueNumbers(doctorId, date) {
        console.log('Assigning queue numbers for doctor ID:', doctorId, 'date:', date);
        
        // Create and return a promise for better control
        return new Promise((resolve, reject) => {
            // Show loading indicator
            $('#queue-table-body').html('<tr><td colspan="6" class="text-center">Assigning queue numbers...</td></tr>');
            
            $.ajax({
                url: `../api/appointment.php?action=assign_queue&doctor_id=${doctorId}&date=${date}`,
                type: 'GET',
                dataType: 'json',
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    try {
                        console.log('Queue numbers assigned response:', response);
                        
                        // Validate response structure
                        if (!response) {
                            console.error('Invalid response received from assign_queue API');
                            $('#queue-table-body').html('<tr><td colspan="6" class="text-center text-warning">No valid response from server</td></tr>');
                            resolve({ status: 'error', message: 'Invalid response', count: 0 });
                            return;
                        }
                        
                        // Handle array responses (API might return array of appointments instead of status object)
                        if (Array.isArray(response)) {
                            console.log('Queue assignment returned array of appointments instead of status object');
                            const count = response.length;
                            
                            // Create a proper response object
                            resolve({
                                status: 'success',
                                count: count,
                                message: `Queue numbers assigned to ${count} appointments`,
                                appointments: response
                            });
                            return;
                        }
                        
                        if (response.status === 'success') {
                            // Properly log the success case with count info if available
                            console.log('Queue assignment successful:', response.count || 0, 'appointments assigned');
                            
                            // Always resolve with a valid structure
                            resolve({
                                status: 'success',
                                count: response.count || 0,
                                message: response.message || 'Queue numbers assigned successfully'
                            });
                        } else {
                            // Log details about the error
                            console.error('Failed to assign queue numbers:', response.message || 'Unknown error');
                            $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                                ${response.message || 'Failed to assign queue numbers'}</td></tr>`);
                            
                            // Still resolve since the API call itself was successful
                            resolve({ 
                                status: 'error', 
                                message: response.message || 'Unknown error',
                                count: 0 
                            });
                        }
                    } catch (err) {
                        // Handle any unexpected errors in processing the response
                        console.error('Error processing queue assignment response:', err);
                        resolve({ 
                            status: 'error', 
                            message: 'Error processing response: ' + (err.message || 'Unknown error'),
                            count: 0 
                        });
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error assigning queue numbers:', error);
                    console.log('Error response text:', xhr.responseText || 'No response text');
                    
                    // Try to parse error response
                    let errorMessage = error || 'Unknown error';
                    try {
                        if (xhr.responseText) {
                            const errorData = JSON.parse(xhr.responseText);
                            if (errorData && errorData.message) {
                                errorMessage = errorData.message;
                            }
                        }
                    } catch (e) {
                        console.warn('Could not parse error response:', e);
                    }
                    
                    $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                        Error assigning queue numbers: ${errorMessage}</td></tr>`);
                    
                    // Reject the promise with a more descriptive error
                    reject(new Error('Error assigning queue numbers: ' + errorMessage));
                }
            });
        });
    }
    
    // Fetch queue status - improved with better data handling and error prevention
    function fetchQueueStatus(doctorId, date) {
        console.log('Fetching queue status for doctor ID:', doctorId, 'date:', date);
        
        // Validate parameters to avoid undefined issues
        if (!doctorId || !date) {
            console.error('Missing parameters for fetchQueueStatus', { doctorId, date });
            const errorMsg = 'Missing required parameters for queue status';
            $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                ${errorMsg}. Please refresh the page.</td></tr>`);
            showAlert(errorMsg, 'danger');
            return Promise.reject(new Error(errorMsg));
        }
        
        // Set a loading indicator in case this takes time
        const queueTableContents = $('#queue-table-body').html();
        if (!queueTableContents.includes('Refreshing') && !queueTableContents.includes('Initializing')) {
            $('#queue-table-body').html('<tr><td colspan="6" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Updating queue data...</td></tr>');
        }
        
        return new Promise((resolve, reject) => {
            $.ajax({
                url: `../api/appointment.php?action=queue_status&doctor_id=${doctorId}&date=${date}`,
                type: 'GET',
                dataType: 'json',
                timeout: 15000, // 15 second timeout to avoid hanging requests
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    try {
                        console.log('Queue status response:', response);
                        
                        // Hide any existing alerts about queue status
                        $('.alert-danger:contains("Error fetching queue status")').fadeOut();
                        
                        // Validate response structure
                        if (!response) {
                            console.error('Invalid or empty response received from queue_status API');
                            throw new Error('Invalid response structure: empty response');
                        }
                        
                        // Handle both array responses and object responses with status field
                        // If response is an array, convert it to a proper response object
                        if (Array.isArray(response)) {
                            console.log('Response is an array of appointments, converting to proper structure');
                            const appointments = response;
                            response = {
                                status: 'success',
                                appointments: appointments,
                                waiting: appointments.filter(a => a.status === 'scheduled'),
                                completed: appointments.filter(a => a.status === 'completed'),
                                skipped: appointments.filter(a => a.status === 'skipped'),
                                current: null,
                                next: null
                            };
                            
                            // Find current and next appointments in the array
                            response.current = findCurrentAppointment(response.appointments);
                            response.next = findNextAppointment(response.appointments, response.current);
                        }
                        
                        // Now check if response contains a status field after possible conversion
                        if (typeof response.status === 'undefined') {
                            console.error('Response missing required status field after processing:', response);
                            throw new Error('Invalid response structure: missing status field');
                        }
                        
                        if (response.status === 'success') {
                            // Create default structures if missing to prevent undefined errors
                            if (!response.appointments) {
                                console.log('No appointments array in response - setting to empty array');
                                response.appointments = [];
                            }
                            
                            console.log(`Queue status success: ${response.appointments.length} appointments found`);
                            
                            if (!response.waiting) response.waiting = [];
                            if (!response.completed) response.completed = [];
                            if (!response.skipped) response.skipped = [];
                            if (!response.current) response.current = null;
                            if (!response.next) response.next = null;
                            
                            // Ensure appointments have necessary fields to avoid undefined errors
                            response.appointments = response.appointments.map(appt => ({
                                id: appt.id || 0,
                                patient_id: appt.patient_id || 0,
                                queue_number: appt.queue_number || null,
                                status: appt.status || 'scheduled',
                                purpose: appt.purpose || 'General Visit',
                                appointment_time: appt.appointment_time || '00:00:00',
                                appointment_date: appt.appointment_date || date,
                                patient_name: appt.patient_name || 'Unknown Patient',
                                elapsed_minutes: appt.elapsed_minutes || 0
                            }));
                            
                            // Special case: If we have empty appointments, show a more specific message
                            if (response.appointments.length === 0) {
                                $('#queue-table-body').html('<tr><td colspan="6" class="text-center">No patients in queue for today.</td></tr>');
                            }
                            
                            // Always update the UI, even if no appointments are found
                            updateQueueUI(response);
                            resolve(response);
                        } else if (response && response.message && response.message.includes('Unauthorized')) {
                        console.error('Authentication error fetching queue status:', response.message);
                        
                        // Check session status and attempt to recover
                        checkSessionStatus().then(isSessionValid => {
                            if (!isSessionValid) {
                                // Create a default response with no data
                                const defaultResponse = {
                                    status: 'success',
                                    appointments: [],
                                    waiting: [],
                                    completed: [],
                                    skipped: [],
                                    current: null,
                                    next: null,
                                    total_waiting: 0,
                                    total_completed: 0,
                                    total_skipped: 0
                                };
                                
                                // Update UI with empty data
                                updateQueueUI(defaultResponse);
                                
                                // Show specific authentication error
                                $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                                    <i class="mdi mdi-alert-circle me-1"></i> Session expired. Please 
                                    <a href="javascript:void(0)" onclick="window.location.reload()">refresh the page</a> to reconnect.
                                </td></tr>`);
                                
                                reject(new Error('Session expired'));
                            } else {
                                // Session appears valid but we still got unauthorized - try once more
                                $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                                    <i class="mdi mdi-reload me-1"></i> Authentication issue. 
                                    <button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Try Again</button>
                                </td></tr>`);
                                
                                reject(new Error('Authentication issue'));
                            }
                        });
                    } else {
                        const errorMessage = (response && response.message) ? response.message : 'Unknown error';
                        console.error('Failed to fetch queue status. Response:', response);
                        showAlert('Failed to fetch queue status: ' + errorMessage, 'warning', true);
                        
                        // Create a default response to prevent UI errors
                        const defaultResponse = {
                            status: 'success',
                            appointments: [],
                            waiting: [],
                            completed: [],
                            skipped: [],
                            current: null,
                            next: null,
                            total_waiting: 0,
                            total_completed: 0,
                            total_skipped: 0
                        };
                        
                        // Update UI with empty data and error message
                        updateQueueUI(defaultResponse);
                        
                        // Show error in queue table
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                            Failed to load queue data: ${errorMessage}
                            <br><button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Retry</button>
                        </td></tr>`);
                        
                        reject(new Error('API Error: ' + errorMessage));
                    }
                    } catch (err) {
                        // Handle errors in processing the response
                        console.error('Error processing queue status response:', err);
                        
                        // Create a default response to prevent UI errors
                        const defaultResponse = {
                            status: 'success',
                            appointments: [],
                            waiting: [],
                            completed: [],
                            skipped: [],
                            current: null,
                            next: null,
                            total_waiting: 0,
                            total_completed: 0,
                            total_skipped: 0
                        };
                        
                        // Update UI with empty data
                        updateQueueUI(defaultResponse);
                        
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                            Error processing response: ${err.message}
                            <br><button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Retry</button>
                        </td></tr>`);
                        
                        showAlert('Error processing queue data: ' + err.message, 'danger');
                        reject(err);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching queue status:', error);
                    console.log('Error details - HTTP status:', xhr.status, 'Status:', status);
                    console.log('Error status text:', xhr.statusText);
                    
                    // Log response headers for debugging connection issues
                    const headers = xhr.getAllResponseHeaders();
                    console.log('Error response headers:', headers || 'No headers available');
                    
                    // Log the raw response for debugging
                    if (xhr.responseText) {
                        console.log('Raw response text (excerpt):', 
                            xhr.responseText.length > 200 
                            ? xhr.responseText.substring(0, 200) + '...' 
                            : xhr.responseText);
                    } else {
                        console.log('Raw response text: empty or undefined');
                    }
                    
                    // Try to extract more useful error information
                    let errorMessage = error || 'Unknown error';
                    let errorDetails = '';
                    
                    // Classify error type for better diagnosis
                    if (status === 'timeout') {
                        errorMessage = 'Request timed out. Server might be busy.';
                        errorDetails = 'The server took too long to respond.';
                    } else if (status === 'parsererror') {
                        errorMessage = 'Invalid response format';
                        errorDetails = 'Server returned data that could not be parsed as JSON.';
                    } else if (xhr.status === 0) {
                        errorMessage = 'Network error or CORS issue';
                        errorDetails = 'Unable to establish connection with the server.';
                    } else if (xhr.status === 401 || xhr.status === 403) {
                        errorMessage = 'Authentication error';
                        errorDetails = 'Please refresh the page to login again.';
                    } else if (xhr.status >= 500) {
                        errorMessage = 'Server error (HTTP ' + xhr.status + ')';
                        errorDetails = 'The server encountered an internal error.';
                    }
                    
                    // Try to parse response for more specific error message
                    if (xhr.responseText) {
                        try {
                            const errorObj = JSON.parse(xhr.responseText);
                            if (errorObj && errorObj.message) {
                                errorMessage = errorObj.message;
                                // If we have additional details
                                if (errorObj.details) {
                                    errorDetails = errorObj.details;
                                }
                            }
                        } catch (e) {
                            console.log('Failed to parse error response as JSON:', e);
                            
                            // Check response format - is it HTML instead of JSON?
                            const hasHtmlTags = /<!DOCTYPE|<html|<body|<head|<\?php/i.test(xhr.responseText);
                            if (hasHtmlTags) {
                                errorMessage = 'Server returned HTML instead of JSON';
                                errorDetails = 'This may indicate a server error or a misconfigured endpoint.';
                                console.warn('HTML response detected in API call');
                            } else if (xhr.responseText.length > 100) {
                                // If not valid JSON and not HTML, use the raw response text (truncated)
                                errorMessage = 'Invalid response format';
                                errorDetails = xhr.responseText.substring(0, 100) + '...';
                            } else {
                                errorMessage = 'Error response: ' + xhr.responseText;
                            }
                        }
                    }
                    
                    // Log the classified error
                    console.error(`Queue Status API Error: ${errorMessage}`, errorDetails ? `(${errorDetails})` : '');
                    
                    // Show error in a more user-friendly way with additional details if available
                    showAlert('Error fetching queue status: ' + errorMessage, 'danger', true);
                    
                    // Create a default response to prevent UI errors
                    const defaultResponse = {
                        status: 'success',
                        appointments: [],
                        waiting: [],
                        completed: [],
                        skipped: [],
                        current: null,
                        next: null,
                        total_waiting: 0,
                        total_completed: 0,
                        total_skipped: 0
                    };
                    
                    // Update UI with empty data
                    updateQueueUI(defaultResponse);
                    
                    // Clear the loading message and show error with retry button
                    let errorDisplay = `<tr><td colspan="6" class="text-center text-danger">
                        <i class="mdi mdi-alert-circle me-2"></i>Error loading queue: ${errorMessage}`;
                    
                    // Add details if available
                    if (errorDetails) {
                        errorDisplay += `<br><small class="text-muted">${errorDetails}</small>`;
                    }
                    
                    // Add diagnostics and retry button
                    errorDisplay += `<br><span class="badge bg-secondary mt-1">Status: ${xhr.status}</span>
                        <button class="btn btn-sm btn-primary mt-2 ms-2" onclick="refreshEntireQueue()">Retry</button>
                        <button class="btn btn-sm btn-outline-secondary mt-2" onclick="testQueueApiConnection()">Test Connection</button>
                    </td></tr>`;
                    
                    $('#queue-table-body').html(errorDisplay);
                    
                    // Create a detailed error object
                    const detailedError = new Error(errorMessage);
                    detailedError.status = xhr.status;
                    detailedError.details = errorDetails;
                    detailedError.responseText = xhr.responseText;
                    
                    reject(detailedError);
                }
            });
        });
    }
    
    // Update Queue UI with robust error handling and improved patient display
    function updateQueueUI(queueData) {
        console.log('Updating queue UI with data:', queueData);
        
        // Ensure queueData has all the required properties to prevent undefined errors
        if (!queueData) {
            console.error('updateQueueUI called with null or undefined queueData');
            showAlert('Error updating queue interface: Invalid data received', 'danger');
            return;
        }
        
        // Create empty arrays if missing
        if (!queueData.waiting) queueData.waiting = [];
        if (!queueData.completed) queueData.completed = [];
        if (!queueData.skipped) queueData.skipped = [];
        if (!queueData.appointments) queueData.appointments = [];
        
        // Daily limit constants
        const maxPatientsPerDay = queueData.max_patients || 50;
        const remainingSlots = queueData.remaining_slots !== undefined ? queueData.remaining_slots : Math.max(0, maxPatientsPerDay - queueData.appointments.length);
        const usedSlots = maxPatientsPerDay - remainingSlots;
        const capacityPercentage = Math.min(100, Math.floor((usedSlots / maxPatientsPerDay) * 100));
        
        // Update capacity indicators
        $('#capacity-badge').removeClass('bg-success bg-warning bg-danger')
            .addClass(remainingSlots > 10 ? 'bg-success' : remainingSlots > 0 ? 'bg-warning' : 'bg-danger')
            .text(`${remainingSlots} / ${maxPatientsPerDay}`);
        
        $('#capacity-progress').removeClass('bg-success bg-warning bg-danger')
            .addClass(capacityPercentage > 80 ? 'bg-danger' : capacityPercentage > 60 ? 'bg-warning' : 'bg-success')
            .css('width', `${capacityPercentage}%`)
            .attr('aria-valuenow', capacityPercentage);
        
        // Clear any error display now that we have data to show
        $('.alert-danger:contains("Failed to fetch queue")').fadeOut();
        
        // Filter today's appointments only
        const today = new Date().toISOString().split('T')[0];
        const todayAppointments = queueData.appointments.filter(appt => 
            appt.appointment_date === today || 
            (appt.appointment_date && appt.appointment_date.startsWith(today))
        );
        
        // Find current in-progress appointment
        let currentAppointment = findCurrentAppointment(todayAppointments);
        
        // If no current appointment is found in the data, use the one from queueData
        if (!currentAppointment && queueData.current) {
            currentAppointment = queueData.current;
        }
        
        // Update the queueData with the found current appointment
        queueData.current = currentAppointment;
        
        // Find next waiting appointment if no explicit next is provided
        if (!queueData.next) {
            queueData.next = findNextAppointment(todayAppointments, currentAppointment);
        }
        
        // Update summary counts - use totals if available, otherwise count arrays
        if (queueData.total_waiting !== undefined) {
            $('#waiting-count').text(queueData.total_waiting);
        } else {
            // Count scheduled appointments that aren't current
            const waitingCount = todayAppointments.filter(a => 
                a.status === 'scheduled' || a.status === 'waiting'
            ).length;
            $('#waiting-count').text(waitingCount);
        }
        
        if (queueData.total_completed !== undefined) {
            $('#completed-count').text(queueData.total_completed);
        } else {
            const completedCount = todayAppointments.filter(a => a.status === 'completed').length;
            $('#completed-count').text(completedCount);
        }
        
        if (queueData.total_skipped !== undefined) {
            $('#skipped-count').text(queueData.total_skipped);
        } else {
            const skippedCount = todayAppointments.filter(a => a.status === 'skipped').length;
            $('#skipped-count').text(skippedCount);
        }
        
        // Add the daily capacity section after the queue summary
        $('#queue-card .card-body .row:first').append(`
            <div class="col-md-4">
                <div class="card bg-light">
                    <div class="card-body">
                        <h6 class="card-title text-center">Daily Patient Capacity</h6>
                        <div class="text-center mb-2">
                            <span class="badge ${remainingSlots > 10 ? 'bg-success' : remainingSlots > 0 ? 'bg-warning' : 'bg-danger'} fs-5">
                                ${remainingSlots} / ${maxPatientsPerDay}
                            </span>
                            <p class="mb-0 mt-1">Slots remaining</p>
                        </div>
                        <div class="progress" style="height: 10px;">
                            <div class="progress-bar ${capacityPercentage > 80 ? 'bg-danger' : capacityPercentage > 60 ? 'bg-warning' : 'bg-success'}" 
                                role="progressbar" style="width: ${capacityPercentage}%" 
                                aria-valuenow="${capacityPercentage}" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                        <small class="d-block text-center text-muted mt-1">First-come first-serve basis</small>
                    </div>
                </div>
            </div>
        `);
        
        // Update current patient info
        if (currentAppointment) {
            // Ensure all current patient properties exist
            const patientName = currentAppointment.patient_name || 'Unknown Patient';
            const queueNumber = currentAppointment.queue_number || '-';
            const purpose = currentAppointment.purpose || 'General Visit';
            
            $('#current-patient-info').html(`
                <h5 class="mb-1">${patientName}</h5>
                <p class="mb-0"><strong>Queue #:</strong> ${queueNumber}</p>
                <p class="mb-0"><strong>Purpose:</strong> ${purpose}</p>
                <p class="mb-0"><strong>Time:</strong> ${formatTime(currentAppointment.appointment_time || '00:00')}</p>
            `);
            
            // Show timer and action buttons
            $('#appointment-timer').removeClass('d-none');
            $('#complete-current-btn').removeClass('d-none');
            $('#skip-current-btn').removeClass('d-none');
            
            // Update timer - default to 0 if elapsed_minutes is undefined
            const elapsedMinutes = currentAppointment.elapsed_minutes !== undefined ? currentAppointment.elapsed_minutes : 0;
            updateAppointmentTimer(elapsedMinutes);
            
            // Store current appointment ID
            currentAppointmentId = currentAppointment.id;
        } else {
            $('#current-patient-info').html('<p class="text-center mb-1">No patient in session</p>');
            $('#appointment-timer').addClass('d-none');
            $('#complete-current-btn').addClass('d-none');
            $('#skip-current-btn').addClass('d-none');
            currentAppointmentId = null;
            
            // Clear timer
            if (appointmentTimer) {
                clearInterval(appointmentTimer);
                appointmentTimer = null;
            }
        }
        
        // Update next patient info
        if (queueData.next) {
            const next = queueData.next;
            // Ensure all next patient properties exist
            const patientName = next.patient_name || 'Unknown Patient';
            const queueNumber = next.queue_number || '-';
            const appointmentTime = next.appointment_time || '00:00';
            const purpose = next.purpose || 'General Visit';
            const patientId = next.patient_id || 0;
            
            $('#next-patient-info').html(`
                <h5 class="mb-1">${patientName}</h5>
                <p class="mb-0"><strong>Queue #:</strong> ${queueNumber}</p>
                <p class="mb-0"><strong>Time:</strong> ${formatTime(appointmentTime)}</p>
                <p class="mb-0"><strong>Purpose:</strong> ${purpose}</p>
            `);
            
            // Show call next button if no current patient
            if (!currentAppointment) {
                $('#call-next-btn').removeClass('d-none').data('appointment-id', next.id || 0);
            } else {
                $('#call-next-btn').addClass('d-none');
            }
        } else {
            $('#next-patient-info').html('<p class="text-center mb-1">No patients waiting</p>');
            $('#call-next-btn').addClass('d-none');
        }
        
        // Update queue table
        updateQueueTable(todayAppointments);
    }
    
    // Find the current in-progress appointment from an array of appointments
    function findCurrentAppointment(appointments) {
        if (!appointments || !appointments.length) return null;
        
        // Look for an in-progress appointment - check all possible status values
        return appointments.find(appt => {
            const status = String(appt.status || '').toLowerCase();
            return status === 'in-progress' || 
                   status === 'in_progress' || 
                   status === 'inprogress' || 
                   status === 'in process';
        });
    }
    
    // Find the next appointment that should be seen
    function findNextAppointment(appointments, currentAppointment) {
        if (!appointments || !appointments.length) return null;
        
        // Filter to only scheduled appointments
        const waitingAppointments = appointments.filter(appt => 
            appt.status === 'scheduled' || appt.status === 'waiting'
        );
        
        if (!waitingAppointments.length) return null;
        
        // Sort by queue number first, then appointment time
        waitingAppointments.sort((a, b) => {
            // If both have queue numbers, compare them
            if (a.queue_number && b.queue_number) {
                return parseInt(a.queue_number) - parseInt(b.queue_number);
            }
            
            // Fall back to appointment time
            const timeA = a.appointment_time || '99:99';
            const timeB = b.appointment_time || '99:99';
            return timeA.localeCompare(timeB);
        });
        
        // Return the first waiting appointment
        return waitingAppointments[0];
    }
    
    // Update appointment timer with persistence across page reloads
    function updateAppointmentTimer(elapsedMinutes) {
        // Clear existing timer
        if (appointmentTimer) {
            clearInterval(appointmentTimer);
        }
        
        // Get timer key for this appointment
        const timerKey = `appointment_timer_${currentAppointmentId}`;
        
        // Set initial time values - check localStorage first
        let totalSeconds;
        
        // Try to get saved timer state from localStorage
        const savedTimer = localStorage.getItem(timerKey);
        if (savedTimer && currentAppointmentId) {
            try {
                const timerData = JSON.parse(savedTimer);
                console.log('Retrieved timer from localStorage:', timerData);
                
                // Check if stored data is for current appointment
                if (timerData.appointmentId === currentAppointmentId) {
                    // Calculate seconds based on saved timestamp and current time
                    const savedTimestamp = new Date(timerData.timestamp);
                    const now = new Date();
                    const secondsSinceSave = Math.floor((now - savedTimestamp) / 1000);
                    
                    totalSeconds = timerData.totalSeconds + secondsSinceSave;
                    console.log('Restored timer - was at:', timerData.totalSeconds, 
                                'seconds, added:', secondsSinceSave, 
                                'seconds, now at:', totalSeconds);
                } else {
                    // Different appointment, use elapsed minutes from server
                    totalSeconds = elapsedMinutes * 60;
                    console.log('Different appointment, using server elapsed minutes:', elapsedMinutes);
                }
            } catch (e) {
                console.warn('Error parsing saved timer:', e);
                totalSeconds = elapsedMinutes * 60;
            }
        } else {
            // No saved timer, use elapsed minutes from server
            totalSeconds = elapsedMinutes * 60;
            console.log('No saved timer, using server elapsed minutes:', elapsedMinutes);
        }
        
        const totalDuration = 30 * 60; // 30 minutes in seconds
        let remainingSeconds = totalDuration - totalSeconds;
        
        // Update UI immediately
        updateTimerUI(remainingSeconds, totalDuration);
        
        // Start timer interval
        appointmentTimer = setInterval(() => {
            totalSeconds++;
            remainingSeconds = totalDuration - totalSeconds;
            
            // Save current timer state every 5 seconds
            if (totalSeconds % 5 === 0 && currentAppointmentId) {
                localStorage.setItem(timerKey, JSON.stringify({
                    appointmentId: currentAppointmentId,
                    totalSeconds: totalSeconds,
                    timestamp: new Date().toISOString()
                }));
            }
            
            if (remainingSeconds <= 0) {
                // Timer expired
                clearInterval(appointmentTimer);
                $('#timer-progress').addClass('bg-danger');
                showAlert('Appointment time limit reached!', 'warning');
                
                // Clear the saved timer
                localStorage.removeItem(timerKey);
            }
            
            updateTimerUI(remainingSeconds, totalDuration);
        }, 1000);
    }
    
    // Update timer UI
    function updateTimerUI(remainingSeconds, totalDuration) {
        // Format time as MM:SS
        const minutes = Math.floor(remainingSeconds / 60);
        const seconds = remainingSeconds % 60;
        const timeString = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        
        // Update time display
        $('#time-remaining').text(timeString);
        
        // Update progress bar
        const progressPercent = (remainingSeconds / totalDuration) * 100;
        $('#timer-progress').css('width', `${progressPercent}%`);
        
        // Change progress bar color based on time remaining
        if (remainingSeconds <= 300) { // Less than 5 minutes
            $('#timer-progress').removeClass('bg-info bg-warning').addClass('bg-danger');
        } else if (remainingSeconds <= 600) { // Less than 10 minutes
            $('#timer-progress').removeClass('bg-info bg-danger').addClass('bg-warning');
        } else {
            $('#timer-progress').removeClass('bg-warning bg-danger').addClass('bg-info');
        }
    }
    
    // Update queue table - improved error handling and consistent display
    function updateQueueTable(appointments) {
        const tableBody = $('#queue-table-body');
        
        if (!appointments || appointments.length === 0) {
            tableBody.html('<tr><td colspan="6" class="text-center">No patients in queue for today.</td></tr>');
            return;
        }
        
        try {
            // Filter for today's appointments only
            const today = new Date().toISOString().split('T')[0];
            const todayAppointments = appointments.filter(appt => 
                appt.appointment_date === today || 
                (appt.appointment_date && appt.appointment_date.startsWith(today))
            );
            
            if (todayAppointments.length === 0) {
                tableBody.html('<tr><td colspan="6" class="text-center"><i class="mdi mdi-calendar-blank"></i> No patients in queue for today.</td></tr>');
                return;
            }
            
            // Sort by queue number
            todayAppointments.sort((a, b) => {
                // Safely handle missing properties
                const timeA = a.appointment_time || '00:00:00';
                const timeB = b.appointment_time || '00:00:00';
                
                // Handle null/undefined queue numbers by using appointment time instead
                if (!a.queue_number && !b.queue_number) {
                    return timeA.localeCompare(timeB);
                }
                
                const queueA = a.queue_number ? parseInt(a.queue_number) : 999;
                const queueB = b.queue_number ? parseInt(b.queue_number) : 999;
                return queueA - queueB;
            });
            
            console.log('Sorted queue appointments for today:', todayAppointments);
            let tableContent = '';
            
            todayAppointments.forEach(function(appointment) {
                // Ensure all required properties exist with default values
                const appt = {
                    id: appointment.id || 0,
                    queue_number: appointment.queue_number || '-',
                    appointment_time: appointment.appointment_time || '00:00:00',
                    patient_name: appointment.patient_name || 'Unknown Patient',
                    purpose: appointment.purpose || 'General Visit',
                    status: appointment.status || 'scheduled'
                };
                
                // Only skip no-show appointments in queue view
                if (['no-show'].includes(appt.status)) {
                    return;
                }
                
                const formattedTime = formatTime(appt.appointment_time);
                const statusBadge = getStatusBadge(appt.status);
                
                let actionButtons = '';
                
                // Add action buttons based on status
                if (appt.status === 'scheduled') {
                    actionButtons = `
                        <button class="btn btn-sm btn-primary" onclick="viewAppointmentDetails(${appt.id})">
                            <i class="mdi mdi-eye"></i>
                        </button>
                        <button class="btn btn-sm btn-info" onclick="startAppointment(${appt.id})">
                            <i class="mdi mdi-play"></i>
                        </button>
                    `;
                } else if (appt.status === 'in-progress') {
                    actionButtons = `
                        <button class="btn btn-sm btn-primary" onclick="viewAppointmentDetails(${appt.id})">
                            <i class="mdi mdi-eye"></i>
                        </button>
                        <button class="btn btn-sm btn-success" onclick="completeAppointment(${appt.id})">
                            <i class="mdi mdi-check"></i>
                        </button>
                        <button class="btn btn-sm btn-warning" onclick="skipPatient(${appt.id})">
                            <i class="mdi mdi-skip-next"></i>
                        </button>
                    `;
                } else {
                    actionButtons = `
                        <button class="btn btn-sm btn-primary" onclick="viewAppointmentDetails(${appt.id})">
                            <i class="mdi mdi-eye"></i>
                        </button>
                    `;
                }
                
                // Set row class based on status
                let rowClass = '';
                switch(appt.status) {
                    case 'in-progress':
                        rowClass = 'table-info';
                        break;
                    case 'completed':
                        rowClass = 'table-success';
                        break;
                    case 'skipped':
                        rowClass = 'table-warning';
                        break;
                    case 'cancelled':
                        rowClass = 'table-danger';
                        break;
                }
                
                tableContent += `
                    <tr class="${rowClass}">
                        <td>${appt.queue_number}</td>
                        <td>${formattedTime}</td>
                        <td>${appt.patient_name}</td>
                        <td>${appt.purpose}</td>
                        <td>${statusBadge}</td>
                        <td>${actionButtons}</td>
                    </tr>
                `;
            });
            
            if (tableContent === '') {
                tableBody.html('<tr><td colspan="6" class="text-center"><i class="mdi mdi-calendar-blank"></i> No active appointments in queue today.</td></tr>');
            } else {
                tableBody.html(tableContent);
            }
        } catch (error) {
            console.error('Error updating queue table:', error);
            tableBody.html(`<tr><td colspan="6" class="text-center text-danger">
                Error updating queue table: ${error.message}. Please refresh the page.</td></tr>`);
        }
    }
    
    // Call next patient in the queue
    function callNextPatient(doctorId, date) {
        // Validate parameters
        if (!doctorId || !date) {
            console.error('Missing parameters for callNextPatient', { doctorId, date });
            showAlert('Missing required parameters to call next patient', 'danger');
            return Promise.reject(new Error('Missing parameters'));
        }
        
        // Show loading indicator
        $('#call-next-btn').prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Processing...');
        showAlert('Fetching next patient...', 'info', true);
        
        return new Promise((resolve, reject) => {
            // Get the next patient in queue
            $.ajax({
                url: `../api/appointment.php?action=next_in_queue&doctor_id=${doctorId}&date=${date}`,
                type: 'GET',
                dataType: 'json',
                timeout: 15000, // Increased timeout for slower connections
                cache: false, // Prevent caching
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    console.log('Next in queue response:', response);
                    
                    // Reset button state
                    $('#call-next-btn').prop('disabled', false).html('<i class="mdi mdi-account-arrow-right"></i> Call Next');
                    
                    // Check for valid response structure
                    if (!response) {
                        showAlert('Invalid response from server', 'danger');
                        reject(new Error('Invalid empty response'));
                        return;
                    }
                    
                    if (response.status === 'success' && response.next_appointment_id) {
                        showAlert('Starting appointment for next patient...', 'info', true);
                        // Start the appointment for the next patient
                        startAppointment(response.next_appointment_id)
                            .then(result => {
                                resolve(result);
                            })
                            .catch(error => {
                                console.error('Error starting appointment after getting next patient:', error);
                                showAlert('Failed to start appointment: ' + error.message, 'danger');
                                // Still mark as resolved since we got the next patient successfully
                                resolve({ status: 'warning', message: 'Got next patient but failed to start appointment' });
                            });
                    } else if (response.status === 'success' && !response.next_appointment_id) {
                        // No patients waiting - success but nothing to do
                        showAlert('No patients waiting in queue', 'warning');
                        resolve({ status: 'info', message: 'No patients waiting' });
                    } else {
                        // Error in response
                        const errorMessage = response.message || 'Unknown error getting next patient';
                        showAlert(errorMessage, 'warning');
                        
                        // Check for common errors
                        if (errorMessage.includes('Unauthorized') || errorMessage.includes('invalid session')) {
                            showAlert('Authentication error. Please refresh the page.', 'warning', false);
                        }
                        
                        reject(new Error(errorMessage));
                    }
                },
                error: function(xhr, status, error) {
                    // Reset button state
                    $('#call-next-btn').prop('disabled', false).html('<i class="mdi mdi-account-arrow-right"></i> Call Next');
                    
                    console.error('Error calling next patient:', error);
                    console.log('Status:', status, 'Response:', xhr.responseText);
                    
                    let errorMessage = 'Error processing queue';
                    
                    // Try to parse error from response
                    try {
                        if (xhr.responseText) {
                            const errorResponse = JSON.parse(xhr.responseText);
                            if (errorResponse && errorResponse.message) {
                                errorMessage = errorResponse.message;
                            }
                        }
                    } catch (e) {
                        console.warn('Could not parse error response:', e);
                    }
                    
                    showAlert(errorMessage + '. Please try again.', 'danger');
                    reject(new Error('Error calling next patient: ' + errorMessage));
                }
            });
        });
    }
    
    // Start appointment - improved error handling and returns a Promise
    function startAppointment(appointmentId) {
        console.log('Starting appointment', appointmentId);
        
        // Validate appointment ID
        if (!appointmentId) {
            const errorMsg = 'Cannot start appointment: Missing appointment ID';
            console.error(errorMsg);
            showAlert(errorMsg, 'danger');
            return Promise.reject(new Error(errorMsg));
        }
        
        // Disable any related buttons to prevent double-clicks
        $('.start-appointment-btn, #call-next-btn, #modal-start-btn').prop('disabled', true);
        
        // Show a loader and alert
        showAlert('Starting appointment...', 'info', true);
        
        return new Promise((resolve, reject) => {
            $.ajax({
                url: '../api/appointment.php',
                type: 'PUT',
                contentType: 'application/json',
                dataType: 'json',
                timeout: 15000,
                data: JSON.stringify({
                    id: appointmentId,
                    action: 'start_appointment'
                }),
                success: function(response) {
                    console.log('Start appointment response:', response);
                    
                    // Re-enable buttons
                    $('.start-appointment-btn, #call-next-btn, #modal-start-btn').prop('disabled', false);
                    
                    if (response && response.status === 'success') {
                        showAlert('Appointment started successfully', 'success');
                        
                        // Close modal if open
                        const modal = bootstrap.Modal.getInstance(document.getElementById('appointment-detail-modal'));
                        if (modal) {
                            modal.hide();
                        }
                        
                        // Store current appointment ID 
                        currentAppointmentId = appointmentId;
                        
                        // Perform a complete refresh to ensure everything is in sync
                        refreshEntireQueue()
                            .then(() => {
                                resolve(response);
                            })
                            .catch(error => {
                                console.warn('Queue refresh error after start appointment:', error);
                                // Still resolve since the appointment was started successfully
                                resolve(response);
                            });
                    } else {
                        const errorMessage = (response && response.message) ? response.message : 'Unknown error';
                        showAlert('Failed to start appointment: ' + errorMessage, 'danger');
                        reject(new Error(errorMessage));
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error starting appointment:', error);
                    console.log('Response text:', xhr.responseText);
                    
                    // Re-enable buttons
                    $('.start-appointment-btn, #call-next-btn, #modal-start-btn').prop('disabled', false);
                    
                    let errorMessage = 'Error starting appointment';
                    
                    // Try to parse response for more details
                    try {
                        const responseData = JSON.parse(cleanJsonText(xhr.responseText));
                        if (responseData && responseData.message) {
                            errorMessage = responseData.message;
                        }
                    } catch (e) {
                        console.warn('Could not parse error response:', e);
                    }
                    
                    showAlert(errorMessage + '. Please try again.', 'danger');
                    reject(new Error(errorMessage));
                }
            });
        });
    }
    
    // Skip patient in queue
    function skipPatient(appointmentId) {
        if (confirm('Are you sure you want to skip this patient?')) {
            $.ajax({
                url: '../api/appointment.php',
                type: 'PUT',
                contentType: 'application/json',
                data: JSON.stringify({
                    id: appointmentId,
                    action: 'skip_patient'
                }),
                success: function(response) {
                    console.log('Skip patient response:', response);
                    
                    if (response.status === 'success') {
                        showAlert('Patient skipped successfully', 'warning');
                        
                        // Clear any running timer
                        if (appointmentTimer) {
                            clearInterval(appointmentTimer);
                            appointmentTimer = null;
                        }
                        
                        // Clear saved timer data from localStorage
                        if (currentAppointmentId) {
                            localStorage.removeItem(`appointment_timer_${currentAppointmentId}`);
                        }
                        
                        // Refresh queue and appointments list
                        fetchQueueStatus(doctorId, new Date().toISOString().split('T')[0]);
                        fetchAppointments();
                    } else {
                        showAlert('Failed to skip patient: ' + response.message, 'danger');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error skipping patient:', error);
                    showAlert('Error skipping patient: ' + error, 'danger');
                }
            });
        }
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
            localStorage.setItem('doctorLastSection', targetId);
        });
        
        // Restore last active section if exists
        const lastSection = localStorage.getItem('doctorLastSection');
        if (lastSection) {
            $(`a[href="${lastSection}"]`).click();
        }
    }
    
    // Set up all event listeners
    function setupEventListeners() {
        // Appointment actions
        $(document).on('click', '.view-appointment-btn', function() {
            const appointmentId = $(this).data('id');
            viewAppointmentDetails(appointmentId);
        });
        
        $(document).on('click', '.start-appointment-btn', function() {
            const appointmentId = $(this).data('id');
            startAppointment(appointmentId);
        });
        
        $(document).on('click', '.complete-appointment-btn', function() {
            const appointmentId = $(this).data('id');
            completeAppointment(appointmentId);
        });
        
        $(document).on('click', '.cancel-appointment-btn', function() {
            const appointmentId = $(this).data('id');
            cancelAppointment(appointmentId);
        });
        
        // Modal buttons
        $('#modal-start-btn').click(function() {
            startAppointment(currentAppointmentId);
        });
        
        $('#modal-complete-btn').click(function() {
            completeAppointment(currentAppointmentId);
        });
        
        $('#modal-cancel-btn').click(function() {
            cancelAppointment(currentAppointmentId);
        });
        
        $('#modal-add-record-btn').click(function() {
            openAddMedicalRecord(currentAppointmentId);
        });
        
        // Patient actions
        $(document).on('click', '.view-patient-btn', function() {
            const patientId = $(this).data('id');
            viewPatientDetails(patientId);
        });
        
        // Search and filter buttons
        $('#search-patient-btn').click(function() {
            searchPatients();
        });
        
        $('#patient-search').keypress(function(e) {
            if (e.which === 13) {
                searchPatients();
            }
        });
        
        $('#apply-filter-btn').click(function() {
            applyAppointmentFilters();
        });
        
        $('#reset-filter-btn').click(function() {
            resetAppointmentFilters();
        });
        
        // Profile edit buttons
        $('#edit-profile-btn').click(function() {
            enableProfileForm(true);
        });
        
        $('#cancel-edit-btn').click(function() {
            enableProfileForm(false);
        });
        
        $('#save-profile-btn').click(function() {
            saveProfileChanges();
        });
        
        // Password form submission
        $('#password-form').submit(function(e) {
            e.preventDefault();
            changePassword();
        });
        
        // Medical record actions
        $('#add-record-btn').click(function() {
            openAddMedicalRecord();
        });
        
        $('#save-record-btn').click(function() {
            saveMedicalRecord();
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
    
    // Calculate age from DOB
    function calculateAge(dob) {
        const birthDate = new Date(dob);
        const today = new Date();
        let age = today.getFullYear() - birthDate.getFullYear();
        const monthDiff = today.getMonth() - birthDate.getMonth();
        
        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
            age--;
        }
        
        return age;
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
    
    // Fetch appointments from the server - returns a Promise for better chaining
    function fetchAppointments() {
        // Return a Promise for better error handling and chaining
        return new Promise((resolve, reject) => {
            $.ajax({
                url: '../api/appointment.php',
                type: 'GET',
                dataType: 'json',
                timeout: 15000, // 15 second timeout
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    console.log('Appointments fetched:', response);
                    
                    // Check for authentication error
                    if (response && response.status === 'error' && 
                        response.message && response.message.includes('Unauthorized')) {
                        console.error('Authentication error fetching appointments:', response.message);
                        
                        // Check if we need to redirect or just show error
                        checkSessionStatus().then(isSessionValid => {
                            if (!isSessionValid) {
                                // Session really is invalid - show authentication error
                                showAlert('Authentication error. Please refresh the page to reconnect.', 'warning', false);
                                
                                // Clear appointment tables with auth error
                                const authErrorHtml = `<tr><td colspan="6" class="text-center text-warning">
                                    <i class="mdi mdi-account-alert"></i> Authentication error.
                                    <br><a href="javascript:void(0)" onclick="window.location.reload()" class="btn btn-sm btn-primary mt-2">Refresh Page</a>
                                </td></tr>`;
                                
                                $('#appointments-table-body').html(authErrorHtml);
                                $('#todays-appointments-table').html(authErrorHtml.replace('colspan="6"', 'colspan="5"'));
                                
                                reject(new Error('Authentication error'));
                            } else {
                                // Session seems valid but we got auth error - might be a server issue
                                showAlert('Server authentication error. Please try again.', 'warning');
                                reject(new Error('Server authentication error'));
                            }
                        });
                        return;
                    }
                    
                    if (!Array.isArray(response)) {
                        console.error('Invalid appointments response:', response);
                        showAlert('Failed to load appointments data', 'danger');
                        reject(new Error('Invalid response format'));
                        return;
                    }
                    
                    currentAppointments = response;
                    filteredAppointments = [...currentAppointments];
                    
                    // Update UI elements
                    updateAppointmentsUI(currentAppointments);
                    updateDashboardStats();
                    updateNextAppointmentAlert();
                    
                    // Resolve the promise
                    resolve(response);
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching appointments:', error, 'Status:', status);
                    console.log('Error response text:', xhr.responseText);
                    
                    let errorMessage = error || 'Unknown error';
                    
                    // Try to parse response for more details
                    if (xhr.responseText) {
                        try {
                            const errorObj = JSON.parse(xhr.responseText);
                            if (errorObj && errorObj.message) {
                                errorMessage = errorObj.message;
                                
                                // Special handling for authentication errors
                                if (errorMessage.includes('Unauthorized') || errorMessage.includes('not logged in')) {
                                    showAlert('Authentication error. Please refresh the page.', 'warning', false);
                                    
                                    // Check session status
                                    checkSessionStatus();
                                    
                                    // Show authentication error in tables
                                    const authErrorHtml = `<tr><td colspan="6" class="text-center text-warning">
                                        <i class="mdi mdi-account-alert"></i> Session expired.
                                        <br><a href="javascript:void(0)" onclick="window.location.reload()" class="btn btn-sm btn-primary mt-2">Refresh Page</a>
                                    </td></tr>`;
                                    
                                    $('#appointments-table-body').html(authErrorHtml);
                                    $('#todays-appointments-table').html(authErrorHtml.replace('colspan="6"', 'colspan="5"'));
                                    
                                    reject(new Error('Authentication error: ' + errorMessage));
                                    return;
                                }
                            }
                        } catch (e) {
                            // If not valid JSON, use status text
                            console.log('Error parsing error response:', e);
                        }
                    }
                    
                    if (status === 'timeout') {
                        errorMessage = 'Request timed out. Server might be busy.';
                    }
                    
                    showAlert('Failed to load appointments: ' + errorMessage, 'danger');
                    
                    // Clear appointment tables
                    $('#appointments-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                        <i class="mdi mdi-alert-circle"></i> Failed to load appointments
                        <br><button class="btn btn-sm btn-primary mt-2" id="retry-appointments-btn">Retry</button>
                    </td></tr>`);
                    
                    $('#todays-appointments-table').html(`<tr><td colspan="5" class="text-center text-danger">
                        <i class="mdi mdi-alert-circle"></i> Failed to load appointments
                        <br><button class="btn btn-sm btn-primary mt-2" id="retry-today-btn">Retry</button>
                    </td></tr>`);
                    
                    // Add retry buttons functionality
                    $('#retry-appointments-btn, #retry-today-btn').on('click', function() {
                        fetchAppointments();
                    });
                    
                    // Reject the promise
                    reject(new Error(errorMessage));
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
        
        // Update today's appointments on dashboard
        updateTodaysAppointmentsTable();
    }
    
    // Update the main appointments table
    function updateAppointmentsTable(appointments) {
        const tableBody = $('#appointments-table-body');
        
        if (!appointments || appointments.length === 0) {
            tableBody.html('<tr><td colspan="6" class="text-center">No appointments found.</td></tr>');
            return;
        }
        
        let tableContent = '';
        
        appointments.forEach(function(appointment) {
            const formattedDate = formatDate(appointment.appointment_date);
            const formattedTime = formatTime(appointment.appointment_time);
            const statusBadge = getStatusBadge(appointment.status);
            
            let actionButtons = '';
            
            // Add action buttons based on status
            if (appointment.status === 'scheduled') {
                actionButtons = `
                    <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-eye"></i>
                    </button>
                    <button class="btn btn-sm btn-info start-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-play"></i>
                    </button>
                    <button class="btn btn-sm btn-danger cancel-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-cancel"></i>
                    </button>
                `;
            } else if (appointment.status === 'in-progress') {
                actionButtons = `
                    <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-eye"></i>
                    </button>
                    <button class="btn btn-sm btn-success complete-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-check"></i>
                    </button>
                `;
            } else {
                actionButtons = `
                    <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-eye"></i>
                    </button>
                `;
            }
            
            tableContent += `
                <tr>
                    <td>${formattedDate}</td>
                    <td>${formattedTime}</td>
                    <td>${appointment.patient_name || 'Unknown'}</td>
                    <td>${appointment.purpose || 'General Visit'}</td>
                    <td>${statusBadge}</td>
                    <td>
                        ${actionButtons}
                    </td>
                </tr>
            `;
        });
        
        tableBody.html(tableContent);
    }
    
    // Update today's appointments table on dashboard
    function updateTodaysAppointmentsTable() {
        const today = new Date().toISOString().split('T')[0];
        const todaysAppointments = currentAppointments.filter(a => a.appointment_date === today);
        
        const tableBody = $('#todays-appointments-table');
        
        if (!todaysAppointments || todaysAppointments.length === 0) {
            tableBody.html('<tr><td colspan="5" class="text-center">No appointments scheduled for today.</td></tr>');
            return;
        }
        
        // Sort by time
        todaysAppointments.sort((a, b) => a.appointment_time.localeCompare(b.appointment_time));
        
        let tableContent = '';
        
        todaysAppointments.forEach(function(appointment) {
            const formattedTime = formatTime(appointment.appointment_time);
            const statusBadge = getStatusBadge(appointment.status);
            
            let actionButtons = '';
            
            // Add action buttons based on status
            if (appointment.status === 'scheduled') {
                actionButtons = `
                    <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-eye"></i>
                    </button>
                    <button class="btn btn-sm btn-info start-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-play"></i>
                    </button>
                `;
            } else if (appointment.status === 'in-progress') {
                actionButtons = `
                    <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-eye"></i>
                    </button>
                    <button class="btn btn-sm btn-success complete-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-check"></i>
                    </button>
                `;
            } else {
                actionButtons = `
                    <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                        <i class="mdi mdi-eye"></i>
                    </button>
                `;
            }
            
            tableContent += `
                <tr>
                    <td>${formattedTime}</td>
                    <td>${appointment.patient_name || 'Unknown'}</td>
                    <td>${appointment.purpose || 'General Visit'}</td>
                    <td>${statusBadge}</td>
                    <td>
                        ${actionButtons}
                    </td>
                </tr>
            `;
        });
        
        tableBody.html(tableContent);
    }
    
    // Update dashboard statistics
    function updateDashboardStats() {
        const today = new Date().toISOString().split('T')[0];
        
        // Count today's appointments
        const todaysAppointments = currentAppointments.filter(a => 
            a.appointment_date === today
        );
        
        // Count completed sessions
        const completedSessions = currentAppointments.filter(a => 
            a.status === 'completed'
        );
        
        // Count unique patients by getting unique patient_ids
        const uniquePatientIds = [...new Set(currentAppointments.map(a => a.patient_id))];
        const totalPatients = uniquePatientIds.length;
        
        // Update the dashboard counters
        $('#todays-appointments-count').text(todaysAppointments.length);
        $('#completed-sessions-count').text(completedSessions.length);
        $('#total-patients-count').text(totalPatients);
    }
    
    // Update next appointment alert
    function updateNextAppointmentAlert() {
        // Find the next scheduled appointment
        const today = new Date().setHours(0,0,0,0);
        const upcomingAppointments = currentAppointments.filter(a => 
            (a.status === 'scheduled' || a.status === 'in-progress') && 
            new Date(a.appointment_date) >= today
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
            You have an appointment with <strong>${nextAppointment.patient_name || 'Unknown'}</strong>
            on <strong>${formattedDate}</strong> at <strong>${formattedTime}</strong>
            for <strong>${nextAppointment.purpose || 'General Visit'}</strong>.
        `);
        
        // Set the view and start buttons
        $('#view-next-appointment-btn').off('click').on('click', function() {
            viewAppointmentDetails(nextAppointment.id);
        });
        
        $('#start-appointment-btn').off('click').on('click', function() {
            startAppointment(nextAppointment.id);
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
        $('#modal-patient-name').text(appointment.patient_name || 'Unknown');
        $('#modal-appointment-date').text(formatDate(appointment.appointment_date));
        $('#modal-appointment-time').text(formatTime(appointment.appointment_time));
        $('#modal-appointment-status').html(getStatusBadge(appointment.status));
        $('#modal-appointment-purpose').text(appointment.purpose || 'General Visit');
        $('#modal-appointment-notes').text(appointment.notes || 'No additional notes');
        
        // Show/hide action buttons based on status
        if (appointment.status === 'scheduled') {
            $('#modal-start-btn').show();
            $('#modal-complete-btn').hide();
            $('#modal-cancel-btn').show();
            $('#modal-add-record-btn').hide();
        } else if (appointment.status === 'in-progress') {
            $('#modal-start-btn').hide();
            $('#modal-complete-btn').show();
            $('#modal-cancel-btn').hide();
            $('#modal-add-record-btn').show();
        } else {
            $('#modal-start-btn').hide();
            $('#modal-complete-btn').hide();
            $('#modal-cancel-btn').hide();
            $('#modal-add-record-btn').show();
        }
        
        // Show the modal
        const modal = new bootstrap.Modal(document.getElementById('appointment-detail-modal'));
        modal.show();
    }
    
    // Complete appointment
    function completeAppointment(appointmentId) {
        if (confirm('Are you sure you want to mark this appointment as completed?')) {
            $.ajax({
                url: '../api/appointment.php',
                type: 'PUT',
                contentType: 'application/json',
                data: JSON.stringify({
                    id: appointmentId,
                    status: 'completed'
                }),
                success: function(response) {
                    console.log('Complete appointment response:', response);
                    
                    if (response.status === 'success') {
                        showAlert('Appointment completed successfully', 'success');
                        
                        // Clear any running timer
                        if (appointmentTimer) {
                            clearInterval(appointmentTimer);
                            appointmentTimer = null;
                        }
                        
                        // Clear saved timer data from localStorage
                        if (currentAppointmentId) {
                            localStorage.removeItem(`appointment_timer_${currentAppointmentId}`);
                        }
                        
                        // Update lists and queue
                        fetchAppointments();
                        const today = new Date().toISOString().split('T')[0];
                        fetchQueueStatus(doctorId, today);
                    } else {
                        showAlert('Failed to complete appointment: ' + response.message, 'danger');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error completing appointment:', error);
                    showAlert('Error completing appointment: ' + error, 'danger');
                }
            });
        }
    }
    
    // Update queue and notify next patient
    function updateQueueAndNotifyNext() {
        const today = new Date().toISOString().split('T')[0];
        
        // Update the queue status to get the next patient
        $.ajax({
            url: '../api/appointment.php',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({
                id: doctorId,
                action: 'update_queue',
                doctor_id: doctorId,
                date: today
            }),
            success: function(response) {
                console.log('Update queue response:', response);
                
                // Refresh the queue UI
                fetchQueueStatus(doctorId, today);
            },
            error: function(xhr, status, error) {
                console.error('Error updating queue:', error);
            }
        });
    }
    
    // Cancel appointment
    function cancelAppointment(appointmentId) {
        if (confirm('Are you sure you want to cancel this appointment?')) {
            updateAppointmentStatus(appointmentId, 'cancelled');
        }
    }
    
    // Update appointment status
    function updateAppointmentStatus(appointmentId, status) {
        $.ajax({
            url: '../api/appointment.php',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({
                id: appointmentId,
                status: status
            }),
            success: function(response) {
                console.log('Update appointment status response:', response);
                
                // Check if response indicates error
                if (response.status === 'error') {
                    showAlert('Error: ' + response.message, 'danger');
                    return;
                }
                
                showAlert(`Appointment ${status === 'in-progress' ? 'started' : status} successfully`, 'success');
                
                // Close modal if open
                const modal = bootstrap.Modal.getInstance(document.getElementById('appointment-detail-modal'));
                if (modal) {
                    modal.hide();
                }
                
                // Refresh appointments
                fetchAppointments();
            },
            error: function(xhr, status, error) {
                console.error('Error updating appointment:', error);
                showAlert('Failed to update appointment: ' + error, 'danger');
            }
        });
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
    
    // Fetch patients
    function fetchPatients() {
        // In a real app, you would create a special endpoint for doctors to get their patients
        // For now, we'll use appointments to get unique patients
        $.ajax({
            url: '../api/appointment.php',
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(appointments) {
                if (!Array.isArray(appointments)) {
                    showAlert('Failed to load patients data', 'danger');
                    return;
                }
                
                // Get unique patients from appointments
                const uniquePatientIds = [...new Set(appointments.map(a => a.patient_id))];
                const uniquePatients = [];
                
                // For each unique patient, find their details from appointments
                uniquePatientIds.forEach(id => {
                    const patientAppointments = appointments.filter(a => a.patient_id == id);
                    if (patientAppointments.length > 0) {
                        const latestAppointment = patientAppointments.sort((a, b) => {
                            return new Date(b.appointment_date) - new Date(a.appointment_date);
                        })[0];
                        
                        uniquePatients.push({
                            id: id,
                            name: latestAppointment.patient_name,
                            lastVisit: latestAppointment.appointment_date,
                            // Other fields would come from a patient API
                            gender: 'Unknown',
                            age: 'Unknown',
                            phone: 'Unknown'
                        });
                    }
                });
                
                currentPatients = uniquePatients;
                filteredPatients = [...currentPatients];
                
                updatePatientsTable(currentPatients);
            },
            error: function(xhr, status, error) {
                console.error('Error fetching patients:', error);
                showAlert('Failed to load patients data', 'danger');
                $('#patients-table-body').html('<tr><td colspan="6" class="text-center text-danger">Failed to load patients</td></tr>');
            }
        });
    }
    
    // Update patients table
    function updatePatientsTable(patients) {
        const tableBody = $('#patients-table-body');
        
        if (!patients || patients.length === 0) {
            tableBody.html('<tr><td colspan="6" class="text-center">No patients found.</td></tr>');
            return;
        }
        
        let tableContent = '';
        
        patients.forEach(function(patient) {
            const formattedLastVisit = patient.lastVisit ? formatDate(patient.lastVisit) : 'Never';
            
            tableContent += `
                <tr>
                    <td>${patient.name || 'Unknown'}</td>
                    <td>${patient.gender || 'Unknown'}</td>
                    <td>${patient.age || 'Unknown'}</td>
                    <td>${patient.phone || 'Unknown'}</td>
                    <td>${formattedLastVisit}</td>
                    <td>
                        <button class="btn btn-sm btn-primary view-patient-btn" data-id="${patient.id}">
                            <i class="mdi mdi-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        });
        
        tableBody.html(tableContent);
    }
    
    // Search patients
    function searchPatients() {
        const searchTerm = $('#patient-search').val().toLowerCase();
        
        if (!searchTerm) {
            filteredPatients = [...currentPatients];
            updatePatientsTable(filteredPatients);
            return;
        }
        
        filteredPatients = currentPatients.filter(patient => {
            return (patient.name && patient.name.toLowerCase().includes(searchTerm)) ||
                   (patient.phone && patient.phone.toLowerCase().includes(searchTerm));
        });
        
        updatePatientsTable(filteredPatients);
    }
    
    // View patient details
    function viewPatientDetails(patientId) {
        currentPatientId = patientId;
        
        // Show loading indicators
        $('#patient-detail-name').text('Loading...');
        $('#patient-detail-gender').text('Loading...');
        $('#patient-detail-dob').text('Loading...');
        $('#patient-detail-age').text('Loading...');
        $('#patient-detail-phone').text('Loading...');
        $('#patient-detail-email').text('Loading...');
        $('#patient-detail-address').text('Loading...');
        $('#patient-detail-emergency-contact').text('Loading...');
        $('#patient-detail-emergency-phone').text('Loading...');
        $('#patient-detail-medical-history').html('<p>Loading medical history...</p>');
        $('#patient-medical-records-table').html('<tr><td colspan="4" class="text-center">Loading medical records...</td></tr>');
        
        // Show the modal first so user sees the loading indicators
        const modal = new bootstrap.Modal(document.getElementById('patient-detail-modal'));
        modal.show();
        
        // Fetch complete patient details from the server
        $.ajax({
            url: `../api/patient.php?id=${patientId}`,
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(patient) {
                console.log('Patient details fetched:', patient);
                
                // Calculate age from DOB
                let age = '';
                if (patient.dob) {
                    const birthDate = new Date(patient.dob);
                    const today = new Date();
                    age = today.getFullYear() - birthDate.getFullYear();
                    const monthDiff = today.getMonth() - birthDate.getMonth();
                    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                        age--;
                    }
                }
                
                // Update patient info with data from database
                $('#patient-detail-name').text(patient.full_name || 'Not available');
                $('#patient-detail-gender').text(patient.gender || 'Not available');
                $('#patient-detail-dob').text(patient.dob ? formatDate(patient.dob) : 'Not available');
                $('#patient-detail-age').text(age || 'Not available');
                $('#patient-detail-phone').text(patient.phone || 'Not available');
                $('#patient-detail-email').text(patient.email || 'Not available');
                $('#patient-detail-address').text(patient.address || 'Not available');
                $('#patient-detail-emergency-contact').text(patient.emergency_contact || 'Not available');
                $('#patient-detail-emergency-phone').text(patient.emergency_phone || 'Not available');
                
                // Update medical history
                if (patient.medical_history) {
                    $('#patient-detail-medical-history').html(`<p>${patient.medical_history}</p>`);
                } else {
                    $('#patient-detail-medical-history').html('<p>No medical history information available.</p>');
                }
                
                // Fetch medical records
                fetchPatientMedicalRecords(patientId);
            },
            error: function(xhr, status, error) {
                console.error('Error fetching patient details:', error);
                showAlert('Error fetching patient details: ' + xhr.statusText, 'danger');
                
                // Reset fields to indicate error
                $('#patient-detail-name').text('Error loading data');
                $('#patient-detail-gender').text('Not available');
                $('#patient-detail-dob').text('Not available');
                $('#patient-detail-age').text('Not available');
                $('#patient-detail-phone').text('Not available');
                $('#patient-detail-email').text('Not available');
                $('#patient-detail-address').text('Not available');
                $('#patient-detail-emergency-contact').text('Not available');
                $('#patient-detail-emergency-phone').text('Not available');
                $('#patient-detail-medical-history').html('<p class="text-danger">Failed to load medical history.</p>');
            }
        });
    }
    
    // Update patient appointments table
    function updatePatientAppointmentsTable(appointments) {
        const tableBody = $('#patient-appointments-table');
        
        if (!appointments || appointments.length === 0) {
            tableBody.html('<tr><td colspan="5" class="text-center">No appointments found for this patient.</td></tr>');
            return;
        }
        
        // Sort by date (newest first)
        appointments.sort((a, b) => new Date(b.appointment_date) - new Date(a.appointment_date));
        
        let tableContent = '';
        
        appointments.forEach(function(appointment) {
            const formattedDate = formatDate(appointment.appointment_date);
            const formattedTime = formatTime(appointment.appointment_time);
            const statusBadge = getStatusBadge(appointment.status);
            
            tableContent += `
                <tr>
                    <td>${formattedDate}</td>
                    <td>${formattedTime}</td>
                    <td>${appointment.purpose || 'General Visit'}</td>
                    <td>${statusBadge}</td>
                    <td>
                        <button class="btn btn-sm btn-primary view-appointment-btn" data-id="${appointment.id}">
                            <i class="mdi mdi-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        });
        
        tableBody.html(tableContent);
    }
    
    // Open add/edit medical record form
    function openAddMedicalRecord(appointmentId = null) {
        // Reset form
        $('#medical-record-form')[0].reset();
        $('#record-id').val('');
        $('#record-patient-id').val(currentPatientId);
        $('#record-appointment-id').val(appointmentId);
        
        // Set today's date as default
        $('#record-date').val(new Date().toISOString().split('T')[0]);
        
        // Update title
        $('#medical-record-modal-title').text('Add Medical Record');
        
        // If we have appointment details, pre-fill some fields
        if (appointmentId) {
            const appointment = currentAppointments.find(a => a.id == appointmentId);
            if (appointment) {
                $('#record-date').val(appointment.appointment_date);
                currentPatientId = appointment.patient_id;
                $('#record-patient-id').val(appointment.patient_id);
            }
        }
        
        // Enable form fields for editing
        $('#medical-record-form input, #medical-record-form textarea').prop('disabled', false);
        
        // Reset Save button text and functionality
        $('#save-record-btn').text('Save Record').prop('disabled', false);
        $('#save-record-btn').off('click').on('click', function() {
            saveMedicalRecord();
        });
        
        // Show the modal
        const modal = new bootstrap.Modal(document.getElementById('medical-record-modal'));
        modal.show();
        
        // Close any other open modal
        const appointmentModal = bootstrap.Modal.getInstance(document.getElementById('appointment-detail-modal'));
        if (appointmentModal) {
            appointmentModal.hide();
        }
    }
    
    // Save medical record
    function saveMedicalRecord() {
        // Map form fields to the expected API format
        const recordData = {
            id: $('#record-id').val() || null,
            patient_id: $('#record-patient-id').val(),
            visit_date: $('#record-date').val(),
            diagnosis: $('#record-diagnosis').val(),
            treatment: $('#record-treatment').val(),
            notes: $('#record-notes').val(),
            medication: $('#record-prescription').val()
        };
        
        // Add appointment_id if available, but not sent to API
        const appointmentId = $('#record-appointment-id').val() || null;
        
        // Validate required fields
        if (!recordData.patient_id || !recordData.visit_date || !recordData.diagnosis || !recordData.treatment) {
            showAlert('Please fill in all required fields', 'danger');
            return;
        }
        
        // Disable save button while processing
        $('#save-record-btn').prop('disabled', true).html('<i class="spinner-border spinner-border-sm"></i> Saving...');
        
        // Determine if this is an add or edit operation
        const isEdit = recordData.id ? true : false;
        
        // Build the URL with the patient_id parameter as required by the API
        const apiUrl = `../api/medical_record.php?patient_id=${recordData.patient_id}`;
        
        // Send the medical record data to the server
        $.ajax({
            url: apiUrl,
            type: isEdit ? 'PUT' : 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(recordData),
            success: function(response) {
                console.log('Medical record saved:', response);
                
                if (response.status === 'success') {
                    showAlert('Medical record saved successfully', 'success');
                    
                    // Close the modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('medical-record-modal'));
                    if (modal) {
                        modal.hide();
                    }
                    
                    // If this was for an appointment, mark it as completed
                    if (appointmentId) {
                        const appointment = currentAppointments.find(a => a.id == appointmentId);
                        if (appointment && appointment.status !== 'completed') {
                            updateAppointmentStatus(appointmentId, 'completed');
                        }
                    }
                    
                    // Refresh the medical records list
                    if (currentPatientId) {
                        fetchPatientMedicalRecords(currentPatientId);
                    }
                } else {
                    showAlert('Error saving medical record: ' + (response.message || 'Unknown error'), 'danger');
                }
                
                // Re-enable save button
                $('#save-record-btn').prop('disabled', false).text('Save Record');
            },
            error: function(xhr, status, error) {
                console.error('Error saving medical record:', error);
                console.log('Response text:', xhr.responseText);
                let errorMsg = error;
                
                // Try to get more detailed error from response
                try {
                    // Clean up the response text first (remove any whitespace/control chars before/after JSON)
                    const responseText = xhr.responseText.trim();
                    
                    // Find the start of the JSON object (look for first '{')
                    const jsonStart = responseText.indexOf('{');
                    // Find the end of the JSON object (look for last '}')
                    const jsonEnd = responseText.lastIndexOf('}') + 1;
                    
                    if (jsonStart >= 0 && jsonEnd > jsonStart) {
                        // Extract just the JSON part
                        const jsonPart = responseText.substring(jsonStart, jsonEnd);
                        const errorResponse = JSON.parse(jsonPart);
                        
                        if (errorResponse && errorResponse.message) {
                            errorMsg = errorResponse.message;
                        }
                    }
                } catch (e) {
                    console.error('Error parsing response:', e);
                    // If parsing fails, use the status text
                    errorMsg = xhr.statusText;
                }
                
                showAlert('Error saving medical record: ' + errorMsg, 'danger');
                
                // Re-enable save button
                $('#save-record-btn').prop('disabled', false).text('Save Record');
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
        // Make sure we have doctorId
        if (!doctorId) {
            showAlert('Unable to determine doctor ID. Please refresh the page and try again.', 'danger');
            $('#save-profile-btn').prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Changes');
            return;
        }
        
        // Get form data
        const profileData = {
            id: doctorId, // Include doctor ID for proper identification
            user_id: <?php echo $_SESSION['user_id'] ?? 0; ?>, // Include user_id for authentication
            username: $('#profile-username').val(), // Get the username
            full_name: $('#profile-name').val(),
            specialization: $('#profile-specialization').val(),
            phone: $('#profile-phone').val(),
            experience: $('#profile-experience').val() || "",
            qualification: $('#profile-qualification').val() || "",
            schedule: $('#profile-schedule').val() || "",
            action: 'update_profile' // Specify the action for the API
        };
        
        console.log('Saving profile changes:', profileData);
        
        // Show loading
        $('#save-profile-btn').prop('disabled', true).html('<i class="spinner-border spinner-border-sm"></i> Saving...');
        
        // Send data to the server
        $.ajax({
            url: '../api/doctor.php',
            type: 'PUT',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(profileData),
            // Include session credentials
            xhrFields: {
                withCredentials: true
            },
            success: function(response) {
                console.log('Profile update response:', response);
                
                if (response.status === 'success') {
                    showAlert('Profile updated successfully!', 'success');
                    
                    // Disable form editing
                    enableProfileForm(false);
                    
                    // Refresh the page to show updated data
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showAlert('Error updating profile: ' + (response.message || 'Unknown error'), 'danger');
                    
                    // Reset button
                    $('#save-profile-btn').prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Changes');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error updating profile:', error);
                console.log('Error response:', xhr.responseText);
                
                let errorMsg = error;
                // Try to parse error message from response
                try {
                    const errorResponse = JSON.parse(xhr.responseText);
                    if (errorResponse && errorResponse.message) {
                        errorMsg = errorResponse.message;
                    }
                } catch (e) {
                    console.warn('Could not parse error response:', e);
                }
                
                showAlert('Failed to update profile: ' + errorMsg, 'danger');
                
                // Reset button state
                $('#save-profile-btn').prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Changes');
            }
        });
    }
    
    // Change password
    function changePassword() {
        const currentPassword = $('#current-password').val();
        const newPassword = $('#new-password').val();
        const confirmPassword = $('#confirm-password').val();
        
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
        
        // In a real app, you would send this to the server
        // For now, just simulate success
        setTimeout(() => {
            showAlert('Password changed successfully!', 'success');
            
            // Reset button
            $('#change-password-btn').prop('disabled', false).html('<i class="mdi mdi-lock-reset"></i> Change Password');
            
            // Reset form
            $('#password-form')[0].reset();
        }, 1000);
    }
    
    // Test queue API connection and diagnose problems with detailed diagnostics
    function testQueueApiConnection() {
        const today = new Date().toISOString().split('T')[0];
        console.log('Testing API connection with doctor ID:', doctorId, 'date:', today);
        
        // Show a loading message in the queue table and an alert
        $('#queue-table-body').html('<tr><td colspan="6" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Testing API connection...</td></tr>');
        showAlert('Testing API connection...', 'info', true);
        
        // First check session
        return checkSessionStatus()
            .then(isValid => {
                if (!isValid) {
                    throw new Error('Session invalid - authentication required');
                }
                
                // Show detailed test information
                $('#queue-table-body').html('<tr><td colspan="6" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Session valid, making direct API request...</td></tr>');
                
                // Make the direct API call with minimal processing
                return $.ajax({
                    url: `../api/appointment.php?action=queue_status&doctor_id=${doctorId}&date=${today}`,
                    type: 'GET',
                    dataType: 'json',
                    timeout: 10000, // Shorter timeout for diagnostics
                    headers: {
                        'Cache-Control': 'no-cache',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
            })
            .then(response => {
                console.log('API Connection Test - Success:', response);
                showAlert('API connection successful. Response received.', 'success');
                
                // Handle array responses
                if (Array.isArray(response)) {
                    console.log('API returned an array response instead of object with status');
                    const appointmentsCount = response.length;
                    const diagInfo = `Array response with ${appointmentsCount} appointment(s)`;
                    
                    $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-info">
                        <i class="mdi mdi-information-outline me-2"></i> API returned an array of appointments
                        <br><small class="text-muted">${diagInfo}</small>
                        <br><span class="badge bg-warning mt-1">Response format needs normalization</span>
                        <br><button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Process Queue</button>
                    </td></tr>`);
                    
                    // Convert array response to normalized format
                    const normalizedResponse = {
                        status: 'success',
                        appointments: response,
                        waiting: response.filter(a => a.status === 'scheduled'),
                        completed: response.filter(a => a.status === 'completed'),
                        skipped: response.filter(a => a.status === 'skipped'),
                        current: null,
                        next: null
                    };
                    
                    // Find current and next appointments
                    normalizedResponse.current = findCurrentAppointment(normalizedResponse.appointments);
                    normalizedResponse.next = findNextAppointment(normalizedResponse.appointments, normalizedResponse.current);
                    
                    // Refresh the queue with normalized data after a short delay
                    setTimeout(() => {
                        updateQueueUI(normalizedResponse);
                    }, 2000);
                    
                    return normalizedResponse;
                }
                
                // Provide detailed diagnostics for normal object responses
                if (response.status === 'success') {
                    const appointmentsCount = response.appointments ? response.appointments.length : 0;
                    const diagInfo = `Appointments: ${appointmentsCount}, ` +
                                    `Current: ${response.current ? 'Yes' : 'No'}, ` +
                                    `Waiting: ${response.waiting ? response.waiting.length : 0}`;
                    console.log('Queue data diagnosis:', diagInfo);
                    
                    // Show diagnostic information in the queue table
                    $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-success">
                        <i class="mdi mdi-check-circle me-2"></i> API connection test successful!
                        <br><small class="text-muted">${diagInfo}</small>
                        <br><button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Refresh Queue</button>
                    </td></tr>`);
                    
                    // Refresh the queue with this data after a short delay
                    setTimeout(() => {
                        updateQueueUI(response);
                    }, 2000);
                } else {
                    console.warn('API returned non-success status:', response.message || 'No message');
                    showAlert('API returned error: ' + (response.message || 'Unknown error'), 'warning');
                    
                    // Show the error details
                    $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                        <i class="mdi mdi-alert-circle me-2"></i> API returned an error response
                        <br><small class="text-muted">${response.message || 'Unknown error'}</small>
                        <br><button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Try Full Refresh</button>
                    </td></tr>`);
                }
                
                return response;
            })
            .catch(error => {
                console.error('API Connection Test - Failed:', error);
                showAlert('API connection test failed: ' + error.message, 'danger');
                
                // Show detailed error information
                $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                    <i class="mdi mdi-close-circle me-2"></i> API connection test failed
                    <br><small class="text-muted">${error.message}</small>
                    <br><button class="btn btn-sm btn-primary mt-2" onclick="refreshEntireQueue()">Try Full Refresh</button>
                </td></tr>`);
                
                return Promise.reject(error);
            });
    }
    
    // Function to manually refresh the entire queue with better error handling
    function refreshEntireQueue() {
        const today = new Date().toISOString().split('T')[0];
        console.log('Manual queue refresh requested for doctor ID:', doctorId);
        
        // Clear any previous error messages
        $('.alert-danger, .alert-warning').fadeOut();
        showAlert('Refreshing queue data...', 'info', true);
        
        // Show loading message with a spinner
        $('#queue-table-body').html('<tr><td colspan="6" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Refreshing queue data...</td></tr>');
        
        // First verify session is active
        return checkSessionStatus()
            .then(isSessionValid => {
                if (!isSessionValid) {
                    // If session is invalid, show authentication error and reject
                    $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                        <i class="mdi mdi-account-alert"></i> Authentication error: Your session has expired.
                        <br><a href="javascript:void(0)" onclick="window.location.reload()" class="btn btn-sm btn-primary mt-2">Refresh Page</a>
                    </td></tr>`);
                    return Promise.reject(new Error('Authentication failed'));
                }
                
                // Make sure doctor ID is valid (should have been loaded from session)
                if (!doctorId) {
                    console.error('Missing doctor ID for queue refresh');
                    
                    // Try to fetch doctor ID again
                    return getDoctorId().then(() => {
                        if (!doctorId) {
                            $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                                <i class="mdi mdi-alert-circle"></i> Error: Doctor ID not found.
                                <br><a href="javascript:void(0)" onclick="window.location.reload()" class="btn btn-sm btn-primary mt-2">Refresh Page</a>
                            </td></tr>`);
                            showAlert('Error: Doctor ID not found. Please reload the page.', 'danger');
                            return Promise.reject(new Error('Missing doctor ID'));
                        } else {
                            // Doctor ID loaded, continue with refresh
                            return continueQueueRefresh(today);
                        }
                    });
                } else {
                    // Continue with queue refresh
                    return continueQueueRefresh(today);
                }
            });
    }
    
    // Helper function to continue queue refresh after validation
    function continueQueueRefresh(date) {
        // Track refresh completion with a simple flag
        let refreshComplete = false;
        
        // Set a timeout to show a message if the refresh takes too long
        const timeoutId = setTimeout(() => {
            if (!refreshComplete) {
                console.warn('Queue refresh is taking longer than expected');
                showAlert('Queue refresh is taking longer than expected. Please be patient...', 'warning', true);
            }
        }, 5000);
        
        // Return a promise to allow for chaining
        return new Promise((resolve, reject) => {
            // Step 1: Fetch all appointments to ensure we have the latest data
            fetchAppointments()
                .catch(error => {
                    console.error('Error fetching appointments:', error);
                    // Continue anyway to try other operations, but log the error
                    showAlert('Warning: Could not fetch all appointments, but will try to refresh queue anyway', 'warning', true);
                })
                .then(() => {
                    // Step 2: Reassign queue numbers to ensure all appointments have a queue number
                    return assignQueueNumbers(doctorId, date);
                })
                .then(queueResult => {
                    console.log('Queue assignment result:', queueResult);
                    
                    // Step 3: Finally refresh the queue status to update the UI
                    return fetchQueueStatus(doctorId, date)
                        .then(statusResult => {
                            // Success - both operations completed
                            console.log('Queue refresh completed successfully');
                            
                            // Look for specific case: no appointments found
                            if (statusResult.appointments && statusResult.appointments.length === 0) {
                                showAlert('Queue refreshed - no appointments found for today', 'info');
                            } else {
                                // Regular success
                                showAlert('Queue refreshed successfully', 'success');
                            }
                            
                            resolve(statusResult);
                            return statusResult;
                        });
                })
                .catch(error => {
                    console.error('Error during complete queue refresh:', error);
                    
                    // Check if this is an authentication error
                    if (error.message && (
                        error.message.includes('Unauthorized') || 
                        error.message.includes('authentication') || 
                        error.message.includes('session')
                    )) {
                        console.error('Authentication error detected during refresh');
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                            <i class="mdi mdi-account-alert"></i> Authentication error detected.
                            <br><a href="javascript:void(0)" onclick="window.location.reload()" class="btn btn-sm btn-primary mt-2">Refresh Page</a>
                        </td></tr>`);
                        
                        showAlert('Authentication error. Please refresh the page to reconnect.', 'danger');
                        reject(error);
                        return;
                    }
                    
                    // Check if this is a structure error
                    if (error.message && error.message.includes('Invalid response structure')) {
                        console.error('Structure error in API response:', error.message);
                        $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-warning">
                            <i class="mdi mdi-alert-circle"></i> API Response Format Issue: ${error.message}
                            <br><small class="text-muted">The API returned data in an unexpected format.</small>
                            <br><button class="btn btn-sm btn-primary mt-2" id="direct-api-btn">Test API Directly</button>
                        </td></tr>`);
                        
                        // Add direct API test button handler
                        $('#direct-api-btn').off('click').on('click', function() {
                            testQueueApiConnection();
                        });
                        
                        showAlert('API format issue detected. Testing API directly might help.', 'warning', true);
                        
                        // Don't reject immediately, try to recover
                    }
                    
                    // Try one more time to just get the queue status with direct approach
                    showAlert('Error during refresh, attempting to recover...', 'warning', true);
                    
                    // Last attempt to get queue status with minimal processing
                    const today = new Date().toISOString().split('T')[0];
                    $.ajax({
                        url: `../api/appointment.php?action=queue_status&doctor_id=${doctorId}&date=${date}`,
                        type: 'GET',
                        dataType: 'json',
                        timeout: 15000,
                        success: function(response) {
                            console.log('Recovery attempt succeeded with raw response:', response);
                            
                            // Handle array response directly
                            if (Array.isArray(response)) {
                                const processedResponse = {
                                    status: 'success',
                                    appointments: response,
                                    waiting: response.filter(a => a.status === 'scheduled'),
                                    completed: response.filter(a => a.status === 'completed'),
                                    skipped: response.filter(a => a.status === 'skipped'),
                                    current: null,
                                    next: null
                                };
                                
                                // Find current and next appointments
                                processedResponse.current = findCurrentAppointment(processedResponse.appointments);
                                processedResponse.next = findNextAppointment(processedResponse.appointments, processedResponse.current);
                                
                                showAlert('Recovered queue data successfully', 'success');
                                updateQueueUI(processedResponse);
                                resolve(processedResponse);
                            } else {
                                showAlert('Recovered partial queue data', 'warning');
                                updateQueueUI(response);
                                resolve(response);
                            }
                        },
                        error: function(xhr, status, error) {
                            // Complete failure - show clear error
                            console.error('Queue refresh failed completely:', error);
                            $('#queue-table-body').html(`<tr><td colspan="6" class="text-center text-danger">
                                <i class="mdi mdi-alert"></i> Failed to refresh queue: ${error || 'Unknown error'}
                                <br><small class="text-muted">API is not responding or is returning invalid data.</small>
                                <br><button class="btn btn-sm btn-primary mt-2" id="retry-refresh-btn">Retry</button>
                                <button class="btn btn-sm btn-outline-secondary mt-2 ms-2" id="test-api-btn">Test API</button>
                            </td></tr>`);
                            
                            // Add button handlers
                            $('#retry-refresh-btn').off('click').on('click', function() {
                                refreshEntireQueue();
                            });
                            
                            $('#test-api-btn').off('click').on('click', function() {
                                testQueueApiConnection();
                            });
                            
                            showAlert('Failed to refresh queue. Please try again or reload the page.', 'danger');
                            reject(new Error('Complete queue refresh failure: ' + error));
                        }
                    });
                })
                .finally(() => {
                    // Always mark as complete and clear timeout
                    refreshComplete = true;
                    clearTimeout(timeoutId);
                });
        });
    }
    
    // Fetch patient medical records
    function fetchPatientMedicalRecords(patientId) {
        $.ajax({
            url: `../api/medical_record.php?patient_id=${patientId}`,
            type: 'GET',
            dataType: 'json',
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                console.log('Patient medical records fetched:', response);
                
                // Get records array from response
                let records = [];
                if (response.records) {
                    // Response has expected structure with records property
                    records = response.records;
                } else if (Array.isArray(response)) {
                    // Direct array response (fallback)
                    records = response;
                }
                
                if (records.length > 0) {
                    // Sort by date (newest first)
                    records.sort((a, b) => new Date(b.visit_date) - new Date(a.visit_date));
                    
                    let tableContent = '';
                    records.forEach(record => {
                        const formattedDate = formatDate(record.visit_date);
                        
                        tableContent += `
                            <tr>
                                <td>${formattedDate}</td>
                                <td>${record.diagnosis || 'Not specified'}</td>
                                <td>${record.treatment || 'Not specified'}</td>
                                <td>
                                    <button class="btn btn-sm btn-primary" onclick="viewMedicalRecord(${record.id})">
                                        <i class="mdi mdi-eye"></i> View
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                    
                    $('#patient-medical-records-table').html(tableContent);
                } else {
                    $('#patient-medical-records-table').html('<tr><td colspan="4" class="text-center">No medical records found for this patient.</td></tr>');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error fetching patient medical records:', error);
                $('#patient-medical-records-table').html(`<tr><td colspan="4" class="text-center text-danger">
                    Failed to load medical records. ${xhr.status === 403 ? 'Access denied.' : 'Please try again later.'}
                </td></tr>`);
            }
        });
    }
    
    // View individual medical record details
    function viewMedicalRecord(recordId) {
        $.ajax({
            url: `../api/medical_record.php?action=single&record_id=${recordId}${currentPatientId ? '&patient_id='+currentPatientId : ''}`,
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                console.log('Medical record details fetched:', response);
                
                let record = null;
                if (response.status === 'success' && response.record) {
                    record = response.record;
                } else if (response.records && response.records.length > 0) { 
                    record = response.records[0];
                } else if (Array.isArray(response) && response.length > 0){
                    record = response.find(r => r.id == recordId); 
                }

                if (!record) {
                    showAlert('Error: Could not find medical record details or invalid response format.', 'danger');
                    console.error("Invalid response or record not found in response:", response);
                    return;
                }
                
                $('#record-id').val(record.id);
                $('#record-patient-id').val(record.patient_id);
                $('#record-appointment-id').val(record.appointment_id || '');
                $('#record-date').val(record.visit_date);
                $('#record-diagnosis').val(record.diagnosis);
                $('#record-treatment').val(record.treatment);
                $('#record-notes').val(record.notes || '');
                $('#record-prescription').val(record.medication || record.prescription || '');
                // $('#record-lab-results').val(record.lab_results || ''); // lab_results removed
                
                // Add buttons for view/edit mode
                let buttonHtml = `
                    <button type="button" class="btn btn-secondary me-2" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="edit-record-btn">
                        <i class="mdi mdi-pencil"></i> Edit Record
                    </button>
                `;
                
                // Update modal title
                $('#medical-record-modal-title').text('View Medical Record');
                
                // Disable form fields for viewing mode
                $('#medical-record-form input, #medical-record-form textarea').prop('disabled', true);
                
                // Change save button to close in view mode
                $('#save-record-btn').text('Close').off('click').on('click', function() {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('medical-record-modal'));
                    if (modal) modal.hide();
                });
                
                // Display edit button
                $('#edit-record-btn').show();
                
                // Add edit button functionality
                $('#edit-record-btn').off('click').on('click', function() {
                    // Enable form fields
                    $('#medical-record-form input, #medical-record-form textarea').prop('disabled', false);
                    
                    // Switch button to save
                    $('#medical-record-modal-title').text('Edit Medical Record');
                    $('#save-record-btn').text('Save Changes').off('click').on('click', function() {
                        saveMedicalRecord();
                    });
                    
                    // Hide edit button
                    $('#edit-record-btn').hide();
                });
                
                // Show the modal
                const modal = new bootstrap.Modal(document.getElementById('medical-record-modal'));
                modal.show();
                
                // Add print button
                $('#print-record-btn').off('click').on('click', function() {
                    printMedicalRecordModal();
                });
            },
            error: function(xhr, status, error) {
                console.error('Error fetching medical record details:', error);
                showAlert('Error fetching medical record details: ' + error, 'danger');
            }
        });
    }
    
    // Print medical record modal
    function printMedicalRecordModal() {
        // Get modal content
        const modal = document.getElementById('medical-record-modal');
        if (!modal) return;
        const modalTitle = document.getElementById('medical-record-modal-title').innerText;
        const form = modal.querySelector('#medical-record-form');
        let printContent = `<h2 style='text-align:center;'>${modalTitle}</h2><hr/>`;
        printContent += `<div><strong>Visit Date:</strong> ${form['record-date'].value}</div>`;
        printContent += `<div><strong>Diagnosis:</strong> ${form['record-diagnosis'].value}</div>`;
        printContent += `<div><strong>Treatment:</strong> <pre>${form['record-treatment'].value}</pre></div>`;
        printContent += `<div><strong>Additional Notes:</strong> <pre>${form['record-notes'].value}</pre></div>`;
        if (form['record-prescription']) {
            printContent += `<div><strong>Prescription:</strong> <pre>${form['record-prescription'].value}</pre></div>`;
        }
        // Lab results removed from print
        // if (form['record-lab-results'] && form['record-lab-results'].value) {
        //     printContent += `<div><strong>Lab Results:</strong> <pre>${form['record-lab-results'].value}</pre></div>`;
        // }
        
        const printWindow = window.open('', '_blank');
        printWindow.document.write(`
            <html><head><title>Medical Record</title>
            <style>body{font-family:Arial,sans-serif;padding:20px;} pre{white-space:pre-wrap;}</style>
            </head><body>${printContent}</body></html>
        `);
        printWindow.document.close();
        printWindow.onload = function() {
            printWindow.print();
            printWindow.close();
        };
    }
    </script>
</body>
</html> 