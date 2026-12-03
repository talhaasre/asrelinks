<?php
// admin/logout.php
require_once __DIR__ . '/../app/bootstrap.php';
lp_start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    $_SESSION = [];
    session_destroy();
}
redirect(($_GET['next'] ?? '') === 'signup' ? 'signup.php' : 'login.php');
