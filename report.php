<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/asset.php';

/**
 * Public report detail page — rendered client-side against /ajax/report.php?id=
 */
try {
    require_once __DIR__ . '/config/database.php';
    db();
} catch (Throwable $e) {
    // Handled client-side if database credentials not configured
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Report | Global Trade Terminal</title>
<script src="<?= htmlspecialchars(asset_url('assets/js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(asset_url('assets/css/terminal.css')) ?>">
</head>
<body>
  <header class="gt-topbar">
    <a class="gt-topbar__brand" href="./"><span class="gt-mark">GTT</span><span>Global Trade Terminal</span></a>
    <div class="gt-topbar__nav">
      <a href="./">All events</a>
      <a href="app/" class="gt-hide-sm">Duty calculator</a>
      <button type="button" class="gt-icon-btn" id="theme-toggle" aria-label="Switch light or dark mode">◐</button>
    </div>
  </header>

  <div class="gt-page gt-page--wide">
    <div id="gt-report-detail"><div class="gt-loading">Loading the report…</div></div>
  </div>

  <script src="<?= htmlspecialchars(asset_url('assets/js/public.js')) ?>"></script>
</body>
</html>
