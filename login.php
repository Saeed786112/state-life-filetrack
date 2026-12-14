<?php

// =========================================
// SESSION
// =========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =========================================
// ALREADY LOGGED-IN USER REDIRECT
// =========================================

if (isset($_SESSION["user_id"])) {

    $role = strtolower(
        trim((string)($_SESSION["role"] ?? ""))
    );

    if ($role === "admin") {

        header("Location: /digital_file_tracking_system/dashboard.php");
        exit;

    } elseif ($role === "department_user") {

        header("Location: /digital_file_tracking_system/modules/departments/dashborad.php");
        exit;

    } else {

        session_unset();
        session_destroy();

        header("Location: /digital_file_tracking_system/login.php");
        exit;
    }
}

// =========================================
// CSRF TOKEN
// =========================================

if (empty($_SESSION["login_csrf"])) {

    $_SESSION["login_csrf"] = bin2hex(random_bytes(32));

}

$error = "";

// =========================================
// LOGIN PROCESS
// =========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    // VERIFY CSRF TOKEN

    if (
        !is_string($token) ||
        !isset($_SESSION["login_csrf"]) ||
        !hash_equals($_SESSION["login_csrf"], $token)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } else {

        // =========================================
        // EMPLOYEE ID / USERNAME
        // =========================================

        $loginUsername = trim(
            (string)($_POST["username"] ?? "")
        );

        $loginPassword = (string)($_POST["password"] ?? "");

        if ($loginUsername === "" || $loginPassword === "") {

            $error = "Please enter Employee ID and password.";

        } else {

            require_once __DIR__ . "/config/database.php";

            // =========================================
            // FIND USER BY EMPLOYEE ID OR USERNAME
            // =========================================

            $sql = "
                SELECT
                    u.id,
                    u.username,
                    u.password,
                    u.role
                FROM users u
                LEFT JOIN employees e
                    ON u.employee_id = e.id
                WHERE u.username = ?
                   OR e.employee_code = ?
                LIMIT 1
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {

                $error = "Unable to process login. Please try again.";

            } else {

                $stmt->bind_param(
                    "ss",
                    $loginUsername,
                    $loginUsername
                );

                if ($stmt->execute()) {

                    $stmt->bind_result(
                        $dbId,
                        $dbUsername,
                        $dbPassword,
                        $dbRole
                    );

                    if ($stmt->fetch()) {

                        // =========================================
                        // VERIFY PASSWORD
                        // =========================================

                        if (
                            !empty($dbPassword) &&
                            password_verify(
                                $loginPassword,
                                $dbPassword
                            )
                        ) {

                            $role = strtolower(
                                trim((string)$dbRole)
                            );

                            // =========================================
                            // CHECK USER ROLE
                            // =========================================

                            if (
                                $role === "admin" ||
                                $role === "department_user"
                            ) {

                                // REGENERATE SESSION ID

                                session_regenerate_id(true);

                                // SAVE SESSION DATA

                                $_SESSION["user_id"] = (int)$dbId;

                                $_SESSION["username"] = $dbUsername;

                                $_SESSION["role"] = $role;

                                // REMOVE CSRF TOKEN

                                unset($_SESSION["login_csrf"]);

                                // CLOSE DATABASE STATEMENT

                                $stmt->close();

                                $conn->close();

                                // SAVE SESSION

                                session_write_close();

                                // =========================================
                                // REDIRECT BY ROLE
                                // =========================================

                                if ($role === "admin") {

                                    // ADMIN DASHBOARD

                                    header(
                                        "Location: /digital_file_tracking_system/dashboard.php"
                                    );

                                    exit;

                                } elseif ($role === "department_user") {

                                    // DEPARTMENT USER DASHBOARD

                                    header(
                                        "Location: /digital_file_tracking_system/modules/departments/dashborad.php"
                                    );

                                    exit;

                                }

                            } else {

                                $error = "This account has an invalid role.";

                            }

                        } else {

                            $error = "Invalid Employee ID or password.";

                        }

                    } else {

                        $error = "Invalid Employee ID or password.";

                    }

                } else {

                    $error = "Unable to process login. Please try again.";

                }

                // CLOSE STATEMENT IF STILL OPEN

                if ($stmt) {
                    $stmt->close();
                }

            }

            // CLOSE DATABASE

            $conn->close();

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login | State Life FileTrack</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/css/login.css?v=13">

</head>

<body>

<div class="login-container">

    <!-- BRAND PANEL -->

    <section class="brand-panel">

        <div class="brand-logo">

            State<span>Life</span>

            <small>FILETRACK MANAGEMENT</small>

        </div>

        <div class="brand-content">

            <h1>
                Digital File
                <span>Management</span>
                System
            </h1>

            <p>
                A centralized platform for digital file registration,
                tracking, departmental workflow and document management.
            </p>

            <div class="features">

                ▤ Centralized File Management<br>
                ⇄ Real-Time File Tracking<br>
                ✓ Secure Document Access

            </div>

        </div>

        <div class="brand-footer">

            State Life FileTrack Management System

        </div>

    </section>

    <!-- LOGIN FORM PANEL -->

    <section class="form-panel">

        <div class="form-heading">

            <div class="welcome">
                WELCOME BACK
            </div>

            <h2>Sign In</h2>

            <p>
                Enter your Employee ID and password to access your dashboard.
            </p>

        </div>

        <!-- ERROR MESSAGE -->

        <?php if ($error !== ""): ?>

            <div class="error">

                <?= htmlspecialchars(
                    $error,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>

            </div>

        <?php endif; ?>

        <!-- LOGIN FORM -->

        <form method="POST"
              action="/digital_file_tracking_system/login.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION["login_csrf"],
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>"
            >

            <!-- EMPLOYEE ID -->

            <div class="form-group">

                <label for="username">
                    Employee ID
                </label>

                <div class="input-wrapper">

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Enter your Employee ID"
                        autocomplete="username"
                        required
                    >

                </div>

            </div>

            <!-- PASSWORD -->

            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <div class="input-wrapper">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="show-password"
                        id="showPassword"
                    >
                        SHOW
                    </button>

                </div>

            </div>

            <!-- FORM OPTIONS -->

            <div class="form-options">

                <label class="remember">

                    <input
                        type="checkbox"
                        name="remember_browser"
                    >

                    Remember this browser

                </label>

                <span>Secure Access</span>

            </div>

            <!-- LOGIN BUTTON -->

            <button type="submit" class="login-btn">

                Sign In to Dashboard →

            </button>

        </form>

        <div class="security-note">

            🔒 Secure user authentication

        </div>

        <div class="form-footer">

            © <?= date("Y") ?> State Life FileTrack<br>

            Digital File Tracking System

        </div>

    </section>

</div>

<!-- SHOW / HIDE PASSWORD -->

<script>

const passwordInput = document.getElementById("password");

const showPassword = document.getElementById("showPassword");

showPassword.addEventListener("click", function () {

    if (passwordInput.type === "password") {

        passwordInput.type = "text";
        showPassword.textContent = "HIDE";

    } else {

        passwordInput.type = "password";
        showPassword.textContent = "SHOW";

    }

});

</script>

</body>
</html>
