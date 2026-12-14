<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$userId = (int)($_SESSION["user_id"] ?? 0);
$userRole = strtolower(trim($_SESSION["role"] ?? "department_user"));
$userDepartmentId = 0;
$error = "";
$receivedFiles = [];

// Get logged-in user's division
if ($userRole !== "admin") {
    $userStmt = $conn->prepare("
        SELECT e.department_id
        FROM users u
        INNER JOIN employees e ON u.employee_id = e.id
        WHERE u.id = ?
        LIMIT 1
    ");

    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    $userData = $userStmt->get_result()->fetch_assoc();
    $userStmt->close();

    if ($userData) {
        $userDepartmentId = (int)$userData["department_id"];
    } else {
        $error = "Your account is not linked to a division.";
    }
}

// Fetch latest received files
if ($error === "") {

    $sql = "
        SELECT
            f.id,
            f.file_number,
            f.subject,
            f.status,
            fm.remarks,
            fm.movement_date,
            fm.received_by,
            from_department.department_name AS from_department,
            to_department.department_name AS to_department,
            transfer_user.username AS transferred_by,
            receive_user.username AS received_by_username

        FROM file_movements fm

        INNER JOIN files f
            ON fm.file_id = f.id

        LEFT JOIN departments from_department
            ON fm.from_department_id = from_department.id

        LEFT JOIN departments to_department
            ON fm.to_department_id = to_department.id

        LEFT JOIN users transfer_user
            ON fm.transferred_by = transfer_user.id

        LEFT JOIN users receive_user
            ON fm.received_by = receive_user.id

        WHERE fm.id = (
            SELECT MAX(fm2.id)
            FROM file_movements fm2
            WHERE fm2.file_id = fm.file_id
        )
        AND fm.received_by IS NOT NULL
    ";

    if ($userRole !== "admin") {
        $sql .= " AND fm.to_department_id = ?";
    }

    $sql .= " ORDER BY fm.movement_date DESC";

    $stmt = $conn->prepare($sql);

    if ($userRole !== "admin") {
        $stmt->bind_param("i", $userDepartmentId);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $receivedFiles = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$totalReceived = count($receivedFiles);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Received Files | State Life FileTrack</title>

  <link rel="stylesheet"
      href="/digital_file_tracking_system/assets/includes/header.css?v=35">
        <link rel="stylesheet"
      href="/digital_file_tracking_system/assets/css/tracking_reveived.css?v=2">
        
</head>

<body>

<div class="received-page">

    <div class="received-header">

        <?php
        $activePage = "file_actions";
        require_once __DIR__ . "/../../includes/header.php";
        ?>

        <div>
            <h1>Received Files</h1>
            <p>View files successfully received by divisions.</p>
        </div>

    </div>

    <?php if ($error !== ""): ?>

        <div class="error-message">
            <?= e($error) ?>
        </div>

    <?php else: ?>

        <div class="received-stat">
            <span>Total Received Files</span>
            <strong><?= $totalReceived ?></strong>
        </div>

        <div class="received-card">

            <h2>Received Files History</h2>

            <div class="table-wrap">

                <table class="received-table">

                    <thead>
                        <tr>
                            <th>File Number</th>
                            <th>Subject</th>
                            <th>From Division</th>
                            <th>To Division</th>
                            <th>Transferred By</th>
                            <th>Received By</th>
                            <th>Received Date</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($receivedFiles)): ?>

                        <?php foreach ($receivedFiles as $file): ?>

                            <tr>
                                <td class="file-number">
                                    <?= e($file["file_number"]) ?>
                                </td>

                                <td>
                                    <?= e($file["subject"]) ?>
                                </td>

                                <td>
                                    <?= e($file["from_department"] ?: "N/A") ?>
                                </td>

                                <td>
                                    <?= e($file["to_department"] ?: "N/A") ?>
                                </td>

                                <td>
                                    <?= e($file["transferred_by"] ?: "N/A") ?>
                                </td>

                                <td>
                                    <?= e($file["received_by_username"] ?: "N/A") ?>
                                </td>

                                <td>
                                    <?= !empty($file["movement_date"])
                                        ? e(date("d M Y, h:i A", strtotime($file["movement_date"])))
                                        : "N/A" ?>
                                </td>

                                <td>
                                    <span class="received-badge">
                                        Received
                                    </span>
                                </td>

                                <td>
                                    <?= e($file["remarks"] ?: "No remarks") ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <strong>No Received Files Found</strong>
                                    No files have been received yet.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>
        </div>

    <?php endif; ?>

</div>

</body>
</html>