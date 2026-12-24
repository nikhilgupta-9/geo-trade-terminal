import React, { useEffect, useMemo, useRef, useState } from 'react';
import { calculate, chapterItems, chapters as fetchChapters, searchHs } from './api.js';
import { hsDisplay, parseAmount, pct, rupees, rupeesExact } from './format.js';

const EMPTY_RATES = { bcd: '', sws: '10', aidc: '0', igst: '' };

function useDebounced(value, ms) {
  const [v, setV] = useState(value);
  useEffect(() => {
    const t = setTimeout(() => setV(value), ms);
    return () => clearTimeout(t);
  }, [value, ms]);
  return v;
}

function Field({ id, label, hint, suffix, error, ...input }) {
  return (
    <div className={`field${error ? ' has-error' : ''}`}>
      <label htmlFor={id}>{label}</label>
      <div className="input-wrap">
        <input id={id} inputMode="decimal" autoComplete="off" {...input} />
        {suffix && <span className="suffix">{suffix}</span>}
      </div>
      {error ? <p className="field-error">{error}</p> : hint && <p className="hint">{hint}</p>}
    </div>
  );
}

function ResultRow({ label, rate, amount, strong }) {
  return (
    <tr className={strong ? 'is-strong' : undefined}>
      <th scope="row">{label}</th>
      <td className="num">{rate}</td>
      <td className="num">{amount}</td>
    </tr>
  );
}

function HsSearch({ onPick }) {
  const [q, setQ] = useState('');
  const [results, setResults] = useState([]);
  const [state, setState] = useState('idle'); // idle | loading | done | error
  const [error, setError] = useState('');
  const debounced = useDebounced(q.trim(), 250);

  useEffect(() => {
    if (debounced.length < 2) {
      setResults([]);
      setState('idle');
      return undefined;
    }
    const ctrl = new AbortController();
    setState('loading');
    searchHs(debounced, ctrl.signal)
      .then((r) => {
        setResults(r.data);
        setState('done');
      })
      .catch((e) => {
        if (e.name === 'AbortError') return;
        setError(e.message);
        setState('error');
      });
    return () => ctrl.abort();
  }, [debounced]);

  return (
    <div className="hs-search">
      <label htmlFor="hs-q" className="label-lg">HS code or product</label>
      <input
        id="hs-q"
        type="search"
        placeholder="e.g. 8517 13 00 or smartphone"
        value={q}
        onChange={(e) => setQ(e.target.value)}
        autoComplete="off"
        enterKeyHint="search"
      />
      {state === 'loading' && <p className="hint">Searching…</p>}
      {state === 'error' && <p className="field-error">{error}</p>}
      {state === 'done' && results.length === 0 && (
        <p className="hint">No match in the tariff data yet. You can still enter the rates below by hand.</p>
      )}
      {results.length > 0 && (
        <ul className="results" role="listbox" aria-label="Matching HS codes">
          {results.map((r) => (
            <li key={r.code_normalized}>
              <button
                type="button"
                className="result"
                onClick={() => {
                  onPick(r);
                  setQ('');
                  setResults([]);
                  setState('idle');
                }}
              >
                <span className="mono code">{hsDisplay(r.code_normalized)}</span>
                <span className="desc">{r.description_path}</span>
                <span className="mono rate">{r.rates ? `BCD ${r.rates.bcd_text}` : 'no rate'}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function ChapterBrowser({ onPick }) {
  const [open, setOpen] = useState(false);
  const [list, setList] = useState(null);
  const [loaded, setLoaded] = useState(0);
  const [chapter, setChapter] = useState(null);
  const [items, setItems] = useState([]);
  const [error, setError] = useState('');

  useEffect(() => {
    if (!open || list) return;
    fetchChapters()
      .then((r) => {
        setList(r.data);
        setLoaded(r.chapters_with_data);
      })
      .catch((e) => setError(e.message));
  }, [open, list]);

  useEffect(() => {
    if (chapter == null) return undefined;
    const ctrl = new AbortController();
    setItems([]);
    chapterItems(chapter, ctrl.signal)
      .then((r) => setItems(r.data))
      .catch((e) => e.name !== 'AbortError' && setError(e.message));
    return () => ctrl.abort();
  }, [chapter]);

  return (
    <details className="browser" open={open} onToggle={(e) => setOpen(e.currentTarget.open)}>
      <summary>Browse all 98 chapters</summary>
      {error && <p className="field-error">{error}</p>}
      {list && (
        <>
          <p className="hint">Rates loaded for {loaded} of 97 chapters (chapter 77 is reserved).</p>
          <ul className="chapters">
            {list.map((c) => (
              <li key={c.chapter}>
                <button
                  type="button"
                  className={`chapter${chapter === c.chapter ? ' is-active' : ''}`}
                  disabled={c.is_reserved}
                  onClick={() => setChapter(chapter === c.chapter ? null : c.chapter)}
                >
                  <span className="mono">{String(c.chapter).padStart(2, '0')}</span>
                  <span className="desc">{c.title}</span>
                  <span className="mono count">{c.is_reserved ? 'reserved' : c.items_loaded || '—'}</span>
                </button>
                {chapter === c.chapter && (
                  <ul className="results nested">
                    {items.length === 0 && <li className="hint pad">No tariff lines loaded for this chapter yet.</li>}
                    {items.map((r) => (
                      <li key={r.code_normalized}>
                        <button type="button" className="result" onClick={() => onPick(r)}>
                          <span className="mono code">{hsDisplay(r.code_normalized)}</span>
                          <span className="desc">{r.description_path}</span>
                          <span className="mono rate">{r.rates ? r.rates.bcd_text : ''}</span>
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </li>
            ))}
          </ul>
        </>
      )}
    </details>
  );
}

export default function Calculator() {
  const [item, setItem] = useState(null);
  const [values, setValues] = useState({ fob: '', freight: '', insurance: '', fx: '', oldBcd: '' });
  const [rates, setRates] = useState(EMPTY_RATES);
  const [result, setResult] = useState(null);
  const [warnings, setWarnings] = useState([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [touched, setTouched] = useState(false);
  const resultRef = useRef(null);

  const pick = (r) => {
    setItem(r);
    setResult(null);
    setRates({
      bcd: r.rates ? String(r.rates.bcd) : '',
      sws: r.rates ? String(r.rates.sws ?? 10) : '10',
      aidc: r.rates ? String(r.rates.aidc ?? 0) : '0',
      // An unverified IGST is not filled in: the user types it or leaves it out.
      igst: r.rates && r.rates.igst_verified && r.rates.igst != null ? String(r.rates.igst) : '',
    });
  };

  const set = (k) => (e) => setValues((v) => ({ ...v, [k]: e.target.value }));
  const setRate = (k) => (e) => setRates((v) => ({ ...v, [k]: e.target.value }));

  const parsed = useMemo(() => {
    const n = {
      fob: parseAmount(values.fob),
      freight: parseAmount(values.freight),
      insurance: parseAmount(values.insurance),
      fx: parseAmount(values.fx),
      oldBcd: parseAmount(values.oldBcd),
      bcd: parseAmount(rates.bcd),
      sws: parseAmount(rates.sws),
      aidc: parseAmount(rates.aidc),
      igst: parseAmount(rates.igst),
    };
    const errors = {};
    if (n.fob == null || Number.isNaN(n.fob) || n.fob <= 0) errors.fob = 'Enter the invoice value.';
    if (n.fx == null || Number.isNaN(n.fx) || n.fx <= 0) errors.fx = 'Enter the exchange rate.';
    if (n.bcd == null || Number.isNaN(n.bcd)) errors.bcd = 'Enter BCD, or pick an HS code above.';
    for (const k of ['freight', 'insurance', 'oldBcd', 'sws', 'aidc', 'igst']) {
      if (Number.isNaN(n[k])) errors[k] = 'Numbers only.';
    }
    return { n, errors };
  }, [values, rates]);

  const run = async (e) => {
    e.preventDefault();
    setTouched(true);
    setError('');
    if (Object.keys(parsed.errors).length) return;
    const { n } = parsed;
    setBusy(true);
    try {
      const r = await calculate({
        hs_code: item ? item.code_normalized : null,
        fob: n.fob,
        freight: n.freight,
        insurance: n.insurance,
        exchange_rate: n.fx,
        bcd_rate: n.bcd,
        sws_rate: n.sws ?? 10,
        aidc_rate: n.aidc ?? 0,
        igst_rate: n.igst,
        old_bcd_rate: n.oldBcd,
      });
      setResult(r.result);
      setWarnings(r.warnings || []);
      requestAnimationFrame(() => resultRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const err = (k) => (touched ? parsed.errors[k] : undefined);
  const r = result;
  const igstUnverified = item?.rates && !item.rates.igst_verified;
  const specific = item?.rates && ['specific', 'compound'].includes(item.rates.bcd_kind);

  return (
    <div className="calc">
      <section className="intro">
        <h1 className="h1">Customs duty calculator</h1>
        <p className="muted">Landed cost in rupees for any HS code in the Indian Customs Tariff.</p>
      </section>

      <section className="card">
        <HsSearch onPick={pick} />
        {item && (
          <div className="picked">
            <div className="picked-head">
              <span className="mono code-lg">{hsDisplay(item.code_normalized)}</span>
              <button type="button" className="link" onClick={() => { setItem(null); setRates(EMPTY_RATES); setResult(null); }}>Clear</button>
            </div>
            <p className="desc">{item.description_path}</p>
            <p className="meta">
              Chapter {item.chapter}{item.unit ? ` · unit ${item.unit}` : ''}
              {item.rates ? ` · BCD ${item.rates.bcd_text}` : ''}
              {item.rates?.bcd_preferential_text ? ` (preferential ${item.rates.bcd_preferential_text})` : ''}
            </p>
            <p className="source">Source: {item.source.label}{item.source.date ? `, updated to ${item.source.date}` : ''}</p>
            {specific && <p className="tag warn">Per-unit duty: “{item.rates.bcd_text}”. Only the % part is calculated.</p>}
          </div>
        )}
        <ChapterBrowser onPick={pick} />
      </section>

      <form className="card form" onSubmit={run} noValidate>
        <h2 className="h2">Shipment</h2>
        <div className="grid">
          <Field id="fob" label="Invoice value (FOB)" placeholder="10,000" value={values.fob} onChange={set('fob')} error={err('fob')} hint="In the invoice currency" />
          <Field id="fx" label="Exchange rate" placeholder="₹ per unit" value={values.fx} onChange={set('fx')} error={err('fx')} hint="CBIC-notified import rate" suffix="₹" />
          <Field id="freight" label="Freight" placeholder="Blank = 20% of FOB" value={values.freight} onChange={set('freight')} error={err('freight')} />
          <Field id="insurance" label="Insurance" placeholder="Blank = 1.125% of FOB" value={values.insurance} onChange={set('insurance')} error={err('insurance')} />
        </div>

        <h2 className="h2">Duty rates</h2>
        <div className="grid">
          <Field id="bcd" label="Basic Customs Duty" value={rates.bcd} onChange={setRate('bcd')} error={err('bcd')} suffix="%" />
          <Field id="sws" label="Social Welfare Surcharge" value={rates.sws} onChange={setRate('sws')} error={err('sws')} suffix="%" hint="% of BCD" />
          <Field id="aidc" label="AIDC" value={rates.aidc} onChange={setRate('aidc')} error={err('aidc')} suffix="%" />
          <Field
            id="igst"
            label="IGST"
            value={rates.igst}
            onChange={setRate('igst')}
            error={err('igst')}
            suffix="%"
            placeholder={igstUnverified ? 'Not verified: enter it' : ''}
            hint={igstUnverified ? 'IGST for this code is not checked yet' : 'Blank = left out'}
          />
        </div>

        <details className="compare">
          <summary>Compare with an old BCD rate</summary>
          <Field id="oldBcd" label="Old BCD" value={values.oldBcd} onChange={set('oldBcd')} error={err('oldBcd')} suffix="%" hint="See what a duty change does to this shipment" />
        </details>

        {error && <p className="field-error" role="alert">{error}</p>}
        <div className="actions">
          <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Working it out…' : 'Calculate landed cost'}</button>
        </div>
      </form>

      {r && (
        <section className="card result-card" ref={resultRef} aria-live="polite">
          <p className="eyebrow">Landed cost</p>
          <p className="big mono">{rupees(r.landed_cost_inr)}</p>
          <p className="muted">
            Total duty <span className="mono">{rupees(r.total_duty_inr)}</span> · effective <span className="mono">{pct(r.effective_duty_pct)}</span> of assessable value
          </p>

          {r.delta && (
            <p className={`delta ${r.delta.direction}`}>
              {r.delta.direction === 'up' && 'Duty up: '}
              {r.delta.direction === 'down' && 'Duty down: '}
              {r.delta.direction === 'same' && 'No change: '}
              <span className="mono">{r.delta.duty_change_inr > 0 ? '+' : ''}{rupees(r.delta.duty_change_inr)}</span> on this shipment
              {' '}(<span className="mono">{r.delta.landed_cost_change_pct > 0 ? '+' : ''}{pct(r.delta.landed_cost_change_pct)}</span> landed cost) vs BCD {pct(r.delta.old_bcd_rate)}
            </p>
          )}

          <table className="breakdown">
            <thead>
              <tr><th scope="col">Item</th><th scope="col" className="num">Rate</th><th scope="col" className="num">Amount</th></tr>
            </thead>
            <tbody>
              <ResultRow label="Assessable value" rate="" amount={rupeesExact(r.assessable_value_inr)} />
              <ResultRow label="Basic Customs Duty" rate={pct(r.breakdown.bcd.rate)} amount={rupeesExact(r.breakdown.bcd.amount_inr)} />
              <ResultRow label="Social Welfare Surcharge" rate={pct(r.breakdown.sws.rate)} amount={rupeesExact(r.breakdown.sws.amount_inr)} />
              {r.breakdown.aidc.rate > 0 && <ResultRow label="AIDC" rate={pct(r.breakdown.aidc.rate)} amount={rupeesExact(r.breakdown.aidc.amount_inr)} />}
              <ResultRow label="IGST" rate={r.breakdown.igst.rate == null ? 'left out' : pct(r.breakdown.igst.rate)} amount={rupeesExact(r.breakdown.igst.amount_inr)} />
              <ResultRow label="Total duty" rate={pct(r.effective_duty_pct)} amount={rupeesExact(r.total_duty_inr)} strong />
              <ResultRow label="Landed cost" rate="" amount={rupeesExact(r.landed_cost_inr)} strong />
            </tbody>
          </table>
          <p className="hint">
            CIF {r.cif_foreign.toLocaleString('en-IN')} × ₹{r.exchange_rate} = assessable value. IGST is usually claimable as input credit; BCD, SWS and AIDC
            ({rupees(r.non_creditable_duty_inr)}) are not.
          </p>

          {[...r.notes, ...warnings].length > 0 && (
            <ul className="notes">
              {[...r.notes, ...warnings].map((n) => (
                <li key={n}>{n}</li>
              ))}
            </ul>
          )}
          <p className="disclaimer">An estimate from the published tariff, not a ruling. Check exemption notifications and your Bill of Entry before you rely on it.</p>
        </section>
      )}
    </div>
  );
}
