<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/asset.php';

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_admin(false);
$csrfToken = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Review Report — Global Trade Terminal Admin</title>
<script src="<?= htmlspecialchars(asset_url('/assets/js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(asset_url('/assets/css/terminal.css')) ?>">
<meta name="csrf-token" content="<?= h($csrfToken) ?>">
</head>
<body>
  <header class="gt-topbar">
    <a class="gt-topbar__brand" href="/"><span class="gt-mark">GTT</span><span>Global Trade Terminal · Admin</span></a>
    <div class="gt-topbar__nav">
      <a href="/" target="_blank">View public site</a>
      <a href="/admin/logout.php">Sign out</a>
      <button type="button" class="gt-icon-btn" id="theme-toggle" aria-label="Switch light or dark mode">◐</button>
    </div>
  </header>

  <div class="gt-page">
    <div id="gt-admin-report-detail"><div class="gt-loading">Loading…</div></div>
  </div>

  <script src="<?= htmlspecialchars(asset_url('/assets/js/admin.js')) ?>"></script>
</body>
</html>
