<?php
// Kada open ng site root, laging sa Login page pupunta
require_once __DIR__ . '/inc/auth.php';
if (user()) {
    $_SESSION = [];
    session_destroy();
}
redirect('login.php');
