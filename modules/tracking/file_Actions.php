
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$search = trim($_GET["search"] ?? "");
$status = trim($_GET["status"] ?? "");

$sql = "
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
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= " AND (
        files.file_number LIKE ?
        OR files.subject LIKE ?
    )";

    $searchTerm = "%" . $search . "%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "ss";
}

$allowedStatuses = ["Pending", "In Transit", "Completed"];

if (in_array($status, $allowedStatuses, true)) {
    $sql .= " AND LOWER(TRIM(files.status)) = LOWER(?)";
    $params[] = $status;
    $types .= "s";
}

$sql .= " ORDER BY files.id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database query error: " . e($conn->error));
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$totalFiles = $result->num_rows;
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>File Actions | State Life FileTrack</title>
<link rel="stylesheet" href="/digital_file_tracking_system/assets/includes/header.css?v=35">
 <link rel="stylesheet"
      href="/digital_file_tracking_system/assets/css/tracking/file_Actions.css?v=36">
</head>

<body class="dashboard-page ft-inner-page ft-files-page">

<div class="ft-dashboard">

<?php
$activePage = "file_actions";
require_once __DIR__ . "/../../includes/header.php";
?>

    <div class="container">

        <!-- PAGE HEADING -->
        <section class="page-heading">
            <div>
                <h1>File Actions</h1>
                <p>View, edit and print registered files in the system.</p>
            </div>

            <a class="btn btn-gold"
               href="/digital_file_tracking_system/modules/files/add.php">
                + Register New File
            </a>
        </section>

        <!-- SUMMARY -->
        <div class="summary-card">
            <div>
                <div class="summary-label">
                    Files matching your current filters
                </div>

                <div class="summary-number">
                    <?= (int)$totalFiles ?>
                </div>
            </div>

            <div class="summary-icon">▤</div>
        </div>

        <!-- SEARCH AND FILTER -->
        <div class="filter-card">

            <div class="filter-title">Search & Filter Files</div>

            <form method="GET" class="search-form">

                <input
                    class="search-input"
                    type="text"
                    name="search"
                    placeholder="Search by file number or subject..."
                    value="<?= e($search) ?>"
                >

                <select name="status" class="search-select">

                    <option value="">All Status</option>

                    <option value="Pending"
                        <?= $status === "Pending" ? "selected" : "" ?>>
                        Pending
                    </option>

                    <option value="In Transit"
                        <?= $status === "In Transit" ? "selected" : "" ?>>
                        In Transit
                    </option>

                    <option value="Completed"
                        <?= $status === "Completed" ? "selected" : "" ?>>
                        Completed
                    </option>

                </select>

                <button type="submit" class="btn btn-primary">
                    Search Files
                </button>

                <a href="file_Actions.php" class="btn btn-light">
                    Reset
                </a>

            </form>
        </div>

        <!-- FILES TABLE -->
        <div class="table-card">

            <div class="table-header">

                <div class="table-title">
                    Registered Files
                </div>

                <div class="record-count">
                    <?= (int)$totalFiles ?> Record(s) Found
                </div>

            </div>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>File Number</th>
                            <th>Subject / Title</th>
                            <th>Current Department</th>
                            <th>Status</th>
                            <th>Created Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result->num_rows > 0): ?>

                        <?php while ($file = $result->fetch_assoc()): ?>

                            <?php
                            $fileStatus = trim(
                                (string)($file["status"] ?? "")
                            );

                            $statusClass = "status-other";

                            if (strcasecmp($fileStatus, "Pending") === 0) {
                                $statusClass = "status-pending";
                            } elseif (strcasecmp($fileStatus, "In Transit") === 0) {
                                $statusClass = "status-transit";
                            } elseif (strcasecmp($fileStatus, "Completed") === 0) {
                                $statusClass = "status-completed";
                            }
                            ?>

                            <tr>

                                <td class="file-number">
                                    <?= e($file["file_number"]) ?>
                                </td>

                                <td class="subject">
                                    <?= e($file["subject"]) ?>
                                </td>

                                <td class="department">
                                    <?= e($file["department_name"] ?? "Not Assigned") ?>
                                </td>

                                <td>
                                    <span class="status <?= e($statusClass) ?>">
                                        <?= e(
                                            $fileStatus !== ""
                                            ? $fileStatus
                                            : "Unknown"
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e($file["created_at"]) ?>
                                </td>

                                <td>
<div class="actions">

 <a class="action-btn btn-view"
   href="/digital_file_tracking_system/modules/files/view_details.php?id=<?= (int)$file['id'] ?>">
    View
</a>

    <a class="action-btn btn-edit"
       href="/digital_file_tracking_system/modules/files/Edit.php?id=<?= (int)$file["id"] ?>">
        Edit
    </a>

    <a class="action-btn btn-print"
       href="/digital_file_tracking_system/modules/files/print.php?id=<?= (int)$file["id"] ?>"
       target="_blank"
       rel="noopener">
        Print
    </a>

</div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty">

                                <div class="empty-icon">📁</div>

                                <strong>No Files Found</strong>

                                No records match your search.
                                Try another search or reset the filters.

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>
        </div>

        <!-- FOOTER -->
        <div class="footer">
            Digital File Tracking System | Corporate File Management
        </div>

    </div>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
