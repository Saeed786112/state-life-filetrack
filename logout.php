
<?php
session_start();

$_SESSION = [];

session_destroy();

header("Location: /digital_file_tracking_system/login.php");
exit;
?>
