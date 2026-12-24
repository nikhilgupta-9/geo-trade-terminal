const TONES = {
  ok: 'bg-emerald-100 text-emerald-800',
  warn: 'bg-amber-100 text-amber-800',
  bad: 'bg-rose-100 text-rose-800',
  idle: 'bg-slate-100 text-slate-600',
};

export default function StatusRow({ label, value, tone = 'idle' }) {
  return (
    <div className="flex items-center justify-between gap-4 py-2">
      <dt className="text-sm text-slate-600">{label}</dt>
      <dd>
        <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${TONES[tone] ?? TONES.idle}`}>{value}</span>
      </dd>
    </div>
  );
}
