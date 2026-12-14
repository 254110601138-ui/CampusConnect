<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/csrf.php";

// Logout changes session state, so it must be a POST with a valid CSRF token.
// GET requests and invalid tokens are rejected WITHOUT destroying the session.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../index.php");
    exit;
}

if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
    header("Location: ../index.php");
    exit;
}

$_SESSION = [];

session_destroy();

// Destroy the session cookie as well
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

header("Location: ../login.php");
exit;
