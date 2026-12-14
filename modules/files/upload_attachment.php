<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$fileId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$fileId) {
    die("Invalid file ID.");
}

// Get current user ID from existing login session.
$uploadedBy = $_SESSION["user_id"] ?? $_SESSION["id"] ?? null;

if (!$uploadedBy) {
    die("User session not found. Please login again.");
}

// Check that file exists.
$fileQuery = $conn->prepare(
    "SELECT id, file_number, subject FROM files WHERE id = ?"
);
$fileQuery->bind_param("i", $fileId);
$fileQuery->execute();
$fileResult = $fileQuery->get_result();
$file = $fileResult->fetch_assoc();
$fileQuery->close();

if (!$file) {
    die("File record not found.");
}

$message = "";
$messageType = "";

$allowedExtensions = [
    "pdf", "doc", "docx", "xls", "xlsx",
    "csv", "png", "jpg", "jpeg"
];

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

$maxSize = 10 * 1024 * 1024;
$uploadDirectory = "C:/xampp/private_uploads/file_attachments/";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_FILES["documents"]) ||
        !is_array($_FILES["documents"]["name"]) ||
        count($_FILES["documents"]["name"]) === 0
    ) {
        $message = "Please select at least one file.";
        $messageType = "error";
    } else {

        if (!is_dir($uploadDirectory)) {
            if (!mkdir($uploadDirectory, 0750, true)) {
                $message = "Upload folder could not be created.";
                $messageType = "error";
            }
        }

        if ($message === "" && !is_writable($uploadDirectory)) {
            $message = "Upload folder is not writable.";
            $messageType = "error";
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $uploadedCount = 0;
        $errors = [];

        if ($message === "") {
            foreach ($_FILES["documents"]["name"] as $index => $originalName) {

                $errorCode = $_FILES["documents"]["error"][$index];

                if ($errorCode === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                if ($errorCode !== UPLOAD_ERR_OK) {
                    $errors[] = e($originalName) . ": Upload failed.";
                    continue;
                }

                $tmpName = $_FILES["documents"]["tmp_name"][$index];
                $fileSize = (int) $_FILES["documents"]["size"][$index];
                $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                $mimeType = $finfo->file($tmpName);

                if (!in_array($extension, $allowedExtensions, true)) {
                    $errors[] = e($originalName) . ": File type not allowed.";
                    continue;
                }

                if (!in_array($mimeType, $allowedMimeTypes, true)) {
                    $errors[] = e($originalName) . ": Invalid file content.";
                    continue;
                }

                if ($fileSize <= 0 || $fileSize > $maxSize) {
                    $errors[] = e($originalName) . ": Maximum size is 10 MB.";
                    continue;
                }

                $storedName = bin2hex(random_bytes(24)) . "." . $extension;
                $destination = $uploadDirectory . $storedName;

                if (!move_uploaded_file($tmpName, $destination)) {
                    $errors[] = e($originalName) . ": Could not save file.";
                    continue;
                }

                $stmt = $conn->prepare(
                    "INSERT INTO file_attachments
                    (file_id, original_name, stored_name, file_extension,
                    mime_type, file_size, uploaded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                if (!$stmt) {
                    unlink($destination);
                    $errors[] = e($originalName) . ": Database error.";
                    continue;
                }

                $stmt->bind_param(
                    "issssii",
                    $fileId,
                    $originalName,
                    $storedName,
                    $extension,
                    $mimeType,
                    $fileSize,
                    $uploadedBy
                );

                if ($stmt->execute()) {
                    $uploadedCount++;
                } else {
                    unlink($destination);
                    $errors[] = e($originalName) . ": Database save failed.";
                }

                $stmt->close();
            }

            if ($uploadedCount > 0) {
                $message = $uploadedCount . " attachment(s) uploaded successfully.";

                if (!empty($errors)) {
                    $message .= " Some files could not be uploaded: " . implode(" ", $errors);
                    $messageType = "warning";
                } else {
                    $messageType = "success";
                }
            } elseif (!empty($errors)) {
                $message = implode(" ", $errors);
                $messageType = "error";
            } else {
                $message = "Please select a file.";
                $messageType = "error";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Upload Attachment | FileTrack</title>
<link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/style.css?v=201">
</head>

<body>
<div class="container">

    <header class="topbar">
        <div>
            <div class="brand-name">State Life FileTrack</div>
            <div class="brand-sub">Digital File Tracking System</div>
        </div>

        <a class="back-btn"
           href="view_details.php?id=<?php echo (int)$fileId; ?>">
            ← Back to File
        </a>
    </header>

    <div class="page-heading">
        <h1>Upload Attachment</h1>
        <p>Securely attach documents to an existing file record.</p>
    </div>

    <section class="card">

        <div class="file-info">
            <strong><?php echo e($file["file_number"]); ?></strong>
            <span><?php echo e($file["subject"]); ?></span>
        </div>

        <?php if ($message !== ""): ?>
            <div class="message <?php echo e($messageType); ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <label class="field-label">Select Documents</label>

            <div class="upload-area">
                <div class="upload-icon">📁</div>
                <div class="upload-title">Choose documents to upload</div>
                <div class="upload-description">
                    You can select multiple files. Maximum 10 MB per file.
                </div>

                <input
                    type="file"
                    name="documents[]"
                    id="documents"
                    multiple
                    required
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.png,.jpg,.jpeg"
                >

                <div class="file-list" id="fileList">
                    No files selected.
                </div>
            </div>

            <div class="security-note">
                <strong>Security:</strong> Only permitted document formats are accepted.
                Each file must be 10 MB or smaller. Files are stored outside the public
                website folder.
            </div>

            <div class="form-actions">
                <a class="btn btn-light"
                   href="view_details.php?id=<?php echo (int)$fileId; ?>">
                    Cancel
                </a>

                <button type="submit" class="btn btn-submit">
                    Upload Attachments
                </button>
            </div>

        </form>
    </section>

    <footer class="footer">
        Digital File Tracking System | State Life
    </footer>

</div>

<script>
const input = document.getElementById("documents");
const fileList = document.getElementById("fileList");

input.addEventListener("change", function () {
    if (!this.files.length) {
        fileList.textContent = "No files selected.";
        return;
    }

    let output = "";

    for (const file of this.files) {
        const size = (file.size / (1024 * 1024)).toFixed(2);
        output += "• " + file.name + " (" + size + " MB)<br>";
    }

    fileList.innerHTML = output;
});
</script>