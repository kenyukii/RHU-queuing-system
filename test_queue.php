<?php
// Set session variables to simulate being logged in as a patient
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'patient';
$_SESSION['username'] = 'test_patient';

// Make a request to the queue status API
$doctor_id = 1; // Use a valid doctor ID
$date = date('Y-m-d'); // Today's date
$url = "http://localhost/rhu/api/appointment.php?action=queue_status&doctor_id={$doctor_id}&date={$date}";

// Use cURL to make the request
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIE, 'PHPSESSID=' . session_id());
$response = curl_exec($ch);

// Check for errors
if(curl_errno($ch)) {
    echo "cURL Error: " . curl_error($ch);
} else {
    // Print the raw response
    echo "Raw Response:\n";
    var_dump($response);
    
    // Try to decode JSON
    echo "\n\nDecoded Response:\n";
    $decodedResponse = json_decode($response, true);
    var_dump($decodedResponse);
}

curl_close($ch);
?> 