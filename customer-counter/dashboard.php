<?php
require __DIR__ . '/common.php';
require_user();
require __DIR__ . '/config.php';

// Which date to show (default: today)
$date = report_date($_GET['date'] ?? null);

// Aggregate once for the selected Manila reporting day.
$hourly = ['ENTRY' => array_fill(0, 24, 0), 'EXIT' => array_fill(0, 24, 0)];
$stmt = $conn->prepare("SELECT HOUR(recorded_at) AS h, event_type, COUNT(*) AS total
    FROM traffic_records WHERE recorded_at >= ? AND recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
    GROUP BY HOUR(recorded_at), event_type");
$stmt->bind_param('ss', $date, $date);
$stmt->execute();
foreach ($stmt->get_result() as $row) {
    $hourly[$row['event_type']][(int)$row['h']] = (int)$row['total'];
}
$entries = array_sum($hourly['ENTRY']);
$exits = array_sum($hourly['EXIT']);
$active = [];
for ($h = 0; $h < 24; ++$h) {
    if ($hourly['ENTRY'][$h] || $hourly['EXIT'][$h]) $active[] = $h;
}
$peakCount = max($hourly['ENTRY']);
$peak = $peakCount ? array_search($peakCount, $hourly['ENTRY'], true) : null;
$top = max(4, 4 * ceil(max($peakCount, max($hourly['EXIT'])) / 4));
function hour_label($hour) {
    return date('g A', mktime($hour, 0, 0));
}

// Replay saved crossings in order. An exit at zero leaves the store empty.
$traffic = $conn->query("WITH running AS (
    SELECT record_id, recorded_at, event_type,
           SUM(IF(event_type='ENTRY',1,-1)) OVER (ORDER BY record_id) AS balance
    FROM traffic_records
), counts AS (
    SELECT record_id, recorded_at, event_type,
           balance - LEAST(0, MIN(balance) OVER (ORDER BY record_id)) AS inside_count
    FROM running
) SELECT * FROM counts ORDER BY record_id DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

// Device status: online if it sent something in the last 5 minutes
$device = $conn->query("SELECT device_name, last_sync, alarm_armed FROM devices ORDER BY device_id LIMIT 1")->fetch_assoc();
$armed = $device && $device['alarm_armed'];

// One entry per recorded arrival. Calendar weeks start on Monday.
$periods = [
    'Day' => 'DATE(recorded_at)',
    'Week' => 'DATE_SUB(DATE(recorded_at), INTERVAL WEEKDAY(recorded_at) DAY)',
    'Month' => "DATE_FORMAT(recorded_at, '%Y-%m-01')"
];
$leaders = [];
foreach ($periods as $kind => $bucket) {
    $leaders[$kind] = $conn->query("SELECT $bucket AS period_start, SUM(event_type='ENTRY') AS arrivals,
        SUM(event_type='EXIT') AS departures
        FROM traffic_records GROUP BY period_start HAVING arrivals > 0 ORDER BY arrivals DESC, period_start DESC LIMIT 1")->fetch_assoc();
}
// End the seven-day alarm history on the selected Manila report date.
$alarmEnd = new DateTimeImmutable($date);
$alarmStart = $alarmEnd->modify('-6 days');
$alarmFrom = $alarmStart->format('Y-m-d');
$alarmDays = [];
for ($day = $alarmStart; $day <= $alarmEnd; $day = $day->modify('+1 day')) {
    $alarmDays[$day->format('Y-m-d')] = 0;
}
$stmt = $conn->prepare("SELECT DATE(created_at) AS day_key, COUNT(*) AS total
    FROM alarm_events WHERE event_type='TRIGGERED'
    AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
    GROUP BY DATE(created_at)");
$stmt->bind_param('ss', $alarmFrom, $date);
$stmt->execute();
foreach ($stmt->get_result() as $row) {
    $alarmDays[$row['day_key']] = (int)$row['total'];
}
$alarmScale = max(1, max($alarmDays));
$online = $device && $device['last_sync']
          && (time() - strtotime($device['last_sync'])) <= 300;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><script defer src="script.js"></script>
  <title>Dashboard - Customer Counter</title>
<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="dashboard-green.css"><link rel="stylesheet" href="reporting.css?v=charts1"></head><body>
<?php include __DIR__ . '/nav.php'; ?>
<main class="wrap" id="main" data-dashboard>
<header class="titlebar"><div><h1>Dashboard</h1><p>Foot traffic overview</p></div>
<form><label>Report date<input type="date" name="date" value="<?= $date ?>"></label><button>View</button></form></header>
<section aria-labelledby="notification-title" class="panel">
<h2 id="notification-title">Alarm notifications</h2>
<div class="report-links"><button type="button" id="desktop-test" disabled>Test desktop notification</button>
<button type="button" id="listen">Enable PIR sound</button></div>
<p id="notification-status" role="status">Waiting for the notification script to load.</p>
</section>
<div id="traffic-summary"><dl class="stats">
<div><dt>Total entries</dt><dd><?= number_format($entries) ?><small>Selected date</small></dd></div>
<div><dt>Total exits</dt><dd><?= number_format($exits) ?><small>Selected date</small></dd></div>
<div><dt>Currently inside</dt><dd><?= number_format((int)($traffic[0]['inside_count'] ?? 0)) ?><small>Latest recorded count</small></dd></div>
<div><dt>Peak hour</dt><dd class="peak-time"><?= $peak === null ? '—' : hour_label($peak).' – '.hour_label($peak+1) ?><small><?= $peakCount ? "$peakCount entries" : 'Waiting for an entry' ?></small></dd></div></dl>
<section class="panel"><h2>Busiest periods</h2><p>All recorded entries · Manila time · most recent period wins a tie.</p>
<dl class="period-list"><?php foreach ($leaders as $kind => $row): ?>
<div><dt>Busiest <?= strtolower($kind) ?></dt><dd><?php if ($row):
    $start = new DateTimeImmutable($row['period_start']);
    $end = $kind === 'Week' ? $start->modify('+6 days') : ($kind === 'Month' ? $start->modify('last day of this month') : $start);
    $label = $kind === 'Month' ? $start->format('F Y') : $start->format('M j, Y');
    if ($kind === 'Week') $label .= ' – ' . $end->format('M j, Y'); ?>
<a href="records.php?from=<?= $start->format('Y-m-d') ?>&amp;to=<?= $end->format('Y-m-d') ?>"><?= $label ?></a>
<?php $scale = max(1, (int)$row['arrivals'], (int)$row['departures']);
foreach (['arrivals'=>'Entries','departures'=>'Exits'] as $key=>$series): ?>
<div class="period-bar"><span><?= $series ?></span><span class="track" aria-hidden="true"><i class="<?= $key ?>" style="width:<?= 100*$row[$key]/$scale ?>%"></i></span><strong><?= number_format($row[$key]) ?></strong></div>
<?php endforeach; ?>
<?php else: ?>Waiting for an entry<?php endif; ?></dd></div><?php endforeach; ?></dl></section>
<section class="panel"><header class="chart-head"><h2>Hourly foot traffic</h2><div class="legend"><span>Entries</span><span>Exits</span></div></header>
<?php if ($active): $hours = range(min($active), max($active)); ?>
<div class="chart-scroll" tabindex="0" aria-label="Hourly chart, scroll horizontally if needed">
<div class="plot" style="min-width:<?= max(260, count($hours)*62) ?>px">
<div class="ticks" aria-hidden="true"><?php for ($tick=4;$tick>=0;--$tick): ?><span><?= $tick*$top/4 ?></span><?php endfor; ?></div>
<div class="bars">
<?php foreach ($hours as $h): ?><div class="group <?= $h === $peak ? 'peak' : '' ?>" aria-label="<?= hour_label($h) ?>: <?= $hourly['ENTRY'][$h] ?> entries, <?= $hourly['EXIT'][$h] ?> exits">
<?php if ($h === $peak): ?><b class="flag">Peak hour</b><?php endif; ?>
<?php foreach (['ENTRY','EXIT'] as $kind): $value = $hourly[$kind][$h]; ?>
<div aria-hidden="true" class="bar <?= $kind ?>" style="height:<?= 100*$value/$top ?>%"><span><?= $value ?></span></div>
<?php endforeach; ?><small><?= hour_label($h) ?></small></div><?php endforeach; ?>
</div></div></div><p class="axis">Hour of day · Manila</p>
<?php else: ?><p class="empty">No crossings recorded on <?= $date ?>.</p><?php endif; ?></section>
<section class="panel"><header class="chart-head"><h2>Latest crossings</h2><a href="records.php?from=<?= $date ?>&amp;to=<?= $date ?>">View day's records →</a></header>
<?php if ($traffic): ?><table><caption>Latest crossings · Manila time</caption><thead><tr><th>Time</th><th>Movement</th><th>Inside after</th></tr></thead><tbody>
<?php foreach ($traffic as $row): ?><tr><td><?= htmlspecialchars($row['recorded_at']) ?></td><td><?= $row['event_type'] === 'ENTRY' ? 'IN' : 'OUT' ?></td><td><?= (int)$row['inside_count'] ?></td></tr><?php endforeach; ?>
</tbody></table><?php else: ?><p>Waiting for the first crossing.</p><?php endif; ?>
</section></div><div class="lower"><aside class="panel"><h2>After-hours alarm</h2><p class="stamp" id="alarm-request"><?= !$device ? 'No device' : ($armed ? 'Arm requested' : 'Disarm requested') ?></p>

<?php if ($device && $_SESSION['role'] === 'admin'): ?><form method="post" action="alarm_toggle.php"><?php csrf_field(); ?>
<input type="hidden" name="state" value="<?= $armed ? 'disarm' : 'arm' ?>"><button><?= $armed ? 'Request disarm' : 'Request arm' ?></button></form><?php endif; ?>
<p><strong id="live-mode" role="status">Waiting for device status…</strong></p>
<p id="motion-time"></p>
<script src="alarm-live.js?v=notification-controls-1" defer></script>
<div id="last-contact"><h2>Doorway device</h2><p><?= htmlspecialchars($device['device_name'] ?? 'No device registered') ?> · <?= $online ? 'Online' : 'Offline' ?></p>
<p>Last contact<br><strong><?= htmlspecialchars($device['last_sync'] ?? 'No heartbeat received') ?></strong></p></div></aside>
<section class="panel" id="alarm-log"><h2>After-hours motion alarms</h2>
<p><?= $alarmStart->format('M j, Y') ?> – <?= $alarmEnd->format('M j, Y') ?> · <?= number_format(array_sum($alarmDays)) ?> triggered</p>
<div class="alarm-week"><?php foreach ($alarmDays as $day => $count): ?>
<div class="alarm-day"><strong><?= number_format($count) ?></strong><span class="alarm-track" aria-hidden="true"><i style="height:<?= 100*$count/$alarmScale ?>%"></i></span>
<time datetime="<?= $day ?>"><?= (new DateTimeImmutable($day))->format('M j') ?></time></div>
<?php endforeach; ?></div>
<a href="alarm-records.php?type=TRIGGERED&amp;from=<?= $alarmFrom ?>&amp;to=<?= $date ?>">View motion alarm records →</a></section></div><p id="refresh-status" role="status">Overview refreshes every 15 seconds.</p></main></body></html>
