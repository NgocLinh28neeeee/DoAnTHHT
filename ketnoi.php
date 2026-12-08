<?php

define('BASE_URL', '/qlbanhang/');

// Cau hinh co so du lieu
$host = 'localhost';
$user = 'root';
$password = '';
$database = 'qlbanhang';
$port = 3306;

// Bat che do bao loi MySQL
mysqli_report(
    MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT
);

try {

    // Ket noi MySQL
    $conn = new mysqli(
        $host,
        $user,
        $password,
        $database,
        $port
    );

    // Ho tro tieng Viet
    $conn->set_charset('utf8mb4');

} catch (mysqli_sql_exception $e) {

    error_log($e->getMessage());

    http_response_code(500);

    exit('Kết nối cơ sở dữ liệu thất bại!');
}

// Cai dat mui gio Viet Nam
date_default_timezone_set('Asia/Ho_Chi_Minh');