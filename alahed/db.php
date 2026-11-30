<?php
session_start();

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "alahed_db";

$conn = new mysqli($host, $user, $pass, $dbname);
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die("خطأ في الاتصال بقاعدة البيانات: " . $conn->connect_error);
}
?>