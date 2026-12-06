<?php
$pages = ['dashboard.php' => 'Overview', 'records.php' => 'Traffic records', 'alarm-records.php' => 'Alarm records'];
if ($_SESSION['role'] === 'admin') $pages['users.php'] = 'Accounts';
?>
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <a class="brand" href="dashboard.php">Customer Counter</a>
  <nav aria-label="Main navigation">
    <?php foreach ($pages as $url => $label): ?>
      <a href="<?= $url ?>" <?= basename($_SERVER['SCRIPT_NAME']) === $url ? 'aria-current="page"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="userbox"><?= htmlspecialchars($_SESSION['full_name']) ?> · <a href="logout.php">Sign out</a></div>
</header>
