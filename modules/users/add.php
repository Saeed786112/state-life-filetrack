
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// Only Admin can create users
if (
    !isset($_SESSION["role"]) ||
    strtolower(trim((string)$_SESSION["role"])) !== "admin"
) {
    http_response_code(403);
    exit("Access denied. Admin permission required.");
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$error = "";
$success = "";

// CSRF TOKEN
if (empty($_SESSION["user_csrf"])) {
    $_SESSION["user_csrf"] = bin2hex(random_bytes(32));
}

// =====================================
// LOAD DIVISIONS
// =====================================

$divisions = [];

$divisionResult = $conn->query(
    "SELECT id, department_name
     FROM departments
     ORDER BY department_name ASC"
);

if ($divisionResult) {
    while ($row = $divisionResult->fetch_assoc()) {
        $divisions[] = $row;
    }
}

// =====================================
// LOAD AVAILABLE EMPLOYEES
// =====================================

function loadAvailableEmployees($conn) {

    $list = [];

    $query = "
        SELECT
            e.id,
            e.employee_name,
            e.employee_code,
            e.department_id,
            d.department_name
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN users u ON e.id = u.employee_id
        WHERE u.id IS NULL
        ORDER BY e.employee_name ASC
    ";

    $result = $conn->query($query);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $list[] = $row;
        }
    }

    return $list;
}

$employees = loadAvailableEmployees($conn);

// =====================================
// HANDLE FORM SUBMISSION
// =====================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? "";

    $divisionId = (int)($_POST["division_id"] ?? 0);
    $employeeId = (int)($_POST["employee_id"] ?? 0);
    $role = trim($_POST["role"] ?? "");

    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    // CSRF VALIDATION
    if (
        empty($csrfToken) ||
        !hash_equals($_SESSION["user_csrf"], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";
    }

    // ROLE VALIDATION
    elseif (!in_array($role, ["admin", "department_user"], true)) {
        $error = "Please select a valid user role.";
    }

    // DIVISION REQUIRED
    elseif ($divisionId <= 0) {
        $error = "Please select a division.";
    }

    // EMPLOYEE REQUIRED
    elseif ($employeeId <= 0) {
        $error = "Please assign an employee to this account.";
    }

    // PASSWORD VALIDATION
    elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    }

    elseif ($password !== $confirmPassword) {
        $error = "Password and confirm password do not match.";
    }

    // =====================================
    // CHECK DIVISION
    // =====================================

    if (empty($error)) {

        $checkDivision = $conn->prepare(
            "SELECT id FROM departments WHERE id = ? LIMIT 1"
        );

        $checkDivision->bind_param("i", $divisionId);
        $checkDivision->execute();

        $divisionCheck = $checkDivision->get_result();

        if ($divisionCheck->num_rows === 0) {
            $error = "Selected division does not exist.";
        }

        $checkDivision->close();
    }

    // =====================================
    // CHECK EMPLOYEE
    // =====================================

    $username = "";

    if (empty($error)) {

        $checkEmployee = $conn->prepare(
            "SELECT
                e.id,
                e.employee_code,
                e.department_id,
                u.id AS assigned_user
             FROM employees e
             LEFT JOIN users u ON e.id = u.employee_id
             WHERE e.id = ?
             LIMIT 1"
        );

        $checkEmployee->bind_param("i", $employeeId);
        $checkEmployee->execute();

        $employeeResult = $checkEmployee->get_result();
        $employeeData = $employeeResult->fetch_assoc();

        if (!$employeeData) {

            $error = "Selected employee does not exist.";

        } elseif (
            (int)$employeeData["department_id"] !== $divisionId
        ) {

            $error = "Selected employee does not belong to this division.";

        } elseif (!empty($employeeData["assigned_user"])) {

            $error = "This employee already has a user account.";

        } elseif (empty(trim($employeeData["employee_code"] ?? ""))) {

            $error = "This employee does not have a valid Employee ID.";

        } else {

            // USERNAME AUTOMATICALLY EQUALS EMPLOYEE ID
            $username = trim($employeeData["employee_code"]);

            if (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)) {
                $error = "Employee ID must be 3-30 characters and contain only letters, numbers, dots, hyphens or underscores.";
            }
        }

        $checkEmployee->close();
    }

    // =====================================
    // CHECK DUPLICATE USERNAME
    // =====================================

    if (empty($error)) {

        $checkUser = $conn->prepare(
            "SELECT id FROM users WHERE username = ? LIMIT 1"
        );

        $checkUser->bind_param("s", $username);
        $checkUser->execute();

        $existingUser = $checkUser->get_result();

        if ($existingUser->num_rows > 0) {
            $error = "This Employee ID already has a username/account.";
        }

        $checkUser->close();
    }

    // =====================================
    // INSERT USER
    // =====================================

    if (empty($error)) {

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insertUser = $conn->prepare(
            "INSERT INTO users
                (employee_id, username, password, role)
             VALUES (?, ?, ?, ?)"
        );

        $insertUser->bind_param(
            "isss",
            $employeeId,
            $username,
            $passwordHash,
            $role
        );

        if ($insertUser->execute()) {

            $success = "User account created successfully!";

            $_POST = [];

            $_SESSION["user_csrf"] = bin2hex(random_bytes(32));

            $employees = loadAvailableEmployees($conn);

        } else {

            $error = "Unable to create user. Please try again.";

        }

        $insertUser->close();
    }
}

$selectedDivision = (string)($_POST["division_id"] ?? "");
$selectedEmployee = (string)($_POST["employee_id"] ?? "");
$selectedRole = (string)($_POST["role"] ?? "");

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add New User | State Life FileTrack</title>

    <link rel="stylesheet" href="/digital_file_tracking_system/assets/includes/header.css?v=10">
    <link rel="stylesheet" href="/digital_file_tracking_system/assets/css/user_add.css?v=10">
</head>

<body class="add-user-body">

<div class="add-user-page">

    <div class="add-user-container">

        <?php
        $activePage = "users";
        require_once __DIR__ . "/../../includes/header.php";
        ?>

        <!-- PAGE HEADING -->
        <div class="add-user-header">
            <div>
                <h1>Add New User</h1>
                <p>Create a secure account for the File Tracking System</p>
            </div>
        </div>

        <!-- MAIN FORM CARD -->
        <div class="add-user-card">

            <div class="add-user-card-heading">
                <h2 class="form-section-title">
                    User Account Information
                </h2>

                <p class="form-section-description">
                    Enter the details below to create a new system account.
                </p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="form-message form-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="form-message form-success">
                    <?= e($success) ?>
                    <br><br>
                    <a href="index.php">View User Management</a>
                </div>
            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["user_csrf"]) ?>"
                >

                <div class="form-grid">

                    <!-- USERNAME -->
                    <div class="form-group">

                        <label for="username">Username *</label>

                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Automatically generated from Employee ID"
                            value=""
                            readonly
                            required
                        >

                        <span class="form-hint">
                            Username will automatically be the Employee ID.
                        </span>

                    </div>

                    <!-- USER ROLE -->
                    <div class="form-group">

                        <label for="role">User Role *</label>

                        <select id="role" name="role" required>

                            <option value="">Select User Role</option>

                            <option value="admin"
                                <?= $selectedRole === "admin" ? "selected" : "" ?>>
                                Admin
                            </option>

                            <option value="department_user"
                                <?= $selectedRole === "department_user" ? "selected" : "" ?>>
                                Department User
                            </option>

                        </select>

                    </div>

                    <!-- DIVISION -->
                    <div class="form-group full-width">

                        <label for="division_id">Select Division *</label>

                        <select id="division_id" name="division_id" required>

                            <option value="">Select Division</option>

                            <?php foreach ($divisions as $division): ?>

                                <option
                                    value="<?= (int)$division["id"] ?>"
                                    <?= $selectedDivision === (string)$division["id"] ? "selected" : "" ?>
                                >
                                    <?= e($division["department_name"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <span class="form-hint">
                            Select the division where this employee works.
                        </span>

                    </div>

                    <!-- EMPLOYEE -->
                    <div class="form-group full-width">

                        <label for="employee_id">Assign Employee *</label>

                        <select id="employee_id" name="employee_id" required>

                            <option value="">Select Division First</option>

                            <?php foreach ($employees as $employee): ?>

                                <option
                                    value="<?= (int)$employee["id"] ?>"
                                    data-division="<?= (int)$employee["department_id"] ?>"
                                    data-code="<?= e($employee["employee_code"]) ?>"
                                    <?= $selectedEmployee === (string)$employee["id"] ? "selected" : "" ?>
                                >
                                    <?= e($employee["employee_name"]) ?>
                                    (<?= e($employee["employee_code"]) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <span class="form-hint">
                            Only employees without an existing account are displayed.
                        </span>

                    </div>

                    <!-- EMPLOYEE ID -->
                    <div class="form-group full-width">

                        <label for="employee_code_display">Employee ID</label>

                        <input
                            type="text"
                            id="employee_code_display"
                            placeholder="Employee ID will appear here"
                            readonly
                        >

                    </div>

                    <!-- PASSWORD -->
                    <div class="form-group">

                        <label for="password">Password *</label>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter password"
                            minlength="8"
                            required
                        >

                        <span class="form-hint">
                            Minimum 8 characters.
                        </span>

                    </div>

                    <!-- CONFIRM PASSWORD -->
                    <div class="form-group">

                        <label for="confirm_password">
                            Confirm Password *
                        </label>

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Confirm password"
                            minlength="8"
                            required
                        >

                    </div>

                </div>

                <!-- FORM BUTTONS -->
                <div class="form-actions">

                    <a href="index.php" class="cancel-btn">
                        Cancel
                    </a>

                    <button type="submit" class="create-user-btn">
                        + Create User Account
                    </button>

                </div>

            </form>

        </div>

        <!-- FOOTER -->
        <div class="add-user-footer">
            STATE LIFE FILETRACK
            <span>© 2026 All Rights Reserved</span>
        </div>

    </div>

</div>

<script>

// =====================================
// DIVISION BASED EMPLOYEE FILTER
// =====================================

const divisionSelect = document.getElementById("division_id");
const employeeSelect = document.getElementById("employee_id");

const employeeCodeDisplay =
    document.getElementById("employee_code_display");

const usernameInput = document.getElementById("username");

const allEmployeeOptions = Array.from(
    employeeSelect.querySelectorAll("option[data-division]")
);

const previouslySelectedEmployee =
    <?= json_encode($selectedEmployee) ?>;

// =====================================
// FILTER EMPLOYEES
// =====================================

function filterEmployees() {

    const selectedDivision = divisionSelect.value;

    employeeSelect.innerHTML = "";

    const defaultOption = document.createElement("option");

    defaultOption.value = "";
    defaultOption.textContent = selectedDivision
        ? "Select Employee"
        : "Select Division First";

    employeeSelect.appendChild(defaultOption);

    let matchingEmployees = [];

    allEmployeeOptions.forEach(option => {

        if (option.dataset.division === selectedDivision) {

            const newOption = option.cloneNode(true);

            employeeSelect.appendChild(newOption);

            matchingEmployees.push(newOption);
        }

    });

    if (selectedDivision && matchingEmployees.length === 0) {

        defaultOption.textContent =
            "No Available Employees in This Division";
    }

    if (previouslySelectedEmployee) {

        const matchingOption = matchingEmployees.find(
            option => option.value === previouslySelectedEmployee
        );

        if (matchingOption) {
            employeeSelect.value = previouslySelectedEmployee;
        }
    }

    updateEmployeeDetails();
}

// =====================================
// UPDATE EMPLOYEE ID AND USERNAME
// =====================================

function updateEmployeeDetails() {

    const selectedOption =
        employeeSelect.options[employeeSelect.selectedIndex];

    if (selectedOption && selectedOption.dataset.code) {

        const employeeCode = selectedOption.dataset.code;

        employeeCodeDisplay.value = employeeCode;

        // USERNAME = EMPLOYEE ID
        usernameInput.value = employeeCode;

    } else {

        employeeCodeDisplay.value = "";

        usernameInput.value = "";
    }
}

// =====================================
// EVENT LISTENERS
// =====================================

divisionSelect.addEventListener("change", function() {

    filterEmployees();

});

employeeSelect.addEventListener("change", function() {

    updateEmployeeDetails();

});

// INITIAL LOAD
filterEmployees();

</script>

</body>
</html>
