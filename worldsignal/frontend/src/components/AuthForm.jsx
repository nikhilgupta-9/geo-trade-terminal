import { useState } from 'react';

const inputClass =
  'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-slate-500 focus:outline-none focus:ring-1 focus:ring-slate-500';

function Field({ label, name, type = 'text', value, onChange, errors, autoComplete }) {
  const id = `field-${name}`;
  return (
    <div>
      <label htmlFor={id} className="block text-sm font-medium text-slate-700">
        {label}
      </label>
      <input id={id} name={name} type={type} value={value} onChange={onChange} autoComplete={autoComplete} className={inputClass} required />
      {errors?.[name]?.map((msg) => (
        <p key={msg} className="mt-1 text-xs text-rose-700">
          {msg}
        </p>
      ))}
    </div>
  );
}

/** Sign in / create account. Field errors come straight from the API's 422 details. */
export default function AuthForm({ onLogin, onRegister }) {
  const [mode, setMode] = useState('login');
  const [values, setValues] = useState({ name: '', company_name: '', email: '', password: '' });
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);

  const change = (e) => setValues((v) => ({ ...v, [e.target.name]: e.target.value }));

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      if (mode === 'login') {
        await onLogin(values.email, values.password);
      } else {
        await onRegister(values);
      }
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  const fieldErrors = error?.code === 'VALIDATION_ERROR' ? error.details : null;

  return (
    <section className="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="auth-heading">
      <h2 id="auth-heading" className="text-base font-semibold">
        {mode === 'login' ? 'Sign in' : 'Create your workspace'}
      </h2>
      <form className="mt-4 space-y-4" onSubmit={submit} noValidate>
        {mode === 'register' && (
          <>
            <Field label="Your name" name="name" value={values.name} onChange={change} errors={fieldErrors} autoComplete="name" />
            <Field label="Company name" name="company_name" value={values.company_name} onChange={change} errors={fieldErrors} autoComplete="organization" />
          </>
        )}
        <Field label="Email" name="email" type="email" value={values.email} onChange={change} errors={fieldErrors} autoComplete="email" />
        <Field
          label="Password"
          name="password"
          type="password"
          value={values.password}
          onChange={change}
          errors={fieldErrors}
          autoComplete={mode === 'login' ? 'current-password' : 'new-password'}
        />
        {mode === 'register' && <p className="text-xs text-slate-500">At least 10 characters. A short phrase works well.</p>}

        {error && !fieldErrors && (
          <p role="alert" className="rounded-md bg-rose-50 p-2 text-sm text-rose-800">
            {error.message}
          </p>
        )}

        <button type="submit" disabled={busy} className="w-full rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50">
          {busy ? 'Please wait…' : mode === 'login' ? 'Sign in' : 'Create account'}
        </button>
      </form>
      <button
        type="button"
        className="mt-4 text-sm text-slate-600 underline"
        onClick={() => {
          setMode(mode === 'login' ? 'register' : 'login');
          setError(null);
        }}
      >
        {mode === 'login' ? 'New here? Create a workspace' : 'Already have an account? Sign in'}
      </button>
    </section>
  );
}
