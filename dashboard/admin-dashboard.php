<?php
// Include the configuration file
require_once '../config.php';

// Ensure proper session handling to prevent session dropouts
if (session_status() === PHP_SESSION_NONE) {
    // Ensure secure cookie parameters 
    $cookieParams = session_get_cookie_params();
    // PHP 8.0 doesn't support the SameSite parameter in an array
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
error_log("Admin dashboard access attempt - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    // Log unauthorized access attempt
    error_log("Unauthorized admin dashboard access - Session ID: " . session_id() . ", User ID: " . ($_SESSION['user_id'] ?? 'not set') . ", Role: " . ($_SESSION['role'] ?? 'not set'));
    
    // Redirect to login page if not logged in or not an admin
    header("Location: ../login.php");
    exit();
}

// Get admin info
$admin_username = $_SESSION['username'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - RHU Health System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.2.96/css/materialdesignicons.min.css">
    <style>
        body {
            padding-top: 20px;
            background-color: #f8f9fa;
        }
        .header-logo {
            width: 50px;
            height: 50px;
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
            background-color: #343a40;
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
        .btn-update {
            display: none;
        }
        /* Password toggle styles */
        .input-group-text {
            cursor: pointer;
            background-color: #f8f9fa;
            border-left: none;
        }
        .input-group-text:hover {
            background-color: #e9ecef;
        }
        /* Profile form styling */
        #profileForm .card-header {
            background-color: #f8f9fa;
            border-bottom: 1px solid rgba(0,0,0,.125);
        }
        #profileForm hr {
            margin-top: 0.5rem;
            margin-bottom: 1.5rem;
        }
        .password-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 sidebar">
                <div class="text-center mb-4">
                    <h3>RHU Admin</h3>
                    <p><?php echo $_SESSION['username']; ?></p>
                </div>
                <ul class="nav flex-column">
                    <li class="nav-item">
                        <a class="nav-link active" href="#" onclick="loadDoctors()">
                            <i class="mdi mdi-doctor"></i> Manage Doctors
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" onclick="loadPatients()">
                            <i class="mdi mdi-account-multiple"></i> Manage Patients
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" onclick="loadAppointments()">
                            <i class="mdi mdi-calendar"></i> View Appointments
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" onclick="loadProfile()">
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
                <!-- Header with logos -->
                <div class="dashboard-header">
                    <img src="../logo/rhu_pangantucan_logo.jpg" alt="RHU Logo" class="header-logo">
                    <div class="header-title">
                        <h2>Admin Dashboard</h2>
                    </div>
                    <img src="../logo/Department_of_Health_(DOH)_PHL(1).png" alt="DOH Logo" class="header-logo">
                </div>
                
                <div class="row mb-4">
                    <div class="col">
                        <p>Welcome to the RHU Health System admin dashboard.</p>
                    </div>
                </div>
                
                <!-- Doctors Section -->
                <div id="doctorsSection">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5>Manage Doctors</h5>
                        </div>
                        <div class="card-body">
                            <div id="doctorAlert"></div>
                            
                            <!-- Doctor Form -->
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h6>Add New Doctor</h6>
                                </div>
                                <div class="card-body">
                                    <form id="doctorForm">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="doctorFullName" class="form-label">Full Name</label>
                                                <input type="text" class="form-control" id="doctorFullName" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="doctorEmail" class="form-label">Email</label>
                                                <input type="email" class="form-control" id="doctorEmail" required>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="doctorPassword" class="form-label">Password</label>
                                                <input type="password" class="form-control" id="doctorPassword" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="doctorSpecialization" class="form-label">Specialization</label>
                                                <input type="text" class="form-control" id="doctorSpecialization" required>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="doctorPhone" class="form-label">Phone</label>
                                                <input type="text" class="form-control" id="doctorPhone">
                                            </div>
                                        </div>
                                        <div class="d-flex">
                                            <button type="button" id="addDoctorBtn" class="btn btn-primary" onclick="addDoctor()">Add Doctor</button>
                                            <button type="button" id="updateDoctorBtn" class="btn btn-warning" onclick="updateDoctor()" style="display: none;">Update Doctor</button>
                                            <button type="button" class="btn btn-secondary ms-2" onclick="clearDoctorForm()">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Doctors Table -->
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Specialization</th>
                                            <th>Phone</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="doctorsTableBody">
                                        <tr>
                                            <td colspan="5" class="text-center">Loading doctors...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Patients Section -->
                <div id="patientsSection" style="display: none;">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5>Manage Patients</h5>
                            <div>
                            <button id="testPatientApiBtn" class="btn btn-sm btn-info" onclick="testPatientApi()">
                                <i class="mdi mdi-refresh"></i> Test API Connection
                            </button>
                                <button class="btn btn-success ms-2" onclick="registerWalkIn()">
                                    <i class="mdi mdi-account-plus"></i> Register Walk-in Patient
                            </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div id="patientAlert"></div>
                            
                            <!-- Patient Form -->
                            <div class="card mb-4" style="display: none;">
                                <!-- This section is now hidden by default -->
                                <div class="card-header">
                                    <h6>Add New Patient</h6>
                                </div>
                                <div class="card-body">
                                    <form id="patientForm">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="patientFullName" class="form-label">Full Name</label>
                                                <input type="text" class="form-control" id="patientFullName" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="patientEmail" class="form-label">Email</label>
                                                <input type="email" class="form-control" id="patientEmail" required>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="patientPassword" class="form-label">Password</label>
                                                <input type="password" class="form-control" id="patientPassword" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="patientPhone" class="form-label">Phone</label>
                                                <input type="text" class="form-control" id="patientPhone" required>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="patientDob" class="form-label">Date of Birth</label>
                                                <input type="date" class="form-control" id="patientDob" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="patientGender" class="form-label">Gender</label>
                                                <select class="form-select" id="patientGender" required>
                                                    <option value="">Select Gender</option>
                                                    <option value="male">Male</option>
                                                    <option value="female">Female</option>
                                                    <option value="other">Other</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-12 mb-3">
                                                <label for="patientAddress" class="form-label">Address</label>
                                                <textarea class="form-control" id="patientAddress" rows="2"></textarea>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="patientEmergencyContact" class="form-label">Emergency Contact Name</label>
                                                <input type="text" class="form-control" id="patientEmergencyContact">
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="patientEmergencyPhone" class="form-label">Emergency Contact Phone</label>
                                                <input type="text" class="form-control" id="patientEmergencyPhone">
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-12 mb-3">
                                                <label for="patientMedicalHistory" class="form-label">Medical History</label>
                                                <textarea class="form-control" id="patientMedicalHistory" rows="3"></textarea>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label for="patientPurpose" class="form-label">Appointment Purpose</label>
                                                <select class="form-select" id="patientPurpose">
                                                    <option value="">Select Purpose</option>
                                                    <option value="Consultation">Consultation</option>
                                                    <option value="Check-up">Check-up</option>
                                                    <option value="Follow-up">Follow-up</option>
                                                    <option value="Vaccination">Vaccination</option>
                                                    <option value="Laboratory">Laboratory Test</option>
                                                    <option value="Prescription">Prescription Refill</option>
                                                    <option value="Emergency">Emergency</option>
                                                    <option value="Other">Other</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="patientStatus" class="form-label">Status</label>
                                                <select class="form-select" id="patientStatus">
                                                    <option value="scheduled">Scheduled</option>
                                                    <option value="in-progress">In Progress</option>
                                                    <option value="completed">Completed</option>
                                                    <option value="cancelled">Cancelled</option>
                                                    <option value="no-show">No-show</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="patientAction" class="form-label">Action</label>
                                                <input type="text" class="form-control" id="patientAction" placeholder="e.g., Schedule follow-up">
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label for="appointmentDate" class="form-label">Appointment Date</label>
                                                <input type="date" class="form-control" id="appointmentDate">
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="appointmentTime" class="form-label">Appointment Time</label>
                                                <input type="time" class="form-control" id="appointmentTime">
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="patientDoctor" class="form-label">Assigned Doctor</label>
                                                <select class="form-select" id="patientDoctor">
                                                    <option value="">Select Doctor</option>
                                                    <!-- Will be populated dynamically -->
                                                </select>
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col-12">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" id="isWalkIn">
                                                    <label class="form-check-label" for="isWalkIn">
                                                        This is a walk-in patient (immediate appointment for today)
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex">
                                            <button type="button" id="addPatientBtn" class="btn btn-primary" onclick="addPatient()">Add Patient</button>
                                            <button type="button" id="updatePatientBtn" class="btn btn-warning" onclick="updatePatient()" style="display: none;">Update Patient</button>
                                            <button type="button" class="btn btn-secondary ms-2" onclick="clearPatientForm()">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Patients Table -->
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Phone</th>
                                            <th>Gender</th>
                                            <th>Role</th>
                                            <th>Appointments</th>
                                            <th>Purpose</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="patientsTableBody">
                                        <tr>
                                            <td colspan="9" class="text-center">Loading patients...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Appointments Section -->
                <div id="appointmentsSection" style="display: none;">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5>View Appointments</h5>
                            <button onclick="printAllAppointments()" class="btn btn-primary">
                                <i class="mdi mdi-printer"></i> Print
                            </button>
                        </div>
                        <div class="card-body">
                            <div id="appointmentAlert"></div>
                            
                            <!-- Appointments Table -->
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6>All Appointments</h6>
                                    <button onclick="printAllAppointments()" class="btn btn-primary">
                                        <i class="mdi mdi-printer"></i> Print
                                    </button>
                                </div>
                                <div class="card-body">
                                    <div id="appointmentAlert"></div>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Time</th>
                                                    <th>Patient</th>
                                                    <th>Doctor</th>
                                                    <th>Purpose</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody id="appointmentsTableBody">
                                                <!-- Appointments will be loaded here -->
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Profile Section -->
                <div id="profileSection" style="display: none;">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5>Admin Profile</h5>
                        </div>
                        <div class="card-body">
                            <div id="profileAlert"></div>
                            
                            <!-- Profile Form -->
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h6>Your Profile</h6>
                                </div>
                                <div class="card-body">
                                    <form id="profileForm">
                                        <input type="hidden" id="adminId">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="adminUsername" class="form-label">Username</label>
                                                <input type="text" class="form-control" id="adminUsername">
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="adminEmail" class="form-label">Email</label>
                                                <input type="email" class="form-control" id="adminEmail">
                                            </div>
                                        </div>
                                        <div class="mt-4 password-section">
                                            <h6>Change Password</h6>
                                            <hr>
                                            <div class="row">
                                                <div class="col-md-4 mb-3">
                                                    <label for="currentPassword" class="form-label">Current Password</label>
                                                    <div class="input-group">
                                                        <input type="password" class="form-control" id="currentPassword">
                                                        <span class="input-group-text" onclick="togglePasswordVisibility('currentPassword')">
                                                            <i class="mdi mdi-eye" id="currentPasswordIcon"></i>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="col-md-4 mb-3">
                                                    <label for="newPassword" class="form-label">New Password</label>
                                                    <div class="input-group">
                                                        <input type="password" class="form-control" id="newPassword">
                                                        <span class="input-group-text" onclick="togglePasswordVisibility('newPassword')">
                                                            <i class="mdi mdi-eye" id="newPasswordIcon"></i>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="col-md-4 mb-3">
                                                    <label for="confirmPassword" class="form-label">Confirm New Password</label>
                                                    <div class="input-group">
                                                        <input type="password" class="form-control" id="confirmPassword">
                                                        <span class="input-group-text" onclick="togglePasswordVisibility('confirmPassword')">
                                                            <i class="mdi mdi-eye" id="confirmPasswordIcon"></i>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex">
                                            <button type="button" class="btn btn-primary" onclick="updateProfile()">Save Changes</button>
                                            <button type="button" class="btn btn-secondary ms-2" onclick="resetProfileForm()">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Admin Users Management -->
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6>Manage Admin Users</h6>
                                    <button class="btn btn-sm btn-success" onclick="showNewAdminForm()">
                                        <i class="mdi mdi-plus"></i> Add New Admin
                                    </button>
                                </div>
                                <div class="card-body">
                                    <div id="adminUsersAlert"></div>
                                    
                                    <!-- New Admin Form (initially hidden) -->
                                    <div id="newAdminForm" class="mb-4" style="display: none;">
                                        <div class="card">
                                            <div class="card-header">
                                                <h6>Create New Admin User</h6>
                                            </div>
                                            <div class="card-body">
                                                <form id="createAdminForm">
                                                    <div class="row">
                                                        <div class="col-md-4 mb-3">
                                                            <label for="newAdminUsername" class="form-label">Username</label>
                                                            <input type="text" class="form-control" id="newAdminUsername" required>
                                                        </div>
                                                        <div class="col-md-4 mb-3">
                                                            <label for="newAdminEmail" class="form-label">Email</label>
                                                            <input type="email" class="form-control" id="newAdminEmail" required>
                                                        </div>
                                                        <div class="col-md-4 mb-3">
                                                            <label for="newAdminPassword" class="form-label">Password</label>
                                                            <div class="input-group">
                                                                <input type="password" class="form-control" id="newAdminPassword" required>
                                                                <span class="input-group-text" onclick="togglePasswordVisibility('newAdminPassword')">
                                                                    <i class="mdi mdi-eye" id="newAdminPasswordIcon"></i>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="d-flex">
                                                        <button type="button" class="btn btn-success" onclick="createAdmin()">Create Admin</button>
                                                        <button type="button" class="btn btn-secondary ms-2" onclick="hideNewAdminForm()">Cancel</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Admin Users Table -->
                                    <div class="table-responsive">
                                        <table class="table table-striped">
                                            <thead>
                                                <tr>
                                                    <th>Username</th>
                                                    <th>Email</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody id="adminUsersTableBody">
                                                <tr>
                                                    <td colspan="3" class="text-center">Loading admin users...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add jQuery before other scripts -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="../script.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Global variables
        let currentDoctorId = null;
        let currentPatientId = null;
        let allAppointments = [];
        let filteredAppointments = [];
        
        // Set up date constants
        const today = new Date().toISOString().split('T')[0];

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

        // Initialize the dashboard
        $(document).ready(function() {
            console.log('Admin dashboard initialized. Loading doctors section by default...');
            
            try {
                // First try to load doctors by default
            loadDoctors();
            
                // Also load doctors for the patient form dropdown
                loadDoctorsForDropdown();
                
                // Setup the walk-in patient checkbox event
            document.getElementById('isWalkIn').addEventListener('change', function() {
                if (this.checked) {
                    // Set today's date
                    const today = new Date();
                    const dateString = today.toISOString().split('T')[0]; // Format: YYYY-MM-DD
                    document.getElementById('appointmentDate').value = dateString;
                    
                    // Set current time (rounded to nearest 15 min)
                    const hours = today.getHours().toString().padStart(2, '0');
                    const minutes = Math.ceil(today.getMinutes() / 15) * 15;
                    const timeString = `${hours}:${minutes === 60 ? '00' : minutes.toString().padStart(2, '0')}`;
                    document.getElementById('appointmentTime').value = timeString;
                            
                            console.log('Walk-in checked. Set date:', dateString, 'and time:', timeString);
                    
                    // Set status to in-progress for immediate attention
                    document.getElementById('patientStatus').value = 'scheduled';
                    
                    // Make sure a purpose is selected 
                    if (!document.getElementById('patientPurpose').value) {
                        document.getElementById('patientPurpose').value = 'Consultation';
                    }
                    
                    // Make patient status and doctor selection required and highlighted
                    document.getElementById('patientPurpose').parentElement.classList.add('border', 'border-primary', 'p-2', 'rounded');
                    document.getElementById('patientDoctor').parentElement.classList.add('border', 'border-primary', 'p-2', 'rounded');
                    
                    // Show a notification
                    showAlert('patientAlert', 'info', 'Walk-in patient selected. Patient will be added to today\'s queue when saved.');
                } else {
                    // Remove highlights
                    document.getElementById('patientPurpose').parentElement.classList.remove('border', 'border-primary', 'p-2', 'rounded');
                    document.getElementById('patientDoctor').parentElement.classList.remove('border', 'border-primary', 'p-2', 'rounded');
                    
                    // Clear alert
                    document.getElementById('patientAlert').innerHTML = '';
                }
            });

            // Set up doctor dropdown debug
            document.getElementById('patientDoctor').addEventListener('change', function() {
                const selectedDoctorId = this.value;
                const selectedOption = this.options[this.selectedIndex];
                console.log('Selected doctor:', {
                    id: selectedDoctorId,
                            name: selectedOption ? selectedOption.textContent : 'none',
                    index: this.selectedIndex
                });
            });
                    
                // Add click handlers to navigation links for debugging
                $('.nav-link').click(function() {
                    console.log('Nav link clicked:', $(this).text().trim());
                });
                
            } catch (error) {
                console.error('Error initializing admin dashboard:', error);
                showAlert('doctorAlert', 'danger', 'Error initializing dashboard: ' + error.message);
            }
        });

        // Utility Functions
        function showAlert(elementId, type, message) {
            const alertDiv = document.getElementById(elementId);
            if (!alertDiv) {
                console.error(`Alert element with ID '${elementId}' not found`);
                return;
            }
            
            const alertClass = `alert alert-${type} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                <div class="${alertClass}" role="alert">
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Auto-dismiss success alerts after 5 seconds
            if (type === 'success') {
                setTimeout(() => {
                    const alert = alertDiv.querySelector('.alert');
                    if (alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            }
        }
        
        // Clear doctor form
        function clearDoctorForm() {
            document.getElementById('doctorFullName').value = '';
            document.getElementById('doctorEmail').value = '';
            document.getElementById('doctorPassword').value = '';
            document.getElementById('doctorSpecialization').value = '';
            document.getElementById('doctorPhone').value = '';
            
            // Hide update button and show add button
            document.getElementById('updateDoctorBtn').style.display = 'none';
            document.getElementById('addDoctorBtn').style.display = 'inline-block';
            
            // Reset the current doctor ID
            currentDoctorId = null;
        }
        
        // Add doctor to database
        function addDoctor() {
            // Get form data
            const fullName = document.getElementById('doctorFullName').value;
            const email = document.getElementById('doctorEmail').value;
            const password = document.getElementById('doctorPassword').value;
            const specialization = document.getElementById('doctorSpecialization').value;
            const phone = document.getElementById('doctorPhone').value;
            
            // Validate form data
            if (!fullName || !email || !password || !specialization) {
                showAlert('doctorAlert', 'danger', 'Please fill in all required fields');
                return;
            }
            
            // Create doctor object
            const doctorData = {
                full_name: fullName,
                email: email,
                password: password,
                specialization: specialization,
                phone: phone,
                role: 'doctor'
            };
            
            // Send data to server
            fetch('../api/doctor.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(doctorData),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to add doctor: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e, 'Response text:', text);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    showAlert('doctorAlert', 'success', 'Doctor added successfully');
                    clearDoctorForm();
                    loadDoctors();
                    loadDoctorsForDropdown();
                } else {
                    throw new Error(data.message || 'Failed to add doctor');
                }
            })
            .catch(error => {
                console.error('Error in addDoctor:', error);
                showAlert('doctorAlert', 'danger', 'Error adding doctor: ' + error.message);
            });
        }
        
        // Edit doctor
        function editDoctor(doctorId) {
            // Get doctor data
            fetch(`../api/doctor.php?id=${doctorId}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to get doctor: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (!data || typeof data !== 'object') {
                    throw new Error('Invalid doctor data received');
                }
                
                // Populate form
                document.getElementById('doctorFullName').value = data.full_name || '';
                document.getElementById('doctorEmail').value = data.email || '';
                document.getElementById('doctorPassword').value = ''; // Don't show password
                document.getElementById('doctorSpecialization').value = data.specialization || '';
                document.getElementById('doctorPhone').value = data.phone || '';
                
                // Show update button and hide add button
                document.getElementById('updateDoctorBtn').style.display = 'inline-block';
                document.getElementById('addDoctorBtn').style.display = 'none';
                
                // Set current doctor ID
                currentDoctorId = doctorId;
                
                // Scroll to form
                document.getElementById('doctorForm').scrollIntoView({ behavior: 'smooth' });
            })
            .catch(error => {
                console.error('Error in editDoctor:', error);
                showAlert('doctorAlert', 'danger', 'Error loading doctor: ' + error.message);
            });
        }
        
        // Update doctor
        function updateDoctor() {
            if (!currentDoctorId) {
                showAlert('doctorAlert', 'danger', 'No doctor selected for update');
                return;
            }
            
            // Get form data
            const fullName = document.getElementById('doctorFullName').value;
            const email = document.getElementById('doctorEmail').value;
            const password = document.getElementById('doctorPassword').value;
            const specialization = document.getElementById('doctorSpecialization').value;
            const phone = document.getElementById('doctorPhone').value;
            
            // Validate form data
            if (!fullName || !email || !specialization) {
                showAlert('doctorAlert', 'danger', 'Please fill in all required fields');
                return;
            }
            
            // Create doctor object
            const doctorData = {
                id: currentDoctorId,
                full_name: fullName,
                email: email,
                specialization: specialization,
                phone: phone
            };
            
            // Add password only if provided
            if (password) {
                doctorData.password = password;
            }
            
            // Send data to server
            fetch('../api/doctor.php', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(doctorData),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to update doctor: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    showAlert('doctorAlert', 'success', 'Doctor updated successfully');
                    clearDoctorForm();
                    loadDoctors();
                    loadDoctorsForDropdown();
                } else {
                    throw new Error(data.message || 'Failed to update doctor');
                }
            })
            .catch(error => {
                console.error('Error in updateDoctor:', error);
                showAlert('doctorAlert', 'danger', 'Error updating doctor: ' + error.message);
            });
        }
        
        // Delete doctor
        function deleteDoctor(doctorId) {
            if (!confirm('Are you sure you want to delete this doctor? This cannot be undone.')) {
                return;
            }
            
            fetch(`../api/doctor.php?id=${doctorId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to delete doctor: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    showAlert('doctorAlert', 'success', 'Doctor deleted successfully');
                    loadDoctors();
                    loadDoctorsForDropdown();
                } else {
                    throw new Error(data.message || 'Failed to delete doctor');
                }
            })
            .catch(error => {
                console.error('Error in deleteDoctor:', error);
                showAlert('doctorAlert', 'danger', 'Error deleting doctor: ' + error.message);
            });
        }
        
        // Display doctor data in the table
        function displayDoctors(doctors) {
            const tableBody = document.getElementById('doctorsTableBody');
            tableBody.innerHTML = '';
            
            if (!Array.isArray(doctors) || doctors.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="5" class="text-center">No doctors found</td></tr>';
                return;
            }
            
            doctors.forEach(doctor => {
                if (!doctor || typeof doctor !== 'object') {
                    console.warn('Invalid doctor data:', doctor);
                    return;
                }
                
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${doctor.full_name || 'Unknown'}</td>
                    <td>${doctor.email || 'N/A'}</td>
                    <td>${doctor.specialization || 'N/A'}</td>
                    <td>${doctor.phone || 'N/A'}</td>
                    <td>
                        <button class="btn btn-sm btn-primary" onclick="editDoctor(${doctor.id})">
                            <i class="mdi mdi-pencil"></i> Edit
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="deleteDoctor(${doctor.id})">
                            <i class="mdi mdi-delete"></i> Delete
                        </button>
                    </td>
                `;
                tableBody.appendChild(row);
            });
        }
        
        // Test API connection for patients
        function testPatientApi() {
            fetch('../api/patient.php?test=1', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`API test failed: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing test response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                showAlert('patientAlert', 'success', 'API connection successful');
                console.log('API test response:', data);
            })
            .catch(error => {
                console.error('API test failed:', error);
                showAlert('patientAlert', 'danger', 'API connection failed: ' + error.message);
            });
        }

        // Display patient data in the table
        function displayPatients(patients) {
            const tableBody = document.getElementById('patientsTableBody');
            tableBody.innerHTML = '';
            
            if (!Array.isArray(patients) || patients.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="9" class="text-center">No patients found</td></tr>';
                return;
            }
            
            patients.forEach(patient => {
                if (!patient || typeof patient !== 'object') {
                    console.warn('Invalid patient data:', patient);
                            return;
                        }
                        
                // For appointment count, use length of appointments array if it exists
                const appointmentCount = patient.appointments && Array.isArray(patient.appointments) 
                    ? patient.appointments.length 
                    : 0;
                
                // Get the latest appointment purpose and status if available
                let latestPurpose = 'N/A';
                let latestStatus = 'N/A';
                
                if (patient.appointments && Array.isArray(patient.appointments) && patient.appointments.length > 0) {
                    // Sort appointments by date, most recent first
                    const sortedAppointments = [...patient.appointments].sort((a, b) => {
                        return new Date(b.appointment_date) - new Date(a.appointment_date);
                    });
                    
                    // Get the most recent appointment
                    const latestAppointment = sortedAppointments[0];
                    latestPurpose = latestAppointment.purpose || 'N/A';
                    latestStatus = latestAppointment.status || 'N/A';
                }
                        
                        const row = document.createElement('tr');
                        row.innerHTML = `
                    <td>${patient.full_name || 'Unknown'}</td>
                    <td>${patient.email || 'N/A'}</td>
                            <td>${patient.phone || 'N/A'}</td>
                            <td>${patient.gender || 'N/A'}</td>
                    <td>${patient.role || 'patient'}</td>
                    <td>
                        <span class="badge bg-primary">${appointmentCount}</span>
                        <button class="btn btn-sm btn-link" onclick="viewPatientAppointments(${patient.id})">View</button>
                            </td>
                    <td>${latestPurpose}</td>
                    <td>${getStatusBadge(latestStatus)}</td>
                            <td>
                                <button class="btn btn-sm btn-danger" onclick="deletePatient(${patient.id})">
                                    <i class="mdi mdi-delete"></i> Delete
                                </button>
                            </td>
                        `;
                        tableBody.appendChild(row);
            });
        }

        // Helper function to get status badge HTML
        function getStatusBadge(status) {
            const statusClasses = {
                'scheduled': 'bg-primary',
                'in-progress': 'bg-info',
                'completed': 'bg-success',
                'cancelled': 'bg-danger',
                'no-show': 'bg-warning',
                'skipped': 'bg-secondary'
            };
            
            const badgeClass = statusClasses[status] || 'bg-secondary';
            return `<span class="badge ${badgeClass}">${status}</span>`;
        }

        // Fetch doctors from API for patient form dropdown
        function loadDoctorsForDropdown() {
            // Fetch doctors from API for patient form dropdown
            const doctorDropdown = document.getElementById('patientDoctor');
            
            // Show loading state
            doctorDropdown.innerHTML = '<option value="">Loading doctors...</option>';
            doctorDropdown.disabled = true;
            
            fetch('../api/doctor.php', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'Cache-Control': 'no-cache'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`Failed to load doctors: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Clean the text before parsing
                    const cleanedText = cleanJsonText(text);
                    
                    if (cleanedText === '') {
                        console.warn('Empty response when loading doctors for dropdown');
                        return [];
                    }
                    
                    // Try to parse the JSON response
                    const parsed = JSON.parse(cleanedText);
                    return parsed;
                } catch (e) {
                    console.error('Error parsing doctor data for dropdown:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(doctors => {
                // Check if we received an error response
                if (doctors && typeof doctors === 'object' && !Array.isArray(doctors) && doctors.status === 'error') {
                    throw new Error(doctors.message || 'Unknown error');
                }
                
                // Make sure data is an array
                if (!Array.isArray(doctors)) {
                    console.error('Expected array of doctors but received:', doctors);
                    throw new Error('Invalid doctor data received from server - expected array');
                }
                
                populateDoctorDropdown(doctors);
                doctorDropdown.disabled = false;
            })
            .catch(error => {
                console.error('Error loading doctors for dropdown:', error);
                // Add a default "error" option to the dropdown
                doctorDropdown.innerHTML = '<option value="">Error loading doctors</option>';
                doctorDropdown.disabled = false;
                
                // Show an error in the patient form area
                showAlert('patientAlert', 'warning', 'Could not load doctors list: ' + error.message);
            });
        }

        // Populate doctor dropdown with options
        function populateDoctorDropdown(doctors) {
            const doctorDropdown = document.getElementById('patientDoctor');
            
            // Clear existing options except the first one
            doctorDropdown.innerHTML = '<option value="">Select Doctor</option>';
            
            if (doctors.length === 0) {
                doctorDropdown.innerHTML += '<option value="" disabled>No doctors available</option>';
                return;
            }
            
            // Add an option for each doctor
            doctors.forEach(doctor => {
                if (!doctor.id || !doctor.full_name) return; // Skip invalid doctors
                
                const option = document.createElement('option');
                option.value = doctor.id;
                option.textContent = doctor.full_name;
                if (doctor.specialization) {
                    option.textContent += ` (${doctor.specialization})`;
                }
                doctorDropdown.appendChild(option);
            });
            
            console.log(`Populated doctor dropdown with ${doctors.length} doctors`);
        }

        // Load doctors for filter dropdown
        function loadDoctorsForFilter() {
            $.ajax({
                url: '../api/doctor.php',
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (!Array.isArray(response)) {
                        showAlert('appointmentAlert', 'danger', 'Failed to load doctors data');
                        return;
                    }
                    
                    // Populate doctor filter dropdown
                    const doctorFilter = $('#appointmentDoctorFilter');
                    doctorFilter.empty();
                    doctorFilter.append('<option value="">All Doctors</option>');
                    
                    response.forEach(function(doctor) {
                        doctorFilter.append(`<option value="${doctor.id}">Dr. ${doctor.full_name}</option>`);
                    });
                },
                error: function(xhr, status, error) {
                    console.error('Error loading doctors for filter:', error);
                }
            });
        }

        // Load doctors function
        function loadDoctors() {
            // Show doctors section, hide other sections
            $('#doctorsSection').show();
            $('#patientsSection').hide();
            $('#appointmentsSection').hide();
            $('#profileSection').hide();
            
            // Update active menu item
            $('.nav-link').removeClass('active');
            $('.nav-link:contains("Manage Doctors")').addClass('active');
            
            // Show loading state
            const tableBody = document.getElementById('doctorsTableBody');
            tableBody.innerHTML = '<tr><td colspan="5" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Loading doctors...</td></tr>';
            
            fetch('../api/doctor.php', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin' // Important: send cookies with the request
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        // Unauthorized - redirect to login page
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to load doctors: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Clean the text before parsing
                    const cleanedText = cleanJsonText(text);
                    
                    if (cleanedText === '') {
                        console.warn('Empty response from doctor API after cleaning');
                        return [];
                    }
                    
                    // Try to parse the JSON response
                    const parsed = JSON.parse(cleanedText);
                    return parsed;
                } catch (e) {
                    console.error('Error parsing doctor data:', e);
                    console.log('Raw response excerpt:', text.substring(0, 200));
                    throw new Error('Invalid response format from server: ' + e.message);
                }
            })
            .then(data => {
                if (data && typeof data === 'object' && !Array.isArray(data) && data.status === 'error') {
                    if (data.message === 'Unauthorized access' || 
                        data.message === 'Unauthorized access - not logged in' ||
                        data.message === 'Unauthorized access - admin required') {
                        console.error('Authentication error:', data.message);
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(data.message || 'Unknown error');
                }
                
                // Make sure data is an array
                if (!Array.isArray(data)) {
                    console.error('Expected array of doctors but received:', data);
                    throw new Error('Invalid doctor data received from server - expected array');
                }
                
                displayDoctors(data);
            })
            .catch(error => {
                console.error('Error in loadDoctors:', error);
                if (error.message.includes('Session expired')) {
                    // Already redirecting, don't show alert
                    return;
                }
                showAlert('doctorAlert', 'danger', 'Error loading doctors: ' + error.message);
                // Display empty doctors table
                displayDoctors([]);
            });
        }
        
        // Load patients function
        function loadPatients() {
            // Show patients section, hide other sections
            $('#doctorsSection').hide();
            $('#patientsSection').show();
            $('#appointmentsSection').hide();
            $('#profileSection').hide();
            
            // Update active menu item
            $('.nav-link').removeClass('active');
            $('.nav-link:contains("Manage Patients")').addClass('active');
            
            // Show loading state
            const tableBody = document.getElementById('patientsTableBody');
            tableBody.innerHTML = '<tr><td colspan="9" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Loading patients...</td></tr>';
            
            fetch('../api/patient.php', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin' // Important: send cookies with the request
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        // Unauthorized - redirect to login page
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to load patients: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Clean the text before parsing
                    const cleanedText = cleanJsonText(text);
                    
                    if (cleanedText === '') {
                        console.warn('Empty response from patient API after cleaning');
                        return [];
                    }
                    
                    // Try to parse the JSON response
                    const parsed = JSON.parse(cleanedText);
                    return parsed;
                } catch (e) {
                    console.error('Error parsing patient data:', e);
                    console.log('Raw response excerpt:', text.substring(0, 200));
                    throw new Error('Invalid response format from server: ' + e.message);
                }
            })
            .then(data => {
                if (data && typeof data === 'object' && !Array.isArray(data) && data.status === 'error') {
                    if (data.message === 'Unauthorized access' || 
                        data.message === 'Unauthorized access - not logged in' ||
                        data.message === 'Unauthorized access - admin required') {
                        console.error('Authentication error:', data.message);
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(data.message || 'Unknown error');
                }
                
                // Make sure data is an array
                if (!Array.isArray(data)) {
                    console.error('Expected array of patients but received:', data);
                    throw new Error('Invalid patient data received from server - expected array');
                }
                
                displayPatients(data);
            })
            .catch(error => {
                console.error('Error in loadPatients:', error);
                if (error.message.includes('Session expired')) {
                    // Already redirecting, don't show alert
                    return;
                }
                showAlert('patientAlert', 'danger', 'Error loading patients: ' + error.message);
                // Display empty patients table
                displayPatients([]);
            });
        }

        // Clear patient form
        function clearPatientForm() {
            document.getElementById('patientFullName').value = '';
            document.getElementById('patientEmail').value = '';
            document.getElementById('patientPassword').value = '';
            document.getElementById('patientPhone').value = '';
            document.getElementById('patientDob').value = '';
            document.getElementById('patientGender').value = '';
            document.getElementById('patientAddress').value = '';
            document.getElementById('patientEmergencyContact').value = '';
            document.getElementById('patientEmergencyPhone').value = '';
            document.getElementById('patientMedicalHistory').value = '';
            document.getElementById('patientPurpose').value = '';
            document.getElementById('patientStatus').value = 'scheduled';
            document.getElementById('patientAction').value = '';
            document.getElementById('appointmentDate').value = '';
            document.getElementById('appointmentTime').value = '';
            document.getElementById('patientDoctor').value = '';
            document.getElementById('isWalkIn').checked = false;
            
            // Hide update button, show add button
            document.getElementById('updatePatientBtn').style.display = 'none';
            document.getElementById('addPatientBtn').style.display = 'inline-block';
            
            // Reset current patient ID
            currentPatientId = null;
        }
        
        // Add patient to database
        function addPatient() {
            // Get form data
            const fullName = document.getElementById('patientFullName').value;
            const email = document.getElementById('patientEmail').value;
            const password = document.getElementById('patientPassword').value;
            const phone = document.getElementById('patientPhone').value;
            const dob = document.getElementById('patientDob').value;
            const gender = document.getElementById('patientGender').value;
            const address = document.getElementById('patientAddress').value;
            const emergencyContact = document.getElementById('patientEmergencyContact').value;
            const emergencyPhone = document.getElementById('patientEmergencyPhone').value;
            const medicalHistory = document.getElementById('patientMedicalHistory').value;
            const purpose = document.getElementById('patientPurpose').value;
            const status = document.getElementById('patientStatus').value;
            const action = document.getElementById('patientAction').value;
            const appointmentDate = document.getElementById('appointmentDate').value;
            const appointmentTime = document.getElementById('appointmentTime').value;
            const doctorId = document.getElementById('patientDoctor').value;
            const isWalkIn = document.getElementById('isWalkIn').checked;
            
            // Validate required fields
            if (!fullName || !email || !password || !phone || !dob || !gender) {
                showAlert('patientAlert', 'danger', 'Please fill in all required fields: Name, Email, Password, Phone, Date of Birth, and Gender');
                
                // Highlight missing required fields
                if (!fullName) document.getElementById('patientFullName').classList.add('is-invalid');
                if (!email) document.getElementById('patientEmail').classList.add('is-invalid');
                if (!password) document.getElementById('patientPassword').classList.add('is-invalid');
                if (!phone) document.getElementById('patientPhone').classList.add('is-invalid');
                if (!dob) document.getElementById('patientDob').classList.add('is-invalid');
                if (!gender) document.getElementById('patientGender').classList.add('is-invalid');
                
                return;
            }
            
            // For walk-in patients, make sure doctor is selected
            if (isWalkIn && !doctorId) {
                showAlert('patientAlert', 'danger', 'Please select a doctor for this walk-in patient');
                document.getElementById('patientDoctor').classList.add('is-invalid');
                return;
            }
            
            // Remove any validation styling
            document.getElementById('patientFullName').classList.remove('is-invalid');
            document.getElementById('patientEmail').classList.remove('is-invalid');
            document.getElementById('patientPassword').classList.remove('is-invalid');
            document.getElementById('patientPhone').classList.remove('is-invalid');
            document.getElementById('patientDob').classList.remove('is-invalid');
            document.getElementById('patientGender').classList.remove('is-invalid');
            document.getElementById('patientDoctor').classList.remove('is-invalid');
            
            // Check if email is valid format
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                showAlert('patientAlert', 'danger', 'Please enter a valid email address');
                document.getElementById('patientEmail').classList.add('is-invalid');
                    return;
                }
                
            // Create patient object
            const patientData = {
                full_name: fullName,
                email: email,
                password: password,
                phone: phone,
                role: 'patient',
                dob: dob,
                gender: gender,
                address: address || '',
                emergency_contact: emergencyContact || '',
                emergency_phone: emergencyPhone || '',
                medical_history: medicalHistory || ''
            };
            
            // Add appointment data if provided or if walk-in
            if ((appointmentDate && doctorId) || isWalkIn) {
                patientData.appointment = {
                    appointment_date: appointmentDate || new Date().toISOString().split('T')[0],
                    appointment_time: appointmentTime || new Date().toTimeString().substring(0, 5),
                    doctor_id: doctorId,
                    purpose: purpose || 'Consultation',
                    status: isWalkIn ? 'scheduled' : (status || 'scheduled'),
                    action: action || '',
                    is_walk_in: isWalkIn,
                    // Add flag to request immediate queue number assignment
                    assign_queue: isWalkIn
                };
            }
            
            // Log the data being sent for debugging
            console.log('Sending patient data:', patientData);
            
            // Send data to server
            fetch('../api/patient.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(patientData),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    return response.text().then(text => {
                        try {
                            const errorData = JSON.parse(text);
                            throw new Error(errorData.message || `Failed to add patient: ${response.status}`);
                        } catch (e) {
                            throw new Error(`Failed to add patient: ${response.status}`);
                        }
                    });
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    if (!cleanedText) {
                        throw new Error('Empty response from server');
                    }
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e, 'Response text:', text);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    // Special message for walk-in patients
                    if (isWalkIn) {
                        let successMessage = 'Walk-in patient added successfully';
                        if (data.queue_number) {
                            successMessage += ` and assigned queue number ${data.queue_number}`;
                        }
                        showAlert('patientAlert', 'success', successMessage);
                        
                        // If we're on the patients view, also load appointments to see the queued patient
                        if ($('#appointmentsSection').is(':hidden')) {
                            clearPatientForm();
                            loadPatients();
                        } else {
                            // If we're already in appointments view, refresh both
                            clearPatientForm();
                            loadPatients();
                            fetchAppointments();
                        }
                    } else {
                        showAlert('patientAlert', 'success', 'Patient added successfully');
                        clearPatientForm();
                        loadPatients();
                    }
                } else {
                    throw new Error(data.message || 'Failed to add patient');
                }
            })
            .catch(error => {
                console.error('Error in addPatient:', error);
                showAlert('patientAlert', 'danger', 'Error adding patient: ' + error.message);
            });
        }
        
        // Edit patient
        function editPatient(patientId) {
            // Get patient data
            fetch(`../api/patient.php?id=${patientId}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to get patient: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (!data || typeof data !== 'object') {
                    throw new Error('Invalid patient data received');
                }
                
                // Make the patient form visible
                document.querySelector('#patientsSection .card.mb-4').style.display = 'block';
                
                // Populate form
                document.getElementById('patientFullName').value = data.full_name || '';
                document.getElementById('patientEmail').value = data.email || '';
                document.getElementById('patientPassword').value = ''; // Don't show password
                document.getElementById('patientPhone').value = data.phone || '';
                document.getElementById('patientDob').value = data.dob || '';
                document.getElementById('patientGender').value = data.gender || '';
                document.getElementById('patientAddress').value = data.address || '';
                document.getElementById('patientEmergencyContact').value = data.emergency_contact || '';
                document.getElementById('patientEmergencyPhone').value = data.emergency_phone || '';
                document.getElementById('patientMedicalHistory').value = data.medical_history || '';
                
                // If we have the latest appointment, populate that info
                if (data.appointments && Array.isArray(data.appointments) && data.appointments.length > 0) {
                    // Get the latest appointment
                    const sortedAppointments = [...data.appointments].sort((a, b) => {
                        return new Date(b.appointment_date) - new Date(a.appointment_date);
                    });
                    
                    const latestAppointment = sortedAppointments[0];
                    
                    document.getElementById('patientPurpose').value = latestAppointment.purpose || '';
                    document.getElementById('patientStatus').value = latestAppointment.status || 'scheduled';
                    document.getElementById('patientAction').value = latestAppointment.action || '';
                    document.getElementById('appointmentDate').value = latestAppointment.appointment_date || '';
                    document.getElementById('appointmentTime').value = latestAppointment.appointment_time ? latestAppointment.appointment_time.substring(0, 5) : '';
                    document.getElementById('patientDoctor').value = latestAppointment.doctor_id || '';
                }
                
                // Show update button, hide add button
                document.getElementById('updatePatientBtn').style.display = 'inline-block';
                document.getElementById('addPatientBtn').style.display = 'none';
                
                // Set current patient ID
                currentPatientId = patientId;
                
                // Scroll to form
                document.getElementById('patientForm').scrollIntoView({ behavior: 'smooth' });
            })
            .catch(error => {
                console.error('Error in editPatient:', error);
                showAlert('patientAlert', 'danger', 'Error loading patient: ' + error.message);
            });
        }
        
        // Update patient
        function updatePatient() {
            if (!currentPatientId) {
                showAlert('patientAlert', 'danger', 'No patient selected for update');
                return;
            }
            
            // Get form data
            const fullName = document.getElementById('patientFullName').value;
            const email = document.getElementById('patientEmail').value;
            const password = document.getElementById('patientPassword').value;
            const phone = document.getElementById('patientPhone').value;
            const dob = document.getElementById('patientDob').value;
            const gender = document.getElementById('patientGender').value;
            const address = document.getElementById('patientAddress').value;
            const emergencyContact = document.getElementById('patientEmergencyContact').value;
            const emergencyPhone = document.getElementById('patientEmergencyPhone').value;
            const medicalHistory = document.getElementById('patientMedicalHistory').value;
            const purpose = document.getElementById('patientPurpose').value;
            const status = document.getElementById('patientStatus').value;
            const action = document.getElementById('patientAction').value;
            const appointmentDate = document.getElementById('appointmentDate').value;
            const appointmentTime = document.getElementById('appointmentTime').value;
            const doctorId = document.getElementById('patientDoctor').value;
            
            // Validate required fields
            if (!fullName || !email || !phone) {
                showAlert('patientAlert', 'danger', 'Please fill in all required fields');
                return;
            }
            
            // Create patient object
            const patientData = {
                id: currentPatientId,
                full_name: fullName,
                email: email,
                phone: phone,
                dob: dob,
                gender: gender,
                address: address,
                emergency_contact: emergencyContact,
                emergency_phone: emergencyPhone,
                medical_history: medicalHistory
            };
            
            // Add password only if provided
            if (password) {
                patientData.password = password;
            }
            
            // Add appointment data if we're updating it
            if (appointmentDate && doctorId) {
                patientData.update_appointment = {
                    appointment_date: appointmentDate,
                    appointment_time: appointmentTime,
                    doctor_id: doctorId,
                    purpose: purpose,
                    status: status,
                    action: action
                };
            }
            
            // Send data to server
            fetch('../api/patient.php', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(patientData),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to update patient: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    showAlert('patientAlert', 'success', 'Patient updated successfully');
                    clearPatientForm();
                    loadPatients();
                    } else {
                    throw new Error(data.message || 'Failed to update patient');
                }
            })
            .catch(error => {
                console.error('Error in updatePatient:', error);
                showAlert('patientAlert', 'danger', 'Error updating patient: ' + error.message);
            });
        }
        
        // Delete patient
        function deletePatient(patientId) {
            if (!confirm('Are you sure you want to delete this patient? This cannot be undone.')) {
                return;
            }
            
            fetch(`../api/patient.php?id=${patientId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to delete patient: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    showAlert('patientAlert', 'success', 'Patient deleted successfully');
                    loadPatients();
            } else {
                    throw new Error(data.message || 'Failed to delete patient');
                }
            })
            .catch(error => {
                console.error('Error in deletePatient:', error);
                showAlert('patientAlert', 'danger', 'Error deleting patient: ' + error.message);
            });
        }
        
        // View patient's appointments and medical records
        function viewPatientAppointments(patientId) {
            // Store the patient ID for later use
            currentPatientId = patientId;
            
            fetch(`../api/patient.php?id=${patientId}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to get patient data: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (!data || typeof data !== 'object') {
                    throw new Error('Invalid patient data received');
                }
                
                // Extract appointments from patient data
                const appointments = data.appointments || [];
                
                // Create modal with tabs for appointments and medical records
                const appointmentsHtml = appointments.length > 0 
                    ? appointments.map(apt => {
                        const formattedDate = new Date(apt.appointment_date).toLocaleDateString();
                        const formattedTime = apt.appointment_time ? apt.appointment_time.substring(0, 5) : 'N/A';
                        
                        return `
                            <tr class="${apt.status === 'cancelled' ? 'table-danger' : 
                                        apt.status === 'completed' ? 'table-success' : 
                                        apt.status === 'in-progress' ? 'table-info' : ''}">
                                <td>${formattedDate}</td>
                                <td>${formattedTime}</td>
                                <td>${apt.doctor_name || 'N/A'}</td>
                                <td>${apt.purpose || 'N/A'}</td>
                                <td>${getStatusBadge(apt.status || 'unknown')}</td>
                                <td>${apt.queue_number || '-'}</td>
                                <td>${apt.action || '-'}</td>
                            </tr>
                        `;
                    }).join('')
                    : '<tr><td colspan="7" class="text-center">No appointments found</td></tr>';
                
                const modalHtml = `
                    <div class="modal fade" id="patientDetailModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Patient Details: ${data.full_name}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <!-- Patient Info Summary -->
                                    <div class="card mb-3">
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <p><strong>Name:</strong> ${data.full_name || 'N/A'}</p>
                                                    <p><strong>Email:</strong> ${data.email || 'N/A'}</p>
                                                    <p><strong>Phone:</strong> ${data.phone || 'N/A'}</p>
                                                </div>
                                                <div class="col-md-6">
                                                    <p><strong>Gender:</strong> ${data.gender || 'N/A'}</p>
                                                    <p><strong>Date of Birth:</strong> ${data.dob ? new Date(data.dob).toLocaleDateString() : 'N/A'}</p>
                                                    <p><strong>Address:</strong> ${data.address || 'N/A'}</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Tabs Navigation -->
                                    <ul class="nav nav-tabs" id="patientDetailTabs" role="tablist">
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link active" id="medical-records-tab" data-bs-toggle="tab" 
                                                data-bs-target="#medical-records-tab-pane" type="button" role="tab" 
                                                aria-controls="medical-records-tab-pane" aria-selected="true">
                                                Medical Records
                                            </button>
                                        </li>
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link" id="medical-history-tab" data-bs-toggle="tab" 
                                                data-bs-target="#medical-history-tab-pane" type="button" role="tab" 
                                                aria-controls="medical-history-tab-pane" aria-selected="false">
                                                Medical History
                                            </button>
                                        </li>
                                    </ul>
                                    
                                    <!-- Tabs Content -->
                                    <div class="tab-content pt-3" id="patientDetailTabsContent">
                                        <!-- Medical Records Tab -->
                                        <div class="tab-pane fade show active" id="medical-records-tab-pane" role="tabpanel" 
                                            aria-labelledby="medical-records-tab" tabindex="0">
                                            <div class="table-responsive">
                                                <table class="table table-striped">
                                                    <thead>
                                                        <tr>
                                                            <th>Date</th>
                                                            <th>Diagnosis</th>
                                                            <th>Treatment</th>
                                                            <th>Doctor</th>
                                                            <th>Actions</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="patient-medical-records-table">
                                                        <tr>
                                                            <td colspan="5" class="text-center">
                                                                <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                                                Loading medical records...
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        
                                        <!-- Medical History Tab -->
                                        <div class="tab-pane fade" id="medical-history-tab-pane" role="tabpanel" 
                                            aria-labelledby="medical-history-tab" tabindex="0">
                                            <div class="card">
                                                <div class="card-body">
                                                    <h6 class="mb-3">Medical History</h6>
                                                    <p>${data.medical_history || 'No medical history information available.'}</p>
                                                </div>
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
                `;
                
                // Add modal to the page and show it
                $('body').append(modalHtml);
                const modal = new bootstrap.Modal(document.getElementById('patientDetailModal'));
                modal.show();
                
                // Load medical records immediately since it's the default tab
                fetchPatientMedicalRecords(patientId);
                
                // Clean up the modal when it's hidden
                $('#patientDetailModal').on('hidden.bs.modal', function() {
                    $(this).remove();
                });
            })
            .catch(error => {
                console.error('Error in viewPatientAppointments:', error);
                showAlert('patientAlert', 'danger', 'Error loading patient data: ' + error.message);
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
                            const formattedDate = new Date(record.visit_date).toLocaleDateString();
                            
                            tableContent += `
                                <tr>
                                    <td>${formattedDate}</td>
                                    <td>${record.diagnosis || 'Not specified'}</td>
                                    <td>${record.treatment || 'Not specified'}</td>
                                    <td>${record.doctor_name || 'Unknown'}</td>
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
                        $('#patient-medical-records-table').html('<tr><td colspan="5" class="text-center">No medical records found for this patient.</td></tr>');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching patient medical records:', error);
                    $('#patient-medical-records-table').html(`<tr><td colspan="5" class="text-center text-danger">
                        Failed to load medical records. ${xhr.status === 403 ? 'Access denied.' : 'Please try again later.'}
                    </td></tr>`);
                }
            });
        }
        
        // View individual medical record details
        function viewMedicalRecord(recordId) {
            $.ajax({
                url: `../api/medical_record.php?patient_id=${currentPatientId}&action=single&record_id=${recordId}`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    console.log('Medical record details fetched:', response);
                    
                    // Extract record from response
                    let record;
                    if (response.records && response.records.length > 0) {
                        record = response.records[0];
                    } else if (response.status === 'success' && response.record) {
                        record = response.record;
                    } else {
                        showAlert('patientAlert', 'danger', 'Error: Could not find medical record details');
                        return;
                    }
                    
                    // Create and show the modal
                    const recordDate = new Date(record.visit_date).toLocaleDateString();
                    const modalHtml = `
                        <div class="modal fade" id="medicalRecordModal" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Medical Record Details</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <h6>Visit Information</h6>
                                            <p><strong>Date:</strong> ${recordDate}</p>
                                            <p><strong>Doctor:</strong> ${record.doctor_name || 'Unknown'}</p>
                                        </div>
                                        <div class="mb-3">
                                            <h6>Medical Details</h6>
                                            <p><strong>Diagnosis:</strong> ${record.diagnosis || 'Not specified'}</p>
                                            <p><strong>Treatment:</strong> ${record.treatment || 'Not specified'}</p>
                                            <p><strong>Medication:</strong> ${record.medication || 'None prescribed'}</p>
                                        </div>
                                        <div class="mb-3">
                                            <h6>Additional Notes</h6>
                                            <p>${record.notes || 'No additional notes.'}</p>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    // Remove any existing modal
                    $('#medicalRecordModal').remove();
                    
                    // Add and show the modal
                    $('body').append(modalHtml);
                    const modal = new bootstrap.Modal(document.getElementById('medicalRecordModal'));
                    modal.show();
                    
                    // Clean up when hidden
                    $('#medicalRecordModal').on('hidden.bs.modal', function() {
                        $(this).remove();
                    });
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching medical record details:', error);
                    showAlert('patientAlert', 'danger', 'Error fetching medical record details: ' + error);
                }
            });
        }
        
        // Function to handle loading the appointments section
        function loadAppointments() {
            // Show appointments section, hide other sections
            $('#doctorsSection').hide();
            $('#patientsSection').hide();
            $('#profileSection').hide();
            $('#appointmentsSection').show();
            
            // Update active menu item
            $('.nav-link').removeClass('active');
            $('.nav-link:contains("View Appointments")').addClass('active');
            
            // Load appointments
            fetchAppointments();
        }

        // Fetch appointments from the API
        function fetchAppointments() {
             // Show loading state
             const tableBody = document.getElementById('appointmentsTableBody');
             if (tableBody) {
                 tableBody.innerHTML = '<tr><td colspan="7" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Loading appointments...</td></tr>';
             }
             
            $.ajax({
                url: '../api/appointment.php',
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (Array.isArray(response)) {
                        allAppointments = response;
                filteredAppointments = [...allAppointments];
                        
                        // Debug: Check for walk-in appointments
                        const walkIns = response.filter(apt => 
                            apt.is_walkin === 1 || apt.is_walkin === '1' || apt.is_walkin === true
                        );
                        console.log(`Found ${walkIns.length} walk-in appointments:`, walkIns);
                        
                        // Display all appointments without filtering
                        displayAppointments(allAppointments);
                    } else {
                        console.error('Invalid appointments response:', response);
                        showAlert('appointmentAlert', 'danger', 'Failed to load appointments data');
                        displayAppointments([]);
                    }
                },
                error: function(xhr, status, error) {
                console.error('Error fetching appointments:', error);
                    showAlert('appointmentAlert', 'danger', 'Error loading appointments: ' + error);
                displayAppointments([]);
                }
            });
        }

         // Fetch queues overview for all doctors
        function fetchQueuesOverview() {
            const today = new Date().toISOString().split('T')[0];
             const queueOverview = document.getElementById('queuesOverview');
             
             if (queueOverview) {
                 queueOverview.innerHTML = '<div class="text-center py-3"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Loading queues...</p></div>';
            
            // First, get all doctors
            $.ajax({
                url: '../api/doctor.php',
                type: 'GET',
                dataType: 'json',
                success: function(doctors) {
                    if (!Array.isArray(doctors)) {
                        showAlert('appointmentAlert', 'danger', 'Error loading doctors');
                             queueOverview.innerHTML = '<div class="text-center py-3">Failed to load queues</div>';
                        return;
                    }
                    
                    // Initialize queues overview
                        queueOverview.innerHTML = `
                            <div class="mb-3 d-flex justify-content-between align-items-center">
                                <h6 class="mb-0">Queue Management - ${new Date().toLocaleDateString()}</h6>
                                <div>
                                    <button id="assignAllQueueNumbers" class="btn btn-sm btn-warning me-2">
                                        <i class="mdi mdi-refresh"></i> Assign All Queue Numbers
                                    </button>
                                    <button id="toggleMasterView" class="btn btn-sm btn-outline-info me-2">
                                        <i class="mdi mdi-view-dashboard"></i> Master Queue View
                                    </button>
                                    <button id="refreshAllQueues" class="btn btn-sm btn-primary">
                                        <i class="mdi mdi-refresh"></i> Refresh All
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Queue Summary Stats -->
                            <div class="row mb-4 queue-summary">
                                <div class="col-md-3">
                                    <div class="card bg-primary text-white">
                                        <div class="card-body py-3">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-0">Total Patients</h6>
                                                    <h3 class="mb-0" id="totalPatientsCount">-</h3>
                                                </div>
                                                <i class="mdi mdi-account-multiple mdi-36px opacity-50"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card bg-info text-white">
                                        <div class="card-body py-3">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-0">In Progress</h6>
                                                    <h3 class="mb-0" id="inProgressCount">-</h3>
                                                </div>
                                                <i class="mdi mdi-progress-clock mdi-36px opacity-50"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card bg-warning text-dark">
                                        <div class="card-body py-3">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-0">Waiting</h6>
                                                    <h3 class="mb-0" id="waitingCount">-</h3>
                                                </div>
                                                <i class="mdi mdi-clock-outline mdi-36px opacity-50"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card bg-success text-white">
                                        <div class="card-body py-3">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-0">Completed</h6>
                                                    <h3 class="mb-0" id="completedCount">-</h3>
                                                </div>
                                                <i class="mdi mdi-check-circle-outline mdi-36px opacity-50"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Master Queue View -->
                            <div id="masterQueueView" class="card mb-4" style="display:none;">
                                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0">Master Queue - All Patients</h6>
                                    <div>
                                        <button id="assignAllQueueNumbers2" class="btn btn-sm btn-warning">
                                            <i class="mdi mdi-refresh"></i> Assign All Queue Numbers
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-striped" id="masterQueueTable">
                                            <thead>
                                                <tr>
                                                    <th>Queue #</th>
                                                    <th>Patient Name</th>
                                                    <th>Doctor</th>
                                                    <th>Time</th>
                                                    <th>Wait</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td colspan="7" class="text-center">Loading all patients...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Queue Cards -->
                            <div class="row" id="queues-row"></div>
                        `;
                        
                         const queuesRow = document.getElementById('queues-row');
                    
                        // Set up assign all queue numbers button (main button)
                        document.getElementById('assignAllQueueNumbers').addEventListener('click', function() {
                            assignAllQueueNumbers(doctors, today);
                        });
                        
                        // Setup master view toggle 
                        document.getElementById('toggleMasterView').addEventListener('click', function() {
                            const masterView = document.getElementById('masterQueueView');
                            if (masterView.style.display === 'none') {
                                masterView.style.display = 'block';
                                this.innerHTML = '<i class="mdi mdi-view-dashboard-outline"></i> Hide Master View';
                                populateMasterQueueView(doctors);
                                
                                // Set up assign all queue numbers button (in master view)
                                document.getElementById('assignAllQueueNumbers2').addEventListener('click', function() {
                                    assignAllQueueNumbers(doctors, today);
                                });
                            } else {
                                masterView.style.display = 'none';
                                this.innerHTML = '<i class="mdi mdi-view-dashboard"></i> Master Queue View';
                            }
                        });
                        
                        // Refresh button
                        document.getElementById('refreshAllQueues').addEventListener('click', function() {
                            fetchQueuesOverview();
                        });
                    
                    // No doctors
                    if (doctors.length === 0) {
                             queuesRow.innerHTML = '<div class="col-12 text-center py-3">No doctors found</div>';
                        return;
                    }
                        
                        // Counters for summary stats
                        let totalPatients = 0;
                        let inProgressCount = 0;
                        let totalWaitingCount = 0;
                        let totalCompletedCount = 0;
                    
                    // Counter for active queues
                    let activeQueuesCount = 0;
                    let completedDoctors = 0;
                    
                    // For each doctor, fetch their queue for today
                    doctors.forEach(function(doctor, index) {
                        fetchDoctorQueue(doctor, today, function(queueData) {
                            completedDoctors++;
                            
                                if (queueData && queueData.status === 'success') {
                                    // Check appointments for scheduled patients that should be in waiting
                                    if (queueData.appointments && Array.isArray(queueData.appointments)) {
                                        // Initialize waiting array if it doesn't exist
                                        if (!queueData.waiting) queueData.waiting = [];
                                        
                                        // Add scheduled appointments to waiting array if not already there
                                        queueData.appointments.forEach(appointment => {
                                            if (appointment.status === 'scheduled') {
                                                // Check if this appointment is already in waiting or next
                                                const isAlreadyInWaiting = queueData.waiting.some(p => p.id === appointment.id);
                                                const isNextPatient = queueData.next && queueData.next.id === appointment.id;
                                                
                                                if (!isAlreadyInWaiting && !isNextPatient) {
                                                    console.log(`Adding scheduled appointment to waiting for Dr. ${doctor.full_name}:`, appointment);
                                                    queueData.waiting.push(appointment);
                                                }
                                            }
                                        });
                                    }
                                    
                                    // Update summary stats
                                    totalPatients += queueData.total_count || 0;
                                    inProgressCount += queueData.current ? 1 : 0;
                                    totalWaitingCount += (queueData.waiting ? queueData.waiting.length : 0) + (queueData.next ? 1 : 0);
                                    totalCompletedCount += queueData.completed ? queueData.completed.length : 0;
                                    
                                    // Consider a queue active if it has any patients in any state
                                    if (queueData.current || queueData.next || 
                                        (queueData.waiting && queueData.waiting.length > 0) ||
                                        (queueData.appointments && queueData.appointments.some(a => a.status === 'scheduled' || a.status === 'in-progress'))) {
                                
                                activeQueuesCount++;
                                
                                // Create queue card
                                        const queueCard = createEnhancedQueueCard(doctor, queueData);
                                     queuesRow.innerHTML += queueCard;
                                    }
                            }
                            
                            // If we've checked all doctors, show a message if no active queues
                                if (completedDoctors >= doctors.length) {
                                    // Update summary counts
                                    document.getElementById('totalPatientsCount').textContent = totalPatients;
                                    document.getElementById('inProgressCount').textContent = inProgressCount;
                                    document.getElementById('waitingCount').textContent = totalWaitingCount;
                                    document.getElementById('completedCount').textContent = totalCompletedCount;
                                    
                                    if (activeQueuesCount === 0) {
                                     queuesRow.innerHTML = '<div class="col-12 text-center py-3">No active queues for today</div>';
                                    }
                            }
                        });
                    });
                },
                error: function(xhr, status, error) {
                    showAlert('appointmentAlert', 'danger', 'Error loading doctors: ' + error);
                         queueOverview.innerHTML = '<div class="text-center py-3">Failed to load queues</div>';
                }
            });
             }
        }

         // Fetch queue status for a specific doctor
        function fetchDoctorQueue(doctor, date, callback) {
            console.log(`Fetching queue for Dr. ${doctor.full_name} on ${date}`);
            $.ajax({
                url: `../api/appointment.php?action=queue_status&doctor_id=${doctor.id}&date=${date}&include_timestamps=1&details=full`,
                type: 'GET',
                dataType: 'json',
                timeout: 15000, // 15 second timeout
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    console.log(`Queue data received for Dr. ${doctor.full_name}:`, response);
                    
                    // Check if response is valid
                    if (!response || response.status === 'error') {
                        console.error(`Error fetching queue for Dr. ${doctor.full_name}:`, response ? response.message : 'Empty response');
                        callback(null);
                        return;
                    }
                    
                    // Initialize or ensure arrays exist
                    if (!response.waiting) response.waiting = [];
                    if (!response.completed) response.completed = [];
                    if (!response.skipped) response.skipped = [];
                    if (!response.appointments) response.appointments = [];
                    
                    // Check for scheduled appointments that should be in waiting
                    if (response.appointments && Array.isArray(response.appointments)) {
                        // Process appointments to ensure status is correct
                        response.appointments.forEach(appointment => {
                            // Make sure each appointment has a queue number
                            if (!appointment.queue_number) {
                                console.log(`Appointment ${appointment.id} missing queue number. Will use appointment ID as fallback.`);
                                appointment.queue_number = appointment.id;
                            }
                            
                            // Make sure each appointment has a status
                            if (!appointment.status) {
                                appointment.status = 'scheduled';
                            }
                            
                            // Add all scheduled appointments to waiting array if not already there
                            if (appointment.status === 'scheduled') {
                                // Check if this appointment is already in waiting or next
                                const isAlreadyInWaiting = response.waiting.some(p => p.id === appointment.id);
                                const isNextPatient = response.next && response.next.id === appointment.id;
                                
                                if (!isAlreadyInWaiting && !isNextPatient) {
                                    console.log(`Adding scheduled appointment ${appointment.id} to waiting for Dr. ${doctor.full_name}`);
                                    response.waiting.push(appointment);
                                }
                            }
                        });
                    }
                    
                    // Sort the waiting list by queue number
                    if (response.waiting && response.waiting.length > 0) {
                        response.waiting.sort((a, b) => {
                            const queueA = parseInt(a.queue_number) || parseInt(a.id) || 999;
                            const queueB = parseInt(b.queue_number) || parseInt(b.id) || 999;
                            return queueA - queueB;
                        });
                    }
                    
                    // Set the next patient if none is set but there are waiting patients
                    if (!response.next && response.waiting && response.waiting.length > 0) {
                        response.next = response.waiting.shift(); // Take the first waiting patient
                        console.log(`Automatically set next patient to ${response.next.patient_name} for Dr. ${doctor.full_name}`);
                    }
                    
                    // Add appointment date to response for consistency
                    response.appointment_date = date;
                    
                    // Calculate totals
                    response.total_count = response.appointments ? response.appointments.length : 0;
                    response.total_waiting = (response.waiting ? response.waiting.length : 0) + (response.next ? 1 : 0);
                    response.total_completed = response.completed ? response.completed.length : 0;
                    response.total_skipped = response.skipped ? response.skipped.length : 0;
                    
                    callback(response);
                },
                error: function(xhr, status, error) {
                    console.error(`Error fetching queue for doctor ${doctor.id}:`, error);
                    console.error('Response:', xhr.responseText);
                    
                    // Try to parse the error response if possible
                    let errorMessage = 'Unknown error';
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
                    
                    // Create an empty response with error status
                    const errorResponse = {
                        status: 'error',
                        message: errorMessage,
                        doctor_id: doctor.id,
                        appointment_date: date,
                        waiting: [],
                        completed: [],
                        skipped: [],
                        appointments: [],
                        total_count: 0,
                        total_waiting: 0,
                        total_completed: 0,
                        total_skipped: 0
                    };
                    
                    callback(errorResponse);
                }
            });
        }

         // Create enhanced queue card with focus on current patient, next patient, and queue summary
        function createEnhancedQueueCard(doctor, queueData) {
            console.log(`Creating enhanced queue card for Dr. ${doctor.full_name} with data:`, queueData);
            
            // Safety check for missing data
            if (!queueData.waiting) queueData.waiting = [];
            if (!queueData.completed) queueData.completed = [];
            if (!queueData.skipped) queueData.skipped = [];
            
            const waitingCount = queueData.waiting ? queueData.waiting.length : 0;
            const completedCount = queueData.completed ? queueData.completed.length : 0;
            const skippedCount = queueData.skipped ? queueData.skipped.length : 0;
            
            // Store the date for consistent use in button actions
            const appointmentDate = queueData.appointment_date || today;
            
            // Check if any patients are missing queue numbers
            const patientsWithoutQueueNumbers = queueData.waiting.filter(p => !p.queue_number);
            const needsQueueNumbers = patientsWithoutQueueNumbers.length > 0;
            
            // Prepare current patient section
            let currentPatientSection = '';
            if (queueData.current) {
                const current = queueData.current;
                const elapsedMinutes = current.elapsed_minutes || 0;
                const remainingMinutes = Math.max(0, 30 - elapsedMinutes);
                
                const progressBarClass = elapsedMinutes >= 25 ? 'bg-danger' : elapsedMinutes >= 15 ? 'bg-warning' : 'bg-success';
                const progressPercent = Math.min(100, (elapsedMinutes / 30) * 100);
                
                // Display walk-in badge if applicable
                const isWalkin = current.is_walkin === 1 || current.is_walkin === '1' || current.is_walkin === true;
                const walkinBadge = isWalkin ? '<span class="badge bg-info ms-2">Walk-in</span>' : '';
                
                currentPatientSection = `
                    <div class="card mb-3 border-info">
                        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
                            <h6 class="mb-0">Current Patient</h6>
                            <span class="badge bg-light text-dark">In Session: ${elapsedMinutes} min</span>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-2">
                                <div class="rounded-circle bg-info text-white d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px;">
                                    <i class="mdi mdi-account mdi-24px"></i>
                                </div>
                                <div>
                                    <h5 class="mb-0">${current.patient_name} ${walkinBadge}</h5>
                                    <p class="mb-0 text-muted">Queue #${current.queue_number || '-'}</p>
                                </div>
                            </div>
                    <div class="progress mb-2" style="height: 10px;">
                                <div class="progress-bar ${progressBarClass}" role="progressbar" style="width: ${progressPercent}%"></div>
                    </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <small class="text-muted">Estimate: ${remainingMinutes} min remaining</small>
                                <button class="btn btn-sm btn-info" onclick="completeAppointment(${current.id})">
                                    <i class="mdi mdi-check"></i> Complete
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                currentPatientSection = `
                    <div class="card mb-3 border-secondary">
                        <div class="card-header bg-secondary text-white">
                            <h6 class="mb-0">Current Patient</h6>
                        </div>
                        <div class="card-body py-4 text-center">
                            <i class="mdi mdi-account-off mdi-36px text-muted"></i>
                            <p class="mb-0 mt-2">No patient in session</p>
                            ${waitingCount > 0 ? `
                                <button class="btn btn-sm btn-success mt-2" onclick="callNextPatient(${doctor.id}, '${appointmentDate}')">
                                    <i class="mdi mdi-bell"></i> Call Next Patient
                                </button>
                            ` : ''}
                        </div>
                    </div>
                `;
            }
            
            // Prepare next patient section
            let nextPatientSection = '';
            if (queueData.next) {
                const next = queueData.next;
                const waitTime = next.estimated_wait_minutes || 0;
                
                // Display walk-in badge if applicable
                const isWalkin = next.is_walkin === 1 || next.is_walkin === '1' || next.is_walkin === true;
                const walkinBadge = isWalkin ? '<span class="badge bg-info ms-2">Walk-in</span>' : '';
                
                nextPatientSection = `
                    <div class="card mb-3 border-primary">
                        <div class="card-header bg-primary text-white">
                            <h6 class="mb-0">Next Patient</h6>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-2">
                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px;">
                                    <i class="mdi mdi-account-clock mdi-24px"></i>
                                </div>
                                <div>
                                    <h5 class="mb-0">${next.patient_name} ${walkinBadge}</h5>
                                    <p class="mb-0 text-muted">Queue #${next.queue_number || '-'}</p>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3">
                                <span class="badge bg-info">Est. wait: ${waitTime} min</span>
                                <div>
                                    <button class="btn btn-sm btn-success me-1" onclick="startAppointment(${next.id})">
                                        <i class="mdi mdi-play"></i> Start
                                    </button>
                                    <button class="btn btn-sm btn-warning" onclick="skipPatient(${next.id})">
                                        <i class="mdi mdi-skip-next"></i> Skip
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                nextPatientSection = `
                    <div class="card mb-3 border-secondary">
                        <div class="card-header bg-secondary text-white">
                            <h6 class="mb-0">Next Patient</h6>
                        </div>
                        <div class="card-body py-4 text-center">
                            <i class="mdi mdi-account-clock-outline mdi-36px text-muted"></i>
                            <p class="mb-0 mt-2">No next patient assigned</p>
                            ${needsQueueNumbers ? `
                                <button class="btn btn-sm btn-warning mt-2" onclick="manageQueueAction(${doctor.id}, '${appointmentDate}', 'assign_queue')">
                                    <i class="mdi mdi-refresh"></i> Assign Queue Numbers
                                </button>
                            ` : ''}
                        </div>
                    </div>
                `;
            }
            
            // Waiting patients list
            let waitingPatientsList = '';
            if (waitingCount > 0) {
                // Sort waiting patients by queue number
                const sortedWaiting = [...queueData.waiting].sort((a, b) => {
                    return (parseInt(a.queue_number) || 999) - (parseInt(b.queue_number) || 999);
                });
                
                // Build list items
                let waitingItems = '';
                sortedWaiting.forEach((patient, index) => {
                    // Only show first 5 waiting patients
                    if (index < 5) {
                        // Check if walk-in
                        const isWalkin = patient.is_walkin === 1 || patient.is_walkin === '1' || patient.is_walkin === true;
                        const walkinBadge = isWalkin ? '<span class="badge bg-info me-1">Walk-in</span>' : '';
                        
                        waitingItems += `
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge bg-secondary me-2">#${patient.queue_number || '-'}</span>
                                    ${walkinBadge} ${patient.patient_name}
                                </div>
                                <div>
                                    <button class="btn btn-sm btn-outline-success" onclick="startAppointment(${patient.id})" title="Start appointment">
                                        <i class="mdi mdi-play"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-warning" onclick="skipPatient(${patient.id})" title="Skip patient">
                                        <i class="mdi mdi-skip-next"></i>
                                    </button>
                                </div>
                            </li>
                `;
            }
                });
                
                // Show "and X more" if there are more waiting patients
                const moreCount = waitingCount - 5;
                if (moreCount > 0) {
                    waitingItems += `
                        <li class="list-group-item text-center text-muted">
                            ...and ${moreCount} more patient${moreCount > 1 ? 's' : ''}
                        </li>
                    `;
                }
                
                waitingPatientsList = `
                    <div class="card">
                        <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
                            <h6 class="mb-0">Waiting (${waitingCount})</h6>
                            <button class="btn btn-sm btn-dark" onclick="viewDoctorQueue(${doctor.id})">
                                <i class="mdi mdi-view-list"></i> View All
                            </button>
                        </div>
                        <ul class="list-group list-group-flush">
                            ${waitingItems}
                        </ul>
                    </div>
                `;
            } else {
                waitingPatientsList = `
                    <div class="card">
                        <div class="card-header bg-light">
                            <h6 class="mb-0">Waiting (0)</h6>
                            </div>
                        <div class="card-body py-3 text-center">
                            <i class="mdi mdi-timer-sand-empty mdi-24px text-muted"></i>
                            <p class="mb-0 mt-2">No patients in waiting list</p>
                                </div>
                                </div>
                `;
            }
            
            // Add completed and skipped patients summary
            const queueSummary = `
                <div class="card mb-3">
                    <div class="card-header bg-light">
                        <h6 class="mb-0">Queue Summary</h6>
                                </div>
                    <div class="card-body p-0">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Waiting
                                <span class="badge bg-warning">${waitingCount}</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                In Progress
                                <span class="badge bg-info">${queueData.current ? 1 : 0}</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Completed
                                <span class="badge bg-success">${completedCount}</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Skipped
                                <span class="badge bg-danger">${skippedCount}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            `;
            
            return `
                <div class="col-md-6 col-xl-4 mb-4">
                    <div class="card">
                        <div class="card-header bg-dark text-white">
                            <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                    <h5 class="mb-0">Dr. ${doctor.full_name}</h5>
                                    <small>${doctor.specialization || 'General Practice'}</small>
                                </div>
                                <div class="text-end">
                                    <div class="d-flex">
                                        <div class="text-center me-3">
                                            <h4 class="mb-0">${waitingCount}</h4>
                                            <small>Waiting</small>
                                </div>
                                        <div class="text-center">
                                            <h4 class="mb-0">${completedCount}</h4>
                                            <small>Completed</small>
                                </div>
                                </div>
                                </div>
                            </div>
                            </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    ${currentPatientSection}
                                            </div>
                                <div class="col-md-6 mb-3">
                                    ${nextPatientSection}
                                            </div>
                                </div>
                            <div class="row">
                                <div class="col-md-8">
                                    ${waitingPatientsList}
                                </div>
                                <div class="col-md-4">
                                    ${queueSummary}
                            </div>
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-between">
                                <button class="btn btn-sm btn-primary" onclick="viewDoctorQueue(${doctor.id})">
                                <i class="mdi mdi-view-dashboard"></i> Manage Queue
                                </button>
                                <div>
                                ${needsQueueNumbers ? `
                                    <button class="btn btn-sm btn-warning me-2" onclick="manageQueueAction(${doctor.id}, '${appointmentDate}', 'assign_queue')">
                                        <i class="mdi mdi-refresh"></i> Assign Numbers
                                    </button>
                                ` : ''}
                                <button class="btn btn-sm btn-success" onclick="registerWalkInForDoctor(${doctor.id})">
                                    <i class="mdi mdi-account-plus"></i> Add Walk-in
                                    </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }

         // Function to call the next patient (start next appointment) 
        function callNextPatient(doctorId, date) {
            if (!confirm('Call the next patient? This will start the next appointment in the queue.')) {
                return;
            }
            
            // Use today's date if not provided
            if (!date) {
                date = new Date().toISOString().split('T')[0];
            }
            
            console.log(`Calling next patient for doctor ${doctorId} on ${date}`);
            
            // First, get the current queue for this doctor
            $.ajax({
                url: `../api/appointment.php?action=queue_status&doctor_id=${doctorId}&date=${date}&include_timestamps=1&details=full`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    console.log('Queue status response:', response);
                    
                    if (response && response.status === 'success') {
                        let appointmentToStart = null;
                        
                        // If there is a next patient already assigned in the queue
                        if (response.next) {
                            appointmentToStart = response.next.id;
                            console.log(`Found next patient: ${response.next.patient_name} (ID: ${appointmentToStart})`);
                        } 
                        // Otherwise, find the first waiting patient with the lowest queue number
                        else if (response.waiting && response.waiting.length > 0) {
                            // Sort by queue number
                            const sortedWaiting = [...response.waiting].sort((a, b) => {
                                return (parseInt(a.queue_number) || 999) - (parseInt(b.queue_number) || 999);
                            });
                            
                            // Start the first waiting patient
                            appointmentToStart = sortedWaiting[0].id;
                            console.log(`Found first waiting patient: ${sortedWaiting[0].patient_name} (ID: ${appointmentToStart})`);
                        }
                        
                        // Start the appointment if found
                        if (appointmentToStart) {
                            startAppointment(appointmentToStart);
                        } else {
                            // No patient to call
                            showAlert('appointmentAlert', 'warning', 'No patients waiting in the queue.');
                        }
                    } else {
                        // Error or no response
                        showAlert('appointmentAlert', 'warning', response?.message || 'Failed to retrieve queue status.');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error calling next patient:', error);
                    console.error('Response:', xhr.responseText);
                    showAlert('appointmentAlert', 'danger', 'Error calling next patient: ' + error);
                }
            });
        }

        // Function to register a walk-in patient for a specific doctor
        function registerWalkInForDoctor(doctorId) {
            // Reset form and alert
            document.getElementById('walkInForm').reset();
            document.getElementById('walkInAlert').innerHTML = '';
            
            // Set today's date
            const today = new Date();
            const dateString = today.toISOString().split('T')[0];
            document.getElementById('walkInDob').max = dateString; // Prevent future dates
            
            // Pre-select the doctor
            const doctorDropdown = document.getElementById('walkInDoctor');
            
            // First load all doctors
            fetch('../api/doctor.php', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`Failed to load doctors: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing doctor data:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(doctors => {
                // Clear loading option
                doctorDropdown.innerHTML = '<option value="">Select Doctor</option>';
                
                // Add doctors to dropdown
                if (Array.isArray(doctors) && doctors.length > 0) {
                    doctors.forEach(doctor => {
                        const option = document.createElement('option');
                        option.value = doctor.id;
                        option.textContent = `Dr. ${doctor.full_name} (${doctor.specialization || 'General'})`;
                        doctorDropdown.appendChild(option);
                        
                        // Select the specified doctor
                        if (doctor.id == doctorId) {
                            option.selected = true;
                        }
                    });
                } else {
                    doctorDropdown.innerHTML += '<option value="" disabled>No doctors available</option>';
                }
                
                // Set default purpose for walk-in
                document.getElementById('walkInPurpose').value = 'Consultation';
                
                // Show modal
                const modal = new bootstrap.Modal(document.getElementById('walkInModal'));
                modal.show();
            })
            .catch(error => {
                console.error('Error loading doctors:', error);
                doctorDropdown.innerHTML = '<option value="">Error loading doctors</option>';
                showAlert('appointmentAlert', 'danger', 'Error loading doctors: ' + error.message);
            });
        }

         // Display appointments in the table
         function displayAppointments(appointments) {
             const tableBody = document.getElementById('appointmentsTableBody');
             if (!tableBody) return; // Exit if element not found
             
             tableBody.innerHTML = '';
             
             if (!Array.isArray(appointments) || appointments.length === 0) {
                 tableBody.innerHTML = '<tr><td colspan="7" class="text-center">No appointments found</td></tr>';
                 return;
             }
             
             appointments.forEach(apt => {
                 if (!apt || typeof apt !== 'object') {
                     console.warn('Invalid appointment data:', apt);
                     return;
                 }
                 
                 const row = document.createElement('tr');
                 
                 // Highlight row based on status
                 if (apt.status === 'cancelled') {
                     row.classList.add('table-danger');
                 } else if (apt.status === 'completed') {
                     row.classList.add('table-success');
                 } else if (apt.status === 'no-show') {
                     row.classList.add('table-warning');
                 } else if (apt.status === 'in-progress') {
                     row.classList.add('table-info');
                 } else if (apt.status === 'skipped') {
                     row.classList.add('table-secondary');
                 }
                 
                 // Format date and time
                 const formattedDate = new Date(apt.appointment_date).toLocaleDateString();
                 const formattedTime = apt.appointment_time ? apt.appointment_time.substring(0, 5) : 'N/A';
                 
                 // Check if this is a walk-in appointment
                 const isWalkIn = apt.is_walkin === 1 || apt.is_walkin === '1' || apt.is_walkin === true;
                 const walkInBadge = isWalkIn ? '<span class="badge bg-info ms-1">Walk-in</span>' : '';
                 
                 // Create actions based on appointment status
                 let actions = `
                     <button class="btn btn-sm btn-primary" onclick="viewAppointmentDetails(${apt.id})">
                         <i class="mdi mdi-eye"></i> View
                     </button>
                     <button class="btn btn-sm btn-danger" onclick="deleteAppointment(${apt.id})">
                         <i class="mdi mdi-delete"></i> Delete
                     </button>
                 `;
                 
                 // Add queue-specific actions if scheduled or in-progress
                 if (apt.status === 'scheduled') {
                     actions += `
                         <button class="btn btn-sm btn-success" onclick="startAppointment(${apt.id})">
                             <i class="mdi mdi-play"></i> Start
                         </button>
                         <button class="btn btn-sm btn-warning" onclick="skipPatient(${apt.id})">
                             <i class="mdi mdi-skip-next"></i> Skip
                         </button>
                     `;
                 } else if (apt.status === 'in-progress') {
                     actions += `
                         <button class="btn btn-sm btn-info" onclick="completeAppointment(${apt.id})">
                             <i class="mdi mdi-check"></i> Complete
                         </button>
                     `;
                 }
                 
                 row.innerHTML = `
                     <td>${formattedDate}</td>
                     <td>${formattedTime}</td>
                     <td>${apt.patient_name || 'N/A'} ${walkInBadge}</td>
                     <td>${apt.doctor_name || 'N/A'}</td>
                     <td>${apt.purpose || 'N/A'}</td>
                     <td>${getStatusBadge(apt.status || 'unknown')}</td>
                     <td>
                         ${actions}
                     </td>
                 `;
                 tableBody.appendChild(row);
             });
         }
         
         // Apply appointment filters
         function applyAppointmentFilters() {
             // Just display all appointments without filtering
             displayAppointments(allAppointments);
         }
         
         // Reset appointment filters
         function resetAppointmentFilters() {
             // Just display all appointments
             displayAppointments(allAppointments);
         }
         
         // View detailed queue for a doctor
         function viewDoctorQueue(doctorId) {
             // Scroll to appointments table
             $('html, body').animate({
                 scrollTop: $("#appointmentsTableBody").offset().top - 100
             }, 500);
         }
         
         // Load profile section
         function loadProfile() {
             // Show profile section, hide other sections
             $('#doctorsSection').hide();
             $('#patientsSection').hide();
             $('#appointmentsSection').hide();
             $('#profileSection').show();
             
             // Update active menu item
             $('.nav-link').removeClass('active');
             $('.nav-link:contains("Profile")').addClass('active');
             
             // Load admin profile data
             fetchAdminProfile();
             
             // Load admin users list
             fetchAdminUsers();
         }
         
         // Fetch admin profile data
         function fetchAdminProfile() {
             // Get the admin ID from the session
             fetch('../api/admin.php?action=get_profile', {
                 method: 'GET',
                 headers: {
                     'Accept': 'application/json',
                     'X-Requested-With': 'XMLHttpRequest'
                 },
                 credentials: 'same-origin'
             })
             .then(response => {
                 if (!response.ok) {
                     if (response.status === 401) {
                         window.location.href = '../login.php';
                         throw new Error('Session expired. Please log in again.');
                     }
                     throw new Error(`Failed to fetch profile: ${response.status}`);
                 }
                 return response.text();
             })
             .then(text => {
                 try {
                     const cleanedText = cleanJsonText(text);
                     return JSON.parse(cleanedText);
                 } catch (e) {
                     console.error('Error parsing profile data:', e);
                     throw new Error('Invalid response format from server');
                 }
             })
             .then(data => {
                 if (!data || typeof data !== 'object') {
                     throw new Error('Invalid profile data received');
                 }
                 
                 // Populate profile form
                 document.getElementById('adminId').value = data.id || '';
                 document.getElementById('adminUsername').value = data.username || '';
                 document.getElementById('adminEmail').value = data.email || '';
             })
             .catch(error => {
                 console.error('Error loading profile:', error);
                 showAlert('profileAlert', 'danger', 'Error loading profile: ' + error.message);
             });
         }
         
         // Fetch admin users
         function fetchAdminUsers() {
            fetch('../api/admin.php?action=list_admins', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`Failed to fetch admin users: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                // First log the raw response for debugging
                console.log("Raw API response:", text.substring(0, 200) + (text.length > 200 ? '...' : ''));
                
                // Clean and parse the response
                const cleanedText = cleanJsonText(text);
                
                if (!cleanedText || cleanedText.trim() === '') {
                    throw new Error('Empty response from server');
                }
                
                try {
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('JSON Parse Error:', e);
                    console.error('Attempted to parse:', cleanedText.substring(0, 200));
                    throw new Error('Invalid JSON response: ' + e.message);
                }
            })
            .then(data => {
                // Check if data is in error format
                if (data && typeof data === 'object' && data.status === 'error') {
                    throw new Error(data.message || 'Error fetching admin users');
                }
                
                // Extract admin users array from any of these possible response formats
                let adminUsers = [];
                
                if (Array.isArray(data)) {
                    adminUsers = data;
                } else if (data && typeof data === 'object') {
                    // Check for various possible properties that might contain admin data
                    if (Array.isArray(data.admins)) {
                        adminUsers = data.admins;
                    } else if (Array.isArray(data.data)) {
                        adminUsers = data.data;
                    } else if (data.users && Array.isArray(data.users)) {
                        adminUsers = data.users;
                    }
                }
                
                console.log('Processed admin users data:', adminUsers);
                
                // Display the admin users
                displayAdminUsers(adminUsers);
            })
            .catch(error => {
                console.error('Error loading admin users:', error);
                showAlert('adminUsersAlert', 'danger', 'Error loading admin users: ' + error.message);
                
                // Display empty admin users table
                displayAdminUsers([]);
            });
        }
         
         // Display admin users in the table
         function displayAdminUsers(admins) {
             const tableBody = document.getElementById('adminUsersTableBody');
             tableBody.innerHTML = '';
             
             if (!Array.isArray(admins) || admins.length === 0) {
                 tableBody.innerHTML = '<tr><td colspan="3" class="text-center">No admin users found</td></tr>';
                 return;
             }
             
             admins.forEach(admin => {
                 if (!admin || typeof admin !== 'object') {
                     console.warn('Invalid admin data:', admin);
                     return;
                 }
                 
                 // Check if this is the current logged in admin
                 const isCurrentAdmin = admin.id == document.getElementById('adminId').value;
                 
                 const row = document.createElement('tr');
                 row.innerHTML = `
                     <td>${admin.username || 'Unknown'}</td>
                     <td>${admin.email || 'N/A'}</td>
                     <td>
                         ${!isCurrentAdmin ? `
                         <button class="btn btn-sm btn-danger" onclick="deleteAdmin(${admin.id})">
                             <i class="mdi mdi-delete"></i> Delete
                         </button>
                         ` : '<span class="badge bg-info">Current User</span>'}
                     </td>
                 `;
                 tableBody.appendChild(row);
             });
         }
         
         // Update admin profile
         function updateProfile() {
             const adminId = document.getElementById('adminId').value;
             const username = document.getElementById('adminUsername').value;
             const email = document.getElementById('adminEmail').value;
             const currentPassword = document.getElementById('currentPassword').value;
             const newPassword = document.getElementById('newPassword').value;
             const confirmPassword = document.getElementById('confirmPassword').value;
             
             // Validate required fields
             if (!username || !email) {
                 showAlert('profileAlert', 'danger', 'Username and email are required');
                 return;
             }
             
             // Check if changing password
             if (newPassword || confirmPassword) {
                 // Validate current password
                 if (!currentPassword) {
                     showAlert('profileAlert', 'danger', 'Current password is required to change password');
                     return;
                 }
                 
                 // Validate new password match
                 if (newPassword !== confirmPassword) {
                     showAlert('profileAlert', 'danger', 'New passwords do not match');
                     return;
                 }
             }
             
             // Create profile data object
             const profileData = {
                 id: adminId,
                 username: username,
                 email: email
             };
             
             // Add password data if changing password
             if (newPassword && currentPassword) {
                 profileData.current_password = currentPassword;
                 profileData.new_password = newPassword;
             }
             
             // Send update request
             fetch('../api/admin.php?action=update_profile', {
                 method: 'PUT',
                 headers: {
                     'Content-Type': 'application/json',
                     'X-Requested-With': 'XMLHttpRequest'
                 },
                 body: JSON.stringify(profileData),
                 credentials: 'same-origin'
             })
             .then(response => {
                 if (!response.ok) {
                     if (response.status === 401) {
                         window.location.href = '../login.php';
                         throw new Error('Session expired. Please log in again.');
                     }
                     return response.text().then(text => {
                         try {
                             const errorData = JSON.parse(text);
                             throw new Error(errorData.message || `Failed to update profile: ${response.status}`);
                         } catch (e) {
                             throw new Error(`Failed to update profile: ${response.status}`);
                }
            });
        }
                 return response.text();
             })
             .then(text => {
                 try {
                     const cleanedText = cleanJsonText(text);
                     return JSON.parse(cleanedText);
                 } catch (e) {
                     console.error('Error parsing response:', e);
                     throw new Error('Invalid response format from server');
                 }
             })
             .then(data => {
                 if (data.status === 'success') {
                     showAlert('profileAlert', 'success', 'Profile updated successfully');
                     
                     // Clear password fields
                     document.getElementById('currentPassword').value = '';
                     document.getElementById('newPassword').value = '';
                     document.getElementById('confirmPassword').value = '';
                 } else {
                     throw new Error(data.message || 'Failed to update profile');
                 }
             })
             .catch(error => {
                 console.error('Error updating profile:', error);
                 showAlert('profileAlert', 'danger', 'Error updating profile: ' + error.message);
             });
         }
         
         // Reset profile form
         function resetProfileForm() {
             // Reload profile data
             fetchAdminProfile();
             
             // Clear password fields
             document.getElementById('currentPassword').value = '';
             document.getElementById('newPassword').value = '';
             document.getElementById('confirmPassword').value = '';
             
             // Clear any alerts
             document.getElementById('profileAlert').innerHTML = '';
         }
         
         // Show new admin form
         function showNewAdminForm() {
             document.getElementById('newAdminForm').style.display = 'block';
         }
         
         // Hide new admin form
         function hideNewAdminForm() {
             document.getElementById('newAdminForm').style.display = 'none';
             document.getElementById('newAdminUsername').value = '';
             document.getElementById('newAdminEmail').value = '';
             document.getElementById('newAdminPassword').value = '';
         }
         
         // Create new admin user
         function createAdmin() {
             const username = document.getElementById('newAdminUsername').value;
             const email = document.getElementById('newAdminEmail').value;
             const password = document.getElementById('newAdminPassword').value;
             
             // Validate required fields
             if (!username || !email || !password) {
                 showAlert('adminUsersAlert', 'danger', 'All fields are required');
                 return;
             }
             
             // Create admin data
             const adminData = {
                 username: username,
                 email: email,
                 password: password,
                 role: 'admin'
             };
             
             // Send create request
             fetch('../api/admin.php?action=create_admin', {
                 method: 'POST',
                 headers: {
                     'Content-Type': 'application/json',
                     'X-Requested-With': 'XMLHttpRequest'
                 },
                 body: JSON.stringify(adminData),
                 credentials: 'same-origin'
             })
             .then(response => {
                 if (!response.ok) {
                     return response.text().then(text => {
                         try {
                             const errorData = JSON.parse(text);
                             throw new Error(errorData.message || `Failed to create admin: ${response.status}`);
                         } catch (e) {
                             throw new Error(`Failed to create admin: ${response.status}`);
                         }
                     });
                 }
                 return response.text();
             })
             .then(text => {
                 try {
                     const cleanedText = cleanJsonText(text);
                     return JSON.parse(cleanedText);
                 } catch (e) {
                     console.error('Error parsing response:', e);
                     throw new Error('Invalid response format from server');
                 }
             })
             .then(data => {
                 if (data.status === 'success') {
                     showAlert('adminUsersAlert', 'success', 'Admin user created successfully');
                     hideNewAdminForm();
                     fetchAdminUsers();
                            } else {
                     throw new Error(data.message || 'Failed to create admin user');
                 }
             })
             .catch(error => {
                 console.error('Error creating admin user:', error);
                 showAlert('adminUsersAlert', 'danger', 'Error creating admin user: ' + error.message);
             });
         }
         
         // Delete admin user
         function deleteAdmin(adminId) {
             if (!confirm('Are you sure you want to delete this admin user? This cannot be undone.')) {
                 return;
             }
             
             fetch(`../api/admin.php?action=delete_admin&id=${adminId}`, {
                 method: 'DELETE',
                 headers: {
                     'Accept': 'application/json',
                     'X-Requested-With': 'XMLHttpRequest'
                 },
                 credentials: 'same-origin'
             })
             .then(response => {
                 if (!response.ok) {
                     return response.text().then(text => {
                         try {
                             const errorData = JSON.parse(text);
                             throw new Error(errorData.message || `Failed to delete admin: ${response.status}`);
                         } catch (e) {
                             throw new Error(`Failed to delete admin: ${response.status}`);
                         }
                     });
                 }
                 return response.text();
             })
             .then(text => {
                 try {
                     const cleanedText = cleanJsonText(text);
                     return JSON.parse(cleanedText);
                 } catch (e) {
                     console.error('Error parsing response:', e);
                     throw new Error('Invalid response format from server');
                 }
             })
             .then(data => {
                 if (data.status === 'success') {
                     showAlert('adminUsersAlert', 'success', 'Admin user deleted successfully');
                     fetchAdminUsers();
                 } else {
                     throw new Error(data.message || 'Failed to delete admin user');
                 }
             })
             .catch(error => {
                 console.error('Error deleting admin user:', error);
                 showAlert('adminUsersAlert', 'danger', 'Error deleting admin user: ' + error.message);
             });
         }
         
         // Toggle password visibility
         function togglePasswordVisibility(inputId) {
             const input = document.getElementById(inputId);
             const icon = document.getElementById(inputId + 'Icon');
             
             if (input.type === 'password') {
                 input.type = 'text';
                 icon.classList.remove('mdi-eye');
                 icon.classList.add('mdi-eye-off');
                    } else {
                 input.type = 'password';
                 icon.classList.remove('mdi-eye-off');
                 icon.classList.add('mdi-eye');
                    }
        }

        // Start an appointment (change status to in-progress)
        function startAppointment(appointmentId) {
            if (!confirm('Start this appointment? This will mark the patient as being seen by the doctor.')) {
                return;
            }
            
            fetch(`../api/appointment.php?action=update_status`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    id: appointmentId,
                    status: 'in-progress'
                }),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to start appointment: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Log raw response for debugging
                    console.log("Raw API response:", text.substring(0, 200) + (text.length > 200 ? '...' : ''));
                    
                    // Check if response contains HTML error indicators
                    if (text.includes('<br />') || text.includes('<!DOCTYPE') || text.includes('<html>')) {
                        throw new Error('Server returned HTML instead of JSON. Check server logs for PHP errors.');
                    }
                    
                    const cleanedText = cleanJsonText(text);
                    if (!cleanedText) {
                        throw new Error('Empty response from server');
                    }
                    
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    console.error('Response text:', text.substring(0, 500));
                    throw new Error('Invalid response format from server: ' + e.message);
                }
            })
            .then(data => {
                if (data.status === 'success') {
                        showAlert('appointmentAlert', 'success', 'Appointment started successfully');
                    // Refresh appointments
                    fetchAppointments();
                    } else {
                    throw new Error(data.message || 'Failed to start appointment');
                }
            })
            .catch(error => {
                console.error('Error starting appointment:', error);
                showAlert('appointmentAlert', 'danger', 'Error starting appointment: ' + error.message);
            });
        }

        // Complete an appointment
        function completeAppointment(appointmentId) {
            if (!confirm('Complete this appointment? This will mark the patient as seen.')) {
                return;
            }
            
            fetch(`../api/appointment.php?action=update_status`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    id: appointmentId,
                    status: 'completed'
                }),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to complete appointment: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Log raw response for debugging
                    console.log("Raw API response:", text.substring(0, 200) + (text.length > 200 ? '...' : ''));
                    
                    // Check if response contains HTML error indicators
                    if (text.includes('<br />') || text.includes('<!DOCTYPE') || text.includes('<html>')) {
                        throw new Error('Server returned HTML instead of JSON. Check server logs for PHP errors.');
                    }
                    
                    const cleanedText = cleanJsonText(text);
                    if (!cleanedText) {
                        throw new Error('Empty response from server');
                    }
                    
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    console.error('Response text:', text.substring(0, 500));
                    throw new Error('Invalid response format from server: ' + e.message);
                }
            })
            .then(data => {
                if (data.status === 'success') {
                        showAlert('appointmentAlert', 'success', 'Appointment completed successfully');
                    // Refresh appointments
                    fetchAppointments();
                    } else {
                    throw new Error(data.message || 'Failed to complete appointment');
                }
            })
            .catch(error => {
                console.error('Error completing appointment:', error);
                showAlert('appointmentAlert', 'danger', 'Error completing appointment: ' + error.message);
            });
        }

        // Skip a patient in the queue
        function skipPatient(appointmentId) {
            if (!confirm('Skip this patient? They will be marked as skipped in the queue.')) {
                return;
            }
            
            fetch(`../api/appointment.php?action=update_status`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    id: appointmentId,
                    status: 'skipped'
                }),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to skip patient: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Log raw response for debugging
                    console.log("Raw API response:", text.substring(0, 200) + (text.length > 200 ? '...' : ''));
                    
                    // Check if response contains HTML error indicators
                    if (text.includes('<br />') || text.includes('<!DOCTYPE') || text.includes('<html>')) {
                        throw new Error('Server returned HTML instead of JSON. Check server logs for PHP errors.');
                    }
                    
                    const cleanedText = cleanJsonText(text);
                    if (!cleanedText) {
                        throw new Error('Empty response from server');
                    }
                    
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    console.error('Response text:', text.substring(0, 500));
                    throw new Error('Invalid response format from server: ' + e.message);
                }
            })
            .then(data => {
                if (data.status === 'success') {
                        showAlert('appointmentAlert', 'success', 'Patient skipped successfully');
                    // Refresh appointments
                    fetchAppointments();
            } else {
                    throw new Error(data.message || 'Failed to skip patient');
                }
            })
            .catch(error => {
                console.error('Error skipping patient:', error);
                showAlert('appointmentAlert', 'danger', 'Error skipping patient: ' + error.message);
            });
        }

        // View appointment details
        function viewAppointmentDetails(appointmentId) {
            fetch(`../api/appointment.php?id=${appointmentId}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to get appointment: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (!data || typeof data !== 'object') {
                    throw new Error('Invalid appointment data received');
                }
                
                // Format date and time
                const formattedDate = new Date(data.appointment_date).toLocaleDateString();
                const formattedTime = data.appointment_time ? data.appointment_time.substring(0, 5) : 'N/A';
                
                // Check if this is a walk-in appointment
                const isWalkIn = data.is_walkin === 1 || data.is_walkin === '1' || data.is_walkin === true;
                const walkInBadge = isWalkIn ? '<span class="badge bg-info ms-1">Walk-in</span>' : '';
                
                // Create modal to display appointment details
                const statusBadge = getStatusBadge(data.status || 'unknown');
                
                // Format created_at date if available
                const createdDate = data.created_at ? new Date(data.created_at).toLocaleString() : 'N/A';
                
                // Calculate wait time if applicable
                let waitTimeHtml = '';
                if (data.status === 'waiting' || data.status === 'scheduled' || data.status === 'in-progress') {
                    const createdAt = data.created_at ? new Date(data.created_at) : null;
                    
                    if (createdAt) {
                        const currentTime = new Date();
                        const waitMinutes = Math.floor((currentTime - createdAt) / (1000 * 60));
                        
                        const waitClass = waitMinutes > 30 ? 'danger' : waitMinutes > 15 ? 'warning' : 'success';
                        waitTimeHtml = `
                            <div class="alert alert-${waitClass} mb-3">
                                <strong>Wait Time:</strong> ${waitMinutes} minutes
                            </div>
                        `;
                    }
                }
                
                // Generate queue status info
                let queueStatusHtml = '';
                if (data.queue_number) {
                    queueStatusHtml = `
                        <div class="row mb-3">
                            <div class="col-12">
                                <div class="card border-primary">
                                    <div class="card-header bg-primary text-white">
                                        <h6 class="mb-0">Queue Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h5 class="mb-0">Queue Number: <span class="badge bg-primary">${data.queue_number}</span></h5>
                                            <span>${statusBadge}</span>
                                        </div>
                                        ${waitTimeHtml}
                                        <p><strong>Added to Queue:</strong> ${createdDate}</p>
                                        <p><strong>Last Update:</strong> ${data.updated_at ? new Date(data.updated_at).toLocaleString() : 'N/A'}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                }
                
                        const modalHtml = `
                    <div class="modal fade" id="appointmentDetailsModal" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg">
                                    <div class="modal-content">
                                <div class="modal-header ${isWalkIn ? 'bg-info text-white' : 'bg-primary text-white'}">
                                    <h5 class="modal-title">Appointment Details ${walkInBadge}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                    ${queueStatusHtml}
                                            <div class="row mb-3">
                                                <div class="col-md-6">
                                            <h6>Patient Information</h6>
                                            <p><strong>Name:</strong> ${data.patient_name || 'N/A'}</p>
                                            <p><strong>Email:</strong> ${data.patient_email || 'N/A'}</p>
                                            <p><strong>Phone:</strong> ${data.patient_phone || 'N/A'}</p>
                                                </div>
                                                <div class="col-md-6">
                                            <h6>Appointment Information</h6>
                                            <p><strong>Doctor:</strong> ${data.doctor_name || 'N/A'}</p>
                                            <p><strong>Date & Time:</strong> ${formattedDate} ${formattedTime}</p>
                                            <p><strong>Purpose:</strong> ${data.purpose || 'N/A'}</p>
                                                </div>
                                            </div>
                                    <div class="row">
                                                <div class="col-12">
                                            <h6>Medical Information</h6>
                                            <p><strong>Action:</strong> ${data.action || 'No action specified'}</p>
                                            <p><strong>Notes:</strong> ${data.notes || 'No notes available'}</p>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                    ${data.status === 'scheduled' || data.status === 'waiting' ? `
                                        <button type="button" class="btn btn-success" onclick="startAppointment(${data.id}); $('#appointmentDetailsModal').modal('hide');">
                                            <i class="mdi mdi-play"></i> Start Appointment
                                                </button>
                                        <button type="button" class="btn btn-warning" onclick="skipPatient(${data.id}); $('#appointmentDetailsModal').modal('hide');">
                                            <i class="mdi mdi-skip-next"></i> Skip Patient
                                                </button>
                                    ` : ''}
                                    ${data.status === 'in-progress' ? `
                                        <button type="button" class="btn btn-info" onclick="completeAppointment(${data.id}); $('#appointmentDetailsModal').modal('hide');">
                                            <i class="mdi mdi-check"></i> Complete Appointment
                                                </button>
                                            ` : ''}
                                    ${data.status === 'skipped' ? `
                                        <button type="button" class="btn btn-outline-primary" onclick="restorePatient(${data.id}); $('#appointmentDetailsModal').modal('hide');">
                                            <i class="mdi mdi-restore"></i> Restore to Queue
                                                </button>
                                            ` : ''}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                        
                        // Add modal to the page and show it
                        $('body').append(modalHtml);
                const modal = new bootstrap.Modal(document.getElementById('appointmentDetailsModal'));
                        modal.show();
                        
                        // Clean up the modal when it's hidden
                $('#appointmentDetailsModal').on('hidden.bs.modal', function () {
                            $(this).remove();
                        });
            })
            .catch(error => {
                console.error('Error in viewAppointmentDetails:', error);
                showAlert('appointmentAlert', 'danger', 'Error loading appointment details: ' + error.message);
            });
        }

        // Delete appointment
        function deleteAppointment(appointmentId) {
            if (!confirm('Are you sure you want to delete this appointment? This cannot be undone.')) {
                return;
            }
            
            fetch(`../api/appointment.php?id=${appointmentId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to delete appointment: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                        showAlert('appointmentAlert', 'success', 'Appointment deleted successfully');
                    // Refresh appointments
                        fetchQueuesOverview();
                    fetchAppointments();
                    } else {
                    throw new Error(data.message || 'Failed to delete appointment');
                }
            })
            .catch(error => {
                console.error('Error in deleteAppointment:', error);
                showAlert('appointmentAlert', 'danger', 'Error deleting appointment: ' + error.message);
            });
        }

        // Manage queue actions like assigning queue numbers
        function manageQueueAction(doctorId, date, action) {
            console.log(`Performing queue action: ${action} for doctor ${doctorId} on date ${date}`);
            
            // Default to today if date not provided
            if (!date) {
                date = today;
            }
            
            // Show appropriate confirmation message
            let confirmMessage = 'Proceed with this queue action?';
            if (action === 'assign_queue') {
                confirmMessage = 'Assign queue numbers to all scheduled patients for this doctor?';
            }
            
            if (!confirm(confirmMessage)) {
                return;
            }
            
            // Show loading indicator
            showAlert('appointmentAlert', 'info', `<i class="mdi mdi-loading mdi-spin"></i> Processing queue action...`);
            
            fetch(`../api/appointment.php?action=${action}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    doctor_id: doctorId,
                    date: date
                }),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to perform queue action: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    // Log the raw response for debugging
                    console.log('Raw queue action response:', text);
                    
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    // Prepare a detailed success message
                    let successMessage = data.message || 'Queue action performed successfully';
                    
                    // Add more details for specific actions
                    if (action === 'assign_queue' && data.assigned_count) {
                        successMessage = `Queue numbers assigned to ${data.assigned_count} patient(s)`;
                    }
                    
                    showAlert('appointmentAlert', 'success', successMessage);
                    
                    // Refresh queues and appointments
                    fetchQueuesOverview();
                    fetchAppointments();
                    
                    // If the master view is open, refresh it too
                    if ($('#masterQueueView').is(':visible')) {
                        const doctors = [];
                        doctors.push({id: doctorId});
                        populateMasterQueueView(doctors);
                    }
                } else {
                    throw new Error(data.message || 'Failed to perform queue action');
                }
            })
            .catch(error => {
                console.error('Error in manageQueueAction:', error);
                showAlert('appointmentAlert', 'danger', 'Error performing queue action: ' + error.message);
            });
        }

        // Function to register a walk-in patient
        function registerWalkIn() {
            // Reset form and alert
            document.getElementById('walkInForm').reset();
            document.getElementById('walkInAlert').innerHTML = '';
            
            // Set today's date
            const today = new Date();
            const dateString = today.toISOString().split('T')[0];
            document.getElementById('walkInDob').max = dateString; // Prevent future dates
            
            // Populate doctor dropdown
            const doctorDropdown = document.getElementById('walkInDoctor');
            doctorDropdown.innerHTML = '<option value="">Loading doctors...</option>';
            
            fetch('../api/doctor.php', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`Failed to load doctors: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing doctor data:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(doctors => {
                // Clear loading option
                doctorDropdown.innerHTML = '<option value="">Select Doctor</option>';
                
                // Add doctors to dropdown
                if (Array.isArray(doctors) && doctors.length > 0) {
                    doctors.forEach(doctor => {
                        const option = document.createElement('option');
                        option.value = doctor.id;
                        option.textContent = `Dr. ${doctor.full_name} (${doctor.specialization || 'General'})`;
                        doctorDropdown.appendChild(option);
                    });
                } else {
                    doctorDropdown.innerHTML += '<option value="" disabled>No doctors available</option>';
                }
            })
            .catch(error => {
                console.error('Error loading doctors:', error);
                doctorDropdown.innerHTML = '<option value="">Error loading doctors</option>';
            });
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('walkInModal'));
            modal.show();
        }

        // Submit walk-in patient registration
        function submitWalkIn() {
            // Get form data
            const fullName = document.getElementById('walkInFullName').value;
            const email = document.getElementById('walkInEmail').value;
            const phone = document.getElementById('walkInPhone').value;
            const gender = document.getElementById('walkInGender').value;
            const dob = document.getElementById('walkInDob').value;
            const purpose = document.getElementById('walkInPurpose').value;
            const doctorId = document.getElementById('walkInDoctor').value;
            const notes = document.getElementById('walkInNotes').value;
            
            // Validate required fields
            if (!fullName || !email || !phone || !gender || !dob || !purpose || !doctorId) {
                showAlert('walkInAlert', 'danger', 'Please fill in all required fields');
                return;
            }
            
            // Generate a random password for the patient (they can reset it later)
            // Make it more readable for patients - combination of letters and numbers
            const randomPassword = Math.random().toString(36).substring(2, 6) + Math.random().toString(36).substring(2, 6);
            
            // Create patient data
            const patientData = {
                full_name: fullName,
                email: email,
                password: randomPassword, // Random password
                phone: phone,
                role: 'patient',
                dob: dob,
                gender: gender,
                appointment: {
                    appointment_date: new Date().toISOString().split('T')[0], // Today
                    appointment_time: new Date().toTimeString().substring(0, 5), // Current time
                    doctor_id: doctorId,
                    purpose: purpose,
                    status: 'scheduled',
                    notes: notes,
                    is_walkin: true, // Set this to true instead of is_walk_in
                    assign_queue: true // This ensures immediate queue assignment
                }
            };
            
            // Update button to show loading state
            const submitButton = document.querySelector('#walkInModal .modal-footer button[onclick="submitWalkIn()"]');
            const originalButtonText = submitButton.innerHTML;
            submitButton.disabled = true;
            submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Registering...';
            
            // Send data to server
            fetch('../api/patient.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(patientData),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => {
                        try {
                            const errorData = JSON.parse(text);
                            throw new Error(errorData.message || `Failed to register walk-in patient: ${response.status}`);
                        } catch (e) {
                            throw new Error(`Failed to register walk-in patient: ${response.status}`);
                        }
                    });
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    // Hide the registration modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('walkInModal'));
                    modal.hide();
                    
                    // Success message with queue number if available
                    let successMessage = 'Walk-in patient registered successfully';
                    if (data.queue_number) {
                        successMessage += ` and assigned queue number ${data.queue_number}`;
                    }
                    
                    // Show success alert on the appointments page
                    showAlert('appointmentAlert', 'success', successMessage);
                    
                    // Display patient credentials modal
                    showPatientCredentialsModal({
                        name: fullName,
                        email: email,
                        password: randomPassword,
                        queue_number: data.queue_number
                    });
                    
                    // Refresh appointments
                    fetchAppointments();
                    
                    // If we're currently on appointments view, refresh, otherwise switch to it
                    if (!$('#appointmentsSection').is(':visible')) {
                        loadAppointments();
                    }
                } else {
                    throw new Error(data.message || 'Failed to register walk-in patient');
                }
            })
            .catch(error => {
                console.error('Error registering walk-in patient:', error);
                showAlert('walkInAlert', 'danger', 'Error: ' + error.message);
                
                // Reset button state
                submitButton.disabled = false;
                submitButton.innerHTML = originalButtonText;
            });
        }

        // Show patient credentials after registration
        function showPatientCredentialsModal(patient) {
            // Create HTML for the modal
            const modalHtml = `
                <div class="modal fade" id="credentialsModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header bg-success text-white">
                                <h5 class="modal-title">Patient Account Created</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                ${patient.queue_number ? `
                                <div class="alert alert-success mb-3">
                                    <div class="d-flex align-items-center">
                                        <div class="fs-1 me-3">
                                            <i class="mdi mdi-numeric"></i>
                                        </div>
                                        <div>
                                            <h4 class="alert-heading mb-1">Queue Number: ${patient.queue_number}</h4>
                                            <p class="mb-0">Patient has been successfully added to today's queue!</p>
                                        </div>
                                    </div>
                                </div>
                                ` : ''}
                                
                                <div class="alert alert-info">
                                    <p><strong>Please provide these login credentials to the patient:</strong></p>
                                    <p>They can use these to check their queue status online.</p>
                                </div>
                                
                                <div class="card p-3 mb-3 bg-light" id="credentialsCard">
                                    <h6>Patient Login Information</h6>
                                    <hr>
                                    <p><strong>Name:</strong> ${patient.name}</p>
                                    <p><strong>Email:</strong> ${patient.email}</p>
                                    <p><strong>Password:</strong> ${patient.password}</p>
                                    ${patient.queue_number ? `<p><strong>Queue Number:</strong> ${patient.queue_number}</p>` : ''}
                                    <p><strong>Login URL:</strong> ${window.location.origin}/login.php</p>
                                </div>
                                
                                <p class="small text-muted">Note: The patient can change their password after logging in.</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-primary" onclick="printCredentials()">
                                    <i class="mdi mdi-printer"></i> Print
                                </button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // Add modal to the page
            $('body').append(modalHtml);
            
            // Show the modal
            const modal = new bootstrap.Modal(document.getElementById('credentialsModal'));
            modal.show();
            
            // Clean up the modal when it's hidden
            $('#credentialsModal').on('hidden.bs.modal', function () {
                $(this).remove();
            });
        }

        // Print patient credentials
        function printCredentials() {
            const printContents = document.getElementById('credentialsCard').innerHTML;
            const originalContents = document.body.innerHTML;
            
            // Create a styled print version
            const printPage = `
                <html>
                    <head>
                        <title>Patient Credentials</title>
                        <style>
                            body { font-family: Arial, sans-serif; padding: 20px; }
                            .card { border: 1px solid #ccc; padding: 15px; border-radius: 5px; max-width: 500px; margin: 0 auto; }
                            h6 { margin-top: 0; font-size: 16px; }
                            hr { border: 0; border-top: 1px solid #eee; margin: 10px 0; }
                            p { margin: 5px 0; }
                            .footer { margin-top: 20px; font-size: 12px; text-align: center; color: #777; }
                        </style>
                    </head>
                    <body>
                        <div class="card">
                            ${printContents}
                        </div>
                        <div class="footer">
                            <p>RHU Health System | ${new Date().toLocaleDateString()}</p>
                        </div>
                    </body>
                </html>
            `;
            
            // Open print window
            const printWindow = window.open('', '_blank');
            printWindow.document.open();
            printWindow.document.write(printPage);
            printWindow.document.close();
            
            // Trigger print when content is loaded
            printWindow.onload = function() {
                printWindow.focus();
                printWindow.print();
                printWindow.onafterprint = function() {
                    printWindow.close();
                };
            };
        }

        // Populate the master queue view with all patients across all doctors
        function populateMasterQueueView(doctors) {
            const tableBody = document.querySelector('#masterQueueTable tbody');
            tableBody.innerHTML = '<tr><td colspan="7" class="text-center"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Loading all patients...</td></tr>';
            
            const today = new Date().toISOString().split('T')[0];
            const currentTime = new Date();
            let allPatients = [];
            let completedDoctors = 0;
            
            // Fetch queues for all doctors
            doctors.forEach(function(doctor) {
                fetchDoctorQueue(doctor, today, function(queueData) {
                    completedDoctors++;
                    
                    if (queueData && queueData.status === 'success') {
                        console.log(`Processing master queue data for Dr. ${doctor.full_name}:`, queueData);
                        
                        // Add doctor info to each patient
                        const addDoctorInfo = (patient) => {
                            if (patient) {
                                patient.doctor_name = doctor.full_name;
                                patient.doctor_id = doctor.id;
                                return patient;
                            }
                            return null;
                        };
                        
                        // Add current patient
                        if (queueData.current) {
                            const currentPatient = addDoctorInfo(queueData.current);
                            currentPatient.status = 'in-progress';
                            allPatients.push(currentPatient);
                        }
                        
                        // Add next patient
                        if (queueData.next) {
                            const nextPatient = addDoctorInfo(queueData.next);
                            nextPatient.status = 'next';
                            allPatients.push(nextPatient);
                        }
                        
                        // Add waiting patients
                        if (queueData.waiting && queueData.waiting.length > 0) {
                            queueData.waiting.forEach(patient => {
                                const waitingPatient = addDoctorInfo(patient);
                                // If the patient already has a status, respect it, otherwise mark as waiting
                                waitingPatient.status = patient.status === 'scheduled' ? 'waiting' : (patient.status || 'waiting');
                                allPatients.push(waitingPatient);
                            });
                        }
                        
                        // If there are appointments array, process them too
                        if (queueData.appointments && queueData.appointments.length > 0) {
                            queueData.appointments.forEach(patient => {
                                // Skip patients that we've already processed via current/next/waiting
                                const alreadyAdded = allPatients.some(p => p.id === patient.id);
                                if (!alreadyAdded) {
                                    const appointmentPatient = addDoctorInfo(patient);
                                    
                                    // Map 'scheduled' status to 'waiting' for display purposes
                                    if (patient.status === 'scheduled') {
                                        appointmentPatient.status = 'waiting';
                                    } else {
                                        appointmentPatient.status = patient.status;
                                    }
                                    
                                    allPatients.push(appointmentPatient);
                                }
                            });
                        }
                        
                        // Add completed patients
                        if (queueData.completed && queueData.completed.length > 0) {
                            queueData.completed.forEach(patient => {
                                const completedPatient = addDoctorInfo(patient);
                                completedPatient.status = 'completed';
                                allPatients.push(completedPatient);
                            });
                        }
                        
                        // Add skipped patients
                        if (queueData.skipped && queueData.skipped.length > 0) {
                            queueData.skipped.forEach(patient => {
                                const skippedPatient = addDoctorInfo(patient);
                                skippedPatient.status = 'skipped';
                                allPatients.push(skippedPatient);
                            });
                        }
                    }
                    
                    // When all doctors are processed, display the patients
                    if (completedDoctors >= doctors.length) {
                        // Remove duplicate patients (by ID)
                        const uniquePatients = [];
                        const seen = new Set();
                        
                        allPatients.forEach(patient => {
                            if (!seen.has(patient.id)) {
                                seen.add(patient.id);
                                uniquePatients.push(patient);
                            }
                        });
                        
                        console.log(`Total unique patients for master queue: ${uniquePatients.length}`);
                        displayMasterQueueTable(uniquePatients);
                    }
                });
            });
        }

        // Display all patients in the master queue table
        function displayMasterQueueTable(patients) {
            const tableBody = document.querySelector('#masterQueueTable tbody');
            tableBody.innerHTML = '';
            
            if (!patients || patients.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="7" class="text-center">No patients in queue today</td></tr>';
                return;
            }
            
            // Sort patients: first by status priority, then by queue number
            const statusPriority = {
                'in-progress': 1,
                'next': 2,
                'waiting': 3,
                'scheduled': 3, // Treat scheduled same as waiting for sorting
                'skipped': 4,
                'completed': 5
            };
            
            patients.sort((a, b) => {
                // First sort by status priority
                const statusDiff = (statusPriority[a.status] || 99) - (statusPriority[b.status] || 99);
                if (statusDiff !== 0) return statusDiff;
                
                // Then sort by queue number
                const queueA = parseInt(a.queue_number) || 999;
                const queueB = parseInt(b.queue_number) || 999;
                if (queueA !== queueB) return queueA - queueB;
                
                // If queue numbers are the same, sort by appointment time
                const timeA = a.appointment_time || '00:00:00';
                const timeB = b.appointment_time || '00:00:00';
                return timeA.localeCompare(timeB);
            });
            
            // Calculate current time for wait duration
            const currentTime = new Date();
            
            // Create table rows
            patients.forEach(patient => {
                // Format appointment time
                const appointmentTime = patient.appointment_time ? patient.appointment_time.substring(0, 5) : 'N/A';
                
                // Calculate wait time if appointment_timestamp is available
                let waitTime = '-';
                if (patient.appointment_timestamp) {
                    const appointmentDate = new Date(patient.appointment_timestamp);
                    const waitMinutes = Math.floor((currentTime - appointmentDate) / (1000 * 60));
                    
                    // Format wait time with appropriate class
                    const waitClass = waitMinutes > 30 ? 'text-danger' : waitMinutes > 15 ? 'text-warning' : 'text-success';
                    waitTime = `<span class="${waitClass}">${waitMinutes} min</span>`;
                } else if (patient.created_at) {
                    // Fallback to created_at if available
                    const createdAt = new Date(patient.created_at);
                    const waitMinutes = Math.floor((currentTime - createdAt) / (1000 * 60));
                    
                    // Format wait time with appropriate class
                    const waitClass = waitMinutes > 30 ? 'text-danger' : waitMinutes > 15 ? 'text-warning' : 'text-success';
                    waitTime = `<span class="${waitClass}">${waitMinutes} min</span>`;
                }
                
                // Check if walk-in
                const isWalkin = patient.is_walkin === 1 || patient.is_walkin === '1' || patient.is_walkin === true;
                const walkinBadge = isWalkin ? '<span class="badge bg-info ms-1">Walk-in</span>' : '';
                
                // Get status badge
                let statusBadge = '';
                let statusClass = '';
                
                switch (patient.status) {
                    case 'in-progress':
                        statusBadge = '<span class="badge bg-info">In Progress</span>';
                        statusClass = 'table-info';
                        break;
                    case 'next':
                        statusBadge = '<span class="badge bg-primary">Next</span>';
                        statusClass = 'table-primary';
                        break;
                    case 'waiting':
                    case 'scheduled':
                        statusBadge = '<span class="badge bg-warning">Waiting</span>';
                        statusClass = '';
                        break;
                    case 'completed':
                        statusBadge = '<span class="badge bg-success">Completed</span>';
                        statusClass = 'table-success';
                        break;
                    case 'skipped':
                        statusBadge = '<span class="badge bg-warning text-dark">Skipped</span>';
                        statusClass = 'table-warning';
                        break;
                    case 'no-show':
                        statusBadge = '<span class="badge bg-danger">No Show</span>';
                        statusClass = 'table-danger';
                        break;
                    case 'cancelled':
                        statusBadge = '<span class="badge bg-secondary">Cancelled</span>';
                        statusClass = 'table-secondary';
                        break;
                    default:
                        statusBadge = '<span class="badge bg-secondary">Unknown</span>';
                        statusClass = '';
                }
                
                // Create row with appropriate status class
                const row = document.createElement('tr');
                if (statusClass) {
                    row.classList.add(statusClass);
                }
                
                // Actions based on status
                let actions = '';
                if (patient.status === 'waiting' || patient.status === 'scheduled') {
                    actions = `
                        <button class="btn btn-sm btn-success" onclick="startAppointment(${patient.id})" title="Start appointment">
                            <i class="mdi mdi-play"></i> Start
                        </button>
                        <button class="btn btn-sm btn-warning" onclick="skipPatient(${patient.id})" title="Skip patient">
                            <i class="mdi mdi-skip-next"></i> Skip
                        </button>
                    `;
                } else if (patient.status === 'in-progress') {
                    actions = `
                        <button class="btn btn-sm btn-info" onclick="completeAppointment(${patient.id})" title="Complete appointment">
                            <i class="mdi mdi-check"></i> Complete
                        </button>
                    `;
                } else if (patient.status === 'skipped') {
                    actions = `
                        <button class="btn btn-sm btn-outline-primary" onclick="restorePatient(${patient.id})" title="Restore to waiting">
                            <i class="mdi mdi-restore"></i> Restore
                        </button>
                    `;
                } else if (patient.status === 'completed') {
                    actions = `
                        <button class="btn btn-sm btn-outline-secondary" onclick="viewAppointmentDetails(${patient.id})" title="View details">
                            <i class="mdi mdi-eye"></i> View
                        </button>
                    `;
                } else {
                    actions = `
                        <button class="btn btn-sm btn-outline-secondary" onclick="viewAppointmentDetails(${patient.id})" title="View details">
                            <i class="mdi mdi-eye"></i> View
                        </button>
                    `;
                }
                
                row.innerHTML = `
                    <td><strong>${patient.queue_number || '-'}</strong></td>
                    <td>${patient.patient_name} ${walkinBadge}</td>
                    <td>Dr. ${patient.doctor_name}</td>
                    <td>${appointmentTime}</td>
                    <td>${waitTime}</td>
                    <td>${statusBadge}</td>
                    <td>${actions}</td>
                `;
                
                tableBody.appendChild(row);
            });
        }

        // Restore a skipped patient back to waiting
        function restorePatient(appointmentId) {
            if (!confirm('Restore this patient to the waiting queue?')) {
                return;
            }
            
            fetch(`../api/appointment.php?action=update_status`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    id: appointmentId,
                    status: 'scheduled'
                }),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.href = '../login.php';
                        throw new Error('Session expired. Please log in again.');
                    }
                    throw new Error(`Failed to restore patient: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const cleanedText = cleanJsonText(text);
                    return JSON.parse(cleanedText);
                } catch (e) {
                    console.error('Error parsing response:', e);
                    throw new Error('Invalid response format from server');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    showAlert('appointmentAlert', 'success', 'Patient restored to waiting queue');
                    // Refresh appointments
                    fetchAppointments();
                } else {
                    throw new Error(data.message || 'Failed to restore patient');
                }
            })
            .catch(error => {
                console.error('Error restoring patient:', error);
                showAlert('appointmentAlert', 'danger', 'Error restoring patient: ' + error.message);
            });
        }

        // Function to assign queue numbers to all doctors' queues
        function assignAllQueueNumbers(doctors, date) {
            if (!confirm('Assign queue numbers to all patients for all doctors? This will organize the queues for today.')) {
                return;
            }
            
            const assignButton = document.getElementById('assignAllQueueNumbers');
            assignButton.innerHTML = '<i class="mdi mdi-loading mdi-spin"></i> Assigning...';
            assignButton.disabled = true;
            
            let processed = 0;
            let successCount = 0;
            
            // Process each doctor
            doctors.forEach(doctor => {
                console.log(`Assigning queue numbers for Dr. ${doctor.full_name}`);
                
                fetch(`../api/appointment.php?action=assign_queue`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        doctor_id: doctor.id,
                        date: date
                    }),
                    credentials: 'same-origin'
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`Failed to assign queue numbers for Dr. ${doctor.full_name}: ${response.status}`);
                    }
                    return response.text();
                })
                .then(text => {
                    try {
                        const cleanedText = cleanJsonText(text);
                        return JSON.parse(cleanedText);
                    } catch (e) {
                        console.error(`Error parsing response for Dr. ${doctor.full_name}:`, e);
                        throw new Error('Invalid response format from server');
                    }
                })
                .then(data => {
                    processed++;
                    
                    if (data.status === 'success') {
                        successCount++;
                        console.log(`Successfully assigned queue numbers for Dr. ${doctor.full_name}`);
                    } else {
                        console.warn(`Failed to assign queue numbers for Dr. ${doctor.full_name}: ${data.message}`);
                    }
                    
                    // If all doctors processed, show result
                    if (processed === doctors.length) {
                        assignButton.disabled = false;
                        assignButton.innerHTML = '<i class="mdi mdi-refresh"></i> Assign All Queue Numbers';
                        
                        if (successCount === doctors.length) {
                            showAlert('appointmentAlert', 'success', `Queue numbers assigned for all ${doctors.length} doctors.`);
                        } else {
                            showAlert('appointmentAlert', 'warning', `Queue numbers assigned for ${successCount} out of ${doctors.length} doctors.`);
                        }
                        
                        // Refresh the appointments display
                        fetchAppointments();
                    }
                })
                .catch(error => {
                    processed++;
                    console.error(`Error assigning queue numbers for Dr. ${doctor.full_name}:`, error);
                    
                    // If all doctors processed, show result
                    if (processed === doctors.length) {
                        assignButton.disabled = false;
                        assignButton.innerHTML = '<i class="mdi mdi-refresh"></i> Assign All Queue Numbers';
                        
                        if (successCount === doctors.length) {
                            showAlert('appointmentAlert', 'success', `Queue numbers assigned for all ${doctors.length} doctors.`);
                        } else {
                            showAlert('appointmentAlert', 'warning', `Queue numbers assigned for ${successCount} out of ${doctors.length} doctors.`);
                        }
                        
                        // No need to refresh queues anymore
                    }
                });
            });
        }

        function printAllAppointments() {
            const table = document.querySelector('#appointmentsTableBody');
            const rows = table.getElementsByTagName('tr');
            const printWindow = window.open('', '_blank');
            
            const content = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title>All Appointments Report</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 20px; }
                        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background-color: #f5f5f5; }
                        .header { text-align: center; margin-bottom: 20px; }
                        .footer { text-align: center; margin-top: 20px; font-size: 12px; }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h2>RHU Health System</h2>
                        <h3>All Appointments Report</h3>
                        <p>Generated on: ${new Date().toLocaleString()}</p>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Doctor</th>
                                <th>Purpose</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${Array.from(rows).map(row => {
                                const cells = row.getElementsByTagName('td');
                                if (cells.length > 0) {
                                    return `
                                        <tr>
                                            <td>${cells[0]?.textContent || '-'}</td>
                                            <td>${cells[1]?.textContent || '-'}</td>
                                            <td>${cells[2]?.textContent || '-'}</td>
                                            <td>${cells[3]?.textContent || '-'}</td>
                                            <td>${cells[4]?.textContent || '-'}</td>
                                            <td>${cells[5]?.textContent || '-'}</td>
                                        </tr>
                                    `;
                                }
                                return '';
                            }).join('')}
                        </tbody>
                    </table>
                    
                    <div class="footer">
                        <p>This is a computer-generated document. No signature is required.</p>
                        <p>Total Appointments: ${rows.length}</p>
                    </div>
                </body>
                </html>
            `;
            
            printWindow.document.write(content);
            printWindow.document.close();
            
            printWindow.onload = function() {
                printWindow.print();
                printWindow.close();
            };
        }
    </script>

    <!-- Walk-in Registration Modal -->
    <div class="modal fade" id="walkInModal" tabindex="-1" aria-labelledby="walkInModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="walkInModalLabel">Register Walk-in Patient</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="walkInAlert"></div>
                    <form id="walkInForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="walkInFullName" class="form-label">Full Name</label>
                                <input type="text" class="form-control" id="walkInFullName" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="walkInEmail" class="form-label">Email</label>
                                <input type="email" class="form-control" id="walkInEmail" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="walkInPhone" class="form-label">Phone</label>
                                <input type="text" class="form-control" id="walkInPhone" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="walkInGender" class="form-label">Gender</label>
                                <select class="form-select" id="walkInGender" required>
                                    <option value="">Select Gender</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="walkInDob" class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" id="walkInDob" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="walkInPurpose" class="form-label">Visit Purpose</label>
                                <select class="form-select" id="walkInPurpose" required>
                                    <option value="">Select Purpose</option>
                                    <option value="Consultation">Consultation</option>
                                    <option value="Check-up">Check-up</option>
                                    <option value="Follow-up">Follow-up</option>
                                    <option value="Vaccination">Vaccination</option>
                                    <option value="Laboratory">Laboratory Test</option>
                                    <option value="Prescription">Prescription Refill</option>
                                    <option value="Emergency">Emergency</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="walkInDoctor" class="form-label">Assign Doctor</label>
                                <select class="form-select" id="walkInDoctor" required>
                                    <option value="">Select Doctor</option>
                                    <!-- Will be populated dynamically -->
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="walkInNotes" class="form-label">Notes</label>
                                <textarea class="form-control" id="walkInNotes" rows="2"></textarea>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="submitWalkIn()">
                        <i class="mdi mdi-account-plus me-1"></i> Register & Queue
                    </button>
                </div>
            </div>
        </div>
    </div>
</body>
</html> 