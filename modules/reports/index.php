<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// ==========================================
// GET REPORT STATISTICS
// ==========================================

$totalFiles = $conn->query(
    "SELECT COUNT(*) AS total FROM files"
)->fetch_assoc()["total"];

$pendingFiles = $conn->query(
    "SELECT COUNT(*) AS total FROM files WHERE status = 'Pending'"
)->fetch_assoc()["total"];

$transitFiles = $conn->query(
    "SELECT COUNT(*) AS total FROM files WHERE status = 'In Transit'"
)->fetch_assoc()["total"];

$completedFiles = $conn->query(
    "SELECT COUNT(*) AS total FROM files WHERE status = 'Completed'"
)->fetch_assoc()["total"];

$totalEmployees = $conn->query(
    "SELECT COUNT(*) AS total FROM employees"
)->fetch_assoc()["total"];

$totalDepartments = $conn->query(
    "SELECT COUNT(*) AS total FROM departments"
)->fetch_assoc()["total"];

// ==========================================
// GET ALL REGISTERED FILES
// ==========================================

$files = $conn->query(
    "SELECT f.file_number, f.subject, f.status,
            d.department_name, f.created_at
     FROM files f
     LEFT JOIN departments d ON f.current_department_id = d.id
     ORDER BY f.id DESC"
);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>System Reports | Digital File Tracking System</title>

  
    <link rel="stylesheet" href="/digital_file_tracking_system/assets/css/report_index.css?v=10">
    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    

</head>

<body>

<div class="container">

    <!-- ==================================
         PAGE HEADER
    =================================== -->

    <div class="report-header">

        <div class="header-content">

            <div class="header-title">

                <i class="fa-solid fa-chart-pie header-icon"></i>

                <div>
                    <h1>System Reports</h1>
                    <p>Digital File Tracking System - Summary Report</p>
                </div>

            </div>

        </div>

        <button class="print-btn" onclick="window.print()">
            <i class="fa-solid fa-print"></i>
            Print Report
        </button>

    </div>


    <!-- ==================================
         SYSTEM OVERVIEW
    =================================== -->

    <div class="section-heading">

        <h2>System Overview</h2>

        <p>
            Quick summary of your organization's file tracking activities.
        </p>

    </div>


    <div class="report-grid">


        <!-- TOTAL FILES -->

        <div class="report-card total-card">

            <div class="card-top">

                <p class="card-label">Total Registered Files</p>

                <div class="card-icon">
                    <i class="fa-solid fa-folder-open"></i>
                </div>

            </div>

            <h2><?= (int)$totalFiles ?></h2>

            <div class="card-footer">
                <i class="fa-solid fa-file-lines"></i>
                All registered files
            </div>

        </div>


        <!-- PENDING FILES -->

        <div class="report-card pending-card">

            <div class="card-top">

                <p class="card-label">Pending Files</p>

                <div class="card-icon">
                    <i class="fa-solid fa-clock"></i>
                </div>

            </div>

            <h2><?= (int)$pendingFiles ?></h2>

            <div class="card-footer">
                <i class="fa-solid fa-hourglass-half"></i>
                Awaiting processing
            </div>

        </div>


        <!-- IN TRANSIT FILES -->

        <div class="report-card transit-card">

            <div class="card-top">

                <p class="card-label">In Transit Files</p>

                <div class="card-icon">
                    <i class="fa-solid fa-truck-fast"></i>
                </div>

            </div>

            <h2><?= (int)$transitFiles ?></h2>

            <div class="card-footer">
                <i class="fa-solid fa-arrow-right-arrow-left"></i>
                Currently moving
            </div>

        </div>


        <!-- COMPLETED FILES -->

        <div class="report-card completed-card">

            <div class="card-top">

                <p class="card-label">Completed Files</p>

                <div class="card-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>

            </div>

            <h2><?= (int)$completedFiles ?></h2>

            <div class="card-footer">
                <i class="fa-solid fa-check-double"></i>
                Successfully completed
            </div>

        </div>


        <!-- EMPLOYEES -->

        <div class="report-card employee-card">

            <div class="card-top">

                <p class="card-label">Total Employees</p>

                <div class="card-icon">
                    <i class="fa-solid fa-users"></i>
                </div>

            </div>

            <h2><?= (int)$totalEmployees ?></h2>

            <div class="card-footer">
                <i class="fa-solid fa-user-tie"></i>
                Registered employees
            </div>

        </div>


        <!-- DEPARTMENTS -->

        <div class="report-card department-card">

            <div class="card-top">

                <p class="card-label">Total Departments</p>

                <div class="card-icon">
                    <i class="fa-solid fa-building"></i>
                </div>

            </div>

            <h2><?= (int)$totalDepartments ?></h2>

            <div class="card-footer">
                <i class="fa-solid fa-sitemap"></i>
                Organization departments
            </div>

        </div>


    </div>


    <!-- ==================================
         REGISTERED FILES TABLE
    =================================== -->

    <div class="table-card">

        <div class="table-header">

            <div>

                <h2>
                    <i class="fa-solid fa-table-list"></i>
                    All Registered Files
                </h2>

                <p>
                    Complete overview of registered files and their current status.
                </p>

            </div>

            <span class="table-count">
                <i class="fa-solid fa-folder"></i>
                File Records
            </span>

        </div>


        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>File Number</th>
                        <th>Subject</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th>Registration Date</th>
                    </tr>

                </thead>


                <tbody>

                    <?php if ($files && $files->num_rows > 0): ?>

                        <?php while ($file = $files->fetch_assoc()): ?>

                            <?php
                                $status = strtolower(trim($file["status"] ?? ""));

                                $statusClass = "status-default";
                                $statusIcon = "fa-circle-info";

                                if ($status === "pending") {
                                    $statusClass = "status-pending";
                                    $statusIcon = "fa-clock";
                                } elseif ($status === "in transit") {
                                    $statusClass = "status-transit";
                                    $statusIcon = "fa-truck-fast";
                                } elseif ($status === "completed") {
                                    $statusClass = "status-completed";
                                    $statusIcon = "fa-circle-check";
                                }
                            ?>

                            <tr>

                                <td class="file-number">
                                    <?= htmlspecialchars($file["file_number"]) ?>
                                </td>

                                <td class="subject-text">
                                    <?= htmlspecialchars($file["subject"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($file["department_name"] ?? "Not Assigned") ?>
                                </td>

                                <td>

                                    <span class="status-badge <?= $statusClass ?>">

                                        <i class="fa-solid <?= $statusIcon ?>"></i>

                                        <?= htmlspecialchars($file["status"]) ?>

                                    </span>

                                </td>

                                <td>
                                    <?= htmlspecialchars($file["created_at"]) ?>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="5" class="empty-row">

                                <i class="fa-solid fa-folder-open"></i>

                                No registered files found.

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- ==================================
         BACK TO DASHBOARD
    =================================== -->

    <a class="back-link"
       href="/digital_file_tracking_system/dashboard.php">

        <i class="fa-solid fa-arrow-left"></i>

        Back to Dashboard

    </a>

</div>

</body>
</html>

