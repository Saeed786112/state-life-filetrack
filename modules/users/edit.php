
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// =====================================
// ADMIN ACCESS
// =====================================

if (
    !isset($_SESSION["role"]) ||
    strtolower(trim((string)$_SESSION["role"])) !== "admin"
) {
    http_response_code(403);
    exit("Access denied. Admin permission required.");
}

// HTML ESCAPE
if (!function_exists("e")) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
    }
}

// =====================================
// GET USER ID
// =====================================

$userId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    exit("Invalid User ID.");
}

// =====================================
// FETCH USER
// =====================================

$stmt = $conn->prepare("
    SELECT id, employee_id, username, role, created_at
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$user) {
    exit("User not found.");
}

// CHECK SELF EDIT
$isEditingSelf = (
    (int)($_SESSION["user_id"] ?? 0) === (int)$userId
);

// =====================================
// CSRF TOKEN
// =====================================

if (empty($_SESSION["user_csrf"])) {
    $_SESSION["user_csrf"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["user_csrf"];

$message = "";
$messageType = "error";

// =====================================
// FORM VALUES
// =====================================

$username = $user["username"];

$employeeId = $user["employee_id"] !== null
    ? (int)$user["employee_id"]
    : 0;

$role = strtolower(trim($user["role"]));

// =====================================
// HANDLE FORM SUBMISSION
// =====================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $postedToken = $_POST["csrf_token"] ?? "";

    if (
        empty($postedToken) ||
        !hash_equals($csrfToken, $postedToken)
    ) {

        $message = "Invalid request. Please refresh the page.";

    } else {

        $employeeId = (int)($_POST["employee_id"] ?? 0);

        $role = $isEditingSelf
            ? "admin"
            : strtolower(trim($_POST["role"] ?? ""));

        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        $username = "";

        // EMPLOYEE REQUIRED
        if ($employeeId <= 0) {

            $message = "Please assign an employee to this account.";

        }

        // ROLE VALIDATION
        elseif (!in_array($role, ["admin", "department_user"], true)) {

            $message = "Please select a valid user role.";

        }

        // PASSWORD VALIDATION
        elseif ($password !== "" && strlen($password) < 8) {

            $message = "New password must contain at least 8 characters.";

        }

        elseif ($password !== "" && $password !== $confirmPassword) {

            $message = "Password and confirm password do not match.";

        }

        else {

            // =====================================
            // FETCH SELECTED EMPLOYEE
            // =====================================

            $checkEmployee = $conn->prepare("
                SELECT id, employee_code
                FROM employees
                WHERE id = ?
                LIMIT 1
            ");

            $checkEmployee->bind_param("i", $employeeId);
            $checkEmployee->execute();

            $employeeData = $checkEmployee->get_result()->fetch_assoc();

            $checkEmployee->close();

            if (!$employeeData) {

                $message = "Selected employee does not exist.";

            } else {

                // USERNAME = EMPLOYEE CODE
                $username = trim($employeeData["employee_code"] ?? "");

                if (
                    !preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)
                ) {

                    $message = "Selected employee has an invalid Employee ID.";

                } else {

                    // =====================================
                    // CHECK EMPLOYEE ASSIGNMENT
                    // =====================================

                    $checkAssignment = $conn->prepare("
                        SELECT id
                        FROM users
                        WHERE employee_id = ?
                          AND id != ?
                        LIMIT 1
                    ");

                    $checkAssignment->bind_param(
                        "ii",
                        $employeeId,
                        $userId
                    );

                    $checkAssignment->execute();

                    $alreadyAssigned =
                        $checkAssignment->get_result()->num_rows > 0;

                    $checkAssignment->close();

                    if ($alreadyAssigned) {

                        $message = "This employee is already assigned to another user.";

                    } else {

                        // =====================================
                        // CHECK DUPLICATE USERNAME
                        // =====================================

                        $checkUsername = $conn->prepare("
                            SELECT id
                            FROM users
                            WHERE username = ?
                              AND id != ?
                            LIMIT 1
                        ");

                        $checkUsername->bind_param(
                            "si",
                            $username,
                            $userId
                        );

                        $checkUsername->execute();

                        $usernameExists =
                            $checkUsername->get_result()->num_rows > 0;

                        $checkUsername->close();

                        if ($usernameExists) {

                            $message = "This Employee ID is already being used as another username.";

                        } else {

                            // =====================================
                            // UPDATE USER
                            // =====================================

                            if ($password !== "") {

                                // RESET PASSWORD
                                $hashedPassword = password_hash(
                                    $password,
                                    PASSWORD_DEFAULT
                                );

                                $update = $conn->prepare("
                                    UPDATE users
                                    SET employee_id = ?,
                                        username = ?,
                                        role = ?,
                                        password = ?
                                    WHERE id = ?
                                ");

                                $update->bind_param(
                                    "isssi",
                                    $employeeId,
                                    $username,
                                    $role,
                                    $hashedPassword,
                                    $userId
                                );

                            } else {

                                // KEEP EXISTING PASSWORD
                                $update = $conn->prepare("
                                    UPDATE users
                                    SET employee_id = ?,
                                        username = ?,
                                        role = ?
                                    WHERE id = ?
                                ");

                                $update->bind_param(
                                    "issi",
                                    $employeeId,
                                    $username,
                                    $role,
                                    $userId
                                );
                            }

                            if ($update->execute()) {

                                $update->close();

                                header("Location: index.php?updated=1");
                                exit;

                            } else {

                                $message = "Unable to update user. Please try again.";

                                $update->close();
                            }
                        }
                    }
                }
            }
        }
    }
}

// =====================================
// LOAD AVAILABLE EMPLOYEES
// =====================================

$employees = [];

$employeeQuery = $conn->prepare("
    SELECT
        e.id,
        e.employee_name,
        e.employee_code,
        e.designation,
        d.department_name
    FROM employees e
    LEFT JOIN departments d
        ON e.department_id = d.id
    LEFT JOIN users u
        ON e.id = u.employee_id
    WHERE u.id IS NULL OR u.id = ?
    ORDER BY e.employee_name ASC
");

$employeeQuery->bind_param("i", $userId);
$employeeQuery->execute();

$employeeResult = $employeeQuery->get_result();

while ($employee = $employeeResult->fetch_assoc()) {
    $employees[] = $employee;
}

$employeeQuery->close();

// DISPLAY CURRENT SELECTED EMPLOYEE CODE
$displayEmployeeCode = "";

foreach ($employees as $employee) {

    if ((int)$employee["id"] === $employeeId) {

        $displayEmployeeCode = $employee["employee_code"];
        $username = $employee["employee_code"];

        break;
    }
}

$conn->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit User | State Life FileTrack</title>

    <link rel="stylesheet"
          href="../../assets/css/style.css">

    <link rel="stylesheet"
          href="../../assets/css/users.css">

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=10">

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/user_edit.css?v=11">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="edit-user-page">

    <div class="edit-user-container">

        <?php
        $activePage = "users";
        require_once __DIR__ . "/../../includes/header.php";
        ?>

        <!-- PAGE HEADER -->

        <div class="edit-user-header">

            <div>

                <h1>
                    <i class="fas fa-user-edit"></i>
                    Edit User
                </h1>

                <p>
                    Update user account information and permissions.
                </p>

            </div>

        </div>

        <!-- MAIN CARD -->

        <div class="edit-user-card">

            <h2>User Account Information</h2>

            <p class="edit-description">
                Update the information below and save your changes.
            </p>

            <!-- ERROR MESSAGE -->

            <?php if ($message !== ""): ?>

                <div class="edit-message error">

                    <i class="fas fa-exclamation-circle"></i>

                    <?= e($message) ?>

                </div>

            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <div class="edit-form-grid">

                    <!-- BASIC INFORMATION -->

                    <div class="edit-section-title">

                        <i class="fas fa-user"></i>
                        Basic Information

                    </div>

                    <!-- USER ID -->

                    <div class="edit-form-group">

                        <label>User ID</label>

                        <input
                            type="text"
                            value="#<?= (int)$user["id"] ?>"
                            readonly
                        >

                    </div>

                    <!-- USERNAME -->

                    <div class="edit-form-group">

                        <label>Username *</label>

                        <input
                            type="text"
                            id="username"
                            value="<?= e($username) ?>"
                            readonly
                        >

                        <small>
                            Username is automatically the Employee ID.
                        </small>

                    </div>

                    <!-- EMPLOYEE -->

                    <div class="edit-form-group full-width">

                        <label>Assign Employee *</label>

                        <select
                            name="employee_id"
                            id="employee_id"
                            required
                        >

                            <option value="">
                                Select Employee
                            </option>

                            <?php foreach ($employees as $employee): ?>

                                <option
                                    value="<?= (int)$employee["id"] ?>"
                                    data-code="<?= e($employee["employee_code"]) ?>"
                                    <?= ((int)$employee["id"] === $employeeId) ? "selected" : "" ?>
                                >

                                    <?= e($employee["employee_name"]) ?>

                                    (<?= e($employee["employee_code"]) ?>)

                                    -
                                    <?= e($employee["department_name"] ?? "No Department") ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <small>
                            Select an employee. Each employee can have only one user account.
                        </small>

                    </div>

                    <!-- EMPLOYEE ID DISPLAY -->

                    <div class="edit-form-group full-width">

                        <label>Employee ID</label>

                        <input
                            type="text"
                            id="employee_code_display"
                            value="<?= e($displayEmployeeCode) ?>"
                            placeholder="Employee ID will appear here"
                            readonly
                        >

                    </div>

                    <!-- ACCOUNT PERMISSIONS -->

                    <div class="edit-section-title">

                        <i class="fas fa-shield-alt"></i>
                        Account Permissions

                    </div>

                    <!-- ROLE -->

                    <div class="edit-form-group full-width">

                        <label>User Role *</label>

                        <?php if ($isEditingSelf): ?>

                            <input
                                type="text"
                                value="Admin"
                                readonly
                            >

                            <input
                                type="hidden"
                                name="role"
                                value="admin"
                            >

                            <small>
                                You cannot change your own Admin role.
                            </small>

                        <?php else: ?>

                            <select name="role" required>

                                <option
                                    value="admin"
                                    <?= $role === "admin" ? "selected" : "" ?>
                                >
                                    Admin
                                </option>

                                <option
                                    value="department_user"
                                    <?= $role === "department_user" ? "selected" : "" ?>
                                >
                                    Department User
                                </option>

                            </select>

                        <?php endif; ?>

                    </div>

                    <!-- PASSWORD SECTION -->

                    <div class="edit-section-title">

                        <i class="fas fa-lock"></i>
                        Password Management

                    </div>

                    <!-- NEW PASSWORD -->

                    <div class="edit-form-group">

                        <label>New Password</label>

                        <input
                            type="password"
                            name="password"
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Enter new password"
                        >

                        <small>
                            Leave empty to keep the existing password.
                        </small>

                    </div>

                    <!-- CONFIRM PASSWORD -->

                    <div class="edit-form-group">

                        <label>Confirm New Password</label>

                        <input
                            type="password"
                            name="confirm_password"
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Confirm new password"
                        >

                    </div>

                </div>

                <!-- FORM ACTIONS -->

                <div class="edit-form-actions">

                    <a href="index.php" class="edit-cancel-btn">
                        Cancel
                    </a>

                    <button type="submit" class="edit-save-btn">

                        <i class="fas fa-save"></i>
                        Update User

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script>

// =====================================
// EMPLOYEE ID = USERNAME
// =====================================

const employeeSelect = document.getElementById("employee_id");

const employeeCodeDisplay =
    document.getElementById("employee_code_display");

const usernameInput = document.getElementById("username");

function updateEmployeeDetails() {

    const selectedOption =
        employeeSelect.options[employeeSelect.selectedIndex];

    if (selectedOption && selectedOption.dataset.code) {

        const employeeCode = selectedOption.dataset.code;

        employeeCodeDisplay.value = employeeCode;

        usernameInput.value = employeeCode;

    } else {

        employeeCodeDisplay.value = "";

        usernameInput.value = "";

    }
}

employeeSelect.addEventListener("change", updateEmployeeDetails);

updateEmployeeDetails();

</script>

</body>
</html>
