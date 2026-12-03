<?php
require 'config.php';
clear_remember_token($pdo, 'user');
clear_remember_token($pdo, 'admin');
session_unset();
session_destroy();
header("Location: login.php");
exit;
?>