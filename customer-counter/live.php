<?php
require __DIR__ . '/common.php';
require_user();
session_write_close();
require __DIR__ . '/config.php';
header('Content-Type: application/json');
$result = $conn->query("SELECT reported_mode, mode_seen, alarm_armed,
    TIMESTAMPDIFF(SECOND,mode_seen,NOW()) AS age,
    GREATEST(0,TIMESTAMPDIFF(SECOND,NOW(),exit_until)) AS remaining,
    motion_token, motion_seen, TIMESTAMPDIFF(SECOND,motion_seen,NOW()) AS motion_age
    FROM devices ORDER BY device_id LIMIT 1");
echo json_encode($result->fetch_assoc());
