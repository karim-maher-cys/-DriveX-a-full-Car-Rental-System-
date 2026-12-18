<?php
// Change these settings if your MySQL account is different.
$host = "127.0.0.1";
$user = "root";
$password = "";
$database = getenv("CAR_RENTAL_DB_NAME") ?: "car_rental_system";
$port = (int)(getenv("CAR_RENTAL_DB_PORT") ?: 3306);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($host, $user, $password, $database, $port);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    http_response_code(503);
    exit("Database connection failed. Start MySQL in XAMPP and import 01_create_database_and_tables.sql and 02_sample_data.sql. Check db.php settings.");
}
?>
