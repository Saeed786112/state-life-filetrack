<?php

require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

/* =========================================================
   STATE LIFE FILE TRACKING SYSTEM
   File: modules/tracking/index.php
========================================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$userId = (int)($_SESSION["user_id"] ?? 0);
$userRole = strtolower(trim($_SESSION["role"] ?? ""));
$userDepartmentId = 0;

/* Get logged-in employee's division */
$userDepartmentStmt = $conn->prepare("
    SELECT e.department_id
    FROM users u
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE u.id = ?
    LIMIT 1
");

$userDepartmentStmt->bind_param("i", $userId);
$userDepartmentStmt->execute();

$userDepartmentResult = $userDepartmentStmt->get_result();
$userDepartmentData = $userDepartmentResult->fetch_assoc();

if ($userDepartmentData) {
    $userDepartmentId = (int)($userDepartmentData["department_id"] ?? 0);
}

$userDepartmentStmt->close();

$message = "";
$messageType = "";

/* CSRF TOKEN */
if (empty($_SESSION["tracking_csrf"])) {
    $_SESSION["tracking_csrf"] = bin2hex(random_bytes(32));
}

/* =========================================================
   1. HANDLE FILE TRANSFER
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["transfer_file"])) {

    $csrfToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["tracking_csrf"], $csrfToken)) {

        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";

    } else {

        $fileId = (int)($_POST["file_id"] ?? 0);
        $toDepartmentId = (int)($_POST["to_department"] ?? 0);
        $remarks = trim($_POST["remarks"] ?? "");

        if ($fileId <= 0 || $toDepartmentId <= 0) {

            $message = "Please select a file and destination division.";
            $messageType = "error";

        } else {

            try {

                $conn->begin_transaction();

                /* Get file and lock its record */
                $fileStmt = $conn->prepare("
                    SELECT id, file_number, subject, current_department_id
                    FROM files
                    WHERE id = ?
                    FOR UPDATE
                ");

                if (!$fileStmt) {
                    throw new Exception("Unable to prepare file query.");
                }

                $fileStmt->bind_param("i", $fileId);
                $fileStmt->execute();

                $fileResult = $fileStmt->get_result();
                $file = $fileResult->fetch_assoc();

                $fileStmt->close();

                if (!$file) {
                    throw new Exception("Selected file was not found.");
                }

                $fromDepartmentId = (int)$file["current_department_id"];

                if ($fromDepartmentId === $toDepartmentId) {
                    throw new Exception("File is already assigned to this division.");
                }

                /* Validate destination division */
                $departmentStmt = $conn->prepare("
                   SELECT id, department_name AS name
                   FROM departments
                   WHERE id = ?
                   LIMIT 1
                ");

                if (!$departmentStmt) {
                    throw new Exception("Unable to prepare division query.");
                }

                $departmentStmt->bind_param("i", $toDepartmentId);
                $departmentStmt->execute();

                $departmentResult = $departmentStmt->get_result();
                $destination = $departmentResult->fetch_assoc();

                $departmentStmt->close();

                if (!$destination) {
                    throw new Exception("Selected destination division does not exist.");
                }

                /* Insert movement history */
                $movementStmt = $conn->prepare("
                    INSERT INTO file_movements
                    (
                        file_id,
                        from_department_id,
                        to_department_id,
                        transferred_by,
                        remarks
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                if (!$movementStmt) {
                    throw new Exception("Unable to prepare transfer query.");
                }

                $movementStmt->bind_param(
                    "iiiis",
                    $fileId,
                    $fromDepartmentId,
                    $toDepartmentId,
                    $userId,
                    $remarks
                );

                if (!$movementStmt->execute()) {
                    throw new Exception("File movement could not be saved.");
                }

                $movementStmt->close();

                /* Update current division and status */
                $updateStmt = $conn->prepare("
                    UPDATE files
                    SET current_department_id = ?,
                        status = 'In Transit',
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");

                if (!$updateStmt) {
                    throw new Exception("Unable to prepare file update query.");
                }

                $updateStmt->bind_param("ii", $toDepartmentId, $fileId);

                if (!$updateStmt->execute()) {
                    throw new Exception("File information could not be updated.");
                }

                $updateStmt->close();

                $conn->commit();

                $message = "File " . $file["file_number"] . " successfully transferred to " . $destination["name"] . ".";
                $messageType = "success";

                /* Refresh CSRF token after successful transfer */
                $_SESSION["tracking_csrf"] = bin2hex(random_bytes(32));

            } catch (Throwable $error) {

                $conn->rollback();

                $message = $error->getMessage();
                $messageType = "error";
            }
        }
    }
}
/* =========================================================
   RECEIVE FILE CONFIRMATION
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["receive_file"])) {

    $csrfToken = $_POST["csrf_token"] ?? "";
    $movementId = (int)($_POST["movement_id"] ?? 0);

    if (!hash_equals($_SESSION["tracking_csrf"], $csrfToken)) {

        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } elseif ($movementId <= 0) {

        $message = "Invalid movement record.";
        $messageType = "error";

    } else {

        try {

            $conn->begin_transaction();

            /* Find movement and lock the file */
            $receiveStmt = $conn->prepare("
                SELECT
                    fm.id,
                    fm.file_id,
                    fm.to_department_id,
                    fm.received_by,
                    f.status
                FROM file_movements fm
                INNER JOIN files f ON fm.file_id = f.id
                WHERE fm.id = ?
                FOR UPDATE
            ");

            $receiveStmt->bind_param("i", $movementId);
            $receiveStmt->execute();

            $movement = $receiveStmt->get_result()->fetch_assoc();
            $receiveStmt->close();

            if (!$movement) {
                throw new Exception("Movement record not found.");
            }

            /* Only the latest movement can be received */
            $latestStmt = $conn->prepare("
                SELECT MAX(id) AS latest_id
                FROM file_movements
                WHERE file_id = ?
            ");

            $latestStmt->bind_param("i", $movement["file_id"]);
            $latestStmt->execute();

            $latestData = $latestStmt->get_result()->fetch_assoc();
            $latestStmt->close();

            if ((int)$latestData["latest_id"] !== $movementId) {
                throw new Exception("Only the latest transfer can be received.");
            }

            if (!empty($movement["received_by"])) {
                throw new Exception("This file has already been received.");
            }

            /* Department user can receive only in their own division */
            if ($userRole !== "admin") {

                if (
                    $userDepartmentId <= 0 ||
                    $userDepartmentId !== (int)$movement["to_department_id"]
                ) {
                    throw new Exception("You are not authorized to receive this file.");
                }
            }

            if (strtolower(trim($movement["status"])) !== "in transit") {
                throw new Exception("This file is not currently in transit.");
            }

            /* Save receiving employee */
            $updateMovement = $conn->prepare("
                UPDATE file_movements
                SET received_by = ?
                WHERE id = ? AND received_by IS NULL
            ");

            $updateMovement->bind_param("ii", $userId, $movementId);
            $updateMovement->execute();

            if ($updateMovement->affected_rows !== 1) {
                throw new Exception("File receiving confirmation could not be saved.");
            }

            $updateMovement->close();

            /* Change file status after receipt */
            $updateFile = $conn->prepare("
                UPDATE files
                SET status = 'Pending',
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");

            $updateFile->bind_param("i", $movement["file_id"]);
            $updateFile->execute();
            $updateFile->close();

            $conn->commit();

            $message = "File successfully received. It is now available for processing.";
            $messageType = "success";

            $_SESSION["tracking_csrf"] = bin2hex(random_bytes(32));

        } catch (Throwable $error) {

            $conn->rollback();

            $message = $error->getMessage();
            $messageType = "error";
        }
    }
}
/* =========================================================
   2. FETCH ALL FILES
========================================================= */

$files = [];

$fileQuery = "
    SELECT
    f.id,
    f.file_number,
    f.subject,
    f.status,
    f.current_department_id,
    d.department_name AS current_department
FROM files f
LEFT JOIN departments d
    ON f.current_department_id = d.id
ORDER BY f.id DESC
";

$fileResult = $conn->query($fileQuery);

if ($fileResult) {
    while ($row = $fileResult->fetch_assoc()) {
        $files[] = $row;
    }
}

/* =========================================================
   3. FETCH ALL DIVISIONS
========================================================= */

$departments = [];

$departmentResult = $conn->query("
    SELECT id, department_name AS name
    FROM departments
    ORDER BY department_name ASC
");

if ($departmentResult) {
    while ($row = $departmentResult->fetch_assoc()) {
        $departments[] = $row;
    }
}

/* =========================================================
   4. FETCH FILE MOVEMENT HISTORY
========================================================= */

$movements = [];

$movementQuery = "
    SELECT
        fm.id,
        fm.file_id,
        fm.from_department_id,
        fm.to_department_id,
        fm.transferred_by,
        fm.received_by,
        fm.remarks,
        fm.movement_date,

        (
            SELECT MAX(fm2.id)
            FROM file_movements AS fm2
            WHERE fm2.file_id = fm.file_id
        ) AS latest_movement_id,

        f.file_number,
        f.subject,

        from_department.department_name AS from_department,
        to_department.department_name AS to_department,

        transfer_user.username AS transferred_username,
        receive_user.username AS received_username

    FROM file_movements AS fm

    LEFT JOIN files AS f
        ON fm.file_id = f.id

    LEFT JOIN departments AS from_department
        ON fm.from_department_id = from_department.id

    LEFT JOIN departments AS to_department
        ON fm.to_department_id = to_department.id

    LEFT JOIN users AS transfer_user
        ON fm.transferred_by = transfer_user.id

    LEFT JOIN users AS receive_user
        ON fm.received_by = receive_user.id

    ORDER BY
        fm.movement_date DESC,
        fm.id DESC
";

$movementResult = $conn->query($movementQuery);

$movements = [];

if ($movementResult) {
    $movements = $movementResult->fetch_all(MYSQLI_ASSOC);
}


/* =========================================================
   5. DASHBOARD STATISTICS
========================================================= */

$totalFiles = count($files);
$totalTransfers = count($movements);
$inTransitFiles = 0;
$pendingFiles = 0;
$completedFiles = 0;

foreach ($files as $file) {

    $status = strtolower(trim($file["status"] ?? ""));

    if ($status === "in transit") {
        $inTransitFiles++;
    } elseif ($status === "pending") {
        $pendingFiles++;
    } elseif ($status === "completed") {
        $completedFiles++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>File Tracking | State Life</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/tracking_index.css?v=100">
      <link rel="stylesheet"
      href="/digital_file_tracking_system/assets/includes/header.css?v=36">    

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body class="tracking-page">

<div class="tracking-container">
    <?php
$activePage = "users";
require_once __DIR__ . "/../../includes/header.php";
?>

    <!-- PAGE HEADER -->
    <div class="page-header">

        <div class="header-left">

            <div class="header-icon">
                <i class="fa-solid fa-route"></i>
            </div>

            <div>
                <span class="header-label">STATE LIFE INSURANCE</span>
                <h1>File Tracking Management</h1>
                <p>Monitor and manage internal file movement between divisions.</p>
            </div>

        </div>

       

    </div>


    <!-- ALERT MESSAGE -->
    <?php if ($message !== ""): ?>

        <div class="alert-message <?= e($messageType) ?>">

            <i class="fa-solid <?= $messageType === "success"
                ? "fa-circle-check"
                : "fa-circle-exclamation" ?>"></i>

            <span><?= e($message) ?></span>

            <button type="button" onclick="this.parentElement.remove()">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

    <?php endif; ?>


    <!-- STATISTICS -->
    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fa-solid fa-folder"></i>
            </div>

            <div class="stat-info">
                <span>Total Files</span>
                <h2><?= $totalFiles ?></h2>
                <small>Registered files</small>
            </div>
        </div>


        <div class="stat-card">
            <div class="stat-icon turquoise">
                <i class="fa-solid fa-truck-fast"></i>
            </div>

            <div class="stat-info">
                <span>In Transit</span>
                <h2><?= $inTransitFiles ?></h2>
                <small>Currently marked in transit</small>
            </div>
        </div>


        <div class="stat-card">
            <div class="stat-icon gold">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div class="stat-info">
                <span>Pending Files</span>
                <h2><?= $pendingFiles ?></h2>
                <small>Awaiting processing</small>
            </div>
        </div>


        <div class="stat-card">
            <div class="stat-icon green">
                <i class="fa-solid fa-check-double"></i>
            </div>

            <div class="stat-info">
                <span>Total Transfers</span>
                <h2><?= $totalTransfers ?></h2>
                <small>Recorded movements</small>
            </div>
        </div>

    </div>


    <!-- MAIN CONTENT -->
    <div class="tracking-layout">


        <!-- TRANSFER FORM -->
        <section class="panel transfer-panel">

            <div class="panel-heading">

                <div class="panel-heading-icon">
                    <i class="fa-solid fa-paper-plane"></i>
                </div>

                <div>
                    <h2>Transfer File</h2>
                    <p>Move a file to another division</p>
                </div>

            </div>


            <form method="POST" action="" class="transfer-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["tracking_csrf"]) ?>">


                <!-- SELECT FILE -->
                <div class="form-group">

                    <label for="file_id">
                        Select File <span>*</span>
                    </label>

                    <div class="input-wrapper">
                        <i class="fa-solid fa-folder-open"></i>

                        <select name="file_id" id="file_id" required>

                            <option value="">Choose a file</option>

                            <?php foreach ($files as $file): ?>

                                <option
                                    value="<?= (int)$file["id"] ?>"
                                    data-department="<?= (int)$file["current_department_id"] ?>"
                                >
                                    <?= e($file["file_number"]) ?>
                                    - <?= e($file["subject"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <small class="field-help">
                        Select the file that you want to transfer.
                    </small>

                </div>


                <!-- CURRENT DIVISION -->
                <div class="form-group">

                    <label for="current_division">
                        Current Division
                    </label>

                    <div class="input-wrapper">
                        <i class="fa-solid fa-building"></i>

                        <input type="text"
                               id="current_division"
                               placeholder="Automatically selected"
                               readonly>
                    </div>

                </div>


                <!-- DESTINATION DIVISION -->
                <div class="form-group">

                    <label for="to_department">
                        Destination Division <span>*</span>
                    </label>

                    <div class="input-wrapper">
                        <i class="fa-solid fa-location-dot"></i>

                        <select name="to_department"
                                id="to_department"
                                required>

                            <option value="">Choose destination division</option>

                            <?php foreach ($departments as $department): ?>

                                <option value="<?= (int)$department["id"] ?>">
                                    <?= e($department["name"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <small class="field-help">
                        Select the division receiving this file.
                    </small>

                </div>


                <!-- REMARKS -->
                <div class="form-group">

                    <label for="remarks">
                        Transfer Remarks
                    </label>

                    <div class="textarea-wrapper">
                        <i class="fa-solid fa-comment-dots"></i>

                        <textarea name="remarks"
                                  id="remarks"
                                  rows="5"
                                  placeholder="Enter reason or instructions for this transfer..."></textarea>
                    </div>

                </div>


                <!-- INFORMATION -->
                <div class="transfer-note">

                    <i class="fa-solid fa-circle-info"></i>

                    <p>
                        The transfer will be recorded in the file movement history.
                        The selected destination will become the file's current division.
                    </p>

                </div>


                <button type="submit"
                        name="transfer_file"
                        value="1"
                        class="transfer-button">

                    <i class="fa-solid fa-paper-plane"></i>
                    Transfer File

                </button>

            </form>

        </section>


        <!-- TRACKING OVERVIEW -->
        <section class="panel overview-panel">

            <div class="panel-heading">

                <div class="panel-heading-icon turquoise-icon">
                    <i class="fa-solid fa-chart-line"></i>
                </div>

                <div>
                    <h2>Tracking Overview</h2>
                    <p>Current file movement summary</p>
                </div>

            </div>


            <div class="overview-content">

                <div class="overview-highlight">

                    <div class="overview-highlight-icon">
                        <i class="fa-solid fa-arrows-left-right"></i>
                    </div>

                    <div>
                        <span>Recorded File Movements</span>
                        <h2><?= $totalTransfers ?></h2>
                    </div>

                </div>


                <div class="overview-row">
                    <div class="overview-label">
                        <span class="status-dot pending-dot"></span>
                        Pending Files
                    </div>

                    <strong><?= $pendingFiles ?></strong>
                </div>


                <div class="overview-row">
                    <div class="overview-label">
                        <span class="status-dot transit-dot"></span>
                        In Transit
                    </div>

                    <strong><?= $inTransitFiles ?></strong>
                </div>


                <div class="overview-row">
                    <div class="overview-label">
                        <span class="status-dot completed-dot"></span>
                        Completed Files
                    </div>

                    <strong><?= $completedFiles ?></strong>
                </div>


                <div class="overview-divider"></div>


                <div class="overview-footer">

                    <i class="fa-solid fa-shield-halved"></i>

                    <div>
                        <strong>File Movement Records</strong>
                        <p>Every transfer is saved with its date, destination and remarks.</p>
                    </div>

                </div>

            </div>

        </section>

    </div>


    <!-- MOVEMENT HISTORY -->
    <section class="panel history-panel">

        <div class="history-header">

            <div class="panel-heading">

                <div class="panel-heading-icon gold-icon">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>

                <div>
                    <h2>File Movement History</h2>
                    <p>Complete record of files transferred between divisions</p>
                </div>

            </div>


            <div class="history-count">
                <i class="fa-solid fa-list"></i>
                <?= count($movements) ?> Records
            </div>

        </div>


        <!-- SEARCH AND FILTER -->
        <div class="history-toolbar">

            <div class="history-search">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input type="text"
                       id="historySearch"
                       placeholder="Search file number, subject, division or employee...">

            </div>


            <div class="history-filter">

                <i class="fa-solid fa-filter"></i>

                <select id="divisionFilter">

                    <option value="">All Divisions</option>

                    <?php foreach ($departments as $department): ?>

                        <option value="<?= e(strtolower($department["name"])) ?>">
                            <?= e($department["name"]) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>


        <!-- TABLE -->
        <div class="table-wrapper">

            <table class="movement-table" id="movementTable">

                <thead>
                    <tr>
                        <th>File Information</th>
                        <th>From Division</th>
                        <th>To Division</th>
                        <th>Transferred By</th>
                        <th>Received By</th>
                        <th>Remarks</th>
                        <th>Transfer Date</th>
                        <th>Action</th>
                    </tr>
                    
                </thead>
                


                <tbody>

                <?php if (!empty($movements)): ?>

                    <?php foreach ($movements as $movement): ?>

                        <?php
                            $transferDate = !empty($movement["movement_date"])
                                ? date("d M Y, h:i A", strtotime($movement["movement_date"]))
                                : "N/A";

                            $transferredBy = $movement["transferred_username"] ?: "Not Available";
                            $receivedBy = $movement["received_username"] ?: "Not Received";
                        ?>

                        <tr class="movement-row">

                            <td data-label="File Information">

                                <div class="file-cell">

                                    <div class="file-cell-icon">
                                        <i class="fa-solid fa-file-lines"></i>
                                    </div>

                                    <div>
                                        <strong><?= e($movement["file_number"]) ?></strong>
                                        <span><?= e($movement["subject"]) ?></span>
                                    </div>

                                </div>

                            </td>


                            <td data-label="From Division">

                                <div class="division-cell">
                                    <i class="fa-solid fa-building"></i>
                                    <?= e($movement["from_department"] ?: "Initial Registration") ?>
                                </div>

                            </td>


                            <td data-label="To Division">

                                <div class="division-cell destination">
                                    <i class="fa-solid fa-location-dot"></i>
                                    <?= e($movement["to_department"] ?: "N/A") ?>
                                </div>

                            </td>


                            <td data-label="Transferred By">

                                <span class="employee-name">
                                    <i class="fa-solid fa-user"></i>
                                    <?= e($transferredBy) ?>
                                </span>

                            </td>


                            <td data-label="Received By">

                                <span class="employee-name">
                                    <i class="fa-solid fa-user-check"></i>
                                    <?= e($receivedBy) ?>
                                </span>

                            </td>


                            <td data-label="Remarks">

                                <span class="remarks-text">
                                    <?= e($movement["remarks"] ?: "No remarks") ?>
                                </span>

                            </td>


                            <td data-label="Transfer Date">

                                <div class="date-cell">
                                    <i class="fa-regular fa-calendar"></i>
                                    <?= e($transferDate) ?>
                                </div>

                            </td>
                            <td data-label="Action">

    <?php
    $isLatestMovement =
        (int)$movement["latest_movement_id"] === (int)$movement["id"];

    $notReceived = empty($movement["received_by"]);

    $isCorrectDivision =
        $userRole === "admin" ||
        $userDepartmentId === (int)$movement["to_department_id"];

    $canReceive =
        $isLatestMovement &&
        $notReceived &&
        $isCorrectDivision;
    ?>

    <?php if ($canReceive): ?>

        <form method="POST" action="">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION["tracking_csrf"]) ?>">

            <input type="hidden"
                   name="movement_id"
                   value="<?= (int)$movement["id"] ?>">

            <button type="submit"
                    name="receive_file"
                    value="1"
                    class="receive-button">

                <i class="fa-solid fa-box-open"></i>
                Receive File

            </button>

        </form>

    <?php elseif (!empty($movement["received_by"])): ?>

        <span class="received-label">
            <i class="fa-solid fa-circle-check"></i>
            Received
        </span>

    <?php else: ?>

        <span class="waiting-label">Waiting</span>

    <?php endif; ?>

</td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7">

                            <div class="empty-state">

                                <div class="empty-icon">
                                    <i class="fa-solid fa-folder-open"></i>
                                </div>

                                <h3>No Movement Records Found</h3>

                                <p>
                                    File transfer history will appear here after the first transfer.
                                </p>

                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

            <div id="noSearchResults" class="no-search-results" style="display:none;">
                <i class="fa-solid fa-magnifying-glass"></i>
                No matching movement records found.
            </div>

        </div>

    </section>


    <!-- FOOTER -->
    <footer class="tracking-footer">
        <span>STATE LIFE INSURANCE CORPORATION OF PAKISTAN</span>
        <span>Digital File Tracking System</span>
    </footer>

</div>


<script>

/* =========================================================
   1. CURRENT DIVISION AUTO DISPLAY
========================================================= */

const fileSelect = document.getElementById("file_id");
const currentDivisionInput = document.getElementById("current_division");
const destinationSelect = document.getElementById("to_department");

const divisionNames = <?= json_encode(
    array_column($departments, "name", "id"),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;


function updateCurrentDivision() {

    const selectedOption = fileSelect.options[fileSelect.selectedIndex];

    if (!selectedOption || !selectedOption.value) {
        currentDivisionInput.value = "";
        return;
    }

    const departmentId = selectedOption.dataset.department;

    currentDivisionInput.value = divisionNames[departmentId] || "Not Assigned";

    /* Prevent selecting the same division */
    Array.from(destinationSelect.options).forEach(option => {
        if (!option.value) return;

        option.disabled = option.value === departmentId;
    });

    if (destinationSelect.value === departmentId) {
        destinationSelect.value = "";
    }
}

fileSelect.addEventListener("change", updateCurrentDivision);


/* =========================================================
   2. HISTORY SEARCH AND DIVISION FILTER
========================================================= */

const historySearch = document.getElementById("historySearch");
const divisionFilter = document.getElementById("divisionFilter");
const movementRows = document.querySelectorAll(".movement-row");
const noSearchResults = document.getElementById("noSearchResults");

function filterMovementHistory() {

    const searchValue = historySearch.value.toLowerCase().trim();
    const divisionValue = divisionFilter.value.toLowerCase().trim();

    let visibleRows = 0;

    movementRows.forEach(row => {

        const rowText = row.innerText.toLowerCase();

        const matchesSearch = rowText.includes(searchValue);

        const matchesDivision =
            divisionValue === "" || rowText.includes(divisionValue);

        if (matchesSearch && matchesDivision) {
            row.style.display = "";
            visibleRows++;
        } else {
            row.style.display = "none";
        }

    });

    noSearchResults.style.display =
        visibleRows === 0 && movementRows.length > 0
            ? "block"
            : "none";
}

historySearch.addEventListener("input", filterMovementHistory);
divisionFilter.addEventListener("change", filterMovementHistory);


/* =========================================================
   3. TRANSFER FORM CONFIRMATION
========================================================= */

const transferForm = document.querySelector(".transfer-form");

transferForm.addEventListener("submit", function(event) {

    const selectedFile = fileSelect.value;
    const selectedDestination = destinationSelect.value;

    if (!selectedFile || !selectedDestination) {
        event.preventDefault();
        alert("Please select a file and destination division.");
        return;
    }

    const confirmed = confirm(
        "Are you sure you want to transfer this file to the selected division?"
    );

    if (!confirmed) {
        event.preventDefault();
    }

});

</script>

</body>
</html>