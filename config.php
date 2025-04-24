<?php 
    $conn = mysqli_connect("localhost", "root", "", "budgetTracker_db");

    if (!$conn) {
        die("Connection Unsuccessful: " . mysqli_connect_error());
    }
?>
