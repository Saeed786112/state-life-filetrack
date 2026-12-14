
<?php
// =====================================
// AUTHENTICATION & DATABASE
// =====================================

require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// =====================================
// DEPARTMENT USER ACCESS ONLY
// =====================================

$userRole = strtolower(trim((string)($_SESSION["role"] ?? "")));

if ($userRole !== "department_user") {
    if ($userRole === "admin") {
        header("Location: /digital_file_tracking_system/dashboard.php");
        exit;
    }

    http_response_code(403);
    exit("Access denied. Department User access only.");
}

$userId = (int)($_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    http_response_code(403);
    exit("Invalid user session.");
}

// =====================================
// HELPER
// =====================================

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// =====================================
// GET LOGGED-IN EMPLOYEE & DEPARTMENT
// =====================================

$sql = "
    SELECT
        e.id AS employee_id,
        e.employee_name,
        e.employee_code,
        e.designation,
        e.department_id,
        d.department_name
    FROM users u
    INNER JOIN employees e
        ON u.employee_id = e.id
    INNER JOIN departments d
        ON e.department_id = d.id
    WHERE u.id = ?
      AND u.role = 'department_user'
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to load department account.");
}

$stmt->bind_param("i", $userId);
$stmt->execute();

$employee = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$employee || empty($employee["department_id"])) {
    http_response_code(403);
    exit("Your account is not assigned to a department. Contact Administrator.");
}

$departmentId = (int)$employee["department_id"];
$departmentName = $employee["department_name"];

// =====================================
// 1. DEPARTMENT DASHBOARD STATISTICS
// =====================================

$totalFiles = 0;
$pendingFiles = 0;
$inTransitFiles = 0;
$completedFiles = 0;
$totalEmployees = 0;
$totalDepartments = 1;

$sql = "
    SELECT
        COUNT(*) AS total_files,

        COALESCE(SUM(
            CASE WHEN LOWER(TRIM(COALESCE(status, ''))) = 'pending'
            THEN 1 ELSE 0 END
        ), 0) AS pending_files,

        COALESCE(SUM(
            CASE WHEN LOWER(TRIM(COALESCE(status, ''))) = 'in transit'
            THEN 1 ELSE 0 END
        ), 0) AS in_transit_files,

        COALESCE(SUM(
            CASE WHEN LOWER(TRIM(COALESCE(status, ''))) = 'completed'
            THEN 1 ELSE 0 END
        ), 0) AS completed_files

    FROM files
    WHERE current_department_id = ?
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to load department statistics.");
}

$stmt->bind_param("i", $departmentId);
$stmt->execute();

$stats = $stmt->get_result()->fetch_assoc();

if ($stats) {
    $totalFiles = (int)$stats["total_files"];
    $pendingFiles = (int)$stats["pending_files"];
    $inTransitFiles = (int)$stats["in_transit_files"];
    $completedFiles = (int)$stats["completed_files"];
}

$stmt->close();

// =====================================
// 2. DEPARTMENT EMPLOYEE COUNT
// =====================================

$sql = "
    SELECT COUNT(*) AS total
    FROM employees
    WHERE department_id = ?
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to load employee statistics.");
}

$stmt->bind_param("i", $departmentId);
$stmt->execute();

$employeeCount = $stmt->get_result()->fetch_assoc();

$totalEmployees = (int)($employeeCount["total"] ?? 0);

$stmt->close();

// =====================================
// 3. RECENT DEPARTMENT FILES
// =====================================

$recentFiles = [];

$sql = "
    SELECT
        f.id,
        f.file_number,
        f.subject,
        d.department_name,
        f.status,
        f.created_at
    FROM files f
    LEFT JOIN departments d
        ON f.current_department_id = d.id
    WHERE f.current_department_id = ?
    ORDER BY f.id DESC
    LIMIT 50
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to load department files.");
}

$stmt->bind_param("i", $departmentId);
$stmt->execute();

$recentFiles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// =====================================
// 4. DEPARTMENT MONTHLY FILE ACTIVITY
// =====================================

$monthlyData = [];

$sql = "
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month_key,
        COUNT(*) AS total
    FROM files
    WHERE current_department_id = ?
      AND created_at >= DATE_SUB(
          DATE_FORMAT(CURDATE(), '%Y-%m-01'),
          INTERVAL 5 MONTH
      )
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month_key
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to load monthly activity.");
}

$stmt->bind_param("i", $departmentId);
$stmt->execute();

$monthlyResult = $stmt->get_result();

while ($row = $monthlyResult->fetch_assoc()) {
    $monthlyData[$row["month_key"]] = (int)$row["total"];
}

$stmt->close();

// Build last six months

$monthlyLabels = [];
$monthlyCounts = [];

$startMonth = new DateTimeImmutable("first day of this month");
$startMonth = $startMonth->modify("-5 months");

for ($i = 0; $i < 6; $i++) {
    $month = $startMonth->modify("+$i months");
    $key = $month->format("Y-m");

    $monthlyLabels[] = $month->format("M Y");
    $monthlyCounts[] = $monthlyData[$key] ?? 0;
}

// =====================================
// 5. DEPARTMENT-ONLY WORKLOAD DATA
// =====================================

// Only the logged-in user's department is shown.
// No other department information is queried.

$departmentLabels = [$departmentName];
$departmentCounts = [$totalFiles];

// =====================================
// 6. CHART DATA
// =====================================

$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;

$monthlyLabelsJson = json_encode($monthlyLabels, $jsonFlags);
$monthlyCountsJson = json_encode($monthlyCounts);

$departmentLabelsJson = json_encode($departmentLabels, $jsonFlags);
$departmentCountsJson = json_encode($departmentCounts);

$chartStatuses = json_encode([
    $pendingFiles,
    $inTransitFiles,
    $completedFiles
]);

$completionRate = $totalFiles > 0
    ? round(($completedFiles / $totalFiles) * 100)
    : 0;

$inTransitRate = $totalFiles > 0
    ? round(($inTransitFiles / $totalFiles) * 100)
    : 0;

$activePage = "dashboard";

$conn->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Department Dashboard | State Life FileTrack</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/dashboard.css?v=13">

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=37">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>

<body class="dashboard-page">

<div class="ft-dashboard" id="ftDashboard">

    <!-- SHARED HEADER -->
    <?php require_once __DIR__ . "/../../includes/header.php"; ?>

    <!-- PAGE TITLE + ACTIONS -->

    <section class="ft-page-heading">

        <div>

            <p class="ft-eyebrow">
                STATE LIFE • DEPARTMENT WORKFLOW
            </p>

            <h1>Department File Overview</h1>

            <p class="ft-subtitle">
                Welcome, <?= e($employee["employee_name"]) ?>.
                Your department is <?= e($departmentName) ?>.
            </p>

        </div>

        <div class="ft-heading-actions">

            <label class="ft-view-select">

                <span class="ft-sr-only">Dashboard section</span>

                <select id="viewSelect">

                    <option value="overview">Default View</option>
                    <option value="analytics">Analytics View</option>
                    <option value="recent-files">Files View</option>

                </select>

            </label>

            <button class="ft-action-button ft-export-button"
                    type="button"
                    id="exportBtn">

                <span aria-hidden="true">⇧</span> Export

            </button>

            <button class="ft-action-button ft-filter-button"
                    type="button"
                    id="filterToggle"
                    aria-expanded="false">

                <span aria-hidden="true">⚲</span> Filter

            </button>

        </div>

    </section>

    <!-- FILTER PANEL -->

    <section class="ft-filter-panel"
             id="filterPanel"
             hidden>

        <label for="statusFilter">
            Filter department files by status
        </label>

        <select id="statusFilter">

            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="in transit">In Transit</option>
            <option value="completed">Completed</option>

        </select>

        <button type="button"
                class="ft-clear-filter"
                id="clearFilter">

            Clear filter

        </button>

    </section>

    <!-- OVERVIEW CARDS -->

    <section class="ft-overview-grid" id="overview">

        <div class="ft-left-stack">

            <!-- TOTAL FILES -->

            <article class="ft-total-card">

                <div class="ft-card-topline">

                    <span>Total Department Files</span>

                    <span class="ft-more">•••</span>

                </div>

                <div class="ft-big-number">
                    <?= number_format($totalFiles) ?>
                </div>

                <div class="ft-card-foot">

                    <span class="ft-mini-pill">
                        ● Live database
                    </span>

                    <span>Files assigned to your department</span>

                </div>

            </article>

            <!-- PENDING FILES -->

            <article class="ft-pending-card">

                <div class="ft-card-topline">

                    <span>Pending Files</span>

                    <span class="ft-more">•••</span>

                </div>

                <div class="ft-secondary-number">
                    <?= number_format($pendingFiles) ?>
                </div>

                <div class="ft-card-foot">

                    <span class="ft-neutral-pill">
                        Awaiting action
                    </span>

                    <span>Current pending records</span>

                </div>

            </article>

        </div>

        <!-- IN TRANSIT -->

        <article class="ft-processing-card">

            <div class="ft-card-topline">

                <span>Files In Transit</span>

                <span class="ft-more">•••</span>

            </div>

            <div class="ft-card-caption">
                Files currently moving between departments
            </div>

            <div class="ft-processing-number">
                <?= number_format($inTransitFiles) ?>
            </div>

            <div class="ft-progress-track">

                <span style="width: <?= $inTransitRate ?>%"></span>

            </div>

            <div class="ft-card-foot">

                <span>In transit share</span>

                <strong><?= $inTransitRate ?>% of department files</strong>

            </div>

        </article>

        <!-- EMPLOYEES -->

        <article class="ft-employees-card">

            <div class="ft-card-topline">

                <span>Department Employees</span>

                <span class="ft-more">•••</span>

            </div>

            <div class="ft-employee-gauge"
                 aria-hidden="true">

                <div class="ft-gauge-inner">

                    <span><?= number_format($totalEmployees) ?></span>

                    <small>Employees</small>

                </div>

            </div>

            <div class="ft-employees-foot">

                <strong>1</strong> assigned department

            </div>

        </article>

    </section>

    <!-- MAIN ANALYTICS -->

    <section class="ft-lower-grid" id="analytics">

        <!-- MONTHLY ACTIVITY -->

        <article class="ft-panel ft-statistics-panel">

            <div class="ft-panel-heading">

                <div>

                    <h2>File Activity Statistics</h2>

                    <p>
                        Department file activity over the last six months
                    </p>

                </div>

                <span class="ft-panel-menu">•••</span>

            </div>

            <div class="ft-chart-summary">

                <div class="ft-chart-highlight">

                    <strong><?= number_format($totalFiles) ?></strong>

                    <span>Total department files</span>

                    <small><?= e($departmentName) ?></small>

                </div>

                <div class="ft-chart-area">

                    <canvas id="monthlyChart"></canvas>

                </div>

            </div>

        </article>

        <!-- RECENT FILE ACTIVITY -->

        <article class="ft-panel ft-recent-panel">

            <div class="ft-panel-heading">

                <div>

                    <h2>Recent File Activity</h2>

                    <p>Latest files assigned to your department</p>

                </div>

            </div>

            <div class="ft-recent-list">

                <?php if (!empty($recentFiles)): ?>

                    <?php foreach (array_slice($recentFiles, 0, 4) as $file): ?>

                        <?php

                        $recentStatus = strtolower(
                            trim((string)($file["status"] ?? ""))
                        );

                        $recentStatusClass = preg_replace(
                            '/[^a-z0-9-]/',
                            '',
                            str_replace(' ', '-', $recentStatus)
                        );

                        ?>

                        <div class="ft-recent-item">

                            <span class="ft-file-symbol">▤</span>

                            <div class="ft-recent-copy">

                                <strong>
                                    <?= e($file["file_number"]) ?>
                                </strong>

                                <span>
                                    <?= e($file["subject"]) ?>
                                </span>

                                <small>
                                    <?= e($departmentName) ?>
                                    ·
                                    <?= e($file["created_at"]) ?>
                                </small>

                            </div>

                            <span class="ft-status <?= e($recentStatusClass) ?>">

                                <?= e($file["status"] ?? "Unknown") ?>

                            </span>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="ft-empty-state">
                        No department files found.
                    </div>

                <?php endif; ?>

            </div>

        </article>

    </section>

    <!-- SECONDARY ANALYTICS -->

    <section class="ft-secondary-grid">

        <!-- STATUS DISTRIBUTION -->

        <article class="ft-panel">

            <div class="ft-panel-heading">

                <div>

                    <h2>File Status Distribution</h2>

                    <p>Current department records by status</p>

                </div>

            </div>

            <div class="ft-donut-layout">

                <div class="ft-donut-chart">

                    <canvas id="statusChart"></canvas>

                </div>

                <div class="ft-legend-list">

                    <span>
                        <i class="ft-dot pending-dot"></i>
                        Pending
                        <strong><?= number_format($pendingFiles) ?></strong>
                    </span>

                    <span>
                        <i class="ft-dot transit-dot"></i>
                        In Transit
                        <strong><?= number_format($inTransitFiles) ?></strong>
                    </span>

                    <span>
                        <i class="ft-dot completed-dot"></i>
                        Completed
                        <strong><?= number_format($completedFiles) ?></strong>
                    </span>

                </div>

            </div>

        </article>

        <!-- DEPARTMENT-ONLY CHART -->

        <article class="ft-panel">

            <div class="ft-panel-heading">

                <div>

                    <h2>Department Workload</h2>

                    <p>
                        Total files assigned to <?= e($departmentName) ?>
                    </p>

                </div>

            </div>

            <div class="ft-department-chart">

                <canvas id="departmentChart"></canvas>

            </div>

        </article>

    </section>

    <!-- RECENT FILES TABLE -->

    <section class="ft-panel ft-table-panel"
             id="recent-files">

        <div class="ft-panel-heading ft-table-heading">

            <div>

                <h2>Department Files</h2>

                <p>
                    Latest file records assigned to <?= e($departmentName) ?>
                </p>

            </div>

            <div class="ft-table-tools">

                <input type="search"
                       id="fileSearch"
                       placeholder="Search files..."
                       aria-label="Search department files">

            </div>

        </div>

        <div class="ft-table-wrap">

            <table id="recentTable">

                <thead>

                    <tr>

                        <th>File Number</th>
                        <th>Subject</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th>Created Date</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (!empty($recentFiles)): ?>

                    <?php foreach ($recentFiles as $file): ?>

                        <?php

                        $statusClass = strtolower(
                            trim((string)($file["status"] ?? ""))
                        );

                        $statusClass = preg_replace(
                            '/[^a-z0-9-]/',
                            '',
                            str_replace(' ', '-', $statusClass)
                        );

                        ?>

                        <tr data-status="<?= e(strtolower(trim((string)($file["status"] ?? "")))) ?>">

                            <td>
                                <strong><?= e($file["file_number"]) ?></strong>
                            </td>

                            <td>
                                <?= e($file["subject"]) ?>
                            </td>

                            <td>
                                <?= e($file["department_name"] ?? $departmentName) ?>
                            </td>

                            <td>

                                <span class="ft-status <?= e($statusClass) ?>">

                                    <?= e($file["status"]) ?>

                                </span>

                            </td>

                            <td>
                                <?= e($file["created_at"]) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="5" class="ft-empty-cell">

                            No files found in your department.

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="ft-table-note">

            Showing the latest <?= count($recentFiles) ?> department file records.

        </p>

    </section>

    <!-- FOOTER -->

    <footer class="ft-footer">

        State Life FileTrack Management System

        <span>•</span>

        Department User Portal

    </footer>

</div>

<script>

// =====================================
// THEME CHART UPDATE
// Header handles the actual theme toggle.
// This listener only updates chart colors.
// =====================================

const themeToggle = document.getElementById("themeToggle");

if (themeToggle) {
    themeToggle.addEventListener("click", function () {
        updateChartTheme();
    });
}

// =====================================
// DASHBOARD VIEW SELECTOR
// =====================================

document.getElementById("viewSelect").addEventListener("change", function () {

    const target = document.getElementById(this.value);

    if (target) {
        target.scrollIntoView({
            behavior: "smooth",
            block: "start"
        });
    }

});

// =====================================
// FILTER PANEL
// =====================================

const filterToggle = document.getElementById("filterToggle");
const filterPanel = document.getElementById("filterPanel");

filterToggle.addEventListener("click", function () {

    const isOpening = filterPanel.hidden;

    filterPanel.hidden = !isOpening;

    filterToggle.setAttribute(
        "aria-expanded",
        String(isOpening)
    );

});

// =====================================
// SEARCH & STATUS FILTER
// =====================================

function filterRecentFiles() {

    const query = document
        .getElementById("fileSearch")
        .value
        .toLowerCase()
        .trim();

    const status = document
        .getElementById("statusFilter")
        .value
        .toLowerCase();

    document.querySelectorAll(
        "#recentTable tbody tr[data-status]"
    ).forEach(function (row) {

        const matchesText = row.textContent
            .toLowerCase()
            .includes(query);

        const matchesStatus = !status ||
            row.dataset.status === status;

        row.hidden = !(matchesText && matchesStatus);

    });

}

document
    .getElementById("fileSearch")
    .addEventListener("input", filterRecentFiles);

document
    .getElementById("statusFilter")
    .addEventListener("change", filterRecentFiles);

// =====================================
// CLEAR FILTER
// =====================================

document.getElementById("clearFilter").addEventListener("click", function () {

    document.getElementById("statusFilter").value = "";

    document.getElementById("fileSearch").value = "";

    filterRecentFiles();

});

// =====================================
// EXPORT VISIBLE FILES TO CSV
// =====================================

document.getElementById("exportBtn").addEventListener("click", function () {

    const rows = Array.from(
        document.querySelectorAll("#recentTable tr")
    )
    .filter(row => !row.hidden)
    .map(row => {

        return Array.from(
            row.querySelectorAll("th,td")
        )
        .map(cell =>
            '"' + cell.innerText.replace(/"/g, '""').trim() + '"'
        )
        .join(",");

    });

    const csv = "\uFEFF" + rows.join("\r\n");

    const blob = new Blob([csv], {
        type: "text/csv;charset=utf-8;"
    });

    const url = URL.createObjectURL(blob);

    const link = document.createElement("a");

    link.href = url;

    link.download = "department-files.csv";

    document.body.appendChild(link);

    link.click();

    link.remove();

    URL.revokeObjectURL(url);

});

// =====================================
// CHART DATA FROM PHP
// =====================================

const monthlyLabels = <?= $monthlyLabelsJson ?: '[]' ?>;
const monthlyCounts = <?= $monthlyCountsJson ?: '[]' ?>;

const departmentLabels = <?= $departmentLabelsJson ?: '[]' ?>;
const departmentCounts = <?= $departmentCountsJson ?: '[]' ?>;

const statusCounts = <?= $chartStatuses ?: '[0,0,0]' ?>;

let monthlyChart;
let statusChart;
let departmentChart;

// =====================================
// CHART THEME
// =====================================

function updateChartTheme() {

    const dark = document.body.classList.contains("dark");

    const textColor = dark ? "#d8e5f3" : "#64748b";

    const gridColor = dark
        ? "rgba(255,255,255,.10)"
        : "rgba(31,70,110,.08)";

    Chart.defaults.color = textColor;

    [monthlyChart, departmentChart].forEach(function (chart) {

        if (!chart) return;

        if (chart.options.scales.x) {

            chart.options.scales.x.ticks.color = textColor;

            chart.options.scales.x.grid.color = gridColor;

        }

        if (chart.options.scales.y) {

            chart.options.scales.y.ticks.color = textColor;

            chart.options.scales.y.grid.color = gridColor;

        }

        chart.update();

    });

    if (statusChart) {
        statusChart.update();
    }

}

const chartText = document.body.classList.contains("dark")
    ? "#d8e5f3"
    : "#64748b";

// =====================================
// MONTHLY FILE ACTIVITY CHART
// =====================================

monthlyChart = new Chart(
    document.getElementById("monthlyChart"),
    {
        type: "bar",

        data: {

            labels: monthlyLabels,

            datasets: [{

                label: "Department Files",

                data: monthlyCounts,

                backgroundColor: [
                    "#bceee8",
                    "#9fe5dc",
                    "#7bd8d0",
                    "#59cfc8",
                    "#38bfc0",
                    "#20aeb7"
                ],

                borderRadius: 8,

                borderSkipped: false,

                maxBarThickness: 42

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            plugins: {
                legend: {
                    display: false
                }
            },

            scales: {

                x: {
                    grid: {
                        display: false
                    },
                    ticks: {
                        color: chartText
                    }
                },

                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0,
                        color: chartText
                    },
                    grid: {
                        color: "rgba(31,70,110,.08)"
                    }
                }

            }

        }

    }
);

// =====================================
// STATUS DISTRIBUTION CHART
// =====================================

statusChart = new Chart(
    document.getElementById("statusChart"),
    {
        type: "doughnut",

        data: {

            labels: [
                "Pending",
                "In Transit",
                "Completed"
            ],

            datasets: [{

                data: statusCounts,

                backgroundColor: [
                    "#e6ad50",
                    "#35a9c3",
                    "#54c8ad"
                ],

                borderWidth: 0,

                hoverOffset: 7

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            cutout: "72%",

            plugins: {
                legend: {
                    display: false
                }
            }

        }

    }
);

// =====================================
// DEPARTMENT WORKLOAD CHART
// Only logged-in department data
// =====================================

departmentChart = new Chart(
    document.getElementById("departmentChart"),
    {
        type: "bar",

        data: {

            labels: departmentLabels,

            datasets: [{

                label: "Department Files",

                data: departmentCounts,

                backgroundColor: "#39b8c3",

                borderRadius: 7,

                borderSkipped: false,

                maxBarThickness: 40

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            plugins: {
                legend: {
                    display: false
                }
            },

            scales: {

                x: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0,
                        color: chartText
                    },
                    grid: {
                        color: "rgba(31,70,110,.08)"
                    }
                },

                y: {
                    ticks: {
                        color: chartText
                    },
                    grid: {
                        display: false
                    }
                }

            }

        }

    }
);

// Apply initial theme to charts
updateChartTheme();

</script>

</body>
</html>
