<?php
require_once 'includes/lib.php';
if (user()) log_action('LOGOUT', 'User logged out');
$_SESSION = [];
session_destroy();
redirect('index.php');
