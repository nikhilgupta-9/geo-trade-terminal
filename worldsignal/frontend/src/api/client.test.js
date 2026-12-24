import { describe, expect, it, vi } from 'vitest';
import { ApiError, apiRequest, getCsrfToken, setCsrfToken } from './client.js';

function fakeResponse({ status = 200, body, headers = {} }) {
  return {
    ok: status >= 200 && status < 300,
    status,
    headers: { get: (name) => headers[name] ?? null },
    json: async () => {
      if (body instanceof Error) throw body;
      return body;
    },
  };
}

describe('apiRequest', () => {
  it('returns data and meta for a success envelope', async () => {
    const fetchImpl = vi.fn().mockResolvedValue(
      fakeResponse({ body: { success: true, data: { name: 'WorldSignal' }, meta: { request_id: 'r1' } } }),
    );

    const result = await apiRequest('/meta', { fetchImpl });

    expect(result).toEqual({ data: { name: 'WorldSignal' }, meta: { request_id: 'r1' } });
    expect(fetchImpl).toHaveBeenCalledWith('/api/v1/meta', expect.objectContaining({ method: 'GET', credentials: 'same-origin' }));
  });

  it('sends JSON bodies with a content type', async () => {
    const fetchImpl = vi.fn().mockResolvedValue(fakeResponse({ status: 201, body: { success: true, data: {}, meta: {} } }));

    await apiRequest('/things', { method: 'POST', body: { a: 1 }, fetchImpl });

    const [, init] = fetchImpl.mock.calls[0];
    expect(init.headers['Content-Type']).toBe('application/json');
    expect(init.body).toBe('{"a":1}');
  });

  it('throws ApiError with code, details and request id for an error envelope', async () => {
    const fetchImpl = vi.fn().mockResolvedValue(
      fakeResponse({
        status: 422,
        body: { success: false, error: { code: 'VALIDATION_ERROR', message: 'Some fields are invalid.', details: { hs: ['Bad'] } }, meta: { request_id: 'r2' } },
      }),
    );

    await expect(apiRequest('/x', { fetchImpl })).rejects.toMatchObject({
      name: 'ApiError',
      status: 422,
      code: 'VALIDATION_ERROR',
      details: { hs: ['Bad'] },
      requestId: 'r2',
    });
  });

  it('turns a network failure into a friendly ApiError', async () => {
    const fetchImpl = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'));

    const error = await apiRequest('/meta', { fetchImpl }).catch((e) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('NETWORK_ERROR');
    expect(error.message).not.toContain('Failed to fetch');
  });

  it('rejects responses that are not the API envelope (e.g. an HTML error page)', async () => {
    const fetchImpl = vi.fn().mockResolvedValue(fakeResponse({ status: 502, body: new SyntaxError('Unexpected token <'), headers: { 'X-Request-Id': 'r3' } }));

    await expect(apiRequest('/meta', { fetchImpl })).rejects.toMatchObject({ code: 'BAD_RESPONSE', status: 502, requestId: 'r3' });
  });

  it('lets an abort pass through untouched', async () => {
    const abort = Object.assign(new Error('aborted'), { name: 'AbortError' });
    const fetchImpl = vi.fn().mockRejectedValue(abort);

    await expect(apiRequest('/meta', { fetchImpl })).rejects.toBe(abort);
  });

  it('sends the session CSRF token on state-changing requests only', async () => {
    const fetchImpl = vi.fn().mockResolvedValue(fakeResponse({ body: { success: true, data: {}, meta: {} } }));
    setCsrfToken('t'.repeat(64));

    await apiRequest('/company', { fetchImpl });
    await apiRequest('/company', { method: 'PATCH', body: { name: 'X' }, fetchImpl });

    expect(fetchImpl.mock.calls[0][1].headers['X-CSRF-Token']).toBeUndefined();
    expect(fetchImpl.mock.calls[1][1].headers['X-CSRF-Token']).toBe('t'.repeat(64));
    setCsrfToken(null);
    expect(getCsrfToken()).toBeNull();
  });
});
