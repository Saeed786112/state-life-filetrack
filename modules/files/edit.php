
<?php

require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

$message = "";
$messageType = "";

// Get File ID
$fileId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$fileId || $fileId < 1) {
    die("Invalid file ID.");
}

// Update File
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $subject = trim($_POST["subject"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $departmentId = (int)($_POST["department_id"] ?? 0);
    $status = $_POST["status"] ?? "";

    $allowedStatuses = [
        "Pending",
        "In Transit",
        "Completed"
    ];

    if (
        $subject === "" ||
        $departmentId < 1 ||
        !in_array($status, $allowedStatuses, true)
    ) {

        $message = "Please enter valid file details.";
        $messageType = "error";

    } else {

        // Check Department
        $check = $conn->prepare(
            "SELECT id FROM departments WHERE id = ?"
        );

        $check->bind_param("i", $departmentId);
        $check->execute();

        $departmentExists = $check->get_result()->num_rows > 0;
        $check->close();

        if (!$departmentExists) {

            $message = "Invalid department selected.";
            $messageType = "error";

        } else {

            // Update File
            $stmt = $conn->prepare(
                "UPDATE files
                 SET subject = ?,
                     description = ?,
                     current_department_id = ?,
                     status = ?
                 WHERE id = ?"
            );

            $stmt->bind_param(
                "ssisi",
                $subject,
                $description,
                $departmentId,
                $status,
                $fileId
            );

            if ($stmt->execute()) {

                $message = "File updated successfully!";
                $messageType = "success";

            } else {

                $message = "Unable to update file.";
                $messageType = "error";

            }

            $stmt->close();
        }
    }
}

// Get File Details
$stmt = $conn->prepare(
    "SELECT * FROM files WHERE id = ?"
);

$stmt->bind_param("i", $fileId);
$stmt->execute();

$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    die("File not found.");
}

// Get Departments
$departments = $conn->query(
    "SELECT id, department_name
     FROM departments
     ORDER BY department_name"
);

$activePage = "tracking";

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit File | State Life FileTrack</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=38">

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/files/edit.css?v=1">

</head>

<body>

<?php require_once __DIR__ . "/../../includes/header.php"; ?>

<main class="edit-file-page">

    <div class="edit-file-container">

        <!-- Page Heading -->

        <div class="edit-page-heading">

            <div>
                <span class="edit-eyebrow">STATE LIFE FILETRACK</span>

                <h1>Edit File Details</h1>

                <p>Update registered file information and details.</p>
            </div>

            <div class="edit-file-number">
                <?= htmlspecialchars($file["file_number"]); ?>
            </div>

        </div>

        <!-- Edit Form Card -->

        <section class="edit-form-card">

            <div class="edit-card-heading">

                <div class="edit-heading-icon">✎</div>

                <div>
                    <h2>Update File Information</h2>
                    <p>Modify the information in the form below.</p>
                </div>

            </div>

            <!-- Messages -->

            <?php if ($message !== ""): ?>

                <div class="edit-message <?= htmlspecialchars($messageType); ?>">
                    <?= htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>

            <form method="POST"
                  action="edit.php?id=<?= (int)$fileId; ?>">

                <!-- File Number -->

                <div class="edit-form-group">

                    <label>File Number</label>

                    <input
                        type="text"
                        value="<?= htmlspecialchars($file["file_number"]); ?>"
                        disabled
                    >

                    <small>File number cannot be changed.</small>

                </div>

                <!-- Subject -->

                <div class="edit-form-group">

                    <label for="subject">File Subject</label>

                    <input
                        type="text"
                        id="subject"
                        name="subject"
                        value="<?= htmlspecialchars($file["subject"]); ?>"
                        placeholder="Enter file subject"
                        maxlength="255"
                        required
                    >

                </div>

                <!-- Description -->

                <div class="edit-form-group">

                    <label for="description">Description</label>

                    <textarea
                        id="description"
                        name="description"
                        rows="5"
                        placeholder="Enter file description"
                    ><?= htmlspecialchars($file["description"] ?? ""); ?></textarea>

                </div>

                <!-- Department -->

                <div class="edit-form-group">

                    <label for="department_id">Department</label>

                    <select name="department_id"
                            id="department_id"
                            required>

                        <option value="">Select Department</option>

                        <?php while ($dept = $departments->fetch_assoc()): ?>

                            <option
                                value="<?= (int)$dept["id"]; ?>"
                                <?= (
                                    (int)$file["current_department_id"]
                                    === (int)$dept["id"]
                                ) ? "selected" : ""; ?>
                            >

                                <?= htmlspecialchars($dept["department_name"]); ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>

                <!-- Status -->

                <div class="edit-form-group">

                    <label for="status">File Status</label>

                    <select name="status" id="status" required>

                        <?php
                        $statuses = [
                            "Pending",
                            "In Transit",
                            "Completed"
                        ];
                        ?>

                        <?php foreach ($statuses as $statusOption): ?>

                            <option
                                value="<?= htmlspecialchars($statusOption); ?>"
                                <?= ($file["status"] === $statusOption)
                                    ? "selected"
                                    : ""; ?>
                            >

                                <?= htmlspecialchars($statusOption); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- Buttons -->

                <div class="edit-form-actions">

                    <a href="view.php" class="edit-back-btn">
                        ← Back to All Files
                    </a>

                    <button type="submit" class="edit-update-btn">
                        Update File
                    </button>

                </div>

            </form>

        </section>

    </div>

</main>

</body>
</html>
