

<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// Validate attachment ID and requested action
$attachmentId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$action = $_GET["action"] ?? "download";

if (!$attachmentId || !in_array($action, ["view", "download"], true)) {
    http_response_code(400);
    exit("Invalid document request.");
}

// Fetch attachment information
$stmt = $conn->prepare(
    "SELECT
        original_name,
        stored_name,
        file_extension,
        mime_type,
        file_size
     FROM file_attachments
     WHERE id = ?
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to process document request.");
}

$stmt->bind_param("i", $attachmentId);
$stmt->execute();

$result = $stmt->get_result();
$document = $result->fetch_assoc();
$stmt->close();

if (!$document) {
    http_response_code(404);
    exit("Document not found.");
}

// Validate stored filename
$storedName = $document["stored_name"];

if (!preg_match('/\A[a-f0-9]{32}\.[a-z0-9]{1,10}\z/i', $storedName)) {
    http_response_code(400);
    exit("Invalid stored filename.");
}

// Private attachment storage
$storagePath = "C:/xampp/private_uploads/file_attachments/";
$filePath = $storagePath . $storedName;

if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit("Document is missing or unavailable.");
}

// Verify actual MIME type
$finfo = new finfo(FILEINFO_MIME_TYPE);
$actualMime = $finfo->file($filePath);

$allowedMimeTypes = [
    "application/pdf",
    "application/msword",
    "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    "application/vnd.ms-excel",
    "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    "text/csv",
    "text/plain",
    "image/png",
    "image/jpeg"
];

if (
    !in_array($document["mime_type"], $allowedMimeTypes, true) ||
    $actualMime !== $document["mime_type"]
) {
    http_response_code(403);
    exit("Document type verification failed.");
}

// Only PDF and images can open inside browser
$inlineTypes = [
    "application/pdf",
    "image/png",
    "image/jpeg"
];

if ($action === "view" && !in_array($actualMime, $inlineTypes, true)) {
    $action = "download";
}

// Prepare safe original filename
$originalName = basename($document["original_name"]);

if ($originalName === "" || $originalName === "." || $originalName === "..") {
    $originalName = "document." . $document["file_extension"];
}

$asciiName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);

if (!$asciiName || $asciiName === "." || $asciiName === "..") {
    $asciiName = "document." . $document["file_extension"];
}

// Prevent output buffering from corrupting document
while (ob_get_level()) {
    ob_end_clean();
}

// Security headers
header("Content-Type: " . $actualMime);
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: SAMEORIGIN");
header("Referrer-Policy: no-referrer");
header("Cache-Control: private, no-store, no-cache, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Content disposition
$disposition = ($action === "view") ? "inline" : "attachment";

header(
    "Content-Disposition: " . $disposition .
    '; filename="' . $asciiName . '"' .
    "; filename*=UTF-8''" . rawurlencode($originalName)
);

header("Content-Length: " . filesize($filePath));

// Deliver document
readfile($filePath);
exit;
