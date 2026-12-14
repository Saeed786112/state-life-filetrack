
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// Secure output function
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// ==========================================
// GET FILE MOVEMENT HISTORY
// ==========================================

$sql = "
    SELECT
        fm.*,
        f.file_number,
        f.subject
    FROM file_movements fm
    LEFT JOIN files f ON fm.file_id = f.id
    ORDER BY fm.id DESC
";

$result = $conn->query($sql);

if (!$result) {
    die("History query error: " . e($conn->error));
}

// Total movement records
$totalMovements = $result->num_rows;
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>File Movement History | Digital File Tracking System</title>

<link rel="stylesheet"
href="/digital_file_tracking_system/assets/css/style.css">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

/* ==========================================
   FILE MOVEMENT HISTORY
   PREMIUM BLUE & GOLD THEME
========================================== */

:root {
    --primary: #123d6a;
    --dark: #092746;
    --blue: #1765a5;
    --gold: #d5a52c;
    --gold-light: #f3d477;

    --text: #263f59;
    --muted: #718096;

    --background: #f3f6fb;
    --white: #ffffff;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--background);
    color: var(--text);
    font-family: "Segoe UI", Arial, sans-serif;
}

/* MAIN CONTAINER */

.container {
    width: 100%;
    max-width: 1350px;
    margin: 35px auto;
    padding: 25px;
}

/* HEADER */

.history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;

    padding: 30px 35px;
    margin-bottom: 30px;

    background: linear-gradient(
        125deg,
        #092746,
        #123d6a,
        #1765a5
    );

    border-radius: 18px;

    box-shadow: 0 12px 30px rgba(9,39,70,.18);

    position: relative;
    overflow: hidden;
}

.history-header::after {
    content: "";

    position: absolute;

    width: 230px;
    height: 230px;

    right: -70px;
    top: -100px;

    border: 35px solid rgba(255,255,255,.06);
    border-radius: 50%;
}

.header-content {
    position: relative;
    z-index: 1;
}

.header-title {
    display: flex;
    align-items: center;
    gap: 16px;
}

.header-icon {
    color: var(--gold-light);
    font-size: 40px;
}

.header-content h1 {
    color: white;
    font-size: 28px;
    font-weight: 750;
    margin: 0 0 8px;
}

.header-content p {
    color: #d7e7f8;
    font-size: 14px;
    margin: 0;
}

/* PRINT BUTTON */

.print-btn {
    position: relative;
    z-index: 2;

    background: linear-gradient(
        135deg,
        var(--gold),
        var(--gold-light)
    );

    color: var(--dark);

    border: none;
    padding: 13px 22px;
    border-radius: 9px;

    font-size: 14px;
    font-weight: 750;

    cursor: pointer;

    box-shadow: 0 5px 15px rgba(213,165,44,.25);

    transition: .3s ease;
}

.print-btn i {
    margin-right: 8px;
}

.print-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(213,165,44,.35);
}

/* SUMMARY SECTION */

.section-heading {
    margin: 30px 0 20px;
}

.section-heading h2 {
    color: var(--dark);
    font-size: 21px;
    font-weight: 750;
    margin: 0 0 7px;
}

.section-heading p {
    color: var(--muted);
    font-size: 13px;
    margin: 0;
}

/* SUMMARY CARD */

.summary-card {
    display: flex;
    justify-content: space-between;
    align-items: center;

    max-width: 380px;

    padding: 24px;

    background: white;

    border: 1px solid #e8edf5;
    border-left: 4px solid var(--gold);

    border-radius: 15px;

    box-shadow: 0 5px 18px rgba(20,49,83,.055);

    transition: .3s ease;
}

.summary-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(20,49,83,.10);
}

.summary-label {
    color: #65758b;
    font-size: 13px;
    font-weight: 650;
    margin: 0 0 12px;
}

.summary-number {
    color: var(--dark);
    font-size: 34px;
    font-weight: 800;
    margin: 0;
}

.summary-footer {
    margin-top: 10px;
    color: #8996a8;
    font-size: 11px;
}

.summary-icon {
    width: 52px;
    height: 52px;

    display: flex;
    justify-content: center;
    align-items: center;

    background: #fff4dc;
    color: #bd8a20;

    border-radius: 13px;
    font-size: 22px;
}

/* TABLE CARD */

.history-card {
    margin-top: 30px;

    background: white;

    border: 1px solid #e8edf5;
    border-radius: 16px;

    padding: 25px;

    box-shadow: 0 5px 20px rgba(20,49,83,.055);
}

/* TABLE HEADER */

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;

    margin-bottom: 22px;
}

.table-header h2 {
    color: var(--dark);
    font-size: 19px;
    font-weight: 750;
    margin: 0;
}

.table-header h2 i {
    color: var(--gold);
    margin-right: 8px;
}

.table-header p {
    color: var(--muted);
    font-size: 12px;
    margin: 6px 0 0;
}

.record-count {
    background: #edf4fc;
    color: var(--primary);

    border: 1px solid #dce8f5;

    padding: 8px 13px;
    border-radius: 20px;

    font-size: 12px;
    font-weight: 700;
}

/* TABLE WRAPPER */

.table-wrap {
    width: 100%;
    overflow-x: auto;

    border: 1px solid #e7edf5;
    border-radius: 11px;
}

/* TABLE */

table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

thead th {
    background: linear-gradient(
        135deg,
        #123d6a,
        #1765a5
    );

    color: white;

    padding: 16px 15px;

    font-size: 12px;
    font-weight: 700;

    text-align: left;
    white-space: nowrap;

    letter-spacing: .3px;
}

tbody td {
    padding: 16px 15px;

    border-bottom: 1px solid #edf0f5;

    color: #40536b;

    font-size: 13px;
    font-weight: 500;
}

tbody tr {
    transition: .2s ease;
}

tbody tr:hover {
    background: #f4f8fd;
}

tbody tr:last-child td {
    border-bottom: none;
}

/* FILE NUMBER */

.file-number {
    color: var(--primary);
    font-weight: 750;
    white-space: nowrap;
}

/* SUBJECT */

.subject-text {
    color: #263f59;
    font-weight: 600;
}

/* DEPARTMENT BADGE */

.department-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;

    background: #edf4fc;
    color: #1760a0;

    border: 1px solid #dce8f5;

    padding: 7px 11px;
    border-radius: 7px;

    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

/* TRANSFERRED BY */

.employee-name {
    color: #52657c;
    font-weight: 600;
    white-space: nowrap;
}

/* DATE */

.date-text {
    color: #65758b;
    font-size: 12px;
    white-space: nowrap;
}

/* EMPTY STATE */

.empty {
    text-align: center;
    padding: 40px 20px !important;
    color: #8492a6;
}

.empty i {
    display: block;
    font-size: 32px;
    margin-bottom: 12px;
    color: #b2c0d1;
}

/* BACK BUTTON */

.back {
    display: inline-flex;
    align-items: center;
    gap: 9px;

    margin-top: 25px;
    padding: 12px 19px;

    background: linear-gradient(
        135deg,
        #123d6a,
        #1765a5
    );

    color: white !important;
    text-decoration: none;

    border-radius: 9px;

    font-size: 13px;
    font-weight: 700;

    box-shadow: 0 5px 14px rgba(18,61,106,.18);

    transition: .3s ease;
}

.back:hover {
    background: linear-gradient(
        135deg,
        #092746,
        #123d6a
    );

    transform: translateY(-3px);
}

/* RESPONSIVE */

@media (max-width: 600px) {

    .container {
        margin: 15px auto;
        padding: 13px;
    }

    .history-header {
        padding: 23px 20px;
        align-items: flex-start;
        flex-direction: column;
    }

    .header-content h1 {
        font-size: 22px;
    }

    .header-icon {
        font-size: 30px;
    }

    .summary-card {
        max-width: 100%;
    }

    .history-card {
        padding: 15px;
    }

    .table-header h2 {
        font-size: 17px;
    }
}

/* PRINT */

@media print {

    body {
        background: white !important;
    }

    .container {
        max-width: 100%;
        margin: 0;
        padding: 10px;
    }

    .history-header {
        background: #123d6a !important;
        box-shadow: none;

        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .print-btn,
    .back {
        display: none !important;
    }

    .summary-card,
    .history-card {
        box-shadow: none;
        break-inside: avoid;
    }

    .table-wrap {
        overflow: visible;
    }

    table {
        min-width: 100%;
    }

    thead th {
        background: #123d6a !important;
        color: white !important;

        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- ==================================
         HEADER
    =================================== -->

    <div class="history-header">

        <div class="header-content">

            <div class="header-title">

                <i class="fa-solid fa-clock-rotate-left header-icon"></i>

                <div>
                    <h1>File Movement History</h1>

                    <p>
                        Digital File Tracking System - Complete Transfer Records
                    </p>
                </div>

            </div>

        </div>

        <button class="print-btn" onclick="window.print()">

            <i class="fa-solid fa-print"></i>

            Print History Report

        </button>

    </div>


    <!-- ==================================
         OVERVIEW
    =================================== -->

    <div class="section-heading">

        <h2>Movement Overview</h2>

        <p>
            Summary of all recorded file transfers across departments.
        </p>

    </div>


    <div class="summary-card">

        <div>

            <p class="summary-label">
                Total File Movements
            </p>

            <h2 class="summary-number">
                <?= (int)$totalMovements ?>
            </h2>

            <div class="summary-footer">

                <i class="fa-solid fa-arrow-right-arrow-left"></i>

                Recorded transfer activities

            </div>

        </div>

        <div class="summary-icon">

            <i class="fa-solid fa-clock-rotate-left"></i>

        </div>

    </div>


    <!-- ==================================
         MOVEMENT HISTORY TABLE
    =================================== -->

    <div class="history-card">

        <div class="table-header">

            <div>

                <h2>
                    <i class="fa-solid fa-list-check"></i>
                    Complete Movement Records
                </h2>

                <p>
                    Detailed history of file transfers and responsible employees.
                </p>

            </div>

            <span class="record-count">

                <i class="fa-solid fa-database"></i>

                <?= (int)$totalMovements ?> Records

            </span>

        </div>


        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>File Number</th>
                        <th>Subject</th>
                        <th>From Department</th>
                        <th>To Department</th>
                        <th>Transferred By</th>
                        <th>Date & Time</th>

                    </tr>

                </thead>


                <tbody>

                    <?php if ($result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <tr>

                                <td class="file-number">

                                    <?= e($row["file_number"] ?? "N/A") ?>

                                </td>

                                <td class="subject-text">

                                    <?= e($row["subject"] ?? "N/A") ?>

                                </td>

                                <td>

                                    <span class="department-badge">

                                        <i class="fa-solid fa-building"></i>

                                        <?= e($row["from_department_id"] ?? "N/A") ?>

                                    </span>

                                </td>

                                <td>

                                    <span class="department-badge">

                                        <i class="fa-solid fa-building"></i>

                                        <?= e($row["to_department_id"] ?? "N/A") ?>

                                    </span>

                                </td>

                                <td class="employee-name">

                                    <i class="fa-solid fa-user-tie"></i>

                                    <?= e($row["transferred_by"] ?? "N/A") ?>

                                </td>

                                <td class="date-text">

                                    <i class="fa-regular fa-calendar"></i>

                                    <?= e($row["transferred_at"] ?? "N/A") ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="empty">

                                <i class="fa-solid fa-folder-open"></i>

                                No movement history found.

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- ==================================
         BACK TO REPORTS
    =================================== -->

    <a class="back"
       href="/digital_file_tracking_system/modules/reports/index.php">

        <i class="fa-solid fa-arrow-left"></i>

        Back to Reports

    </a>

</div>

</body>
</html>

<?php
$conn->close();
?>

