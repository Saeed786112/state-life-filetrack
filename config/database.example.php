<?php

$conn = new mysqli(
    "localhost",
    "root",
    "",
    "digital_file_tracking"
);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");