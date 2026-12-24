import { useCallback, useEffect, useState } from 'react';
import { ApiError, getHealth, getMeta } from './api/client.js';
import StatusRow from './components/StatusRow.jsx';

const DATABASE_LABELS = {
  ok: ['Connected', 'ok'],
  unavailable: ['Unavailable', 'bad'],
  not_configured: ['Not configured', 'warn'],
};

/**
 * Phase 1 screen: proves the React app and the PHP API talk to each other.
 * Business screens arrive in later phases.
 */
export default function App({ api = { getHealth, getMeta } }) {
  const [state, setState] = useState({ loading: true, meta: null, health: null, healthError: null, error: null });

  const load = useCallback(async (signal) => {
    setState((s) => ({ ...s, loading: true }));
    try {
      const meta = await api.getMeta({ signal });
      let health = null;
      let healthError = null;
      try {
        health = await api.getHealth({ signal });
      } catch (e) {
        if (e?.name === 'AbortError') throw e;
        healthError = e;
      }
      setState({ loading: false, meta, health, healthError, error: null });
    } catch (e) {
      if (e?.name === 'AbortError') return;
      setState({ loading: false, meta: null, health: null, healthError: null, error: e });
    }
  }, [api]);

  useEffect(() => {
    const controller = new AbortController();
    load(controller.signal);
    return () => controller.abort();
  }, [load]);

  const { loading, meta, health, healthError, error } = state;
  const dbCheck = health?.data?.checks?.database ?? healthError?.details?.checks?.database ?? null;
  const [dbLabel, dbTone] = DATABASE_LABELS[dbCheck] ?? ['Unknown', 'idle'];

  return (
    <div className="min-h-screen">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
          <div>
            <h1 className="text-lg font-semibold tracking-tight">WorldSignal</h1>
            <p className="text-sm text-slate-500">Global Export &amp; Geopolitical Intelligence</p>
          </div>
          <span className="rounded bg-slate-100 px-2 py-1 text-xs text-slate-600">Phase 1 foundation</span>
        </div>
      </header>

      <main className="mx-auto max-w-3xl px-4 py-8">
        <section aria-labelledby="status-heading" className="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
          <div className="flex items-center justify-between">
            <h2 id="status-heading" className="text-base font-semibold">System status</h2>
            <button
              type="button"
              onClick={() => load()}
              disabled={loading}
              className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50 disabled:opacity-50"
            >
              {loading ? 'Checking…' : 'Check again'}
            </button>
          </div>

          {loading && !meta && !error && <p className="mt-4 text-sm text-slate-500" role="status">Connecting to the API…</p>}

          {error && (
            <div role="alert" className="mt-4 rounded-md bg-rose-50 p-3 text-sm text-rose-800">
              <p className="font-medium">The API could not be reached.</p>
              <p className="mt-1">{error.message}</p>
              {error instanceof ApiError && error.requestId && (
                <p className="mt-1 text-xs text-rose-700">Request id: {error.requestId}</p>
              )}
            </div>
          )}

          {meta && (
            <dl className="mt-4 divide-y divide-slate-100">
              <StatusRow label="API" value="Reachable" tone="ok" />
              <StatusRow label="Database" value={dbLabel} tone={dbTone} />
              <StatusRow label="API version" value={`${meta.data.api_version} (app ${meta.data.version})`} />
              <StatusRow label="Environment" value={meta.data.environment} />
              <StatusRow label="Last request id" value={meta.meta.request_id ?? '—'} />
            </dl>
          )}
        </section>

        <p className="mt-6 text-xs text-slate-500">
          No business data is shown in this phase. Product, market and trade modules are added in later phases.
        </p>
      </main>
    </div>
  );
}
