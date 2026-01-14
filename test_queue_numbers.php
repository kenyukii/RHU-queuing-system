<?php
// Start session to simulate being logged in
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'patient';
$_SESSION['username'] = 'test_patient';

// Get today's date
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Queue Numbers Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        body { padding: 20px; }
        .card { margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Queue Numbers Test</h1>
        <p>This page demonstrates the queue status display functionality.</p>
        
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h3>Appointment Queue Status</h3>
            </div>
            <div class="card-body">
                <div id="queue-status-alert" class="mb-3">
                    <div id="queue-status-info">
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
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="doctor-id" class="form-label">Doctor ID:</label>
                    <input type="number" id="doctor-id" class="form-control" value="2">
                </div>
                
                <div class="mb-3">
                    <label for="appointment-id" class="form-label">Your Appointment ID:</label>
                    <input type="number" id="appointment-id" class="form-control" value="28">
                </div>
                
                <div class="mb-3">
                    <label for="appointment-date" class="form-label">Appointment Date:</label>
                    <input type="date" id="appointment-date" class="form-control" value="<?php echo $today; ?>">
                </div>
                
                <div class="d-flex gap-2">
                    <button id="check-status-btn" class="btn btn-primary">Check Queue Status</button>
                    <button id="assign-queue-btn" class="btn btn-success">Assign Queue Number</button>
                    <button id="view-raw-response-btn" class="btn btn-info">View Raw Response</button>
                </div>
                
                <div id="raw-response" class="mt-3 d-none">
                    <div class="card">
                        <div class="card-header">Raw API Response</div>
                        <div class="card-body">
                            <pre id="response-data" style="max-height: 300px; overflow: auto;"></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        $(document).ready(function() {
            // Initialize
            let rawResponse = null;
            
            // Check queue status
            function checkQueueStatus() {
                const doctorId = $('#doctor-id').val();
                const appointmentDate = $('#appointment-date').val();
                const appointmentId = $('#appointment-id').val();
                
                if (!doctorId || !appointmentDate || !appointmentId) {
                    alert('Please fill in all required fields');
                    return;
                }
                
                // Show loading
                $('#queue-status-info').html(`
                    <div class="text-center my-3">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Fetching queue status...</p>
                    </div>
                `);
                
                // Make the API request
                const url = `api/appointment.php?action=queue_status&doctor_id=${doctorId}&date=${appointmentDate}`;
                console.log('Fetching queue status from:', url);
                
                $.ajax({
                    url: url,
                    type: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        console.log('Queue status response:', response);
                        console.log('Estimated wait minutes from API:', response.estimated_wait_minutes);
                        rawResponse = response;
                        
                        // Update the UI
                        updateQueueStatusUI(response, appointmentId);
                        
                        // Show raw response for debugging
                        $('#raw-response').removeClass('d-none');
                        $('#response-data').text(JSON.stringify(response, null, 2));
                        
                        // Delayed update for estimated wait time with retry
                        setTimeout(function() {
                            console.log("Delayed update for estimated wait time");
                            if (response.estimated_wait_minutes !== undefined) {
                                $('#estimated-wait-time').text(response.estimated_wait_minutes);
                                console.log("Set estimated wait time again to:", response.estimated_wait_minutes);
                            }
                        }, 500);
                    },
                    error: function(xhr, status, error) {
                        console.error('Error fetching queue status:', error);
                        $('#queue-status-info').html(`
                            <div class="alert alert-danger">
                                <strong>Error:</strong> Failed to fetch queue status. 
                                ${xhr.responseText ? `<hr>Details: ${xhr.responseText}` : ''}
                            </div>
                        `);
                    }
                });
            }
            
            // Update queue status UI
            function updateQueueStatusUI(queueData, yourAppointmentId) {
                console.log('Updating queue status UI with data:', queueData);
                console.log('Looking for appointment ID:', yourAppointmentId);
                console.log('Global estimated wait minutes:', queueData.estimated_wait_minutes);
                
                // EMERGENCY FIX: Set estimated wait time first thing
                if (queueData.estimated_wait_minutes !== undefined) {
                    // This line ensures the estimated wait time is set regardless of other logic
                    $('#estimated-wait-time').text(queueData.estimated_wait_minutes);
                }
                
                // Restore the original UI structure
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
                                </div>
                            </div>
                        </div>
                    </div>
                `);
                
                // Make sure we have appointments array
                if (!queueData.appointments || !Array.isArray(queueData.appointments)) {
                    console.error('No appointments array in queue data');
                    queueData.appointments = [];
                }
                
                // Find your appointment in the queue
                const yourAppointment = queueData.appointments.find(a => a && a.id == yourAppointmentId);
                
                if (yourAppointment) {
                    // Update your queue number
                    const queueNumber = yourAppointment.queue_number || '-';
                    $('#your-queue-number').text(queueNumber);
                    
                    // If appointment is in progress, show a special indicator
                    if (yourAppointment.status === 'in-progress') {
                        $('#your-queue-number').html('<span class="badge bg-success">In Progress</span>');
                    }
                    
                    // DIRECT FIX: Set the estimated wait time from the appointment if available
                    if (yourAppointment.estimated_wait_minutes !== undefined) {
                        $('#estimated-wait-time').text(yourAppointment.estimated_wait_minutes);
                    }
                } else {
                    $('#your-queue-number').text('-');
                }
                
                // Update current patient queue number
                if (queueData.current && queueData.current.queue_number) {
                    $('#current-queue-number').text(queueData.current.queue_number);
                } else {
                    // Try to find any in-progress appointment
                    const inProgressAppt = queueData.appointments.find(a => a && a.status === 'in-progress');
                    if (inProgressAppt && inProgressAppt.queue_number) {
                        $('#current-queue-number').text(inProgressAppt.queue_number);
                    } else {
                        $('#current-queue-number').text('-');
                    }
                }
                
                // Calculate estimated wait time
                let waitTimeSet = false;
                
                // If you're the current patient
                if (yourAppointment && queueData.current && yourAppointment.id === queueData.current.id) {
                    $('#estimated-wait-time').html('<span class="badge bg-success">Now</span>');
                    waitTimeSet = true;
                }
                // If you're next in line
                else if (yourAppointment && queueData.next && yourAppointment.id === queueData.next.id) {
                    // Check if the API returned an estimated wait time
                    if (queueData.estimated_wait_minutes !== undefined) {
                        $('#estimated-wait-time').text(queueData.estimated_wait_minutes);
                        waitTimeSet = true;
                    } else {
                        $('#estimated-wait-time').html('<span class="badge bg-warning">Next</span>');
                        waitTimeSet = true;
                    }
                } 
                // Try to use the server-provided estimated wait time
                else if (queueData.estimated_wait_minutes !== undefined) {
                    $('#estimated-wait-time').text(queueData.estimated_wait_minutes);
                    waitTimeSet = true;
                }
                // Calculate based on queue numbers as fallback
                else if (yourAppointment && yourAppointment.queue_number &&
                         queueData.current && queueData.current.queue_number) {
                    
                    try {
                        const yourQueueNum = parseInt(yourAppointment.queue_number);
                        const currentQueueNum = parseInt(queueData.current.queue_number);
                        
                        if (!isNaN(yourQueueNum) && !isNaN(currentQueueNum)) {
                            if (yourQueueNum > currentQueueNum) {
                                const positionDiff = yourQueueNum - currentQueueNum;
                                const estimatedWait = Math.max(0, (positionDiff - 1) * 30);
                                $('#estimated-wait-time').text(estimatedWait);
                                waitTimeSet = true;
                            } else if (yourQueueNum < currentQueueNum) {
                                $('#estimated-wait-time').html('<span class="badge bg-danger">Missed?</span>');
                                waitTimeSet = true;
                            }
                        }
                    } catch (e) {
                        console.error('Error calculating wait time:', e);
                    }
                }
                
                if (!waitTimeSet) {
                    $('#estimated-wait-time').text('-');
                }
                
                // FINAL DIRECT FIX: Check if there's any estimated wait time in the response and display it
                console.log("Checking final estimated wait time", queueData.estimated_wait_minutes);
                if (!waitTimeSet && queueData.estimated_wait_minutes !== undefined) {
                    $('#estimated-wait-time').text(queueData.estimated_wait_minutes);
                    console.log("Setting estimated wait time from API directly:", queueData.estimated_wait_minutes);
                }
            }
            
            // Assign queue number
            function assignQueueNumber() {
                const doctorId = $('#doctor-id').val();
                const appointmentDate = $('#appointment-date').val();
                
                if (!doctorId || !appointmentDate) {
                    alert('Please fill in doctor ID and appointment date');
                    return;
                }
                
                // Make the API request
                const url = `api/appointment.php?action=assign_queue&doctor_id=${doctorId}&date=${appointmentDate}`;
                
                $.ajax({
                    url: url,
                    type: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        console.log('Queue assignment response:', response);
                        alert('Queue numbers assigned! Refreshing status...');
                        checkQueueStatus();
                    },
                    error: function(xhr, status, error) {
                        console.error('Error assigning queue numbers:', error);
                        alert('Error assigning queue numbers: ' + error);
                    }
                });
            }
            
            // Event listeners
            $('#check-status-btn').click(checkQueueStatus);
            $('#assign-queue-btn').click(assignQueueNumber);
            $('#view-raw-response-btn').click(function() {
                $('#raw-response').toggleClass('d-none');
                if (rawResponse) {
                    $('#response-data').text(JSON.stringify(rawResponse, null, 2));
                } else {
                    $('#response-data').text('No data available. Please check the queue status first.');
                }
            });
            
            // Check status on load
            checkQueueStatus();
        });
    </script>
</body>
</html> 