<?php
// Run once from the command line after importing schema.sql.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/config.php';
$conn->begin_transaction();
if ($conn->query('SELECT user_id FROM users LIMIT 1')->fetch_assoc()
    || $conn->query('SELECT device_id FROM devices LIMIT 1')->fetch_assoc()) {
    $conn->rollback();
    exit("Existing accounts or devices found. Use your existing credentials.\n");
}
$password = bin2hex(random_bytes(12));
$key = bin2hex(random_bytes(24));
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO users(full_name,username,password_hash,role) VALUES ('Store owner','owner',?,'admin')");
$stmt->bind_param('s', $hash);
$stmt->execute();
$stmt = $conn->prepare("INSERT INTO devices(device_name,api_key) VALUES ('Store doorway',?)");
$stmt->bind_param('s', $key);
$stmt->execute();
$conn->commit();
echo "Username: owner\nPassword: $password\nDevice API key: $key\n";
