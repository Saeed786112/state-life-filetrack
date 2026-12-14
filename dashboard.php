
<?php
require_once __DIR__ . "/auth/check_auth.php";

// Get logged-in user role
$userRole = strtolower(trim((string)($_SESSION["role"] ?? "")));

// Admin dashboard access only
if ($userRole === "department_user") {
    header("Location: /digital_file_tracking_system/department/dashboard.php");
    exit;
} elseif ($userRole !== "admin") {
    http_response_code(403);
    exit("Access denied. Invalid user role.");
}

require_once __DIR__ . "/config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// =====================================
// 1. DASHBOARD STATISTICS
// =====================================

$totalFiles = 0;
$pendingFiles = 0;
$inTransitFiles = 0;
$completedFiles = 0;
$totalEmployees = 0;
$totalDepartments = 0;
$receivedFilesCount = 0;

$statsResult = $conn->query("
    SELECT
        COUNT(*) AS total_files,
        SUM(CASE WHEN LOWER(TRIM(status)) = 'pending' THEN 1 ELSE 0 END) AS pending_files,
        SUM(CASE WHEN LOWER(TRIM(status)) = 'in transit' THEN 1 ELSE 0 END) AS in_transit_files,
        SUM(CASE WHEN LOWER(TRIM(status)) = 'completed' THEN 1 ELSE 0 END) AS completed_files
    FROM files
");

if ($statsResult) {
    $data = $statsResult->fetch_assoc();

    $totalFiles = (int)($data["total_files"] ?? 0);
    $pendingFiles = (int)($data["pending_files"] ?? 0);
    $inTransitFiles = (int)($data["in_transit_files"] ?? 0);
    $completedFiles = (int)($data["completed_files"] ?? 0);
}

$result = $conn->query("SELECT COUNT(*) AS total FROM employees");
if ($result) {
    $totalEmployees = (int)$result->fetch_assoc()["total"];
}

$result = $conn->query("SELECT COUNT(*) AS total FROM departments");
if ($result) {
    $totalDepartments = (int)$result->fetch_assoc()["total"];
}

// =====================================
// RECEIVED FILES COUNT
// =====================================

$receivedResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM file_movements fm
    WHERE fm.id = (
        SELECT MAX(fm2.id)
        FROM file_movements fm2
        WHERE fm2.file_id = fm.file_id
    )
    AND fm.received_by IS NOT NULL
");

if ($receivedResult) {
    $receivedFilesCount = (int)$receivedResult->fetch_assoc()["total"];
}

// =====================================
// 2. RECENT FILES
// =====================================

$recentFiles = [];

$result = $conn->query("
    SELECT
        files.file_number,
        files.subject,
        departments.department_name,
        files.status,
        files.created_at
    FROM files
    LEFT JOIN departments
        ON files.current_department_id = departments.id
    ORDER BY files.id DESC
    LIMIT 8
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $recentFiles[] = $row;
    }
}

// =====================================
// 3. MONTHLY FILE ACTIVITY
// =====================================

$monthlyData = [];

$result = $conn->query("
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month_key,
        COUNT(*) AS total
    FROM files
    WHERE created_at >= DATE_SUB(
        DATE_FORMAT(CURDATE(), '%Y-%m-01'),
        INTERVAL 5 MONTH
    )
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month_key
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $monthlyData[$row["month_key"]] = (int)$row["total"];
    }
}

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
// 4. DEPARTMENT WORKLOAD
// =====================================

$departmentLabels = [];
$departmentCounts = [];

$result = $conn->query("
    SELECT
        d.department_name,
        COUNT(f.id) AS total
    FROM departments d
    LEFT JOIN files f
        ON f.current_department_id = d.id
    GROUP BY d.id, d.department_name
    ORDER BY total DESC
    LIMIT 7
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $departmentLabels[] = $row["department_name"];
        $departmentCounts[] = (int)$row["total"];
    }
}

$monthlyLabelsJson = json_encode(
    $monthlyLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$monthlyCountsJson = json_encode($monthlyCounts);

$departmentLabelsJson = json_encode(
    $departmentLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$departmentCountsJson = json_encode($departmentCounts);

$chartStatuses = json_encode([
    $pendingFiles,
    $inTransitFiles,
    $completedFiles
]);

$completionRate = $totalFiles > 0
    ? round(($completedFiles / $totalFiles) * 100)
    : 0;

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard | State Life FileTrack</title>
<link rel="stylesheet" href="/digital_file_tracking_system/assets/css/dashboard.css?v=12">
<link rel="stylesheet" href="/digital_file_tracking_system/assets/includes/header.css?v=37">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="dashboard-page">

<div class="ft-dashboard" id="ftDashboard">
    


<?php
$activePage = "dashboard";
require_once __DIR__ . "/includes/header.php";
?>
    <!-- PAGE TITLE + ACTIONS -->
    <section class="ft-page-heading">

        <div>
            <p class="ft-eyebrow">STATE LIFE • DIGITAL WORKFLOW</p>
            <h1>File Management Overview</h1>
            <p class="ft-subtitle">
                Your current file summary and department activity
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
    <section class="ft-filter-panel" id="filterPanel" hidden>

        <label for="statusFilter">
            Filter recent files by status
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

            <article class="ft-total-card">

                <div class="ft-card-topline">
                    <span>Total Registered Files</span>
                    <span class="ft-more">•••</span>
                </div>

                <div class="ft-big-number">
                    <?= number_format($totalFiles) ?>
                </div>

                <div class="ft-card-foot">
                    <span class="ft-mini-pill">● Live database</span>
                    <span>All registered files</span>
                </div>

            </article>

            <article class="ft-pending-card">

                <div class="ft-card-topline">
                    <span>Pending Files</span>
                    <span class="ft-more">•••</span>
                </div>

                <div class="ft-secondary-number">
                    <?= number_format($pendingFiles) ?>
                </div>

                <div class="ft-card-foot">
                    <span class="ft-neutral-pill">Awaiting action</span>
                    <span>Current pending records</span>
                </div>

            </article>

        </div>

        <article class="ft-processing-card">

            <div class="ft-card-topline">
                <span>Files In Transit</span>
                <span class="ft-more">•••</span>
            </div>

            <div class="ft-card-caption">
                Currently moving between departments
            </div>

            <div class="ft-processing-number">
                <?= number_format($inTransitFiles) ?>
            </div>

            <div class="ft-progress-track">
                <span style="width: <?= $totalFiles > 0 ? min(100, round(($inTransitFiles / $totalFiles) * 100)) : 0 ?>%"></span>
            </div>

            <div class="ft-card-foot">
                <span>In transit share</span>
                <strong>
                    <?= $totalFiles > 0 ? round(($inTransitFiles / $totalFiles) * 100) : 0 ?>% of total files
                </strong>
            </div>

        </article>

        <article class="ft-employees-card">

            <div class="ft-card-topline">
                <span>Registered Employees</span>
                <span class="ft-more">•••</span>
            </div>

            <div class="ft-employee-gauge" aria-hidden="true">
                <div class="ft-gauge-inner">
                    <span><?= number_format($totalEmployees) ?></span>
                    <small>Employees</small>
                </div>
            </div>

            <div class="ft-employees-foot">
                <strong><?= number_format($totalDepartments) ?></strong>
                departments registered
            </div>

        </article>

        <!-- RECEIVED FILES CARD -->
        <article class="ft-pending-card received-dashboard-card">

            <div class="ft-card-topline">
                <span>Received Files</span>
                <span class="ft-more">•••</span>
            </div>

            <div class="ft-secondary-number">
                <?= number_format($receivedFilesCount) ?>
            </div>

            <div class="ft-card-foot">
                <span class="ft-neutral-pill">Successfully received</span>

                <a href="/digital_file_tracking_system/modules/tracking/received.php"
                   class="received-view-link">
                    View Received Files →
                </a>
            </div>

        </article>

    </section>

    <!-- MAIN ANALYTICS ROW -->
    <section class="ft-lower-grid" id="analytics">

        <article class="ft-panel ft-statistics-panel">

            <div class="ft-panel-heading">
                <div>
                    <h2>File Activity Statistics</h2>
                    <p>File registrations over the last six months</p>
                </div>

                <span class="ft-panel-menu">•••</span>
            </div>

            <div class="ft-chart-summary">

                <div class="ft-chart-highlight">
                    <strong><?= number_format($totalFiles) ?></strong>
                    <span>Total registered files</span>
                    <small>Database summary</small>
                </div>

                <div class="ft-chart-area">
                    <canvas id="monthlyChart"></canvas>
                </div>

            </div>

        </article>

        <article class="ft-panel ft-recent-panel">

            <div class="ft-panel-heading">

                <div>
                    <h2>Recent File Activity</h2>
                    <p>Latest registered files</p>
                </div>

                <a class="ft-small-link"
                   href="/digital_file_tracking_system/modules/files/view.php">
                    View all
                </a>

            </div>

            <div class="ft-recent-list">

                <?php if (!empty($recentFiles)): ?>

                    <?php foreach (array_slice($recentFiles, 0, 4) as $file): ?>

                        <?php
                            $recentStatus = strtolower(trim($file["status"] ?? ""));
                            $recentStatusClass = preg_replace(
                                '/[^a-z0-9-]/',
                                '',
                                str_replace(' ', '-', $recentStatus)
                            );
                        ?>

                        <div class="ft-recent-item">

                            <span class="ft-file-symbol">▤</span>

                            <div class="ft-recent-copy">

                                <strong><?= e($file["file_number"]) ?></strong>

                                <span><?= e($file["subject"]) ?></span>

                                <small>
                                    <?= e($file["department_name"] ?? "Not Assigned") ?>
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
                        No registered files found.
                    </div>

                <?php endif; ?>

            </div>

        </article>

    </section>

    <!-- SECONDARY ANALYTICS -->
    <section class="ft-secondary-grid">

        <article class="ft-panel">

            <div class="ft-panel-heading">
                <div>
                    <h2>File Status Distribution</h2>
                    <p>Current records by status</p>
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

        <article class="ft-panel">

            <div class="ft-panel-heading">
                <div>
                    <h2>Department Workload</h2>
                    <p>Files by current department</p>
                </div>
            </div>

            <div class="ft-department-chart">
                <canvas id="departmentChart"></canvas>
            </div>

        </article>

    </section>

    <!-- RECENT FILES TABLE -->
    <section class="ft-panel ft-table-panel" id="recent-files">

        <div class="ft-panel-heading ft-table-heading">

            <div>
                <h2>Registered Files</h2>
                <p>Latest file records from your database</p>
            </div>

            <div class="ft-table-tools">

                <input type="search"
                       id="fileSearch"
                       placeholder="Search files..."
                       aria-label="Search recent files">

                <a href="/digital_file_tracking_system/modules/files/add.php"
                   class="ft-register-button">
                    + Register File
                </a>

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
                            $statusClass = strtolower(trim($file["status"] ?? ""));
                            $statusClass = preg_replace(
                                '/[^a-z0-9-]/',
                                '',
                                str_replace(' ', '-', $statusClass)
                            );
                        ?>

                        <tr data-status="<?= e(strtolower(trim($file["status"] ?? ""))) ?>">

                            <td>
                                <strong><?= e($file["file_number"]) ?></strong>
                            </td>

                            <td><?= e($file["subject"]) ?></td>

                            <td>
                                <?= e($file["department_name"] ?? "Not Assigned") ?>
                            </td>

                            <td>
                                <span class="ft-status <?= e($statusClass) ?>">
                                    <?= e($file["status"]) ?>
                                </span>
                            </td>

                            <td><?= e($file["created_at"]) ?></td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="ft-empty-cell">
                            No files found in database.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="ft-table-note">
            Showing the latest <?= count($recentFiles) ?> file records.
        </p>

    </section>

    <footer class="ft-footer">
        State Life FileTrack Management System
        <span>•</span>
        Internship Project
    </footer>

</div>


<script>
/* THEME */
const themeToggle = document.getElementById("themeToggle");

if (localStorage.getItem("filetrack-theme") === "dark") {
    document.body.classList.add("dark");
    themeToggle.textContent = "☾";
}

themeToggle.addEventListener("click", function () {
    document.body.classList.toggle("dark");

    const dark = document.body.classList.contains("dark");

    localStorage.setItem("filetrack-theme", dark ? "dark" : "light");

    themeToggle.textContent = dark ? "☾" : "☼";

    updateChartTheme();
});

/* DASHBOARD VIEW SELECTOR */
document.getElementById("viewSelect").addEventListener("change", function () {
    const target = document.getElementById(this.value);

    if (target) {
        target.scrollIntoView({
            behavior: "smooth",
            block: "start"
        });
    }
});

/* FILTER PANEL */
const filterToggle = document.getElementById("filterToggle");
const filterPanel = document.getElementById("filterPanel");

filterToggle.addEventListener("click", function () {
    const isOpening = filterPanel.hidden;

    filterPanel.hidden = !isOpening;

    filterToggle.setAttribute("aria-expanded", String(isOpening));
});

function filterRecentFiles() {

    const query = document.getElementById("fileSearch").value.toLowerCase().trim();

    const status = document.getElementById("statusFilter").value.toLowerCase();

    document.querySelectorAll("#recentTable tbody tr[data-status]").forEach(function (row) {

        const matchesText = row.textContent.toLowerCase().includes(query);

        const matchesStatus = !status || row.dataset.status === status;

        row.hidden = !(matchesText && matchesStatus);

    });
}

document.getElementById("fileSearch").addEventListener("input", filterRecentFiles);

document.getElementById("statusFilter").addEventListener("change", filterRecentFiles);

document.getElementById("clearFilter").addEventListener("click", function () {

    document.getElementById("statusFilter").value = "";

    document.getElementById("fileSearch").value = "";

    filterRecentFiles();

});

/* EXPORT VISIBLE RECENT FILES TO CSV */
document.getElementById("exportBtn").addEventListener("click", function () {

    const rows = Array.from(document.querySelectorAll("#recentTable tr"))
        .filter(row => !row.hidden)
        .map(row => Array.from(row.querySelectorAll("th,td")).map(cell =>
            '"' + cell.innerText.replace(/"/g, '""').trim() + '"'
        ).join(","));

    const csv = "\uFEFF" + rows.join("\r\n");

    const blob = new Blob([csv], {
        type: "text/csv;charset=utf-8;"
    });

    const url = URL.createObjectURL(blob);

    const link = document.createElement("a");

    link.href = url;

    link.download = "state-life-recent-files.csv";

    document.body.appendChild(link);

    link.click();

    link.remove();

    URL.revokeObjectURL(url);

});

/* CHART DATA FROM PHP */
const monthlyLabels = <?= $monthlyLabelsJson ?: '[]' ?>;
const monthlyCounts = <?= $monthlyCountsJson ?: '[]' ?>;
const departmentLabels = <?= $departmentLabelsJson ?: '[]' ?>;
const departmentCounts = <?= $departmentCountsJson ?: '[]' ?>;
const statusCounts = <?= $chartStatuses ?: '[0,0,0]' ?>;

let monthlyChart, statusChart, departmentChart;

function updateChartTheme() {

    const dark = document.body.classList.contains("dark");

    const textColor = dark ? "#d8e5f3" : "#64748b";

    const gridColor = dark
        ? "rgba(255,255,255,.10)"
        : "rgba(31,70,110,.08)";

    Chart.defaults.color = textColor;

    [monthlyChart, departmentChart].forEach(chart => {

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

/* MONTHLY CHART */
monthlyChart = new Chart(document.getElementById("monthlyChart"), {

    type: "bar",

    data: {
        labels: monthlyLabels,

        datasets: [{
            label: "Registered Files",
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

});

/* STATUS CHART */
statusChart = new Chart(document.getElementById("statusChart"), {

    type: "doughnut",

    data: {
        labels: ["Pending", "In Transit", "Completed"],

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

});

/* DEPARTMENT CHART */
departmentChart = new Chart(document.getElementById("departmentChart"), {

    type: "bar",

    data: {
        labels: departmentLabels,

        datasets: [{
            label: "Files",
            data: departmentCounts,

            backgroundColor: "#39b8c3",
            borderRadius: 7,
            borderSkipped: false,
            maxBarThickness: 22
        }]
    },

    options: {
        indexAxis: "y",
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

});

updateChartTheme();
</script>

</body>
</html>
