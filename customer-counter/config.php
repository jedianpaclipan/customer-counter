<?php
date_default_timezone_set('Asia/Manila');
// Enter the local XAMPP database credentials for this computer.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1', 'root', '', 'customer_counter', 3306);
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+08:00'");
