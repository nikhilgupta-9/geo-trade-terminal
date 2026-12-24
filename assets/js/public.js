/* Global Trade Terminal — public report feed + detail page rendering.
   Vanilla JS, no build step, no framework — fetch() against the ajax/
   JSON endpoints and render into the DOM directly. */

const CATEGORY_LABELS = {
    war_conflict: 'War / Conflict',
    sanctions_peace_deal: 'Sanctions / Peace Deal',
    election: 'Election',
    leadership_change: 'Leadership Change',
    regulation_law: 'Regulation / Law',
    civil_unrest: 'Civil Unrest',
    market_shock: 'Market Shock',
    resource_discovery: 'Resource Discovery',
    trade_policy: 'Trade Policy',
};

const STANCE_LABELS = {
    risk_on: 'Risk-On',
    risk_off: 'Risk-Off',
    sector_rotation: 'Sector Rotation',
    neutral_uncertain: 'Neutral / Uncertain',
};

const DIRECTION_LABELS = { gainer: 'Gainer', loser: 'Loser', mixed: 'Mixed', watch: 'Watch' };

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function fmtDate(value) {
    if (!value) return '';
    const d = new Date(value.replace(' ', 'T'));
    if (isNaN(d.getTime())) return value;
    return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

async function fetchJson(url, opts) {
    const res = await fetch(url, opts);
    const body = await res.json();
    if (!res.ok) throw new Error(body?.error?.message || `Request failed (${res.status})`);
    return body;
}

/* ---------- Feed page ---------- */
async function loadFeed() {
    const container = document.getElementById('gt-feed');
    if (!container) return;

    try {
        const { reports } = await fetchJson('/ajax/reports.php');

        if (reports.length === 0) {
            container.innerHTML = '<div class="gt-empty">No published reports yet.</div>';
            return;
        }

        container.innerHTML = reports.map((r) => `
            <a class="gt-report-card" href="/report.php?id=${r.id}">
                <div class="gt-report-card__meta">
                    <span class="gt-badge">${escapeHtml(CATEGORY_LABELS[r.event.category] || r.event.category)}</span>
                    <span class="gt-badge gt-badge--timing-${r.event.timing}">${r.event.timing}</span>
                    <span class="gt-badge gt-badge--${r.market_stance}">${escapeHtml(STANCE_LABELS[r.market_stance] || r.market_stance)}</span>
                    <span class="gt-report-card__date tabular">${fmtDate(r.published_at)}</span>
                </div>
                <div class="gt-report-card__headline">${escapeHtml(r.headline)}</div>
                <div class="gt-report-card__event">${escapeHtml(r.event.title)} — ${escapeHtml((r.event.countries || []).join(', '))}</div>
            </a>
        `).join('');
    } catch (e) {
        container.innerHTML = `<div class="gt-alert gt-alert--error">Could not load reports: ${escapeHtml(e.message)}</div>`;
    }
}

/* ---------- Detail page ---------- */
function severityDots(severity, directionClass) {
    let dots = '';
    for (let i = 1; i <= 5; i++) {
        dots += `<span class="gt-severity-dot ${i <= severity ? 'filled' : ''}" style="color:var(--gt-${directionClass === 'gainer' ? 'success' : directionClass === 'loser' ? 'critical' : directionClass === 'mixed' ? 'mixed' : 'warning'})"></span>`;
    }
    return dots;
}

async function loadReportDetail() {
    const container = document.getElementById('gt-report-detail');
    if (!container) return;

    const params = new URLSearchParams(window.location.search);
    const id = params.get('id');
    if (!id) {
        container.innerHTML = '<div class="gt-alert gt-alert--error">No report id given.</div>';
        return;
    }

    try {
        const { report: r } = await fetchJson(`/ajax/report.php?id=${encodeURIComponent(id)}`);

        document.title = `${r.headline} — Global Trade Terminal`;

        const industryHtml = r.industry_impacts.map((i) => `
            <div class="gt-industry-row">
                <div class="gt-industry-row__name">${escapeHtml(i.industry)}</div>
                <span class="gt-badge gt-badge--${i.direction}">${escapeHtml(DIRECTION_LABELS[i.direction] || i.direction)}</span>
                <div class="gt-industry-row__severity">${severityDots(i.severity, i.direction)}</div>
                <div class="gt-industry-row__rationale">${escapeHtml(i.rationale)}</div>
            </div>
        `).join('') || '<div class="gt-empty">No industry-level detail yet.</div>';

        const companyHtml = r.company_impacts.map((c) => {
            const metrics = Object.entries(c.financial_metrics || {});
            const isGainer = c.direction === 'gainer';
            return `
            <div class="gt-company-card gt-company-card--${isGainer ? 'gainer' : 'loser'}">
                <div class="gt-company-card__head">
                    <span class="gt-company-card__name">${escapeHtml(c.company_name)}</span>
                    ${c.ticker ? `<span class="gt-company-card__ticker">${escapeHtml(c.ticker)}</span>` : ''}
                    <span class="gt-badge gt-badge--${escapeHtml(c.direction)}">${escapeHtml(DIRECTION_LABELS[c.direction] || c.direction)}</span>
                </div>
                <div class="gt-company-card__meta">${[c.country, c.market_cap ? `Market cap ${c.market_cap}` : ''].filter(Boolean).map(escapeHtml).join(' · ')}</div>
                ${c.overview ? `<p class="gt-company-card__rationale">${escapeHtml(c.overview)}</p>` : ''}
                <p class="gt-company-card__rationale" style="color:var(--gt-text)">${escapeHtml(c.rationale)}</p>
                ${metrics.length ? `<div class="gt-figures" style="margin-top:12px">${metrics.map(([k, v]) => `
                    <div class="gt-figure"><div class="gt-figure__label">${escapeHtml(k.replace(/_/g, ' ').replace(/^\w/, (m) => m.toUpperCase()))}</div><div class="gt-figure__value">${escapeHtml(String(v))}</div></div>`).join('')}</div>` : ''}
                ${(c.recent_activity || []).length ? `<div style="margin-top:12px"><div class="gt-block__label">Track record</div>${c.recent_activity.map((a) => `
                    <div class="gt-activity-item"><span class="gt-activity-item__period">${escapeHtml(a.period)}</span>${escapeHtml(a.note)}</div>`).join('')}</div>` : ''}
            </div>`;
        }).join('') || '<div class="gt-empty">No company detail yet.</div>';

        const resources = r.event.resources_affected || [];
        const sc = r.event.scenarios;
        const scenarioCard = (s, label) => `
            <div class="gt-scenario" style="cursor:default">
                <div class="gt-story__meta"><span>${label}</span></div>
                <div class="gt-scenario__prob">${escapeHtml(s.probability)}</div>
                <h3 class="gt-scenario__name">${escapeHtml(s.name)}</h3>
                <p class="gt-scenario__text">${escapeHtml(s.summary)}</p>
                ${s.capital_flow ? `<p class="gt-scenario__text" style="margin:0">${escapeHtml(s.capital_flow)}</p>` : ''}
            </div>`;
        const scenariosHtml = sc && sc.scenario_alpha && sc.scenario_beta ? `
            <section class="gt-block">
                <div class="gt-section-head"><h2>Scenarios</h2></div>
                <div class="gt-cols-2">${scenarioCard(sc.scenario_alpha, 'Scenario A')}${scenarioCard(sc.scenario_beta, 'Scenario B')}</div>
            </section>` : '';

        container.innerHTML = `
            <a class="gt-back-link" href="./">← All events</a>
            <header class="gt-page__header">
                <div class="gt-article__kicker">${escapeHtml(CATEGORY_LABELS[r.event.category] || r.event.category)}</div>
                <h1 class="gt-page__title">${escapeHtml(r.headline)}</h1>
                <p class="gt-page__subtitle">${escapeHtml(r.event.title)}</p>
                <div class="gt-article__meta" style="margin:10px 0 0">${escapeHtml((r.event.countries || []).join(', '))}${r.published_at ? ` · <span class="tabular">${fmtDate(r.published_at)}</span>` : ''}</div>
            </header>

            <div class="gt-market-banner gt-market-banner--${escapeHtml(r.market_stance)}">
                <div class="gt-market-banner__label">Market reading: ${escapeHtml(STANCE_LABELS[r.market_stance] || r.market_stance)}</div>
                <p class="gt-market-banner__summary">${escapeHtml(r.market_summary)}</p>
                ${r.market_flow_note ? `<p class="gt-market-banner__flow"><strong>Where money is moving:</strong> ${escapeHtml(r.market_flow_note)}</p>` : ''}
            </div>

            ${resources.length ? `<section class="gt-block"><h2 class="gt-block__label">Goods affected</h2><div class="gt-tags">${resources.map((x) => `<span class="gt-tag">${escapeHtml(x)}</span>`).join('')}</div></section>` : ''}

            ${scenariosHtml}

            <section class="gt-block">
                <div class="gt-section-head"><h2>What happened</h2></div>
                <p style="margin:0">${escapeHtml(r.event.summary)}</p>
            </section>

            <section class="gt-block">
                <div class="gt-section-head"><h2>Sectors hit</h2></div>
                ${industryHtml}
            </section>

            <section class="gt-block">
                <div class="gt-section-head"><h2>Companies affected</h2></div>
                ${companyHtml}
            </section>

            <p class="gt-faint" style="font-size:13px">For information only, not investment advice.</p>
        `;
    } catch (e) {
        container.innerHTML = `<div class="gt-alert gt-alert--error">The report could not be loaded. Please try again in a few minutes.</div>`;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    loadFeed();
    loadReportDetail();
});
