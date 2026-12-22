// Rupees the Indian way: Rs 14,97,184 (lakh/crore grouping).
const inr = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 });
const inr2 = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export const rupees = (n) => (n == null ? '—' : `₹${inr.format(Math.round(n))}`);
export const rupeesExact = (n) => (n == null ? '—' : `₹${inr2.format(n)}`);
export const pct = (n) => (n == null ? '—' : `${Number(n).toLocaleString('en-IN', { maximumFractionDigits: 3 })}%`);

// 85171300 -> 8517 13 00, the way CBIC prints tariff items
export const hsDisplay = (code) => {
  const d = String(code || '').replace(/\D/g, '');
  if (d.length === 8) return `${d.slice(0, 4)} ${d.slice(4, 6)} ${d.slice(6)}`;
  if (d.length === 6) return `${d.slice(0, 4)} ${d.slice(4)}`;
  return d;
};

// Turns "1,23,456.5" or "123456.5" into a number, or null when empty.
export const parseAmount = (s) => {
  if (s == null) return null;
  const t = String(s).replace(/[,\s₹]/g, '');
  if (t === '') return null;
  const n = Number(t);
  return Number.isFinite(n) ? n : NaN;
};
