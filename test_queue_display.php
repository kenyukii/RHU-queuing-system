<?php
// Start session to simulate being logged in
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'patient';
$_SESSION['username'] = 'test_patient';

// Get the database connection
require_once 'config.php';
$conn = null;
if (isset($db)) {
    $conn = $db->getConnection();
} else {
    require_once 'config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
}

// Get today's appointments for display
$today = date('Y-m-d');

// Get queue information from the database using the same function from appointment.php
function getQueueStatus($conn, $doctorId, $appointmentDate) {
    try {
        // Validate input parameters
        if (!$doctorId) {
            return [
                'status' => 'error', 
                'message' => 'Doctor ID is required for queue status'
            ];
        }
        
        // Get all appointments for the doctor on the given date with patient info
        $query = "SELECT a.id, a.patient_id, a.queue_number, a.status, a.purpose, a.timer_started_at, 
                TIMESTAMPDIFF(MINUTE, a.timer_started_at, CURRENT_TIMESTAMP) as elapsed_minutes,
                a.appointment_time, p.full_name as patient_name 
                FROM appointments a
                JOIN patients p ON a.patient_id = p.id
                WHERE a.doctor_id = ? AND a.appointment_date = ? 
                ORDER BY a.queue_number ASC, a.appointment_time ASC";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("is", $doctorId, $appointmentDate);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $appointments = [];
        $currentAppointment = null;
        $nextAppointment = null;
        $waitingAppointments = [];
        $completedAppointments = [];
        $skippedAppointments = [];
        
        while ($row = $result->fetch_assoc()) {
            // Ensure all fields exist to avoid undefined issues
            $row['queue_number'] = isset($row['queue_number']) ? (int)$row['queue_number'] : null;
            $row['patient_name'] = isset($row['patient_name']) ? $row['patient_name'] : 'Unknown Patient';
            $row['purpose'] = isset($row['purpose']) ? $row['purpose'] : 'General Visit';
            $row['appointment_time'] = isset($row['appointment_time']) ? $row['appointment_time'] : '00:00:00';
            $row['status'] = isset($row['status']) ? $row['status'] : 'scheduled';
            $row['patient_id'] = isset($row['patient_id']) ? (int)$row['patient_id'] : 0;
            
            // Add elapsed_minutes if timer_started_at is set
            if (isset($row['timer_started_at']) && $row['timer_started_at']) {
                $row['elapsed_minutes'] = (int)$row['elapsed_minutes'];
            } else {
                $row['elapsed_minutes'] = 0;
                $row['timer_started_at'] = null;
            }
            
            $appointments[] = $row;
            
            // Categorize by status
            switch ($row['status']) {
                case 'in-progress':
                    $currentAppointment = $row;
                    break;
                case 'scheduled':
                    // If no next appointment is set yet, or this one has an earlier queue number
                    if ($nextAppointment === null) {
                        $nextAppointment = $row;
                    } else {
                        $waitingAppointments[] = $row;
                    }
                    break;
                case 'completed':
                    $completedAppointments[] = $row;
                    break;
                case 'skipped':
                    $skippedAppointments[] = $row;
                    break;
                default:
                    break;
            }
        }
        
        // Make sure 'waiting' doesn't include the next appointment to avoid duplication
        if ($nextAppointment !== null) {
            $waitingAppointments = array_filter($waitingAppointments, function($appt) use ($nextAppointment) {
                return $appt['id'] !== $nextAppointment['id'];
            });
        }
        
        // Calculate totals for summary display
        $total_waiting = count($waitingAppointments) + ($nextAppointment ? 1 : 0);
        $total_completed = count($completedAppointments);
        $total_skipped = count($skippedAppointments);
        
        return [
            'status' => 'success',
            'message' => 'Queue status retrieved successfully',
            'appointments' => $appointments,
            'current' => $currentAppointment,
            'next' => $nextAppointment,
            'waiting' => array_values($waitingAppointments),
            'completed' => $completedAppointments,
            'skipped' => $skippedAppointments,
            'total_count' => count($appointments),
            'total_waiting' => $total_waiting,
            'total_completed' => $total_completed,
            'total_skipped' => $total_skipped
        ];
    } catch (Exception $e) {
        return [
            'status' => 'error', 
            'message' => 'Failed to get queue status: ' . $e->getMessage()
        ];
    }
}

// Get all doctors
$doctorQuery = "SELECT id, full_name FROM doctors";
$doctorResult = $conn->query($doctorQuery);
$doctors = [];
while ($row = $doctorResult->fetch_assoc()) {
    $doctors[] = $row;
}

// Get the first doctor's ID or use what's in the URL
$doctorId = isset($_GET['doctor_id']) ? intval($_GET['doctor_id']) : ($doctors[0]['id'] ?? 0);

// Get queue status
$queueData = getQueueStatus($conn, $doctorId, $today);

// Format date for display
function formatDate($date) {
    return date('F j, Y', strtotime($date));
}

// Format time for display
function formatTime($time) {
    return date('g:i A', strtotime($time));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Queue Status Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            padding: 20px;
        }
        .queue-card {
            margin-bottom: 15px;
            border-radius: 10px;
            overflow: hidden;
        }
        .queue-number {
            font-size: 2.5rem;
            font-weight: bold;
        }
        .current {
            background-color: #dcf5dc;
            border-left: 5px solid #28a745;
        }
        .next {
            background-color: #fff3cd;
            border-left: 5px solid #ffc107;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4">Queue Status Test Page</h1>
        <p>Today's date: <?php echo formatDate($today); ?></p>
        
        <div class="card mb-4">
            <div class="card-header">
                <h2>Select Doctor</h2>
            </div>
            <div class="card-body">
                <form method="get" class="mb-3">
                    <div class="row">
                        <div class="col-md-6">
                            <select name="doctor_id" class="form-select">
                                <?php foreach ($doctors as $doctor): ?>
                                <option value="<?php echo $doctor['id']; ?>" <?php echo ($doctor['id'] == $doctorId) ? 'selected' : ''; ?>>
                                    Dr. <?php echo htmlspecialchars($doctor['full_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <button type="submit" class="btn btn-primary">View Queue</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card mb-4">
            <div class="card-header">
                <h2>Raw Queue Data</h2>
            </div>
            <div class="card-body">
                <pre><?php print_r($queueData); ?></pre>
            </div>
        </div>
        
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h3>Current Patient</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($queueData['current']): ?>
                            <div class="text-center">
                                <div class="queue-number"><?php echo $queueData['current']['queue_number'] ?: '-'; ?></div>
                                <h4><?php echo htmlspecialchars($queueData['current']['patient_name']); ?></h4>
                                <p>
                                    <strong>Time:</strong> <?php echo formatTime($queueData['current']['appointment_time']); ?><br>
                                    <strong>Purpose:</strong> <?php echo htmlspecialchars($queueData['current']['purpose']); ?><br>
                                    <strong>Elapsed:</strong> <?php echo $queueData['current']['elapsed_minutes']; ?> minutes
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="text-center">
                                <p>No patient currently being seen</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header bg-warning text-dark">
                        <h3>Next Patient</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($queueData['next']): ?>
                            <div class="text-center">
                                <div class="queue-number"><?php echo $queueData['next']['queue_number'] ?: '-'; ?></div>
                                <h4><?php echo htmlspecialchars($queueData['next']['patient_name']); ?></h4>
                                <p>
                                    <strong>Time:</strong> <?php echo formatTime($queueData['next']['appointment_time']); ?><br>
                                    <strong>Purpose:</strong> <?php echo htmlspecialchars($queueData['next']['purpose']); ?>
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="text-center">
                                <p>No patients waiting</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h3>Queue Summary</h3>
                    </div>
                    <div class="card-body">
                        <ul class="list-group">
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Total Appointments
                                <span class="badge bg-primary rounded-pill"><?php echo $queueData['total_count']; ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Waiting
                                <span class="badge bg-warning rounded-pill"><?php echo $queueData['total_waiting']; ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Completed
                                <span class="badge bg-success rounded-pill"><?php echo $queueData['total_completed']; ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Skipped
                                <span class="badge bg-danger rounded-pill"><?php echo $queueData['total_skipped']; ?></span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2>All Appointments</h2>
            </div>
            <div class="card-body">
                <?php if (empty($queueData['appointments'])): ?>
                    <div class="alert alert-info">No appointments found for today</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Queue #</th>
                                    <th>Patient</th>
                                    <th>Time</th>
                                    <th>Purpose</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($queueData['appointments'] as $appointment): ?>
                                    <tr class="<?php echo $appointment['status'] === 'in-progress' ? 'table-success' : ''; ?>">
                                        <td><?php echo $appointment['queue_number'] ?: '-'; ?></td>
                                        <td><?php echo htmlspecialchars($appointment['patient_name']); ?></td>
                                        <td><?php echo formatTime($appointment['appointment_time']); ?></td>
                                        <td><?php echo htmlspecialchars($appointment['purpose']); ?></td>
                                        <td>
                                            <?php 
                                            $statusClass = '';
                                            switch ($appointment['status']) {
                                                case 'scheduled': $statusClass = 'bg-primary'; break;
                                                case 'in-progress': $statusClass = 'bg-success'; break;
                                                case 'completed': $statusClass = 'bg-secondary'; break;
                                                case 'cancelled': $statusClass = 'bg-danger'; break;
                                                case 'no-show': $statusClass = 'bg-warning'; break;
                                                case 'skipped': $statusClass = 'bg-info'; break;
                                                default: $statusClass = 'bg-secondary';
                                            }
                                            ?>
                                            <span class="badge <?php echo $statusClass; ?>"><?php echo $appointment['status']; ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html> 