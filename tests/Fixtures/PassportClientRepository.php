<?php

declare(strict_types=1);

namespace Laravel\Passport;

use stdClass;

class ClientRepository
{
    public function find(string|int $id): ?Client
    {
        return null;
    }

    public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): stdClass
    {
        return (object) [
            'id' => 'test-client-id',
            'grant_types' => ['authorization_code'],
            'redirect_uris' => $redirectUris,
            'plainSecret' => $confidential ? 'test-secret' : null,
        ];
    }

    protected function create(string $name, array $grantTypes, array $redirectUris = []): stdClass
    {
        return (object) [
            'id' => 'test-client-id',
            'grant_types' => $grantTypes,
            'redirect_uris' => $redirectUris,
        ];
    }
}
