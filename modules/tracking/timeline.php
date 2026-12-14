
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$search = trim($_GET["file_number"] ?? "");
$file = null;
$movements = [];
$error = "";

// =====================================
// SEARCH FILE
// =====================================

if ($search !== "") {

    $stmt = $conn->prepare("
        SELECT
            f.*,
            d.department_name AS current_division,
            creator.username AS creator_username,
            creator_employee.employee_name AS creator_name,
            creator_employee.employee_code AS creator_code
        FROM files f
        LEFT JOIN departments d
            ON f.current_department_id = d.id
        LEFT JOIN users creator
            ON f.created_by = creator.id
        LEFT JOIN employees creator_employee
            ON creator.employee_id = creator_employee.id
        WHERE f.file_number = ?
        LIMIT 1
    ");

    if (!$stmt) {
        die("Unable to prepare file search.");
    }

    $stmt->bind_param("s", $search);
    $stmt->execute();

    $result = $stmt->get_result();
    $file = $result->fetch_assoc();

    $stmt->close();

    if ($file) {

        // =====================================
        // GET MOVEMENT HISTORY
        // =====================================

        $history = $conn->prepare("
            SELECT
                fm.id,
                fm.remarks,
                fm.movement_date,

                fd.department_name AS previous_division,
                td.department_name AS new_division,

                transfer_employee.employee_name AS transferred_by_name,
                transfer_employee.employee_code AS transferred_by_code,

                receive_employee.employee_name AS received_by_name,
                receive_employee.employee_code AS received_by_code

            FROM file_movements fm

            LEFT JOIN departments fd
                ON fm.from_department_id = fd.id

            LEFT JOIN departments td
                ON fm.to_department_id = td.id

            LEFT JOIN users transfer_user
                ON fm.transferred_by = transfer_user.id

            LEFT JOIN employees transfer_employee
                ON transfer_user.employee_id = transfer_employee.id

            LEFT JOIN users receive_user
                ON fm.received_by = receive_user.id

            LEFT JOIN employees receive_employee
                ON receive_user.employee_id = receive_employee.id

            WHERE fm.file_id = ?

            ORDER BY fm.movement_date DESC, fm.id DESC
        ");

        if (!$history) {
            die("Unable to prepare movement history.");
        }

        $fileId = (int)$file["id"];

        $history->bind_param("i", $fileId);
        $history->execute();

        $movementResult = $history->get_result();
        $movements = $movementResult->fetch_all(MYSQLI_ASSOC);

        $history->close();

    } else {
        $error = "File not found. Please check the file number.";
    }
}

// Status CSS class
$status = strtolower(trim((string)($file["status"] ?? "")));

$statusClass = "status-pending";

if ($status === "completed") {
    $statusClass = "status-completed";
} elseif ($status === "in transit") {
    $statusClass = "status-transit";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>File Tracking | State Life FileTrack</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/timeline.css?v=7">

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=36">
</head>

<body class="ft-timeline-page">

<div class="timeline-page">

    <?php
    $activePage = "file_actions";
    require_once __DIR__ . "/../../includes/header.php";
    ?>

    <!-- PAGE HEADING -->
    <header class="timeline-header">

        <div class="timeline-heading-icon">↗</div>

        <div class="timeline-heading">
            <span class="timeline-eyebrow">STATE LIFE FILE MANAGEMENT SYSTEM</span>
            <h1>File Tracking Details</h1>
            <p>Track file location and complete division-wise movement history.</p>
        </div>

    </header>


    <!-- FILE SEARCH -->
    <section class="timeline-search-card">

        <div class="section-heading">

            <div>
                <span class="search-eyebrow">FILE TRACKING</span>
                <h2>Track Your File</h2>
                <p>Enter the unique file number to view its tracking details.</p>
            </div>

            <div class="search-icon">⌕</div>

        </div>

        <form method="GET" class="timeline-search-form">

            <div class="search-input-group">

                <label for="file_number">File Tracking Number</label>

                <input
                    type="text"
                    id="file_number"
                    name="file_number"
                    placeholder="Example: SL-2026-001"
                    value="<?= e($search) ?>"
                    required
                >

            </div>

            <button type="submit" class="timeline-search-btn">
                Search File <span>→</span>
            </button>

        </form>

        <?php if ($error !== ""): ?>
            <div class="timeline-alert error">
                <span>!</span>
                <?= e($error) ?>
            </div>
        <?php endif; ?>

    </section>


    <?php if ($file): ?>

        <div class="tracking-layout">

            <!-- LEFT SIDEBAR: FILE INFORMATION -->
            <aside class="file-sidebar">

                <div class="sidebar-brand">

                    <div class="sidebar-logo">SL</div>

                    <div class="sidebar-brand-text">
                        <h3>STATE LIFE</h3>
                        <p>INSURANCE CORPORATION</p>
                        <small>FILETRACK</small>
                    </div>

                </div>

                <div class="sidebar-divider"></div>

                <div class="sidebar-section-title">
                    <span class="sidebar-title-icon">▤</span>
                    FILE INFORMATION
                </div>

                <div class="sidebar-info">
                    <span>File Number</span>
                    <strong><?= e($file["file_number"]) ?></strong>
                </div>

                <div class="sidebar-info">
                    <span>File Subject</span>
                    <strong><?= e($file["subject"]) ?></strong>
                </div>

                <div class="sidebar-info">
                    <span>Created By</span>
                    <strong>
                        <?= e(
                            $file["creator_name"]
                            ?: $file["creator_username"]
                            ?: "Not Available"
                        ) ?>
                    </strong>
                </div>

                <div class="sidebar-info">
                    <span>Employee ID</span>
                    <strong>
                        <?= e($file["creator_code"] ?? "Not Available") ?>
                    </strong>
                </div>

                <div class="sidebar-info">
                    <span>Origin Division</span>
                    <strong>File Registration</strong>
                </div>

                <div class="sidebar-info">
                    <span>Current Division</span>
                    <strong>
                        <?= e($file["current_division"] ?? "Not Assigned") ?>
                    </strong>
                </div>

                <div class="sidebar-info">
                    <span>Registration Date</span>
                    <strong>
                        <?= e(date("d M Y", strtotime($file["created_at"]))) ?>
                    </strong>
                </div>

                <div class="sidebar-divider"></div>

                <div class="sidebar-support">

                    <div class="support-icon">i</div>

                    <div>
                        <strong>File Tracking Support</strong>
                        <p>Contact your system administrator for assistance.</p>
                    </div>

                </div>

            </aside>


            <!-- RIGHT SIDE: TRACKING DETAILS -->
            <main class="file-tracking-details">

                <!-- TRACKING HEADER -->
                <header class="file-tracking-header">

                    <div class="tracking-header-main">

                        <span class="tracking-label">FILE TRACKING NO.</span>

                        <h2>#<?= e($file["file_number"]) ?></h2>

                        <p><?= e($file["subject"]) ?></p>

                    </div>

                    <div class="tracking-reference">
                        <span>STATE LIFE</span>
                        <strong>FILETRACK</strong>
                        <small>DIGITAL FILE TRACKING SYSTEM</small>
                    </div>

                </header>


                <!-- CURRENT STATUS -->
                <section class="current-status-section">

                    <div class="current-status-content">

                        <span class="status-overline">CURRENT FILE STATUS</span>

                        <h1><?= e($file["status"]) ?></h1>

                        <p>
                            Current Location:
                            <strong>
                                <?= e($file["current_division"] ?? "Not Assigned") ?>
                            </strong>
                        </p>

                        <span class="last-updated">
                            Last updated:
                            <?= e(
                                date(
                                    "d M Y, h:i A",
                                    strtotime($file["updated_at"] ?? $file["created_at"])
                                )
                            ) ?>
                        </span>

                    </div>

                    <div class="status-visual <?= e($statusClass) ?>">

                        <span class="status-visual-icon">
                            <?= $status === "completed"
                                ? "✓"
                                : ($status === "in transit" ? "⇄" : "◷") ?>
                        </span>

                        <span><?= e($file["status"]) ?></span>

                    </div>

                </section>


                <!-- TRACKING SUMMARY -->
                <section class="tracking-summary">

                    <div class="summary-item">

                        <div class="summary-icon">▤</div>

                        <div>
                            <strong><?= count($movements) + 1 ?></strong>
                            <small>Tracking Events</small>
                        </div>

                    </div>

                    <div class="summary-item">

                        <div class="summary-icon">⇄</div>

                        <div>
                            <strong><?= count($movements) ?></strong>
                            <small>Total Transfers</small>
                        </div>

                    </div>

                    <div class="summary-item">

                        <div class="summary-icon">▣</div>

                        <div>
                            <strong class="summary-division">
                                <?= e($file["current_division"] ?? "N/A") ?>
                            </strong>
                            <small>Current Division</small>
                        </div>

                    </div>

                </section>


                <!-- TRACKING HISTORY -->
                <section class="tracking-history-section">

                    <div class="history-heading">

                        <div>
                            <span class="history-eyebrow">FILE MOVEMENT RECORD</span>
                            <h2>Tracking History</h2>
                            <p>Complete record of file movement between divisions.</p>
                        </div>

                        <span class="history-count">
                            <?= count($movements) ?> Transfers
                        </span>

                    </div>


                    <div class="tracking-timeline">

                        <!-- MOVEMENT EVENTS: NEWEST FIRST -->
                        <?php if (!empty($movements)): ?>

                            <?php foreach ($movements as $index => $movement): ?>

                                <article class="tracking-event">

                                    <div class="event-date">
                                        <strong>
                                            <?= e(date(
                                                "d M Y",
                                                strtotime($movement["movement_date"])
                                            )) ?>
                                        </strong>

                                        <span>
                                            <?= e(date(
                                                "h:i A",
                                                strtotime($movement["movement_date"])
                                            )) ?>
                                        </span>
                                    </div>


                                    <div class="event-line">
                                        <div class="event-marker">
                                            <?= $index === 0 ? "●" : "✓" ?>
                                        </div>
                                    </div>


                                    <div class="event-details">

                                        <div class="event-title-row">

                                            <h3>File Transferred</h3>

                                            <span class="event-status">
                                                Movement Recorded
                                            </span>

                                        </div>


                                        <div class="division-route">

                                            <div class="route-location">

                                                <span>FROM DIVISION</span>

                                                <strong>
                                                    <?= e(
                                                        $movement["previous_division"]
                                                        ?? "Not Available"
                                                    ) ?>
                                                </strong>

                                            </div>

                                            <div class="route-arrow">→</div>

                                            <div class="route-location">

                                                <span>TO DIVISION</span>

                                                <strong>
                                                    <?= e(
                                                        $movement["new_division"]
                                                        ?? "Not Available"
                                                    ) ?>
                                                </strong>

                                            </div>

                                        </div>


                                        <div class="event-employee-grid">

                                            <div>
                                                <span>Transferred By</span>

                                                <strong>
                                                    <?= e(
                                                        $movement["transferred_by_name"]
                                                        ?: $movement["transferred_by_code"]
                                                        ?: "Not Available"
                                                    ) ?>
                                                </strong>
                                            </div>

                                            <div>
                                                <span>Received By</span>

                                                <strong>
                                                    <?= e(
                                                        $movement["received_by_name"]
                                                        ?: $movement["received_by_code"]
                                                        ?: "Awaiting Receipt"
                                                    ) ?>
                                                </strong>
                                            </div>

                                        </div>


                                        <div class="event-remarks">

                                            <span>Transfer Remarks</span>

                                            <p>
                                                <?= e(
                                                    $movement["remarks"]
                                                    ?: "No remarks provided."
                                                ) ?>
                                            </p>

                                        </div>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        <?php endif; ?>


                        <!-- FILE REGISTRATION EVENT -->
                        <article class="tracking-event registration-event">

                            <div class="event-date">

                                <strong>
                                    <?= e(date(
                                        "d M Y",
                                        strtotime($file["created_at"])
                                    )) ?>
                                </strong>

                                <span>
                                    <?= e(date(
                                        "h:i A",
                                        strtotime($file["created_at"])
                                    )) ?>
                                </span>

                            </div>


                            <div class="event-line">
                                <div class="event-marker registration-marker">✓</div>
                            </div>


                            <div class="event-details">

                                <div class="event-title-row">

                                    <h3>File Registered</h3>

                                    <span class="registration-badge">
                                        Created
                                    </span>

                                </div>

                                <p class="registration-description">
                                    This file was initially registered in the
                                    State Life Digital File Tracking System.
                                </p>

                                <div class="registration-file-number">
                                    File Number:
                                    <strong><?= e($file["file_number"]) ?></strong>
                                </div>

                            </div>

                        </article>

                    </div>

                </section>

            </main>

        </div>

    <?php endif; ?>


    <!-- FOOTER -->
    <footer class="timeline-footer">

        <strong>STATE LIFE</strong>

        <span>Digital File Tracking System</span>

        <span>© <?= date("Y") ?> All Rights Reserved</span>

    </footer>

</div>

</body>
</html>