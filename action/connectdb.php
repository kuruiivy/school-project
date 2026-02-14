<?php
$host = 'localhost';  // Your database host server
$user = 'root';       // Your database username
$password = '';      // Your database password
$database = 'IEBC'; 

// Connect to MariaDB
$connectdb = mysqli_connect($host, $user, $password, $database);

// Check connection
if (!$connectdb) {
    die(json_encode(['error' => 'Database connection failed: ' . mysqli_connect_error()]));
}
?>
