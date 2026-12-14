
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid File ID");
}

$fileId = (int) $_GET["id"];

// Get file details
$stmt = $conn->prepare("
    SELECT files.*, departments.department_name
    FROM files
    LEFT JOIN departments
    ON files.current_department_id = departments.id
    WHERE files.id = ?
");

$stmt->bind_param("i", $fileId);
$stmt->execute();

$result = $stmt->get_result();
$file = $result->fetch_assoc();
$stmt->close();

if (!$file) {
    die("File not found!");
}

// Get uploaded documents for this File ID
$attachmentStmt = $conn->prepare("
    SELECT id, original_name, file_extension, file_size, uploaded_at
    FROM file_attachments
    WHERE file_id = ?
    ORDER BY uploaded_at DESC
");

$attachmentStmt->bind_param("i", $fileId);
$attachmentStmt->execute();

$attachments = $attachmentStmt->get_result();

function formatFileSize($bytes) {
    if ($bytes >= 1024 * 1024) {
        return round($bytes / (1024 * 1024), 2) . " MB";
    }

    return round($bytes / 1024, 2) . " KB";
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>File Details | State Life FileTrack</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=38">

  <link rel="stylesheet"
      href="/digital_file_tracking_system/assets/css/files/view_details.css?v=1">
</head>

<body>

    <?php require_once __DIR__ . "/../../includes/header.php"; ?>

    <main class="file-details-page">

        <div class="file-details-container">

            <div class="file-details-heading">
                <div>
                    <span class="page-eyebrow">STATE LIFE FILETRACK</span>
                    <h1>File Details</h1>
                    <p>Complete information and uploaded documents.</p>
                </div>

                <span class="file-number-badge">
                    <?= htmlspecialchars($file["file_number"]); ?>
                </span>
            </div>

            <!-- File Information -->

            <section class="details-card">

                <div class="card-heading">
                    <div class="heading-icon">▤</div>
                    <div>
                        <h2>File Information</h2>
                        <p>Registered file information</p>
                    </div>
                </div>

                <div class="details-grid">

                    <div class="detail-item">
                        <span>File Number</span>
                        <strong><?= htmlspecialchars($file["file_number"]); ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Subject</span>
                        <strong><?= htmlspecialchars($file["subject"]); ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Department</span>
                        <strong>
                            <?= htmlspecialchars($file["department_name"] ?? "Not Assigned"); ?>
                        </strong>
                    </div>

                    <div class="detail-item">
                        <span>Status</span>
                        <strong>
                            <span class="status-badge">
                                <?= htmlspecialchars($file["status"]); ?>
                            </span>
                        </strong>
                    </div>

                    <div class="detail-item full-width">
                        <span>Description</span>
                        <p><?= nl2br(htmlspecialchars($file["description"] ?? "No description available")); ?></p>
                    </div>

                    <div class="detail-item full-width">
                        <span>Registration Date</span>
                        <strong>
                            <?= htmlspecialchars($file["created_at"] ?? "Not Available"); ?>
                        </strong>
                    </div>

                </div>

            </section>

            <!-- Uploaded Documents -->

            <section class="details-card documents-section">

                <div class="card-heading">
                    <div class="heading-icon">📁</div>
                    <div>
                        <h2>Uploaded Documents</h2>
                        <p>Documents attached to this file</p>
                    </div>
                </div>

                <?php if ($attachments->num_rows > 0): ?>

                    <div class="documents-list">

                        <?php while ($document = $attachments->fetch_assoc()): ?>

                            <div class="document-card">

                                <div class="document-icon">📄</div>

                                <div class="document-content">

                                    <h3>
                                        <?= htmlspecialchars($document["original_name"]); ?>
                                    </h3>

                                    <p>
                                        Type:
                                        <?= strtoupper(htmlspecialchars($document["file_extension"])); ?>

                                        <span>•</span>

                                        Size:
                                        <?= htmlspecialchars(formatFileSize($document["file_size"])); ?>

                                        <span>•</span>

                                        Uploaded:
                                        <?= htmlspecialchars($document["uploaded_at"] ?? "Not Available"); ?>
                                    </p>

                                </div>

                                <div class="document-actions">

                                    <a class="document-btn view-btn"
                                       href="download_attachment.php?id=<?= (int)$document["id"]; ?>&action=view"
                                       target="_blank"
                                       rel="noopener">
                                        View
                                    </a>

                                    <a class="document-btn download-btn"
                                       href="download_attachment.php?id=<?= (int)$document["id"]; ?>&action=download">
                                        Download
                                    </a>

                                </div>

                            </div>

                        <?php endwhile; ?>

                    </div>

                <?php else: ?>

                    <div class="empty-documents">
                        <div class="empty-icon">📂</div>
                        <h3>No Documents Uploaded</h3>
                        <p>No documents have been uploaded for this file yet.</p>
                    </div>

                <?php endif; ?>

            </section>

            <!-- Bottom Actions -->

            <div class="details-footer">

                <a href="view.php" class="back-btn">
                    ← Back to All Files
                </a>

                <a href="Edit.php?id=<?= (int)$file["id"]; ?>" class="edit-btn">
                    Edit File
                </a>

                <a href="print.php?id=<?= (int)$file["id"]; ?>"
                   target="_blank"
                   rel="noopener"
                   class="print-btn">
                    Print Details
                </a>

            </div>

        </div>

    </main>

</body>
</html>

