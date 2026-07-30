<?php

$host = "localhost";
$user = "root";
$password = "";
$database = "pg_system";
$port = 3306;

/* =========================
   DATABASE CONNECTION
========================= */

$conn = new mysqli(
    $host,
    $user,
    $password,
    $database,
    $port
);

/* =========================
   CONNECTION ERROR
========================= */

if ($conn->connect_error) {

    die("
    <div style='
        font-family:Arial;
        background:#f8fafc;
        padding:40px;
        color:#111827;
    '>

        <h2>Database Connection Failed</h2>

        <p>
            MySQL server is not running.
        </p>

        <h3>How to Fix</h3>

        <ol style='line-height:2'>
            <li>Open XAMPP Control Panel</li>
            <li>Start Apache</li>
            <li>Start MySQL</li>
            <li>Reload explore_pg.php</li>
        </ol>

        <p>
            If MySQL still does not start,
            change MySQL port from 3306 to 3307.
        </p>

    </div>
    ");
}
?>