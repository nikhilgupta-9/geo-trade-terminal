import React, { useEffect, useState } from 'react';
import Calculator from './Calculator.jsx';

// Tabs from the plan: Aaj (inbox), Calculator, Clients, Settings. Only the
// calculator is built in week 1; the others say so instead of pretending.
const TABS = [
  { id: 'aaj', label: 'Aaj', icon: 'M4 5h16M4 12h16M4 19h10', ready: false },
  { id: 'calc', label: 'Calculator', icon: 'M6 3h12v18H6zM9 7h6M9 11h2M13 11h2M9 15h2M13 15h2', ready: true },
  { id: 'clients', label: 'Clients', icon: 'M16 19v-1a4 4 0 0 0-8 0v1M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6', ready: false },
  { id: 'settings', label: 'Settings', icon: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M4 12h2M18 12h2M12 4v2M12 18v2', ready: false },
];

function useTheme() {
  const [theme, setTheme] = useState(() => {
    const saved = localStorage.getItem('gtt-theme');
    if (saved === 'light' || saved === 'dark') return saved;
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  });
  useEffect(() => {
    document.documentElement.dataset.theme = theme;
    localStorage.setItem('gtt-theme', theme);
  }, [theme]);
  return [theme, () => setTheme((t) => (t === 'dark' ? 'light' : 'dark'))];
}

function Icon({ d }) {
  return (
    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
      <path d={d} />
    </svg>
  );
}

export default function App() {
  const [tab, setTab] = useState('calc');
  const [theme, toggleTheme] = useTheme();
  const current = TABS.find((t) => t.id === tab);

  return (
    <div className="shell">
      <header className="topbar">
        <a className="brand" href="../">
          <span className="brand-mark">GTT</span>
          <span className="brand-name">Global Trade Terminal</span>
        </a>
        <button type="button" className="icon-btn" onClick={toggleTheme} aria-label={theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'}>
          {theme === 'dark' ? '☀' : '☾'}
        </button>
      </header>

      <nav className="tabs" aria-label="Sections">
        {TABS.map((t) => (
          <button
            key={t.id}
            type="button"
            className={`tab${t.id === tab ? ' is-active' : ''}`}
            aria-current={t.id === tab ? 'page' : undefined}
            onClick={() => setTab(t.id)}
          >
            <Icon d={t.icon} />
            <span>{t.label}</span>
          </button>
        ))}
      </nav>

      <main className="main" id="main">
        {current.ready ? (
          <Calculator />
        ) : (
          <section className="card soon">
            <h1 className="h2">{current.label}</h1>
            <p className="muted">
              {current.id === 'aaj' && 'Your daily duty changes and client alerts will show here.'}
              {current.id === 'clients' && 'Your clients and their HS codes will live here.'}
              {current.id === 'settings' && 'Account and alert settings will live here.'}{' '}
              This part is not built yet. The duty calculator works today.
            </p>
            <button type="button" className="btn" onClick={() => setTab('calc')}>Open the calculator</button>
          </section>
        )}
      </main>
    </div>
  );
}
