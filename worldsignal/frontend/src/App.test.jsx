import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import App from './App.jsx';
import { ApiError } from './api/client.js';

const session = (overrides = {}) => ({
  user: { id: 1, email: 'asha@example.test', name: 'Asha' },
  companies: [
    { id: 10, name: 'Rao Spices', role: 'owner', status: 'active' },
    { id: 20, name: 'Partner Co', role: 'viewer', status: 'active' },
  ],
  active_company: { id: 10, name: 'Rao Spices', role: 'owner' },
  csrf_token: 'c'.repeat(64),
  ...overrides,
});

function fakeApi(overrides = {}) {
  return {
    getMeta: vi.fn().mockResolvedValue({ data: { api_version: 'v1', version: '0.2.0', environment: 'testing' }, meta: { request_id: 'r' } }),
    getHealth: vi.fn().mockResolvedValue({ data: { checks: { database: 'ok' } }, meta: {} }),
    getSession: vi.fn().mockRejectedValue(new ApiError({ status: 401, code: 'UNAUTHENTICATED', message: 'Please sign in to continue.' })),
    login: vi.fn().mockResolvedValue({ data: session(), meta: {} }),
    register: vi.fn().mockResolvedValue({ data: session(), meta: {} }),
    logout: vi.fn().mockResolvedValue({ data: { signed_out: true }, meta: {} }),
    switchCompany: vi.fn().mockResolvedValue({ data: {}, meta: {} }),
    getMembers: vi.fn().mockResolvedValue({ data: [{ id: 1, name: 'Asha', email: 'asha@example.test', role: 'owner' }], meta: {} }),
    ...overrides,
  };
}

function fill(label, value) {
  fireEvent.change(screen.getByLabelText(label), { target: { value } });
}

describe('App', () => {
  it('shows the sign-in form when there is no session', async () => {
    render(<App api={fakeApi()} />);
    expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeInTheDocument();
  });

  it('signs in and shows the workspace with its members', async () => {
    const api = fakeApi();
    render(<App api={api} />);

    await screen.findByRole('heading', { name: 'Sign in' });
    fill('Email', 'asha@example.test');
    fill('Password', 'Correct-horse-42');
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('heading', { name: 'Rao Spices' })).toBeInTheDocument();
    expect(screen.getByText('Your role: owner')).toBeInTheDocument();
    expect(await screen.findByRole('cell', { name: 'asha@example.test' })).toBeInTheDocument();
    expect(api.login).toHaveBeenCalledWith('asha@example.test', 'Correct-horse-42');
  });

  it('shows a wrong-password message without field errors', async () => {
    const api = fakeApi({
      login: vi.fn().mockRejectedValue(new ApiError({ status: 401, code: 'INVALID_CREDENTIALS', message: 'The email or password is not correct.' })),
    });
    render(<App api={api} />);

    await screen.findByRole('heading', { name: 'Sign in' });
    fill('Email', 'asha@example.test');
    fill('Password', 'nope-nope-nope');
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The email or password is not correct.');
  });

  it('creates an account and shows API field errors next to the fields', async () => {
    const api = fakeApi({
      register: vi
        .fn()
        .mockRejectedValueOnce(new ApiError({ status: 422, code: 'VALIDATION_ERROR', message: 'Some fields are invalid.', details: { password: ['Use at least 10 characters.'] } }))
        .mockResolvedValueOnce({ data: session(), meta: {} }),
    });
    render(<App api={api} />);

    fireEvent.click(await screen.findByRole('button', { name: 'New here? Create a workspace' }));
    fill('Your name', 'Asha');
    fill('Company name', 'Rao Spices');
    fill('Email', 'asha@example.test');
    fill('Password', 'short');
    fireEvent.click(screen.getByRole('button', { name: 'Create account' }));
    expect(await screen.findByText('Use at least 10 characters.')).toBeInTheDocument();

    fill('Password', 'Correct-horse-42');
    fireEvent.click(screen.getByRole('button', { name: 'Create account' }));
    expect(await screen.findByRole('heading', { name: 'Rao Spices' })).toBeInTheDocument();
    expect(api.register).toHaveBeenLastCalledWith({ name: 'Asha', company_name: 'Rao Spices', email: 'asha@example.test', password: 'Correct-horse-42' });
  });

  it('switches company and reloads the session', async () => {
    const api = fakeApi({
      getSession: vi
        .fn()
        .mockResolvedValueOnce({ data: session(), meta: {} })
        .mockResolvedValueOnce({ data: session({ active_company: { id: 20, name: 'Partner Co', role: 'viewer' } }), meta: {} }),
    });
    render(<App api={api} />);

    fireEvent.change(await screen.findByLabelText('Switch company'), { target: { value: '20' } });

    expect(await screen.findByRole('heading', { name: 'Partner Co' })).toBeInTheDocument();
    expect(api.switchCompany).toHaveBeenCalledWith(20);
    expect(screen.getByText('Your role: viewer')).toBeInTheDocument();
  });

  it('signs out', async () => {
    const api = fakeApi({ getSession: vi.fn().mockResolvedValue({ data: session(), meta: {} }) });
    render(<App api={api} />);

    fireEvent.click(await screen.findByRole('button', { name: 'Sign out' }));

    expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeInTheDocument();
    await waitFor(() => expect(api.logout).toHaveBeenCalled());
  });
});
