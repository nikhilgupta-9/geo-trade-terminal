/**
 * Global Trade Terminal: home page controller.
 * Global risk feed, event detail, winners and losers, UP 2027 scenarios,
 * reports and the company drawer. Markup uses the gt-* classes in
 * assets/css/terminal.css. The duty calculator is the React app at /app/.
 */

window.terminalState = {
    activeTab: 'f1', // f1 risk, f2 winners & losers, f3 UP 2027, f4 reports
    reports: [],
    selectedReportId: null,
    selectedReport: null,
    filterCategory: 'ALL',
    searchQuery: '',
    predictiveScenario: 'alpha',
};

// Works at the domain root or inside a subfolder.
const BASE_PATH = window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/'));
const apiUrl = (endpoint) => `${BASE_PATH}${endpoint.startsWith('/') ? endpoint : '/' + endpoint}`;

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

const CATEGORY_NAMES = {
    war_conflict: 'War and conflict',
    sanctions_peace_deal: 'Sanctions and deals',
    election: 'Election',
    leadership_change: 'Leadership change',
    regulation_law: 'Regulation',
    civil_unrest: 'Civil unrest',
    market_shock: 'Market shock',
    resource_discovery: 'Minerals and resources',
    trade_policy: 'Trade policy',
};

const STANCE_NAMES = {
    risk_on: 'Risk on',
    risk_off: 'Risk off',
    sector_rotation: 'Sector rotation',
    neutral_uncertain: 'Uncertain',
};

const DIRECTION_NAMES = { gainer: 'Gains', loser: 'Loses', mixed: 'Mixed', watch: 'Watch' };

const formatDate = (s) => {
    if (!s) return '';
    const d = new Date(String(s).replace(' ', 'T'));
    return Number.isNaN(d.getTime()) ? escapeHtml(s) : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

// ------------------------------------------------------------ start-up
async function initTerminal() {
    setupThemeToggle();
    setupKeyboardShortcuts();
    await loadReportsFeed();
}

function setupThemeToggle() {
    const btn = document.getElementById('theme-toggle');
    if (!btn) return;
    btn.addEventListener('click', () => {
        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        localStorage.setItem('gtt-theme', next); // shared with the calculator at /app/
    });
}

// F1-F4 switch sections, F5 opens the calculator. Esc closes the drawer.
function setupKeyboardShortcuts() {
    window.addEventListener('keydown', (e) => {
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
        if (['F1', 'F2', 'F3', 'F4'].includes(e.key)) {
            e.preventDefault();
            switchTab(e.key.toLowerCase());
        } else if (e.key === 'F5' && !e.ctrlKey && !e.metaKey) {
            e.preventDefault();
            window.location.href = 'app/';
        } else if (e.key === 'Escape') {
            closeCompanyDrawer();
        }
    });
}

function switchTab(tabId) {
    window.terminalState.activeTab = tabId;
    document.querySelectorAll('[data-tab-btn]').forEach((btn) => {
        const on = btn.getAttribute('data-tab-btn') === tabId;
        btn.classList.toggle('is-active', on);
        if (on) btn.setAttribute('aria-current', 'page');
        else btn.removeAttribute('aria-current');
    });
    document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-tab-panel') !== tabId);
    });
    window.scrollTo({ top: 0 });
}

// ------------------------------------------------------------ data
async function loadReportsFeed() {
    const list = document.getElementById('crisis-list');
    const badge = document.getElementById('feed-loading-badge');
    try {
        badge?.classList.remove('hidden');
        const res = await fetch(apiUrl('/ajax/reports.php'));
        const data = await res.json();
        if (!res.ok || data.status !== 'ok') {
            throw new Error(data?.error?.message || 'The events could not be loaded.');
        }
        window.terminalState.reports = data.reports || [];
        renderCrisisList();
        renderDossiersList();
        renderPredictiveTab();
        if (window.terminalState.reports.length > 0) {
            await selectReport(window.terminalState.selectedReportId || window.terminalState.reports[0].id, false);
        }
    } catch (err) {
        console.error('Feed error:', err);
        if (list) list.innerHTML = `<li class="gt-alert gt-alert--error">The events could not be loaded. Please try again in a few minutes.</li>`;
    } finally {
        badge?.classList.add('hidden');
    }
}

async function selectReport(reportId, scroll = true) {
    window.terminalState.selectedReportId = reportId;
    renderCrisisList();
    try {
        const res = await fetch(apiUrl(`/ajax/report.php?id=${encodeURIComponent(reportId)}`));
        const data = await res.json();
        if (data.status === 'ok') {
            window.terminalState.selectedReport = data.report;
            renderSelectedCrisisDetails();
            renderWinnersLosersMatrix();
            // On phones the detail sits under the list, so bring it into view.
            if (scroll && window.matchMedia('(max-width: 900px)').matches) {
                document.getElementById('crisis-detail-pane')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
    } catch (err) {
        console.error('Detail fetch error:', err);
    }
}

// ------------------------------------------------------------ risk feed
function severityBadge(sev) {
    const s = (sev || 'high').toLowerCase();
    return `<span class="gt-badge gt-badge--${escapeHtml(s)}">${escapeHtml(s)}</span>`;
}

function stanceBadge(stance) {
    if (!stance) return '';
    return `<span class="gt-badge gt-badge--${escapeHtml(stance)}">${escapeHtml(STANCE_NAMES[stance] || stance)}</span>`;
}

function renderCrisisList() {
    const container = document.getElementById('crisis-list');
    if (!container) return;
    const { reports, filterCategory, searchQuery, selectedReportId } = window.terminalState;

    const q = searchQuery.trim().toLowerCase();
    const filtered = reports.filter((r) => {
        if (filterCategory !== 'ALL' && r.event.category !== filterCategory) return false;
        if (!q) return true;
        return [r.headline, r.event.title, (r.event.countries || []).join(' '), (r.event.resources_affected || []).join(' ')]
            .join(' ')
            .toLowerCase()
            .includes(q);
    });

    if (filtered.length === 0) {
        container.innerHTML = `<li class="gt-empty">No events match this filter.</li>`;
        return;
    }

    container.innerHTML = filtered.map((r) => `
        <li>
            <button type="button" class="gt-story${r.id === selectedReportId ? ' is-active' : ''}" onclick="selectReport(${Number(r.id)})"
                ${r.id === selectedReportId ? 'aria-current="true"' : ''}>
                <div class="gt-story__meta">
                    ${severityBadge(r.event.severity)}
                    <span>${escapeHtml(CATEGORY_NAMES[r.event.category] || r.event.category)}</span>
                    <span>·</span>
                    <span class="gt-num">${formatDate(r.event.event_date)}</span>
                </div>
                <h3 class="gt-story__title">${escapeHtml(r.headline)}</h3>
                <p class="gt-story__sub">${escapeHtml(r.event.title)}</p>
                <div class="gt-story__geo">${escapeHtml((r.event.countries || []).join(' · '))}</div>
            </button>
        </li>
    `).join('');
}

function setCategoryFilter(category) {
    window.terminalState.filterCategory = category;
    document.querySelectorAll('[data-cat-filter]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.getAttribute('data-cat-filter') === category);
    });
    renderCrisisList();
}

function filterCrisisSearch(query) {
    window.terminalState.searchQuery = query;
    renderCrisisList();
}

function renderSelectedCrisisDetails() {
    const r = window.terminalState.selectedReport;
    const container = document.getElementById('crisis-detail-pane');
    if (!container || !r) return;

    const resources = r.event.resources_affected || [];
    const industries = r.industry_impacts || [];

    container.innerHTML = `
        <div class="gt-article__kicker">${escapeHtml(CATEGORY_NAMES[r.event.category] || r.event.category)}</div>
        <h2 class="gt-article__title">${escapeHtml(r.headline)}</h2>
        <p class="gt-article__dek">${escapeHtml(r.event.summary)}</p>
        <div class="gt-article__meta">
            ${escapeHtml((r.event.countries || []).join(', '))}${r.event.event_date ? ` · <span class="gt-num">${formatDate(r.event.event_date)}</span>` : ''}
        </div>

        <div class="gt-market-banner gt-market-banner--${escapeHtml(r.market_stance)}">
            <div class="gt-market-banner__label">Market reading: ${escapeHtml(STANCE_NAMES[r.market_stance] || r.market_stance)}</div>
            <p class="gt-market-banner__summary">${escapeHtml(r.market_summary)}</p>
            ${r.market_flow_note ? `<p class="gt-market-banner__flow"><strong>Where money is moving:</strong> ${escapeHtml(r.market_flow_note)}</p>` : ''}
        </div>

        ${resources.length ? `
        <div class="gt-block">
            <h3 class="gt-block__label">Goods affected</h3>
            <div class="gt-tags">${resources.map((x) => `<span class="gt-tag">${escapeHtml(x)}</span>`).join('')}</div>
        </div>` : ''}

        ${industries.length ? `
        <div class="gt-block">
            <div class="gt-section-head">
                <h3>Sectors hit</h3>
                <button type="button" class="gt-link-btn" onclick="switchTab('f2')">Companies affected →</button>
            </div>
            ${industries.map((ind) => {
                const sev = Math.max(0, Math.min(5, Number(ind.severity) || 0));
                const color = ind.direction === 'gainer' ? 'var(--gt-down)' : ind.direction === 'loser' ? 'var(--gt-up)' : 'var(--gt-warn)';
                return `
                <div class="gt-industry-row">
                    <div class="gt-industry-row__name">
                        ${escapeHtml(ind.industry)}<br>
                        <span class="gt-badge gt-badge--${escapeHtml(ind.direction)}">${escapeHtml(DIRECTION_NAMES[ind.direction] || ind.direction)}</span>
                    </div>
                    <div class="gt-industry-row__severity" style="color:${color}" title="Impact ${sev} of 5" aria-label="Impact ${sev} of 5">
                        ${[1, 2, 3, 4, 5].map((i) => `<span class="gt-severity-dot${i <= sev ? ' filled' : ''}"></span>`).join('')}
                    </div>
                    <div class="gt-industry-row__rationale">${escapeHtml(ind.rationale)}</div>
                </div>`;
            }).join('')}
        </div>` : ''}

        <a href="report.php?id=${Number(r.id)}">Read the full report →</a>
    `;
}

// ------------------------------------------------------------ winners & losers
function renderWinnersLosersMatrix() {
    const r = window.terminalState.selectedReport;
    const gainersEl = document.getElementById('matrix-gainers');
    const losersEl = document.getElementById('matrix-losers');
    const title = document.getElementById('matrix-event-title');
    if (!gainersEl || !losersEl || !r) return;

    if (title) title.innerHTML = `For: <strong>${escapeHtml(r.headline)}</strong>`;

    const companies = r.company_impacts || [];
    const gainers = companies.filter((c) => c.direction === 'gainer');
    const others = companies.filter((c) => c.direction !== 'gainer');

    const card = (c) => {
        const isGainer = c.direction === 'gainer';
        const meta = [c.sector, c.exchange, c.market_cap ? `Market cap ${c.market_cap}` : ''].filter(Boolean).map(escapeHtml).join(' · ');
        return `
        <div class="gt-company-card gt-company-card--${isGainer ? 'gainer' : 'loser'}">
            <div class="gt-company-card__head">
                <span class="gt-company-card__name">${escapeHtml(c.company_name)}</span>
                ${c.ticker ? `<span class="gt-company-card__ticker">${escapeHtml(c.ticker)}</span>` : ''}
                <span class="gt-badge gt-badge--${escapeHtml(c.direction)}">${escapeHtml(DIRECTION_NAMES[c.direction] || c.direction)}</span>
            </div>
            ${meta ? `<div class="gt-company-card__meta">${meta}</div>` : ''}
            <p class="gt-company-card__rationale">${escapeHtml(c.rationale)}</p>
            <div class="gt-company-card__foot">
                <span>${escapeHtml(c.country)}</span>
                <button type="button" class="gt-link-btn" data-company="${escapeHtml(c.company_name)}" onclick="openCompanyDrawer(this.dataset.company)">Company profile</button>
            </div>
        </div>`;
    };

    gainersEl.innerHTML = gainers.length ? gainers.map(card).join('') : `<p class="gt-empty">No companies listed for this event yet.</p>`;
    losersEl.innerHTML = others.length ? others.map(card).join('') : `<p class="gt-empty">No companies listed for this event yet.</p>`;
}

function openCompanyDrawer(companyName) {
    const r = window.terminalState.selectedReport;
    const company = (r?.company_impacts || []).find((c) => c.company_name === companyName);
    const drawer = document.getElementById('company-profile-drawer');
    const content = document.getElementById('company-drawer-content');
    if (!company || !drawer || !content) return;

    const metrics = Object.entries(company.financial_metrics || {});
    const activities = company.recent_activity || [];

    content.innerHTML = `
        <div class="gt-drawer__inner">
            <div class="gt-drawer__head">
                <div>
                    <h2 class="gt-drawer__title">${escapeHtml(company.company_name)}
                        ${company.ticker ? `<span class="gt-company-card__ticker">${escapeHtml(company.ticker)}</span>` : ''}</h2>
                    <div class="gt-muted" style="font-size:13px">
                        ${[company.exchange, company.market_cap ? `Market cap ${company.market_cap}` : '', company.country].filter(Boolean).map(escapeHtml).join(' · ')}
                    </div>
                </div>
                <button type="button" class="gt-icon-btn" onclick="closeCompanyDrawer()" aria-label="Close">✕</button>
            </div>

            ${company.overview ? `<div class="gt-block"><h3 class="gt-block__label">About</h3><p style="margin:0">${escapeHtml(company.overview)}</p></div>` : ''}

            <div class="gt-block">
                <h3 class="gt-block__label">Why it matters for this event</h3>
                <p style="margin:0">${escapeHtml(company.rationale)}</p>
            </div>

            ${company.revenue_exposure_geo ? `<div class="gt-block"><h3 class="gt-block__label">Where its revenue is exposed</h3><p style="margin:0" class="gt-muted">${escapeHtml(company.revenue_exposure_geo)}</p></div>` : ''}

            ${metrics.length ? `
            <div class="gt-block">
                <h3 class="gt-block__label">Key figures</h3>
                <div class="gt-figures">
                    ${metrics.map(([k, v]) => `
                        <div class="gt-figure">
                            <div class="gt-figure__label">${escapeHtml(k.replace(/_/g, ' ').replace(/^\w/, (m) => m.toUpperCase()))}</div>
                            <div class="gt-figure__value">${escapeHtml(String(v))}</div>
                        </div>`).join('')}
                </div>
            </div>` : ''}

            ${activities.length ? `
            <div class="gt-block">
                <h3 class="gt-block__label">Track record</h3>
                ${activities.map((a) => `
                    <div class="gt-activity-item">
                        <span class="gt-activity-item__period">${escapeHtml(a.period)}</span>
                        ${escapeHtml(a.note)}
                    </div>`).join('')}
            </div>` : ''}

            <p class="gt-faint" style="font-size:13px">For information only, not investment advice.</p>
        </div>
    `;

    drawer.classList.add('is-open');
    drawer.setAttribute('aria-hidden', 'false');
    document.getElementById('drawer-backdrop')?.classList.remove('hidden');
}

function closeCompanyDrawer() {
    const drawer = document.getElementById('company-profile-drawer');
    if (!drawer) return;
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    document.getElementById('drawer-backdrop')?.classList.add('hidden');
}

// ------------------------------------------------------------ UP 2027
function renderPredictiveTab() {
    const container = document.getElementById('predictive-scenarios-container');
    if (!container) return;
    const upReport = window.terminalState.reports.find((r) => r.event.timing === 'predictive' || r.headline.includes('UP 2027'));

    const fromDb = upReport?.event?.scenarios;
    const scenarios = (fromDb && fromDb.scenario_alpha && fromDb.scenario_beta) ? fromDb : {
        scenario_alpha: {
            probability: '65%',
            name: 'Industrial continuity and expressway expansion',
            summary: 'The ruling party keeps its majority. Ganga Expressway phase 2, Jewar airport and the UP defence corridor carry on without a break.',
            top_gainers: ['Larsen & Toubro', 'UltraTech Cement', 'PNC Infratech', 'Bharat Electronics'],
            capital_flow: 'Spending stays with infrastructure contractors, cement and urban land development.',
        },
        scenario_beta: {
            probability: '35%',
            name: 'Rural shift and direct subsidies',
            summary: 'An opposition win leads to a review of private infrastructure concessions and moves the state budget towards farm loan waivers, free power and direct transfers.',
            top_gainers: ['Dabur India', 'Mahindra & Mahindra (tractors)', 'ITC', 'UPL'],
            capital_flow: 'Spending moves from big infrastructure projects towards rural consumer goods, tractors and fertilisers.',
        },
    };

    const active = window.terminalState.predictiveScenario;
    const one = (key, sc, label) => `
        <button type="button" class="gt-scenario${active === key ? ' is-active' : ''}" onclick="setScenario('${key}')" aria-pressed="${active === key}">
            <div class="gt-story__meta"><span>${label}</span></div>
            <div class="gt-scenario__prob">${escapeHtml(sc.probability)}</div>
            <h3 class="gt-scenario__name">${escapeHtml(sc.name)}</h3>
            <p class="gt-scenario__text">${escapeHtml(sc.summary)}</p>
            <div class="gt-block__label">Companies most exposed</div>
            <div class="gt-tags" style="margin-bottom:12px">${(sc.top_gainers || []).map((g) => `<span class="gt-tag">${escapeHtml(g)}</span>`).join('')}</div>
            ${sc.capital_flow ? `<p class="gt-scenario__text" style="margin:0">${escapeHtml(sc.capital_flow)}</p>` : ''}
        </button>`;

    container.innerHTML = `
        <div class="gt-cols-2 gt-block">
            ${one('alpha', scenarios.scenario_alpha, 'Scenario A')}
            ${one('beta', scenarios.scenario_beta, 'Scenario B')}
        </div>`;
}

function setScenario(sc) {
    window.terminalState.predictiveScenario = sc;
    renderPredictiveTab();
}

// ------------------------------------------------------------ reports
function renderDossiersList() {
    const container = document.getElementById('dossiers-list');
    if (!container) return;
    const reports = window.terminalState.reports;
    if (!reports.length) {
        container.innerHTML = `<p class="gt-empty">No reports published yet.</p>`;
        return;
    }
    container.innerHTML = `<ul class="gt-story-list">${reports.map((r) => `
        <li>
            <a class="gt-story" href="report.php?id=${Number(r.id)}" style="text-decoration:none">
                <div class="gt-story__meta">
                    <span>${escapeHtml(CATEGORY_NAMES[r.event.category] || r.event.category)}</span>
                    <span>·</span>
                    <span class="gt-num">${formatDate(r.published_at)}</span>
                    ${stanceBadge(r.market_stance)}
                </div>
                <h3 class="gt-story__title">${escapeHtml(r.headline)}</h3>
                <p class="gt-story__sub">${escapeHtml(r.market_summary || r.event.summary)}</p>
            </a>
        </li>`).join('')}</ul>`;
}

document.addEventListener('DOMContentLoaded', initTerminal);
