
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

// Only Admin can access User Management
if (
    !isset($_SESSION["role"]) ||
    strtolower($_SESSION["role"]) !== "admin"
) {
    http_response_code(403);
    exit("Access denied. Admin permission required.");
}

// HTML escape function
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$message = "";
$users = [];

$totalUsers = 0;
$adminCount = 0;
$departmentUserCount = 0;

// Fetch users with employee and department information
$sql = "
    SELECT
        u.id,
        u.employee_id,
        u.username,
        u.role,
        u.created_at,
        e.employee_name,
        e.employee_code,
        e.designation,
        d.department_name
    FROM users u
    LEFT JOIN employees e
        ON u.employee_id = e.id
    LEFT JOIN departments d
        ON e.department_id = d.id
    ORDER BY u.id DESC
";

$result = $conn->query($sql);

if ($result) {

    while ($row = $result->fetch_assoc()) {

        $users[] = $row;

        $totalUsers++;

        if (strtolower($row["role"]) === "admin") {
            $adminCount++;
        } else {
            $departmentUserCount++;
        }
    }

} else {

    $message = "Unable to load users. Please check the database.";

}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>User Management | State Life FileTrack</title>

    <link rel="stylesheet"
          href="/digital_file_tracking_system/assets/includes/header.css?v=36">

    <link rel="stylesheet"
      href="/digital_file_tracking_system/assets/css/user_index.css?v=4">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="users-page">

<div class="users-container">

    <?php
    $activePage = "departments";
    require_once __DIR__ . "/../../includes/header.php";
    ?>

    <!-- PAGE HEADER -->
    <header class="users-header">

        <div class="users-header-left">

            <div>
                <h1>User Management</h1>

                <p>
                    Manage employee accounts, Employee IDs and system access.
                </p>
            </div>

        </div>

    </header>


    <!-- STATISTICS -->
    <section class="users-stats">

        <div class="user-stat-card total-users">

            <div class="user-stat-top">
                <span>Total Users</span>
                <i class="fas fa-users"></i>
            </div>

            <h2><?= $totalUsers ?></h2>

            <p>Registered system accounts</p>

        </div>


        <div class="user-stat-card admin-users">

            <div class="user-stat-top">
                <span>Administrators</span>
                <i class="fas fa-user-shield"></i>
            </div>

            <h2><?= $adminCount ?></h2>

            <p>Users with admin access</p>

        </div>


        <div class="user-stat-card department-users">

            <div class="user-stat-top">
                <span>Department Users</span>
                <i class="fas fa-user-tie"></i>
            </div>

            <h2><?= $departmentUserCount ?></h2>

            <p>Employee system accounts</p>

        </div>

    </section>


    <!-- USER TABLE CARD -->
    <section class="users-card">

        <div class="users-card-header">

            <div>
                <h2>All System Users</h2>

                <p>
                    View employee login IDs, account roles and access.
                </p>
            </div>

            <a href="add.php" class="add-user-btn">

                <i class="fas fa-plus"></i>
                Add New User

            </a>

        </div>


        <!-- SEARCH TOOLBAR -->
        <div class="users-toolbar">

            <div class="users-search">

                <i class="fas fa-search"></i>

                <input
                    type="search"
                    id="userSearch"
                    placeholder="Search Employee ID, name or department..."
                    autocomplete="off"
                >

            </div>

            <span class="users-count">
                <?= $totalUsers ?> Accounts
            </span>

        </div>


        <!-- ERROR MESSAGE -->
        <?php if ($message !== ""): ?>

            <div class="users-error">
                <?= e($message) ?>
            </div>

        <?php endif; ?>


        <!-- USERS TABLE -->
        <div class="users-table-wrapper">

            <table class="users-table">

                <thead>

                    <tr>
                        <th>User ID</th>
                        <th>Username / Employee ID</th>
                        <th>Employee Name</th>
                        <th>Department</th>
                        <th>Designation</th>
                        <th>Role</th>
                        <th>Created Date</th>
                        <th>Action</th>
                    </tr>

                </thead>


                <tbody id="usersTableBody">

                <?php if (count($users) > 0): ?>

                    <?php foreach ($users as $user): ?>

                        <?php
                        $employeeCode = $user["employee_code"]
                            ?: $user["username"];
                        ?>

                        <tr class="user-row">

                            <!-- USER ID -->
                            <td>

                                <span class="user-id">
                                    #<?= (int)$user["id"] ?>
                                </span>

                            </td>


                            <!-- USERNAME / EMPLOYEE ID -->
                            <td>

                                <div class="username-cell">

                                    <div class="user-avatar">

                                        <?= e(
                                            strtoupper(
                                                substr(
                                                    $employeeCode,
                                                    0,
                                                    1
                                                )
                                            )
                                        ) ?>

                                    </div>

                                    <div>

                                        <strong>
                                            <?= e($employeeCode) ?>
                                        </strong>

                                        <small class="employee-code">
                                            Login Username
                                        </small>

                                    </div>

                                </div>

                            </td>


                            <!-- EMPLOYEE NAME -->
                            <td>

                                <?php if (!empty($user["employee_name"])): ?>

                                    <strong>
                                        <?= e($user["employee_name"]) ?>
                                    </strong>

                                <?php else: ?>

                                    <span class="not-assigned">
                                        Not Assigned
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- DEPARTMENT -->
                            <td>

                                <?= e(
                                    $user["department_name"]
                                    ?: "Not Assigned"
                                ) ?>

                            </td>


                            <!-- DESIGNATION -->
                            <td>

                                <?= e(
                                    $user["designation"]
                                    ?: "Not Assigned"
                                ) ?>

                            </td>


                            <!-- ROLE -->
                            <td>

                                <?php if (
                                    strtolower($user["role"]) === "admin"
                                ): ?>

                                    <span class="role-badge admin-role">

                                        <i class="fas fa-shield-alt"></i>
                                        Admin

                                    </span>

                                <?php else: ?>

                                    <span class="role-badge department-role">

                                        <i class="fas fa-user"></i>
                                        Department User

                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- CREATED DATE -->
                            <td>

                                <?= !empty($user["created_at"])
                                    ? e(date(
                                        "d M Y",
                                        strtotime($user["created_at"])
                                    ))
                                    : "Not Available"
                                ?>

                            </td>


                            <!-- ACTION -->
                            <td>

                                <a
                                    href="edit.php?id=<?= (int)$user['id'] ?>"
                                    class="edit-user-btn"
                                >

                                    <i class="fas fa-edit"></i>
                                    Edit

                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="8" class="empty-users">
                            No users found.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>


            <div id="noSearchResults" class="no-search-results">
                No matching users found.
            </div>

        </div>

    </section>


    <!-- FOOTER -->
    <footer class="users-footer">

        Digital File Tracking System

        <span>| State Life User Management</span>

    </footer>

</div>


<!-- SEARCH SCRIPT -->
<script>

const userSearch = document.getElementById("userSearch");

const userRows = document.querySelectorAll(".user-row");

const noSearchResults = document.getElementById("noSearchResults");

userSearch.addEventListener("input", function () {

    const searchValue = this.value.toLowerCase().trim();

    let visibleCount = 0;

    userRows.forEach(function (row) {

        const rowText = row.innerText.toLowerCase();

        if (rowText.includes(searchValue)) {

            row.style.display = "";
            visibleCount++;

        } else {

            row.style.display = "none";

        }

    });

    noSearchResults.style.display =
        visibleCount === 0 ? "block" : "none";

});

</script>

</body>
</html>
