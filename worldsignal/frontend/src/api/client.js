/**
 * Thin fetch wrapper for the WorldSignal API.
 *
 * Every API response uses one envelope:
 *   { success: true,  data, meta: { request_id, ... } }
 *   { success: false, error: { code, message, details? }, meta: { request_id } }
 *
 * apiRequest() returns { data, meta } on success and throws ApiError otherwise,
 * so components never parse raw responses themselves.
 */

export const API_BASE = '/api/v1';

export class ApiError extends Error {
  constructor({ status, code, message, details = null, requestId = null }) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.details = details;
    this.requestId = requestId;
  }
}

const NETWORK_MESSAGE = 'Could not reach the WorldSignal API. Check your connection and try again.';
const UNEXPECTED_MESSAGE = 'The server sent an unexpected response.';

export async function apiRequest(path, { method = 'GET', body, headers = {}, signal, fetchImpl = fetch } = {}) {
  const init = {
    method,
    signal,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', ...headers },
  };
  if (body !== undefined) {
    init.headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetchImpl(`${API_BASE}${path}`, init);
  } catch (cause) {
    if (cause?.name === 'AbortError') throw cause;
    throw new ApiError({ status: 0, code: 'NETWORK_ERROR', message: NETWORK_MESSAGE });
  }

  const requestId = response.headers?.get?.('X-Request-Id') ?? null;
  let payload = null;
  try {
    payload = await response.json();
  } catch {
    payload = null;
  }

  if (!payload || typeof payload !== 'object' || typeof payload.success !== 'boolean') {
    throw new ApiError({ status: response.status, code: 'BAD_RESPONSE', message: UNEXPECTED_MESSAGE, requestId });
  }

  const meta = payload.meta ?? {};
  if (payload.success && response.ok) {
    return { data: payload.data, meta };
  }

  const error = payload.error ?? {};
  throw new ApiError({
    status: response.status,
    code: error.code ?? 'UNKNOWN_ERROR',
    message: error.message ?? UNEXPECTED_MESSAGE,
    details: error.details ?? null,
    requestId: meta.request_id ?? requestId,
  });
}

export const getMeta = (options) => apiRequest('/meta', options);
export const getHealth = (options) => apiRequest('/health', options);
