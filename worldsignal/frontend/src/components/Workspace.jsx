import { useEffect, useState } from 'react';

/** Phase 2 workspace view: the active company, your role, its members, and switching companies. */
export default function Workspace({ session, api, onSwitched, onLogout }) {
  const [members, setMembers] = useState(null);
  const [error, setError] = useState(null);
  const active = session.active_company;

  useEffect(() => {
    if (!active) return undefined;
    const controller = new AbortController();
    api
      .getMembers({ signal: controller.signal })
      .then((r) => setMembers(r.data))
      .catch((e) => {
        if (e?.name !== 'AbortError') setError(e);
      });
    return () => controller.abort();
  }, [api, active?.id]);

  async function switchTo(e) {
    setError(null);
    setMembers(null);
    try {
      await api.switchCompany(Number(e.target.value));
      await onSwitched();
    } catch (err) {
      setError(err);
    }
  }

  return (
    <section aria-labelledby="ws-heading" className="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-sm text-slate-500">Signed in as {session.user.email}</p>
          <h2 id="ws-heading" className="text-base font-semibold">
            {active ? active.name : 'No active workspace'}
          </h2>
          {active && <p className="text-sm text-slate-600">Your role: {active.role}</p>}
        </div>
        <div className="flex items-center gap-2">
          {session.companies.length > 1 && (
            <label className="text-sm">
              <span className="sr-only">Switch company</span>
              <select aria-label="Switch company" value={active?.id ?? ''} onChange={switchTo} className="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                {session.companies.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </label>
          )}
          <button type="button" onClick={onLogout} className="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">
            Sign out
          </button>
        </div>
      </div>

      {error && (
        <p role="alert" className="mt-4 rounded-md bg-rose-50 p-2 text-sm text-rose-800">
          {error.message}
        </p>
      )}

      {members && (
        <table className="mt-4 w-full text-left text-sm">
          <caption className="sr-only">Members</caption>
          <thead className="text-xs uppercase text-slate-500">
            <tr>
              <th className="py-2">Name</th>
              <th className="py-2">Email</th>
              <th className="py-2">Role</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {members.map((m) => (
              <tr key={m.id}>
                <td className="py-2">{m.name}</td>
                <td className="py-2 text-slate-600">{m.email}</td>
                <td className="py-2">{m.role}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  );
}
