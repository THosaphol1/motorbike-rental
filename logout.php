<?php
require_once 'includes/user_auth.php';
session_destroy();
header('Location: index.php');
exit;
?>
