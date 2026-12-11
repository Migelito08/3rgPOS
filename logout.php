<?php
require_once __DIR__ . '/inc/auth.php';
if (user()) log_activity('logout', 'Logged out');
$_SESSION = [];
session_destroy();
redirect('login.php');
