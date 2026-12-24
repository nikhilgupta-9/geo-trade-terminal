<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/asset.php';

/**
 * Global Trade Terminal: home page.
 * Global risk feed, winners and losers, the UP 2027 outlook and published
 * reports. The duty calculator lives at /app/ (React, see web/).
 */

$dbError = null;

try {
    require_once __DIR__ . '/config/database.php';
    db(); // connects and auto-runs pending migrations via includes/migrate.php
} catch (Throwable $e) {
    $dbError = $e->getMessage();
    error_log('index: ' . $dbError);
}
?>
<!doctype html>
<html lang="en-IN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Global Trade Terminal: trade risk and customs duty for Indian importers</title>
  <meta name="description" content="How global events and duty changes hit Indian importers and exporters: risk briefs by region, affected sectors, and a free customs duty calculator for every HS code.">
  <script>
    // Set the theme before the page paints, so there is no flash.
    (function () {
      var t = localStorage.getItem('gtt-theme');
      if (t !== 'light' && t !== 'dark') t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
      document.documentElement.dataset.theme = t;
    })();
  </script>
  <link rel="stylesheet" href="<?= htmlspecialchars(asset_url('assets/css/terminal.css')) ?>">
</head>
<body>

  <header class="gt-topbar">
    <a class="gt-topbar__brand" href="./">
      <span class="gt-mark">GTT</span>
      <span>Global Trade Terminal</span>
    </a>
    <div class="gt-topbar__nav">
      <a href="admin/login.php" class="gt-hide-sm">Admin</a>
      <button type="button" class="gt-icon-btn" id="theme-toggle" aria-label="Switch light or dark mode">◐</button>
    </div>
  </header>

  <nav class="gt-nav" aria-label="Sections">
    <button type="button" class="gt-nav__item is-active" data-tab-btn="f1" onclick="switchTab('f1')">Global risk</button>
    <button type="button" class="gt-nav__item" data-tab-btn="f2" onclick="switchTab('f2')">Winners &amp; losers</button>
    <button type="button" class="gt-nav__item" data-tab-btn="f3" onclick="switchTab('f3')">UP 2027 outlook</button>
    <button type="button" class="gt-nav__item" data-tab-btn="f4" onclick="switchTab('f4')">Reports</button>
    <a class="gt-nav__item gt-nav__item--cta" href="app/">Duty calculator →</a>
  </nav>

  <?php if ($dbError): ?>
    <div class="gt-page gt-page--wide" style="padding-bottom:0">
      <div class="gt-alert gt-alert--error" role="alert">
        The data could not be loaded right now. Please try again in a few minutes.
      </div>
    </div>
  <?php endif; ?>

  <main class="gt-page gt-page--wide" id="main">

    <!-- ============================================ Global risk -->
    <section data-tab-panel="f1">
      <div class="gt-feature">
        <div>
          <h2 class="gt-feature__title">Customs duty calculator</h2>
          <p class="gt-feature__text">Landed cost in rupees for any HS code: BCD, Social Welfare Surcharge, AIDC and IGST, worked out on your shipment.</p>
        </div>
        <a class="gt-btn gt-btn--primary" href="app/">Open the calculator</a>
      </div>

      <div class="gt-toolbar">
        <div class="gt-chips" role="group" aria-label="Filter by type">
          <button type="button" class="gt-chip is-active" data-cat-filter="ALL" onclick="setCategoryFilter('ALL')">All</button>
          <button type="button" class="gt-chip" data-cat-filter="war_conflict" onclick="setCategoryFilter('war_conflict')">War &amp; conflict</button>
          <button type="button" class="gt-chip" data-cat-filter="sanctions_peace_deal" onclick="setCategoryFilter('sanctions_peace_deal')">Sanctions &amp; deals</button>
          <button type="button" class="gt-chip" data-cat-filter="trade_policy" onclick="setCategoryFilter('trade_policy')">Trade policy</button>
          <button type="button" class="gt-chip" data-cat-filter="leadership_change" onclick="setCategoryFilter('leadership_change')">Leadership</button>
          <button type="button" class="gt-chip" data-cat-filter="election" onclick="setCategoryFilter('election')">Elections</button>
          <button type="button" class="gt-chip" data-cat-filter="market_shock" onclick="setCategoryFilter('market_shock')">Market shocks</button>
          <button type="button" class="gt-chip" data-cat-filter="regulation_law" onclick="setCategoryFilter('regulation_law')">Regulation</button>
          <button type="button" class="gt-chip" data-cat-filter="resource_discovery" onclick="setCategoryFilter('resource_discovery')">Minerals</button>
        </div>
        <label class="gt-search">
          <span class="hidden">Search events</span>
          <input type="search" class="gt-input" oninput="filterCrisisSearch(this.value)" placeholder="Search events, countries, goods">
        </label>
      </div>

      <div class="gt-split">
        <div>
          <div class="gt-section-head">
            <h2>Latest events</h2>
            <span id="feed-loading-badge" class="gt-faint hidden">Loading…</span>
          </div>
          <ul id="crisis-list" class="gt-story-list" aria-live="polite">
            <li class="gt-loading">Loading events…</li>
          </ul>
        </div>
        <article id="crisis-detail-pane" aria-live="polite"></article>
      </div>
    </section>

    <!-- ============================================ Winners and losers -->
    <section data-tab-panel="f2" class="hidden">
      <header class="gt-page__header">
        <h1 class="gt-page__title">Winners &amp; losers</h1>
        <p class="gt-page__subtitle" id="matrix-event-title">Pick an event under Global risk to see which companies it helps or hurts.</p>
      </header>
      <div class="gt-cols-2">
        <div>
          <div class="gt-section-head"><h2 style="color:var(--gt-down)">Likely to gain</h2></div>
          <div id="matrix-gainers"></div>
        </div>
        <div>
          <div class="gt-section-head"><h2 style="color:var(--gt-up)">Likely to lose, or to watch</h2></div>
          <div id="matrix-losers"></div>
        </div>
      </div>
    </section>

    <!-- ============================================ UP 2027 -->
    <section data-tab-panel="f3" class="hidden">
      <header class="gt-page__header">
        <h1 class="gt-page__title">UP 2027 election outlook</h1>
        <p class="gt-page__subtitle">Uttar Pradesh is about 8.4% of India's GDP and holds the country's largest expressway and industrial corridor projects. Two scenarios for the February 2027 assembly election, and which sectors each one favours.</p>
      </header>

      <div id="predictive-scenarios-container"></div>

      <div class="gt-block">
        <div class="gt-section-head"><h2>Sectors to follow</h2></div>
        <div class="gt-cols-3">
          <div class="gt-card">
            <span class="gt-badge gt-badge--gainer">Continuity · 65%</span>
            <h3 class="gt-scenario__name">Cement and EPC infrastructure</h3>
            <p class="gt-scenario__text">Ganga Expressway and Jewar airport work keeps cement and EPC order books full if current policy continues.</p>
          </div>
          <div class="gt-card">
            <span class="gt-badge gt-badge--mixed">Rural shift · 35%</span>
            <h3 class="gt-scenario__name">Rural consumer goods</h3>
            <p class="gt-scenario__text">Farm support and direct transfers would lift rural demand for consumer staples and tractors.</p>
          </div>
          <div class="gt-card">
            <span class="gt-badge gt-badge--watch">Watch</span>
            <h3 class="gt-scenario__name">Power and sugar</h3>
            <p class="gt-scenario__text">Exposed to state cane price revisions and farm power subsidies in the run-up to polling.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- ============================================ Reports -->
    <section data-tab-panel="f4" class="hidden">
      <header class="gt-page__header">
        <h1 class="gt-page__title">Reports</h1>
        <p class="gt-page__subtitle">Every published brief, newest first.</p>
      </header>
      <div id="dossiers-list"></div>
    </section>

  </main>

  <footer class="gt-footer">
    <div class="gt-footer__inner">
      <span>Global Trade Terminal. Analysis for information only, not investment advice.</span>
      <span><a href="app/">Duty calculator</a> · <a href="admin/login.php">Admin</a></span>
    </div>
  </footer>

  <div id="drawer-backdrop" class="gt-drawer-backdrop hidden" onclick="closeCompanyDrawer()"></div>
  <aside id="company-profile-drawer" class="gt-drawer" aria-label="Company profile" aria-hidden="true">
    <div id="company-drawer-content"></div>
  </aside>

  <script src="<?= htmlspecialchars(asset_url('assets/js/terminal-app.js')) ?>"></script>
</body>
</html>
