<?php
session_start();
header('Content-type: application/json');
require 'connectdb.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $staff_id = strtoupper(htmlspecialchars($_POST['staff_id']));
    $password = $_POST['password'];

    // Use prepared statements to prevent SQL injection
    $stmt = $connectdb->prepare("SELECT * FROM staff WHERE staff_id = ?");
    $stmt->bind_param("s", $staff_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();

        if (password_verify($password, $row['password'])) {
            $_SESSION['staff_logged_in'] = true;

            $_SESSION['user'] = [
                'surname' => $row['surname'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'staff_id' => $row['staff_id']
            ];

            echo json_encode(['success' => 'Details verified']);
        } else {
            echo json_encode(['error' => 'Wrong password']);
        }
    } else {
        echo json_encode(['error' => 'This user is not registered']);
    }

    // Close statement and connection
    $stmt->close();
    $connectdb->close();
} else {
    echo json_encode(['error' => 'Invalid request method']);
}
?>
