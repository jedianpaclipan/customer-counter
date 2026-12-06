<?php
session_start();
header('Cache-Control: no-store');
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

function require_user($admin = false) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
    if ($admin && $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        exit('Admin access required.');
    }
}

function csrf_field() {
    echo '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function check_csrf() {
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        exit('Please reload the form and try again.');
    }
}

function report_date($value) {
    $date = is_string($value) ? DateTime::createFromFormat('!Y-m-d', $value) : false;
    return $date && $date->format('Y-m-d') === $value ? $value : date('Y-m-d');
}

function report_range() {
    $from = report_date($_GET['from'] ?? null);
    $to = report_date($_GET['to'] ?? null);
    return $from > $to ? [$to, $from] : [$from, $to];
}
