<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

use WorldSignal\Http\JsonResponse;

/** A signed-in test client: the session cookie value and the CSRF token. */
final class Client
{
    public function __construct(
        public readonly string $token,
        public readonly string $csrf,
        public readonly int $userId,
        public readonly ?int $companyId,
    ) {
    }

    public static function fromResponse(JsonResponse $res): self
    {
        $token = null;
        foreach ($res->cookies() as $cookie) {
            if ($cookie['name'] === 'ws_session') {
                $token = $cookie['value'];
            }
        }
        $data = $res->payload()['data'];

        return new self((string) $token, (string) $data['csrf_token'], (int) $data['user']['id'], $data['active_company']['id'] ?? null);
    }

    public function withCsrf(string $csrf): self
    {
        return new self($this->token, $csrf, $this->userId, $this->companyId);
    }
}
