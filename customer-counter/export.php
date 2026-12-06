<?php
require __DIR__ . '/common.php';
require_user(true);
require __DIR__ . '/config.php';

[$from, $to] = report_range();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="traffic_' . $from . '_to_' . $to . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['Record ID', 'Type', 'Sensor Sequence', 'Date and Time', 'Device']);

$type = $_GET['type'] ?? '';
$filtered = in_array($type, ['ENTRY', 'EXIT'], true);
$condition = $filtered ? ' AND r.event_type = ?' : '';
$stmt = $conn->prepare(
    "SELECT r.record_id, r.event_type, r.sensor_sequence, r.recorded_at, d.device_name
     FROM traffic_records r
     JOIN devices d ON d.device_id = r.device_id
     WHERE r.recorded_at >= ? AND r.recorded_at < DATE_ADD(?, INTERVAL 1 DAY) $condition
     ORDER BY r.recorded_at ASC"
);
if ($filtered) $stmt->bind_param('sss', $from, $to, $type);
else $stmt->bind_param('ss', $from, $to);
$stmt->execute();
foreach ($stmt->get_result() as $row) {
    fputcsv($out, [$row['record_id'], $row['event_type'], $row['sensor_sequence'],
                   $row['recorded_at'], $row['device_name']]);
}
fclose($out);