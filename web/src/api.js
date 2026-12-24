// The PHP API sits next to this app: /app/ -> /api/. VITE_API_BASE can
// point elsewhere when needed.
const BASE = import.meta.env.VITE_API_BASE || (import.meta.env.DEV ? '/api/' : new URL('../api/', window.location.href).toString());

async function call(path, options) {
  const res = await fetch(BASE + path, options);
  let body = null;
  try {
    body = await res.json();
  } catch {
    throw new Error('The server sent an answer the calculator could not read.');
  }
  if (!res.ok || body.status !== 'ok') {
    const err = new Error(body?.error?.message || 'Something went wrong. Try again.');
    err.code = body?.error?.code;
    throw err;
  }
  return body;
}

export const searchHs = (q, signal) => call(`hs.php?q=${encodeURIComponent(q)}&limit=25`, { signal });
export const chapterItems = (chapter, signal) => call(`hs.php?chapter=${chapter}&limit=100`, { signal });
export const chapters = () => call('chapters.php');
export const calculate = (payload) =>
  call('calc.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
