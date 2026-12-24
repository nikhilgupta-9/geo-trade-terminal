import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import SystemStatus from './SystemStatus.jsx';
import { ApiError } from './api/client.js';

const meta = {
  data: { name: 'WorldSignal', version: '0.1.0', api_version: 'v1', environment: 'testing' },
  meta: { request_id: 'req-123' },
};

describe('SystemStatus', () => {
  it('shows the API and database status when both endpoints answer', async () => {
    const api = {
      getMeta: vi.fn().mockResolvedValue(meta),
      getHealth: vi.fn().mockResolvedValue({ data: { status: 'ok', checks: { database: 'ok' } }, meta: {} }),
    };

    render(<SystemStatus api={api} />);

    expect(await screen.findByText('Reachable')).toBeInTheDocument();
    expect(screen.getByText('Connected')).toBeInTheDocument();
    expect(screen.getByText('v1 (app 0.1.0)')).toBeInTheDocument();
    expect(screen.getByText('req-123')).toBeInTheDocument();
  });

  it('shows a degraded database from a 503 health response', async () => {
    const api = {
      getMeta: vi.fn().mockResolvedValue(meta),
      getHealth: vi.fn().mockRejectedValue(
        new ApiError({ status: 503, code: 'SERVICE_DEGRADED', message: 'Some parts of the service are not available.', details: { checks: { database: 'unavailable' } } }),
      ),
    };

    render(<SystemStatus api={api} />);

    expect(await screen.findByText('Unavailable')).toBeInTheDocument();
  });

  it('shows a safe error with the request id when the API is down', async () => {
    const api = {
      getMeta: vi.fn().mockRejectedValue(new ApiError({ status: 500, code: 'INTERNAL_ERROR', message: 'Something went wrong on our side.', requestId: 'req-err' })),
      getHealth: vi.fn(),
    };

    render(<SystemStatus api={api} />);

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('The API could not be reached.');
    expect(alert).toHaveTextContent('Request id: req-err');
    expect(api.getHealth).not.toHaveBeenCalled();
  });
});
