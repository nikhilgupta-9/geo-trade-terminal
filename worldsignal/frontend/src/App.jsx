import { useCallback, useEffect, useState } from 'react';
import * as client from './api/client.js';
import AuthForm from './components/AuthForm.jsx';
import Workspace from './components/Workspace.jsx';
import SystemStatus from './SystemStatus.jsx';

/**
 * Phase 2 shell: sign in or create a workspace, then see the active company.
 * Business screens arrive in later phases.
 */
export default function App({ api = client }) {
  const [session, setSession] = useState(undefined); // undefined = loading, null = signed out
  const [loadError, setLoadError] = useState(null);

  const loadSession = useCallback(async () => {
    try {
      const { data } = await api.getSession();
      setSession(data);
      setLoadError(null);
    } catch (e) {
      if (e?.status === 401) {
        setSession(null);
      } else {
        setLoadError(e);
        setSession(null);
      }
    }
  }, [api]);

  useEffect(() => {
    loadSession();
  }, [loadSession]);

  const handleLogin = async (email, password) => {
    const { data } = await api.login(email, password);
    setSession(data);
  };
  const handleRegister = async (fields) => {
    const { data } = await api.register(fields);
    setSession(data);
  };
  const handleLogout = async () => {
    try {
      await api.logout();
    } finally {
      setSession(null);
    }
  };

  return (
    <div className="min-h-screen">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
          <div>
            <h1 className="text-lg font-semibold tracking-tight">WorldSignal</h1>
            <p className="text-sm text-slate-500">Global Export &amp; Geopolitical Intelligence</p>
          </div>
          <span className="rounded bg-slate-100 px-2 py-1 text-xs text-slate-600">Phase 2: accounts</span>
        </div>
      </header>

      <main className="mx-auto max-w-3xl space-y-6 px-4 py-8">
        {loadError && (
          <p role="alert" className="rounded-md bg-amber-50 p-3 text-sm text-amber-900">
            {loadError.message}
          </p>
        )}
        {session === undefined && <p role="status" className="text-sm text-slate-500">Loading…</p>}
        {session === null && <AuthForm onLogin={handleLogin} onRegister={handleRegister} />}
        {session && <Workspace session={session} api={api} onSwitched={loadSession} onLogout={handleLogout} />}

        <SystemStatus api={api} />

        <p className="text-xs text-slate-500">No business data is shown yet. Product, market and trade modules are added in later phases.</p>
      </main>
    </div>
  );
}
