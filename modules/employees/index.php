
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function employeeEscape($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = "";
$messageType = "";

if (strtolower($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access denied. Only administrators can manage employees.");
}

// CSRF token
if (empty($_SESSION["employee_csrf"])) {
    $_SESSION["employee_csrf"] = bin2hex(random_bytes(32));
}

// Generate next Employee ID
function generateEmployeeCode($conn) {
    $result = $conn->query("
        SELECT employee_code
        FROM employees
        WHERE employee_code REGEXP '^EMP-[0-9]+$'
    ");

    $highest = 0;

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (preg_match('/^EMP-(\d+)$/', $row["employee_code"], $matches)) {
                $highest = max($highest, (int)$matches[1]);
            }
        }
    }

    return "EMP-" . str_pad($highest + 1, 3, "0", STR_PAD_LEFT);
}

$nextEmployeeCode = generateEmployeeCode($conn);

// Add Employee
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals(
        $_SESSION["employee_csrf"],
        $_POST["csrf_token"] ?? ""
    )) {
        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } else {

        $employeeName = trim($_POST["employee_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $departmentId = (int)($_POST["department_id"] ?? 0);
        $designation = trim($_POST["designation"] ?? "");

        if (
            $employeeName === "" ||
            $departmentId <= 0 ||
            $designation === ""
        ) {
            $message = "Please fill all required fields.";
            $messageType = "error";

        } elseif (
            $email !== "" &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $message = "Please enter a valid email address.";
            $messageType = "error";

        } else {

            // Verify division
            $checkDivision = $conn->prepare("
                SELECT id FROM departments WHERE id = ?
            ");

            $checkDivision->bind_param("i", $departmentId);
            $checkDivision->execute();

            $divisionResult = $checkDivision->get_result();

            if ($divisionResult->num_rows === 0) {

                $message = "Please select a valid division.";
                $messageType = "error";

            } else {

                $employeeCode = generateEmployeeCode($conn);

                // Check Employee ID
                $checkCode = $conn->prepare("
                    SELECT id FROM employees WHERE employee_code = ?
                ");

                $checkCode->bind_param("s", $employeeCode);
                $checkCode->execute();

                if ($checkCode->get_result()->num_rows > 0) {

                    $message = "Employee ID already exists. Please try again.";
                    $messageType = "error";

                } else {

                    $stmt = $conn->prepare("
                        INSERT INTO employees
                        (
                            employee_name,
                            employee_code,
                            email,
                            phone,
                            department_id,
                            designation
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    if ($stmt) {

                        $stmt->bind_param(
                            "ssssis",
                            $employeeName,
                            $employeeCode,
                            $email,
                            $phone,
                            $departmentId,
                            $designation
                        );

                        if ($stmt->execute()) {

                            $message = "Employee added successfully! Employee ID: " . $employeeCode;
                            $messageType = "success";

                            $_POST = [];
                            $nextEmployeeCode = generateEmployeeCode($conn);

                        } else {

                            $message = "Database error: " . $stmt->error;
                            $messageType = "error";
                        }

                        $stmt->close();

                    } else {

                        $message = "Database query could not be prepared.";
                        $messageType = "error";
                    }
                }

                $checkCode->close();
            }

            $checkDivision->close();
        }
    }
}

// Get divisions
$departments = $conn->query("
    SELECT id, department_name
    FROM departments
    ORDER BY department_name ASC
");

// Get employees
$employees = $conn->query("
    SELECT
        e.*,
        d.department_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY e.id DESC
");

$totalEmployees = $employees ? $employees->num_rows : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Employee Management | State Life FileTrack</title>


    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/employees/index.css">
          <link rel="stylesheet" href="/digital_file_tracking_system/assets/includes/header.css?v=36">
</head>

<body class="ft-inner-page employee-management-page">

<div class="ft-app-shell">
    <?php
$activePage = "departments";
require_once __DIR__ . "/../../includes/header.php";
?>

    <header class="ft-topbar">

         <div>
                <span class="ft-eyebrow">SYSTEM MANAGEMENT</span>
                <h1>Employee Management</h1>
                <p>Manage employee records, divisions and designations.</p>
            </div>


    </header>

    <main class="ft-page-content">

        <section class="ft-page-heading">

          
            
        </section>

        <!-- STATISTICS -->
        <section class="ft-department-stats">

            <div class="ft-stat-card ft-stat-primary">
                <div class="ft-stat-icon">E</div>
                <div>
                    <span>Total Employees</span>
                    <strong><?= (int)$totalEmployees ?></strong>
                    <small>Registered employee records</small>
                </div>
            </div>

            <div class="ft-stat-card">
                <div class="ft-stat-icon ft-icon-teal">+</div>
                <div>
                    <span>Employee Registration</span>
                    <strong>Manage</strong>
                    <small>Add a new employee record</small>
                </div>
            </div>

            <div class="ft-stat-card">
                <div class="ft-stat-icon ft-icon-gold">✓</div>
                <div>
                    <span>Module Status</span>
                    <strong>Active</strong>
                    <small>Employee management available</small>
                </div>
            </div>

        </section>

        <!-- MESSAGE -->
        <?php if ($message !== ""): ?>
            <div class="employee-message <?= employeeEscape($messageType) ?>">
                <?= employeeEscape($message) ?>
            </div>
        <?php endif; ?>

        <section class="ft-department-layout">

            <!-- ADD EMPLOYEE FORM -->
            <div class="ft-panel ft-add-panel">

                <div class="ft-panel-heading">
                    <div>
                        <span class="ft-panel-kicker">NEW RECORD</span>
                        <h2>Add New Employee</h2>
                        <p>Enter employee information below.</p>
                    </div>

                    <span class="ft-panel-icon">+</span>
                </div>

                <div class="employee-id-preview">
                    <span>Next Available Employee ID</span>
                    <strong><?= employeeEscape($nextEmployeeCode) ?></strong>
                </div>

                <form method="POST" action="">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= employeeEscape($_SESSION["employee_csrf"]) ?>">

                    <div class="employee-form-grid">

                        <div class="ft-form-group">
                            <label for="employee_name">Employee Name *</label>
                            <input
                                type="text"
                                id="employee_name"
                                name="employee_name"
                                placeholder="Enter employee full name"
                                value="<?= employeeEscape($_POST["employee_name"] ?? "") ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="ft-form-group">
                            <label for="employee_code">Employee ID</label>
                            <input
                                type="text"
                                id="employee_code"
                                value="<?= employeeEscape($nextEmployeeCode) ?>"
                                readonly
                            >
                            <small class="employee-field-note">
                                Automatically generated by the system.
                            </small>
                        </div>

                        <div class="ft-form-group">
                            <label for="email">Email Address</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder="employee@example.com"
                                value="<?= employeeEscape($_POST["email"] ?? "") ?>"
                            >
                        </div>

                        <div class="ft-form-group">
                            <label for="phone">Phone Number</label>
                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                placeholder="03XXXXXXXXX"
                                value="<?= employeeEscape($_POST["phone"] ?? "") ?>"
                            >
                        </div>

                        <div class="ft-form-group">
                            <label for="department_id">Division *</label>

                            <select id="department_id"
                                    name="department_id"
                                    required>

                                <option value="">Select Division</option>

                                <?php if ($departments): ?>
                                    <?php while ($dept = $departments->fetch_assoc()): ?>
                                        <option
                                            value="<?= (int)$dept["id"] ?>"
                                            <?= ((string)$dept["id"] === (string)($_POST["department_id"] ?? "")) ? "selected" : "" ?>
                                        >
                                            <?= employeeEscape($dept["department_name"]) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>

                            </select>
                        </div>

                        <div class="ft-form-group">
                            <label for="designation">Designation *</label>
                            <input
                                type="text"
                                id="designation"
                                name="designation"
                                placeholder="Enter job designation"
                                value="<?= employeeEscape($_POST["designation"] ?? "") ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="employee-form-submit">
                            <button type="submit" class="ft-primary-button">
                                + Add Employee
                            </button>
                        </div>

                    </div>
                </form>

            </div>

            <!-- EMPLOYEE DIRECTORY -->
            <div class="ft-panel ft-list-panel">

                <div class="ft-panel-heading ft-list-heading">
                    <div>
                        <span class="ft-panel-kicker">EMPLOYEE DIRECTORY</span>
                        <h2>All Employees</h2>
                        <p>View registered employees and their division details.</p>
                    </div>

                    <span class="ft-count-pill">
                        <?= (int)$totalEmployees ?> Records
                    </span>
                </div>

                <div class="ft-table-wrap">

                    <table class="ft-data-table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Employee</th>
                                <th>Employee Code</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Division</th>
                                <th>Designation</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if ($employees && $employees->num_rows > 0): ?>

                            <?php while ($emp = $employees->fetch_assoc()): ?>

                                <tr>
                                    <td>
                                        <span class="ft-id-badge">
                                            #<?= (int)$emp["id"] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="ft-department-name">
                                            <span class="ft-table-icon">E</span>
                                            <strong>
                                                <?= employeeEscape($emp["employee_name"]) ?>
                                            </strong>
                                        </div>
                                    </td>

                                    <td><?= employeeEscape($emp["employee_code"]) ?></td>
                                    <td><?= employeeEscape($emp["email"]) ?></td>
                                    <td><?= employeeEscape($emp["phone"]) ?></td>

                                    <td>
                                        <?= employeeEscape($emp["department_name"] ?: "Not Assigned") ?>
                                    </td>

                                    <td><?= employeeEscape($emp["designation"]) ?></td>
                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="ft-empty-state">
                                    <span class="ft-empty-icon">E</span>
                                    <strong>No employees found</strong>
                                    <small>Add your first employee using the form.</small>
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>
                    </table>

                </div>
            </div>

        </section>

        <footer class="ft-page-footer">
            State Life FileTrack <span>•</span> Employee Management
        </footer>

    </main>
</div>

</body>
</html>
