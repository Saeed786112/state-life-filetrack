
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// Admin access only
$userRole = strtolower(trim((string)($_SESSION["role"] ?? "")));

if ($userRole !== "admin") {
    http_response_code(403);
    exit("Access Denied. Only administrators can manage departments.");
}

$message = "";
$messageType = "success";

// Add Department
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["department_name"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($name !== "") {

        $stmt = $conn->prepare(
            "INSERT INTO departments (department_name, description)
             VALUES (?, ?)"
        );

        if ($stmt) {

            $stmt->bind_param("ss", $name, $description);

            if ($stmt->execute()) {
                $message = "Department added successfully!";
                $messageType = "success";
            } else {
                $message = "Department could not be added. It may already exist.";
                $messageType = "error";
            }

            $stmt->close();

        } else {
            $message = "Database query could not be prepared.";
            $messageType = "error";
        }

    } else {
        $message = "Please enter department name.";
        $messageType = "error";
    }
}

// Get Departments
$result = $conn->query(
    "SELECT id, department_name, description, created_at
     FROM departments
     ORDER BY id DESC"
);

$totalDepartments = $result ? $result->num_rows : 0;

// Secure Output
function departmentEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Include shared header once
$activePage = "departments";
require_once __DIR__ . "/../../includes/header.php";
?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Department Management | State Life FileTrack</title>

    <link rel="stylesheet" href="/digital_file_tracking_system/assets/css/departments/department_index.css?v=2">
<link rel="stylesheet" href="/digital_file_tracking_system/assets/includes/header.css?v=36">
</head>

<body class="ft-inner-page">

<div class="ft-app-shell">
<?php
$activePage = "departments";
require_once __DIR__ . "/../../includes/header.php";
?>
   

    </header>


    <!-- =================================
         MAIN CONTENT
    ================================== -->

    <main class="ft-page-content">

        <!-- PAGE HEADING -->
        <section class="ft-page-heading">

            <div>

                <span class="ft-eyebrow">
                    SYSTEM MANAGEMENT
                </span>

                <h1>Department Management</h1>

                <p>
                    Manage and organize office departments in one place.
                </p>

            </div>

        </section>


        <!-- =================================
             STATISTICS
        ================================== -->

        <section class="ft-department-stats">

            <!-- TOTAL DEPARTMENTS -->
            <div class="ft-stat-card">

                <div class="ft-stat-icon">
                    D
                </div>

                <div>
                    <span>Total Departments</span>

                    <strong>
                        <?= (int)$totalDepartments ?>
                    </strong>

                    <small>Registered in the system</small>
                </div>

            </div>


            <!-- DEPARTMENT SETUP -->
            <div class="ft-stat-card">

                <div class="ft-stat-icon ft-icon-teal">
                    +
                </div>

                <div>
                    <span>Department Setup</span>

                    <strong>Manage</strong>

                    <small>Add a new office department</small>
                </div>

            </div>


            <!-- SYSTEM STATUS -->
            <div class="ft-stat-card">

                <div class="ft-stat-icon ft-icon-gold">
                    ✓
                </div>

                <div>
                    <span>System Status</span>

                    <strong>Active</strong>

                    <small>Department module available</small>
                </div>

            </div>

        </section>


        <!-- ALERT MESSAGE -->
        <?php if ($message !== ""): ?>

            <div class="ft-alert <?= departmentEscape($messageType) ?>">

                <?= departmentEscape($message) ?>

            </div>

        <?php endif; ?>


        <!-- =================================
             DEPARTMENT CONTENT
        ================================== -->

        <section class="ft-department-layout">


            <!-- ADD DEPARTMENT FORM -->
            <div class="ft-panel ft-add-panel">

                <div class="ft-panel-heading">

                    <div>

                        <span class="ft-panel-kicker">
                            NEW RECORD
                        </span>

                        <h2>Add New Department</h2>

                        <p>
                            Create a department record for the organization.
                        </p>

                    </div>

                    <span class="ft-panel-icon">+</span>

                </div>


                <form method="POST" action="">

                    <div class="ft-form-group">

                        <label for="department_name">
                            Department Name
                        </label>

                        <input
                            type="text"
                            id="department_name"
                            name="department_name"
                            placeholder="e.g. Information Technology"
                            maxlength="150"
                            required
                        >

                    </div>


                    <div class="ft-form-group">

                        <label for="description">
                            Department Description
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="5"
                            placeholder="Write a short department description..."
                        ></textarea>

                    </div>


                    <button type="submit" class="ft-primary-button">

                        <span>+</span>
                        Add Department

                    </button>

                </form>

            </div>


            <!-- ALL DEPARTMENTS TABLE -->
            <div class="ft-panel ft-list-panel">

                <div class="ft-panel-heading ft-list-heading">

                    <div>

                        <span class="ft-panel-kicker">
                            DIRECTORY
                        </span>

                        <h2>All Departments</h2>

                        <p>
                            View all departments registered in the system.
                        </p>

                    </div>

                    <span class="ft-count-pill">

                        <?= (int)$totalDepartments ?> Records

                    </span>

                </div>


                <div class="ft-table-wrap">

                    <table class="ft-data-table">

                        <thead>

                            <tr>
                                <th>ID</th>
                                <th>Department Name</th>
                                <th>Description</th>
                                <th>Created At</th>
                            </tr>

                        </thead>


                        <tbody>

                        <?php if ($result && $result->num_rows > 0): ?>

                            <?php while ($row = $result->fetch_assoc()): ?>

                                <tr>

                                    <td>

                                        <span class="ft-id-badge">

                                            #<?= (int)$row["id"] ?>

                                        </span>

                                    </td>


                                    <td>

                                        <div class="ft-department-name">

                                            <span class="ft-table-icon">
                                                D
                                            </span>

                                            <strong>
                                                <?= departmentEscape($row["department_name"]) ?>
                                            </strong>

                                        </div>

                                    </td>


                                    <td class="ft-description-cell">

                                        <?= departmentEscape(
                                            $row["description"] ?: "No description"
                                        ) ?>

                                    </td>


                                    <td>

                                        <?= departmentEscape(
                                            $row["created_at"] ?: "—"
                                        ) ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="4" class="ft-empty-state">

                                    <span class="ft-empty-icon">D</span>

                                    <strong>
                                        No departments found
                                    </strong>

                                    <small>
                                        Add your first department using the form.
                                    </small>

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>


        <!-- FOOTER -->
        <footer class="ft-page-footer">

            State Life FileTrack
            <span>•</span>
            Department Management

        </footer>

    </main>

</div>

</body>
</html>
