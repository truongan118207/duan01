<?php
require_once '../config.php';
unset($_SESSION['admin_logged_in']);
unset($_SESSION['admin_username']);
header('Location: login.php');
exit;
?>
