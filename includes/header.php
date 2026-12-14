
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$headerRole = strtolower(trim((string)($_SESSION["role"] ?? "")));
$headerUsername = $_SESSION["username"] ?? "Admin";
$headerAvatar = strtoupper(substr($headerUsername, 0, 1));

$activePage = $activePage ?? "";

$baseUrl = "/digital_file_tracking_system";

// Role-based dashboard URL
$dashboardUrl = ($headerRole === "department_user")
    ? $baseUrl . "/modules/departments/dashborad.php"
    : $baseUrl . "/dashboard.php";

?>

<header class="ft-navbar">

    <!-- BRAND -->
    <a class="ft-brand" href="<?= $dashboardUrl ?>">
        <span class="ft-brand-mark">SL</span>

        <span class="ft-brand-name">
            StateLife
            <small>FILETRACK</small>
        </span>
    </a>

    <!-- NAVIGATION -->
    <nav class="ft-main-nav" aria-label="Main navigation">

        <!-- DASHBOARD -->
        <a class="<?= $activePage === 'dashboard' ? 'active' : '' ?>"
           href="<?= $dashboardUrl ?>">
            Dashboard
        </a>

        <!-- FILE TRACKING DROPDOWN -->
        <details class="ft-dropdown">

            <summary class="ft-dropdown-trigger">
                <span>File Tracking System</span>
                <span class="ft-dropdown-arrow">▼</span>
            </summary>

            <div class="ft-dropdown-menu">

                <a href="<?= $baseUrl ?>/modules/tracking/file_Actions.php">
                    <span>▤</span> File Actions
                </a>

                <a href="<?= $baseUrl ?>/modules/tracking/index.php">
                    <span>➤</span> Transfer File
                </a>

                <a href="<?= $baseUrl ?>/modules/tracking/received.php">
                    <span>▣</span> Received Files
                </a>

                <a href="<?= $baseUrl ?>/modules/tracking/timeline.php">
                    <span>◷</span> Tracking Timeline
                </a>

            </div>

        </details>

        <!-- ADMIN ONLY: DEPARTMENTS DROPDOWN -->
        <?php if ($headerRole === "admin"): ?>

            <details class="ft-dropdown">

                <summary class="ft-dropdown-trigger">
                    <span>Departments</span>
                    <span class="ft-dropdown-arrow">▼</span>
                </summary>

                <div class="ft-dropdown-menu">

                    <a href="<?= $baseUrl ?>/modules/departments/index.php">
                        <span>▤</span> Department Management
                    </a>

                    <a href="<?= $baseUrl ?>/modules/employees/index.php">
                        <span>♙</span> Employee Management
                    </a>

                </div>

            </details>

        <?php endif; ?>

        <!-- ADMIN ONLY: USER MANAGEMENT -->
        <?php if ($headerRole === "admin"): ?>

            <a class="<?= $activePage === 'users' ? 'active' : '' ?>"
               href="<?= $baseUrl ?>/modules/users/index.php">
                User Management
            </a>

        <?php endif; ?>

        <!-- LOGOUT -->
        <a href="<?= $baseUrl ?>/logout.php"
           class="dashboard-logout-btn">
            <span>⇥</span> Logout
        </a>

    </nav>

    <!-- RIGHT ACTIONS -->
    <div class="ft-nav-actions">

        <button class="ft-icon-button"
                type="button"
                id="themeToggle"
                title="Change theme"
                aria-label="Change theme">
            ☼
        </button>

        <a class="ft-profile"
           href="<?= $baseUrl ?>/modules/employees/index.php">

            <span class="ft-avatar">
                <?= htmlspecialchars($headerAvatar, ENT_QUOTES, "UTF-8") ?>
            </span>

            <span class="ft-profile-copy">

                <strong>
                    <?= htmlspecialchars($headerUsername, ENT_QUOTES, "UTF-8") ?>
                </strong>

                <small>
                    <?= $headerRole === "admin"
                        ? "System Administrator"
                        : "Department User" ?>
                </small>

            </span>

        </a>

    </div>

</header>

<!-- THEME TOGGLE -->
<script>
(function () {

    const toggle = document.getElementById("themeToggle");

    if (!toggle) return;

    const savedTheme = localStorage.getItem("filetrack-theme");

    if (savedTheme === "dark") {
        document.body.classList.add("dark");
        toggle.textContent = "☾";
    }

    toggle.addEventListener("click", function () {

        document.body.classList.toggle("dark");

        const isDark = document.body.classList.contains("dark");

        localStorage.setItem(
            "filetrack-theme",
            isDark ? "dark" : "light"
        );

        toggle.textContent = isDark ? "☾" : "☼";

    });

})();
</script>
