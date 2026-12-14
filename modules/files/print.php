
<?php

require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// Secure output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Get File ID
$fileId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$fileId || $fileId <= 0) {
    die("Invalid file ID.");
}

// Fetch File Details
$stmt = $conn->prepare("
    SELECT
        files.id,
        files.file_number,
        files.subject,
        files.status,
        files.created_at,
        departments.department_name
    FROM files
    LEFT JOIN departments
        ON files.current_department_id = departments.id
    WHERE files.id = ?
    LIMIT 1
");

if (!$stmt) {
    die("Database query error.");
}

$stmt->bind_param("i", $fileId);
$stmt->execute();

$result = $stmt->get_result();
$file = $result->fetch_assoc();

$stmt->close();

if (!$file) {
    die("File not found.");
}

// Page Settings
$activePage = "tracking";
$reportGenerated = date("d-m-Y h:i A");

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        File Report - <?= e($file["file_number"]); ?>
    </title>

    <!-- Shared Header CSS -->
    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=38">

    <!-- Print Page CSS -->
    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/files/print.css?v=2">

</head>

<body>

<?php require_once __DIR__ . "/../../includes/header.php"; ?>

<main class="print-page">

    <div class="print-container">

        <!-- PAGE HEADING -->

        <div class="print-page-heading">

            <div>
                <span class="print-eyebrow">
                    STATE LIFE FILETRACK
                </span>

                <h1>File Tracking Report</h1>

                <p>
                    Official digital file management report.
                </p>
            </div>

            <div class="report-number">
                <?= e($file["file_number"]); ?>
            </div>

        </div>

        <!-- REPORT CARD -->

        <section class="report-card">

            <!-- COMPANY HEADER -->

            <div class="report-header">

                <div class="report-brand-icon">
                    SL
                </div>

                <div class="report-brand">

                    <h2>STATE LIFE</h2>

                    <p>FILETRACK MANAGEMENT SYSTEM</p>

                </div>

                <div class="official-label">
                    OFFICIAL REPORT
                </div>

            </div>

            <div class="report-divider"></div>

            <!-- REPORT TITLE -->

            <div class="report-title">

                <div>
                    <span class="report-small-title">
                        FILE MANAGEMENT
                    </span>

                    <h2>File Information</h2>

                    <p>
                        Complete registered file information and current status.
                    </p>
                </div>

                <div class="report-reference">
                    <span>REPORT REFERENCE</span>
                    <strong><?= e($file["file_number"]); ?></strong>
                </div>

            </div>

            <!-- FILE INFORMATION TABLE -->

            <div class="report-section-heading">
                <span class="section-line"></span>
                File Details
            </div>

            <table class="report-table">

                <tr>
                    <th>File Number</th>
                    <td><?= e($file["file_number"]); ?></td>
                </tr>

                <tr>
                    <th>File Subject</th>
                    <td><?= e($file["subject"]); ?></td>
                </tr>

                <tr>
                    <th>Current Department</th>
                    <td>
                        <?= e($file["department_name"] ?? "Not Assigned"); ?>
                    </td>
                </tr>

                <tr>
                    <th>Current Status</th>
                    <td>
                        <span class="report-status">
                            <?= e($file["status"]); ?>
                        </span>
                    </td>
                </tr>

                <tr>
                    <th>Registration Date</th>
                    <td>
                        <?= e($file["created_at"] ?? "Not Available"); ?>
                    </td>
                </tr>

                <tr>
                    <th>Report Generated</th>
                    <td><?= e($reportGenerated); ?></td>
                </tr>

            </table>

            <!-- REPORT NOTE -->

            <div class="report-note">

                <div class="note-icon">i</div>

                <div>
                    <strong>Report Information</strong>

                    <p>
                        This report contains the file information available
                        in the State Life FileTrack Management System
                        at the time of generation.
                    </p>
                </div>

            </div>

            <!-- SIGNATURE AREA -->

            <div class="signature-section">

                <div class="signature-box">
                    <div class="signature-line"></div>
                    <span>Prepared By</span>
                </div>

                <div class="signature-box">
                    <div class="signature-line"></div>
                    <span>Authorized Signature</span>
                </div>

            </div>

            <!-- REPORT FOOTER -->

            <div class="report-footer">

                <div>
                    <strong>STATE LIFE FILETRACK</strong>
                    <p>Digital File Management System</p>
                </div>

                <div class="footer-reference">
                    <p>Computer Generated Report</p>
                    <p>File: <?= e($file["file_number"]); ?></p>
                </div>

            </div>

        </section>

        <!-- ACTION BUTTONS -->

        <div class="print-actions">

            <a href="view_details.php?id=<?= (int)$file["id"]; ?>"
               class="print-back-btn">
                ← Back to File Details
            </a>

            <button type="button"
                    onclick="window.print()"
                    class="print-now-btn">
                <span>▤</span>
                Print / Save as PDF
            </button>

        </div>

    </div>

</main>

</body>
</html>
