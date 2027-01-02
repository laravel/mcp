<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;
use Laravel\Mcp\Server\OAuth\ClientMetadataResolver;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Fixtures\CustomPassportClient;
use Tests\Fixtures\ExampleServer;
use Tests\Fixtures\PassportClientWithDefaultScopes;

function ensureMockClientRepository(): void
{
    if (! class_exists(ClientRepository::class)) {
        require_once __DIR__.'/../../Fixtures/PassportClientRepository.php';
    }

    if (! class_exists(Client::class)) {
        require_once __DIR__.'/../../Fixtures/PassportClient.php';
    }

    if (! class_exists(Passport::class)) {
        require_once __DIR__.'/../../Fixtures/PassportPassport.php';
    }
}

function installPassportVersion(string $version): void
{
    InstalledVersions::reload(['versions' => ['laravel/passport' => ['version' => $version]]]);
}

afterEach(function (): void {
    putenv('HTTPS_PROXY');
    InstalledVersions::reload([]);

    if (class_exists(Passport::class)) {
        Passport::useClientModel(Client::class);
        Passport::$clientUuids = true;
        Passport::resolveClientsUsing(null);
    }
});

function createOauthClientsTable(bool $withScopesColumn, ?string $scopesDefault = null, array $metadataColumns = [], bool $withGrantTypesColumn = true): void
{
    $model = Passport::client();
    $schema = $model->getConnection()->getSchemaBuilder();

    $schema->dropIfExists($model->getTable());
    $schema->create($model->getTable(), function (Blueprint $table) use ($withScopesColumn, $scopesDefault, $metadataColumns, $withGrantTypesColumn): void {
        $table->string('id')->primary();
        $table->string('name');

        if ($withGrantTypesColumn) {
            $table->json('grant_types');
        }

        $table->json('redirect_uris');

        foreach ($metadataColumns as $column) {
            $table->text($column)->nullable();
        }

        if ($withScopesColumn && $scopesDefault !== null) {
            $table->json('scopes')->default($scopesDefault);
        } elseif ($withScopesColumn) {
            $table->json('scopes')->nullable();
        }
    });
}

function databaseClientRepository(?array $initialScopes = null): object
{
    return new class($initialScopes)
    {
        public Model $client;

        public function __construct(protected ?array $initialScopes = null) {}

        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): Model
        {
            $client = Passport::client()->forceFill([
                'id' => 'test-client-id',
                'name' => $name,
                'grant_types' => ['authorization_code'],
                'redirect_uris' => $redirectUris,
                ...($this->initialScopes === null ? [] : ['scopes' => $this->initialScopes]),
            ]);
            $client->save();
            $client->plainSecret = $confidential ? 'test-secret' : null;

            return $this->client = $client;
        }
    };
}

function statelessClientRepository(): object
{
    return new class extends ClientRepository
    {
        public array $calls = [];

        public function createStatelessAuthorizationCodeGrantClient(string $name, array $redirectUris, array $attributes = []): string
        {
            $this->calls[] = ['name' => $name, 'redirect_uris' => $redirectUris, 'attributes' => $attributes];

            return 'sc_'.count($this->calls);
        }
    };
}

function prepareStatelessRegistration(
    array $metadataColumns = ['logo_uri', 'client_uri'],
    string $clientModel = Client::class,
    bool $withScopesColumn = false,
    ?string $scopesDefault = null,
    bool $withGrantTypesColumn = true,
): object {
    ensureMockClientRepository();
    Passport::useClientModel($clientModel);
    createOauthClientsTable($withScopesColumn, $scopesDefault, $metadataColumns, $withGrantTypesColumn);

    $repository = statelessClientRepository();
    app()->instance(ClientRepository::class, $repository);
    (new Registrar)->oauthRoutes();

    return $repository;
}

function prepareOauthRegistration(array $metadataColumns = ['logo_uri', 'client_uri'], string $clientModel = Client::class): object
{
    ensureMockClientRepository();
    config()->set('database.connections.clients', ['driver' => 'sqlite', 'database' => ':memory:']);
    Passport::useClientModel($clientModel);
    createOauthClientsTable(withScopesColumn: false, metadataColumns: $metadataColumns);

    $repository = databaseClientRepository();
    app()->instance(ClientRepository::class, $repository);
    (new Registrar)->oauthRoutes();

    return $repository;
}

it('registers a local server and retrieves it', function (): void {
    $registrar = new Registrar;

    $registrar->local('test-server', ExampleServer::class);

    $server = $registrar->getLocalServer('test-server');

    expect($server)->toBeCallable();
});

it('returns null for non-existent local server', function (): void {
    $registrar = new Registrar;

    $server = $registrar->getLocalServer('non-existent');

    expect($server)->toBeNull();
});

it('registers a web server and retrieves it', function (): void {
    $registrar = new Registrar;

    $route = $registrar->web('/api/mcp', ExampleServer::class);

    $webServer = $registrar->getWebServer('api/mcp');

    expect($webServer)->toBeInstanceOf(Illuminate\Routing\Route::class);
    expect($webServer)->toBe($route);
});

it('returns null for non-existent web server', function (): void {
    $registrar = new Registrar;

    $server = $registrar->getWebServer('non-existent');

    expect($server)->toBeNull();
});

it('returns all registered servers', function (): void {
    $registrar = new Registrar;

    $registrar->local('local-server', ExampleServer::class);
    $registrar->web('/web/mcp', ExampleServer::class);

    $servers = $registrar->servers();

    expect($servers)->toHaveCount(2);
    expect($servers)->toHaveKey('local-server');
    expect($servers)->toHaveKey('web/mcp');
});

it('registers oauth routes', function (): void {
    $registrar = new Registrar;

    $registrar->oauthRoutes();

    // Get the registered routes
    $routes = Route::getRoutes();
    $hasProtectedResource = false;
    $hasAuthServer = false;

    foreach ($routes as $route) {
        if ($route->getName() === 'mcp.oauth.protected-resource') {
            $hasProtectedResource = true;
        }

        if ($route->getName() === 'mcp.oauth.authorization-server') {
            $hasAuthServer = true;
        }
    }

    expect($hasProtectedResource)->toBeTrue();
    expect($hasAuthServer)->toBeTrue();
});

it('registers oauth routes with custom prefix', function (): void {
    $registrar = new Registrar;

    $registrar->oauthRoutes('custom-oauth');

    // Get the registered routes
    $routes = Route::getRoutes();
    $hasProtectedResource = false;
    $hasAuthServer = false;
    $hasRegisterRoute = false;

    foreach ($routes as $route) {
        if ($route->getName() === 'mcp.oauth.protected-resource') {
            $hasProtectedResource = true;
        }

        if ($route->getName() === 'mcp.oauth.authorization-server') {
            $hasAuthServer = true;
        }

        if ($route->uri() === 'custom-oauth/register') {
            $hasRegisterRoute = true;
        }
    }

    expect($hasProtectedResource)->toBeTrue();
    expect($hasAuthServer)->toBeTrue();
    expect($hasRegisterRoute)->toBeTrue();
});

it('does not override an existing exact oauth authorization server route', function (): void {
    Route::get('/.well-known/oauth-authorization-server', fn () => response()->json(['existing' => true]));
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $response = $this->getJson('/.well-known/oauth-authorization-server');

    $response->assertStatus(200);
    $response->assertJson(['existing' => true]);

    $nestedResponse = $this->getJson('/.well-known/oauth-authorization-server/mcp/weather');

    $nestedResponse->assertStatus(200);
    $nestedResponse->assertJson([
        'issuer' => url('/'),
        'registration_endpoint' => url('oauth/register'),
        'scopes_supported' => ['mcp:use'],
    ]);
});

it('does not override an existing exact oauth protected resource route', function (): void {
    Route::get('/.well-known/oauth-protected-resource', fn () => response()->json(['existing' => true]));
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $response = $this->getJson('/.well-known/oauth-protected-resource');

    $response->assertStatus(200);
    $response->assertJson(['existing' => true]);

    $nestedResponse = $this->getJson('/.well-known/oauth-protected-resource/mcp/weather');

    $nestedResponse->assertStatus(200);
    $nestedResponse->assertJson([
        'resource' => url('/mcp/weather'),
        'authorization_servers' => [url('/')],
        'scopes_supported' => ['mcp:use'],
    ]);
});

it('resolves the nested protected resource path when a route parameter precedes it', function (): void {
    Route::group(['domain' => '{account}.example.com'], function (): void {
        (new Registrar)->oauthRoutes();
    });

    $response = $this->getJson('http://tenant.example.com/.well-known/oauth-protected-resource/mcp/server');

    $response->assertStatus(200);
    $response->assertJson([
        'resource' => 'http://tenant.example.com/mcp/server',
    ]);
});

it('adds mcp scope when passport is available', function (): void {
    if (! class_exists(Passport::class)) {
        require_once __DIR__.'/../../Fixtures/PassportPassport.php';
    }

    $registrar = new Registrar;

    // Clear any existing scopes
    Passport::$scopes = [];

    $registrar->oauthRoutes();

    expect(Passport::$scopes)->toHaveKey('mcp:use');
    expect(Passport::$scopes['mcp:use'])->toBe('Use MCP server');
});

it('does not duplicate mcp scope if already exists', function (): void {
    if (! class_exists(Passport::class)) {
        require_once __DIR__.'/../../Fixtures/PassportPassport.php';
    }

    $registrar = new Registrar;

    // Set existing scope
    Passport::$scopes = ['mcp:use' => 'Existing MCP scope'];

    $registrar->oauthRoutes();

    // Should not overwrite existing scope
    expect(Passport::$scopes['mcp:use'])->toBe('Existing MCP scope');
});

it('handles oauth registration endpoint', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);
    $response->assertJson([
        'client_id' => 'test-client-id',
        'grant_types' => ['authorization_code'],
        'response_types' => ['code'],
        'redirect_uris' => ['http://localhost:3000/callback'],
        'scope' => 'mcp:use',
        'token_endpoint_auth_method' => 'none',
    ]);
});

it('ignores registration metadata when the client is not an eloquent model', function (): void {
    ensureMockClientRepository();
    (new Registrar)->oauthRoutes();
    $this->app->instance(ClientRepository::class, new ClientRepository);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
        'logo_uri' => 'https://example.com/logo.png',
        'client_uri' => 'https://example.com',
    ])->assertCreated()->assertJsonMissingPath('logo_uri')->assertJsonMissingPath('client_uri');
});

it('persists and returns supported registration metadata', function (array $expected): void {
    config()->set('passport.connection', 'clients');
    $repository = prepareOauthRegistration(metadataColumns: array_keys($expected));

    $response = $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
        'logo_uri' => 'https://example.com/logo.png',
        'client_uri' => 'http://example.com',
    ])->assertCreated();

    expect($response->collect()->only(['logo_uri', 'client_uri'])->all())->toBe($expected)
        ->and($repository->client->fresh()->only(array_keys($expected)))->toBe($expected);
})->with([
    'both columns' => [['logo_uri' => 'https://example.com/logo.png', 'client_uri' => 'http://example.com']],
    'logo only' => [['logo_uri' => 'https://example.com/logo.png']],
    'website only' => [['client_uri' => 'http://example.com']],
    'neither column' => [[]],
]);

it('omits missing or null registration metadata from the response', function (array $metadata): void {
    $repository = prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
        ...$metadata,
    ])->assertCreated()->assertJsonMissingPath('logo_uri')->assertJsonMissingPath('client_uri');

    expect($repository->client->fresh()->only(['logo_uri', 'client_uri']))
        ->toBe(['logo_uri' => null, 'client_uri' => null]);
})->with([
    'omitted' => [[]],
    'null' => [['logo_uri' => null, 'client_uri' => null]],
]);

it('rejects invalid registration metadata before creating a client', function (string $attribute, mixed $value): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
        $attribute => $value,
    ])->assertBadRequest()->assertJson(['error' => 'invalid_client_metadata']);

    $this->assertDatabaseCount('oauth_clients', 0);
})->with(['logo_uri', 'client_uri'])->with([
    'invalid URL' => ['not-a-url'],
    'unsupported scheme' => ['ftp://example.com/logo.png'],
    'non-string' => [['https://example.com']],
    'too long' => ['https://example.com/'.str_repeat('a', 2030)],
]);

it('rejects non-string redirect URIs before creating a client', function (): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => [42],
    ])->assertBadRequest()->assertJson(['error' => 'invalid_redirect_uri']);

    $this->assertDatabaseCount('oauth_clients', 0);
});

it('rejects too many or too long redirect URIs before creating a client', function (array $redirectUris): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => $redirectUris,
    ])->assertBadRequest()->assertJson(['error' => 'invalid_redirect_uri']);

    $this->assertDatabaseCount('oauth_clients', 0);
})->with([
    'too many' => [array_map(fn (int $i): string => "https://example.com/callback/{$i}", range(1, 11))],
    'too long' => [['https://example.com/'.str_repeat('a', 1005)]],
]);

it('accepts up to ten redirect URIs', function (): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => array_map(fn (int $i): string => "https://example.com/callback/{$i}", range(1, 10)),
    ])->assertCreated();
});

it('keeps redirect errors ahead of metadata errors', function (): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['not-a-url'],
        'logo_uri' => 'not-a-url',
    ])->assertBadRequest()->assertExactJson([
        'error' => 'invalid_redirect_uri',
        'error_description' => 'redirect_uris.0 is not a valid URL.',
    ]);
});

it('describes the redirect error when an earlier rule also fails', function (): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'client_name' => 123,
        'redirect_uris' => ['not-a-url'],
    ])->assertBadRequest()->assertExactJson([
        'error' => 'invalid_redirect_uri',
        'error_description' => 'redirect_uris.0 is not a valid URL.',
    ]);
});

it('renders client metadata on the authorize view', function (array $metadataColumns, array $attributes, array $expected, array $missing): void {
    $this->withoutVite();
    prepareOauthRegistration(metadataColumns: $metadataColumns);
    Route::post('oauth/authorize', fn (): null => null)->name('passport.authorizations.approve');
    Route::delete('oauth/authorize', fn (): null => null)->name('passport.authorizations.deny');
    Model::preventAccessingMissingAttributes();

    $client = Passport::client()->forceFill(['id' => 'client-id', 'name' => 'Example', 'grant_types' => [], 'redirect_uris' => [], ...$attributes]);
    $client->save();

    $html = view('mcp::authorize', [
        'client' => $client->fresh(),
        'user' => (object) ['email' => 'user@example.com'],
        'scopes' => [],
        'authToken' => 'token',
        'appearance' => 'light',
    ])->render();

    Model::preventAccessingMissingAttributes(false);

    foreach ($expected as $fragment) {
        expect($html)->toContain($fragment);
    }

    foreach ($missing as $fragment) {
        expect($html)->not->toContain($fragment);
    }
})->with([
    'with metadata' => [
        ['logo_uri', 'client_uri'],
        ['logo_uri' => 'https://example.com/logo.png', 'client_uri' => 'https://example.com'],
        ['<img src="https://example.com/logo.png"', '<a href="https://example.com"'],
        ['h-12 w-12 text-primary'],
    ],
    'without columns' => [
        [],
        [],
        ['h-12 w-12 text-primary'],
        ['<img', '<a href='],
    ],
]);

it('returns metadata transformed by a custom client model', function (): void {
    $repository = prepareOauthRegistration(clientModel: CustomPassportClient::class);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
        'logo_uri' => 'https://example.com/LOGO.png',
    ])->assertCreated()->assertJsonPath('logo_uri', 'https://example.com/logo.png');

    expect($repository->client->fresh()->logo_uri)->toBe('https://example.com/logo.png');
});

it('persists the advertised mcp scope when passport clients are scope-restricted by default', function (): void {
    ensureMockClientRepository();

    createOauthClientsTable(withScopesColumn: true, scopesDefault: '[]');
    $clientRepository = databaseClientRepository();
    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);
    $response->assertJson(['scope' => 'mcp:use']);

    expect($clientRepository->client->fresh()?->scopes)->toBe(['mcp:use']);
});

it('preserves scopes granted at creation when persisting the mcp scope', function (): void {
    ensureMockClientRepository();

    createOauthClientsTable(withScopesColumn: true);
    $clientRepository = databaseClientRepository(initialScopes: ['custom:scope']);
    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);

    expect($clientRepository->client->fresh()?->scopes)->toBe(['custom:scope', 'mcp:use']);
});

it('does not duplicate the mcp scope when it was already granted at creation', function (): void {
    ensureMockClientRepository();

    createOauthClientsTable(withScopesColumn: true);
    $clientRepository = databaseClientRepository(initialScopes: ['mcp:use']);
    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);

    expect($clientRepository->client->fresh()?->scopes)->toBe(['mcp:use']);
});

it('leaves passport clients unrestricted when the scopes value is null', function (): void {
    ensureMockClientRepository();

    createOauthClientsTable(withScopesColumn: true);
    $clientRepository = databaseClientRepository();
    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);
    $response->assertJson(['scope' => 'mcp:use']);

    expect($clientRepository->client->fresh()?->scopes)->toBeNull();
});

it('leaves passport clients unrestricted when client scopes are not enabled', function (): void {
    ensureMockClientRepository();

    createOauthClientsTable(withScopesColumn: false);
    $clientRepository = databaseClientRepository();
    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);
    $response->assertJson(['scope' => 'mcp:use']);

    expect($clientRepository->client->fresh()?->getAttributes())->not->toHaveKey('scopes');
});

it('falls back to the redirect host when no client name is provided', function (): void {
    $clientRepository = new class
    {
        public ?string $capturedName = null;

        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): stdClass
        {
            $this->capturedName = $name;

            return (object) [
                'id' => 'test-client-id',
                'grant_types' => ['authorization_code'],
                'redirect_uris' => $redirectUris,
            ];
        }
    };

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
    ]);

    $response->assertStatus(201);

    expect($clientRepository->capturedName)->toBe('example.com');
});

it('returns invalid_client_metadata when client metadata is invalid', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => str_repeat('a', 256),
        'redirect_uris' => ['https://example.com/callback'],
    ]);

    $response->assertStatus(400);
    $response->assertJson([
        'error' => 'invalid_client_metadata',
    ]);
});

it('preserves a falsy client name for oauth registration', function (): void {
    $clientRepository = new class
    {
        public ?string $capturedName = null;

        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): stdClass
        {
            $this->capturedName = $name;

            return (object) [
                'id' => 'test-client-id',
                'grant_types' => ['authorization_code'],
                'redirect_uris' => $redirectUris,
            ];
        }
    };

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => '0',
        'redirect_uris' => ['https://example.com/callback'],
    ]);

    $response->assertStatus(201);

    expect($clientRepository->capturedName)->toBe('0');
});

it('falls back to the legacy name field for oauth registration', function (): void {
    $clientRepository = new class
    {
        public ?string $capturedName = null;

        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): stdClass
        {
            $this->capturedName = $name;

            return (object) [
                'id' => 'test-client-id',
                'grant_types' => ['authorization_code'],
                'redirect_uris' => $redirectUris,
            ];
        }
    };

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'name' => 'Legacy Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);

    expect($clientRepository->capturedName)->toBe('Legacy Client');
});

it('prefers client_name over name for oauth registration', function (): void {
    $clientRepository = new class
    {
        public ?string $capturedName = null;

        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): stdClass
        {
            $this->capturedName = $name;

            return (object) [
                'id' => 'test-client-id',
                'grant_types' => ['authorization_code'],
                'redirect_uris' => $redirectUris,
            ];
        }
    };

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, $clientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Preferred Client',
        'name' => 'Legacy Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);

    expect($clientRepository->capturedName)->toBe('Preferred Client');
});

it('handles oauth registration with allowed domains', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', ['http://localhost:3000/']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);
    $response->assertJson([
        'client_id' => 'test-client-id',
        'grant_types' => ['authorization_code'],
        'response_types' => ['code'],
        'redirect_uris' => ['http://localhost:3000/callback'],
        'scope' => 'mcp:use',
        'token_endpoint_auth_method' => 'none',
    ]);
});

it('registers concrete redirect URIs matching wildcard patterns', function (string $domain, string $redirect): void {
    $repository = prepareOauthRegistration(metadataColumns: []);

    config()->set('mcp.redirect_domains', [$domain]);

    $this->postJson('/oauth/register', ['redirect_uris' => [$redirect]])
        ->assertCreated()
        ->assertJsonPath('redirect_uris', [$redirect]);

    expect($repository->client->fresh()->redirect_uris)->toBe([$redirect]);
})->with([
    'wildcard path' => [
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-*',
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-123-app_example_com',
    ],
    'wildcard host' => [
        'https://*.example.com/*',
        'https://tenant.example.com/oauth/callback',
    ],
    'wildcard host and path' => [
        'https://*.example.com/callback-*',
        'https://tenant.example.com/callback-123',
    ],
    'wildcard host without a path' => [
        'https://*.example.com',
        'https://tenant.example.com/oauth/callback',
    ],
    'wildcard path with a query' => [
        'https://*.example.com/*',
        'https://tenant.example.com/oauth/callback?state=1',
    ],
    'wildcard host in a different case' => [
        'https://*.example.com/*',
        'https://Tenant.Example.com/oauth/callback',
    ],
]);

it('rejects redirect URIs outside permitted wildcard patterns', function (string $domain, string $redirect): void {
    prepareOauthRegistration(metadataColumns: []);

    config()->set('mcp.redirect_domains', [$domain]);

    $this->postJson('/oauth/register', ['redirect_uris' => [$redirect]])
        ->assertBadRequest()
        ->assertJsonPath('error', 'invalid_redirect_uri');

    expect(Client::count())->toBe(0);
})->with([
    'plain http to a remote host' => ['*', 'http://evil.example/cb'],
    'different path' => [
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-*',
        'https://oauth-redirect.googleusercontent.com/r/another-project',
    ],
    'configured host suffix appears only in the path' => [
        'https://*.example.com/*',
        'https://outside.example/callback.example.com/oauth',
    ],
    'configured path suffix appears only in the query' => [
        'https://example.com/callback-*/finish',
        'https://example.com/callback-123?next=/finish',
    ],
    'dot segments escape the wildcard path' => [
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-*',
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-1/../../r/other',
    ],
    'encoded dot segments escape the wildcard path' => [
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-*',
        'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-1/%2e%2e%2F%2e%2e%2Fr/other',
    ],
]);

it('allows localhost with dynamic port when localhost is in redirect_domains', function (string $uri): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', ['https://example.com', 'http://localhost']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => [$uri],
    ]);

    $response->assertStatus(201);
})->with([
    'localhost' => ['http://localhost:18293/callback'],
    '127.0.0.1' => ['http://127.0.0.1:29100/callback'],
    'IPv6 loopback' => ['http://[::1]:39201/callback'],
]);

it('rejects localhost with dynamic port when localhost is not in redirect_domains', function (string $uri): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', ['https://example.com']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => [$uri],
    ]);

    $response->assertStatus(400);
})->with([
    'localhost' => ['http://localhost:18293/callback'],
    '127.0.0.1' => ['http://127.0.0.1:29100/callback'],
    'IPv6 loopback' => ['http://[::1]:39201/callback'],
]);

it('does not allow non-localhost URLs when localhost is in redirect_domains', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', ['https://example.com', 'http://localhost']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://evil.com:18293/callback'],
    ]);

    $response->assertStatus(400);
});

it('rejects redirect URIs with userinfo', function (string $uri, array $domains): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', $domains);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => [$uri],
    ]);

    $response->assertStatus(400)
        ->assertJson(['error' => 'invalid_redirect_uri']);
})->with([
    ['http://localhost:53123@evil.example/cb', ['https://example.com', 'http://localhost']],
    ['http://127.0.0.1:1@evil.example/cb', ['https://example.com', 'http://127.0.0.1']],
    ['http://localhost@evil.example/cb', ['https://example.com', 'http://localhost']],
    ['https://example.com@evil.example/cb', ['https://example.com']],
    ['https://user:pass@example.com/cb', ['*']],
]);

it('rejects redirect URIs with a fragment', function (string $uri, array $domains): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', $domains);
    config()->set('mcp.custom_schemes', ['cursor']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => [$uri],
    ]);

    $response->assertStatus(400)
        ->assertJson(['error' => 'invalid_redirect_uri']);
})->with([
    ['https://example.com/callback#https://evil.example', ['https://example.com']],
    ['https://example.com/callback#', ['https://example.com']],
    ['http://localhost:53123/callback#frag', ['http://localhost']],
    ['https://example.com/callback#frag', ['*']],
    ['cursor://callback#frag', []],
]);

it('does not allow https localhost URLs via localhost redirect domain', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', ['https://example.com', 'http://localhost']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['https://localhost:18293/callback'],
    ]);

    $response->assertStatus(400);
});

it('allows all localhost hosts when any localhost variant is in redirect_domains', function (string $configDomain): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', [$configDomain]);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:18293/callback'],
    ]);

    $response->assertStatus(201);
})->with([
    'http://127.0.0.1' => ['http://127.0.0.1'],
    'http://[::1]' => ['http://[::1]'],
    'localhost without scheme' => ['localhost'],
]);

it('handles oauth registration with incorrect redirect domain', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.redirect_domains', ['http://allowed-domain.com/']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://not-allowed.com/callback'],
    ]);

    $response->assertStatus(400);
});

it('handles oauth discovery with multi-segment paths', function (): void {
    // Fake Passport's routes so the oauthRoutes() helper can resolve them.
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    // Test protected resource endpoint with multi-segment path
    $response = $this->getJson('/.well-known/oauth-protected-resource/mcp/weather');

    $response->assertStatus(200);
    $response->assertJson([
        'resource' => url('/mcp/weather'),
        'authorization_servers' => [url('/')],
        'scopes_supported' => ['mcp:use'],
    ]);

    // Test authorization server endpoint with multi-segment path
    $response = $this->getJson('/.well-known/oauth-authorization-server/mcp/weather');

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'issuer',
        'authorization_endpoint',
        'token_endpoint',
        'registration_endpoint',
        'response_types_supported',
        'code_challenge_methods_supported',
        'scopes_supported',
        'grant_types_supported',
    ]);
    $response->assertJson([
        'issuer' => url('/'),
        'scopes_supported' => ['mcp:use'],
        'response_types_supported' => ['code'],
        'code_challenge_methods_supported' => ['S256'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
    ]);
});

it('handles oauth discovery with single segment paths', function (): void {
    // Fake Passport's routes so the oauthRoutes() helper can resolve them.
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    // Test backward compatibility with single-segment paths
    $response = $this->getJson('/.well-known/oauth-protected-resource/mcp');

    $response->assertStatus(200);
    $response->assertJson([
        'resource' => url('/mcp'),
        'authorization_servers' => [url('/')],
        'scopes_supported' => ['mcp:use'],
    ]);

    $response = $this->getJson('/.well-known/oauth-authorization-server/mcp');

    $response->assertStatus(200);
    $response->assertJson([
        'issuer' => url('/'),
    ]);
});

it('handles oauth discovery with no path', function (): void {
    // Fake Passport's routes so the oauthRoutes() helper can resolve them.
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    // Test with no path (root)
    $response = $this->getJson('/.well-known/oauth-protected-resource');

    $response->assertStatus(200);
    $response->assertJson([
        'resource' => url('/'),
        'authorization_servers' => [url('/')],
        'scopes_supported' => ['mcp:use'],
    ]);

    $response = $this->getJson('/.well-known/oauth-authorization-server');

    $response->assertStatus(200);
    $response->assertJson([
        'issuer' => url('/'),
    ]);
});

it('handles authorization server discovery with an encoded trailing slash', function (): void {
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $response = $this->getJson('/.well-known/oauth-authorization-server%2F');

    $response->assertStatus(200);
    $response->assertJson([
        'issuer' => url('/'),
    ]);
});

it('uses configured authorization_server for authorization_servers field', function (): void {
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.authorization_server', 'https://auth.example.com');

    $response = $this->getJson('/.well-known/oauth-protected-resource/mcp');

    $response->assertStatus(200);
    $response->assertJson([
        'resource' => url('/mcp'),
        'authorization_servers' => ['https://auth.example.com'],
    ]);
});

it('uses configured authorization_server as issuer in authorization server metadata', function (): void {
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.authorization_server', 'https://auth.example.com');

    $response = $this->getJson('/.well-known/oauth-authorization-server');

    $response->assertStatus(200);
    $response->assertJson([
        'issuer' => 'https://auth.example.com',
    ]);
});

it('accepts custom scheme redirect URIs when the scheme is configured', function (string $uri): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.custom_schemes', ['cursor', 'vscode', 'claude']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Desktop Client',
        'redirect_uris' => [$uri],
    ]);

    $response->assertStatus(201);
    $response->assertJson([
        'client_id' => 'test-client-id',
        'redirect_uris' => [$uri],
    ]);
})->with([
    'cursor scheme' => ['cursor://anysphere.cursor-mcp/oauth/callback'],
    'vscode scheme' => ['vscode://extension.mcp/callback'],
    'claude scheme' => ['claude://desktop.app/oauth/callback'],
]);

it('rejects custom scheme redirect URIs when the scheme is not configured', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.custom_schemes', []);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Desktop Client',
        'redirect_uris' => ['cursor://anysphere.cursor-mcp/oauth/callback'],
    ]);

    $response->assertStatus(400);
});

it('rejects custom scheme redirect URIs when a different scheme is configured', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.custom_schemes', ['vscode']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Desktop Client',
        'redirect_uris' => ['cursor://anysphere.cursor-mcp/oauth/callback'],
    ]);

    $response->assertStatus(400);
});

it('rejects custom scheme redirect URIs with missing host', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.custom_schemes', ['cursor']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Desktop Client',
        'redirect_uris' => ['cursor:///callback'],
    ]);

    $response->assertStatus(400);
});

it('still allows standard http URLs when custom schemes are configured', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    config()->set('mcp.custom_schemes', ['cursor']);

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Web Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);

    $response->assertStatus(201);
});

it('returns json validation errors even without Accept application/json header', function (): void {
    ensureMockClientRepository();

    $registrar = new Registrar;
    $registrar->oauthRoutes();

    $this->app->instance(ClientRepository::class, new ClientRepository);

    $response = $this->post('/oauth/register', [
        'redirect_uris' => ['not-a-valid-url'],
    ], ['Accept' => '*/*']);

    $response->assertStatus(400);
    $response->assertHeader('Content-Type', 'application/json');
    $response->assertJsonStructure(['error', 'error_description']);
});

it('does not register the client registration route when registration is disabled', function (): void {
    (new Registrar)->oauthRoutes(registration: false);

    $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['https://example.com/callback'],
    ])->assertNotFound();
});

it('omits the registration endpoint from the metadata when registration is disabled', function (string $uri): void {
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    (new Registrar)->oauthRoutes(registration: false);

    $response = $this->getJson($uri);

    $response->assertStatus(200);
    $response->assertJsonMissingPath('registration_endpoint');
    $response->assertJson([
        'issuer' => url('/'),
        'authorization_endpoint' => url('/oauth/authorize'),
        'token_endpoint' => url('/oauth/token'),
        'scopes_supported' => ['mcp:use'],
        'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
    ]);
})->with([
    '/.well-known/oauth-authorization-server',
    '/.well-known/oauth-authorization-server/mcp/weather',
]);

it('advertises the registration endpoint under a custom prefix', function (): void {
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    (new Registrar)->oauthRoutes('custom-oauth');

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('registration_endpoint', url('custom-oauth/register'));
});

it('advertises a custom registration route when registration is disabled', function (): void {
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');

    (new Registrar)->oauthRoutes(registration: false);

    Route::post('/clients/register', OAuthRegisterController::class)
        ->middleware('throttle:60,1')
        ->name('mcp.oauth.register');

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertStatus(200)
        ->assertJsonPath('registration_endpoint', url('clients/register'));
});

it('registers a stateless client without storing it', function (): void {
    $repository = prepareStatelessRegistration();

    $this->postJson('/oauth/register', [
        'client_name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
        'logo_uri' => 'https://example.com/logo.png',
    ])->assertCreated()->assertExactJson([
        'client_id' => 'sc_1',
        'grant_types' => ['authorization_code', 'refresh_token'],
        'response_types' => ['code'],
        'redirect_uris' => ['http://localhost:3000/callback'],
        'scope' => 'mcp:use',
        'token_endpoint_auth_method' => 'none',
        'logo_uri' => 'https://example.com/logo.png',
    ]);

    expect($repository->calls)->toBe([[
        'name' => 'Test Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
        'attributes' => ['logo_uri' => 'https://example.com/logo.png'],
    ]]);

    $this->assertDatabaseCount('oauth_clients', 0);
});

it('only passes stateless client metadata the clients table can store', function (): void {
    $repository = prepareStatelessRegistration(metadataColumns: ['client_uri']);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
        'logo_uri' => 'https://example.com/logo.png',
        'client_uri' => 'https://example.com',
    ])->assertCreated()->assertJsonMissingPath('logo_uri')->assertJsonPath('client_uri', 'https://example.com');

    expect($repository->calls[0]['attributes'])->toBe(['client_uri' => 'https://example.com']);
});

it('returns stateless client metadata transformed by a custom client model', function (): void {
    config()->set('database.connections.clients', ['driver' => 'sqlite', 'database' => ':memory:']);
    $repository = prepareStatelessRegistration(clientModel: CustomPassportClient::class);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['https://example.com/callback'],
        'logo_uri' => 'https://example.com/LOGO.png',
    ])->assertCreated()->assertJsonPath('logo_uri', 'https://example.com/logo.png');

    expect($repository->calls[0]['attributes'])->toBe(['logo_uri' => 'https://example.com/LOGO.png']);
});

it('returns stateless redirect uris sent as an object as a list', function (): void {
    $repository = prepareStatelessRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['primary' => 'https://example.com/callback'],
    ])->assertCreated()->assertJsonPath('redirect_uris', ['https://example.com/callback']);

    expect($repository->calls[0])
        ->name->toBe('example.com')
        ->redirect_uris->toBe(['https://example.com/callback']);
});

it('stores redirect uris sent as an object as a list', function (): void {
    $repository = prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['primary' => 'https://example.com/callback'],
    ])->assertCreated()->assertJsonPath('redirect_uris', ['https://example.com/callback']);

    expect($repository->client)
        ->name->toBe('example.com')
        ->redirect_uris->toBe(['https://example.com/callback']);
});

it('uses stateless clients when the scopes column has no default', function (): void {
    $repository = prepareStatelessRegistration(withScopesColumn: true);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'sc_1');

    expect($repository->calls)->toHaveCount(1);
    $this->assertDatabaseCount('oauth_clients', 0);
});

it('falls back to stored clients when stateless clients would lose the mcp scope', function (array $options): void {
    $repository = prepareStatelessRegistration(...$options);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'test-client-id');

    expect($repository->calls)->toBe([]);
})->with([
    'scopes column default' => [['withScopesColumn' => true, 'scopesDefault' => '[]']],
    'client model default' => [['withScopesColumn' => true, 'clientModel' => PassportClientWithDefaultScopes::class]],
]);

it('falls back to stored clients when the clients table has no grant types column', function (): void {
    $repository = prepareStatelessRegistration(withGrantTypesColumn: false);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'test-client-id');

    expect($repository->calls)->toBe([]);
});

it('falls back to stored clients when passport clients do not use uuids', function (): void {
    $repository = prepareStatelessRegistration();
    Passport::$clientUuids = false;

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'test-client-id');

    expect($repository->calls)->toBe([]);
});

it('falls back to stored clients when stateless clients are disabled', function (): void {
    $repository = prepareStatelessRegistration();
    config()->set('mcp.stateless_clients', false);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'test-client-id');

    expect($repository->calls)->toBe([]);
});

it('falls back to stored clients when the client repository customizes client creation', function (): void {
    prepareStatelessRegistration();
    $repository = new class extends ClientRepository
    {
        public bool $statelessCalled = false;

        public function createStatelessAuthorizationCodeGrantClient(string $name, array $redirectUris, array $attributes = []): string
        {
            $this->statelessCalled = true;

            return 'sc_1';
        }

        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): stdClass
        {
            return (object) ['id' => 'custom-client-id', 'grant_types' => ['authorization_code'], 'redirect_uris' => $redirectUris];
        }
    };
    app()->instance(ClientRepository::class, $repository);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'custom-client-id');

    expect($repository->statelessCalled)->toBeFalse();
});

it('falls back to stored clients when the client repository customizes the create method', function (): void {
    prepareStatelessRegistration();
    $repository = new class extends ClientRepository
    {
        public bool $statelessCalled = false;

        public function createStatelessAuthorizationCodeGrantClient(string $name, array $redirectUris, array $attributes = []): string
        {
            $this->statelessCalled = true;

            return 'sc_1';
        }

        protected function create(string $name, array $grantTypes, array $redirectUris = []): stdClass
        {
            return (object) ['id' => 'custom-client-id', 'grant_types' => $grantTypes, 'redirect_uris' => $redirectUris];
        }
    };
    app()->instance(ClientRepository::class, $repository);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'test-client-id');

    expect($repository->statelessCalled)->toBeFalse();
});

it('falls back to stored clients when the client model has creation listeners', function (string $event): void {
    $repository = prepareStatelessRegistration();
    Client::{$event}(fn (): null => null);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'test-client-id');

    expect($repository->calls)->toBe([]);
})->with(['creating', 'created', 'saving', 'saved']);

it('uses stateless clients when only wildcard model listeners are registered', function (): void {
    $repository = prepareStatelessRegistration();
    app('events')->listen('eloquent.*', fn (): null => null);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertCreated()->assertJsonPath('client_id', 'sc_1');

    expect($repository->calls)->toHaveCount(1);
});

it('detects database scope defaults across drivers', function (string $default, bool $expected): void {
    ensureMockClientRepository();

    $controller = new class extends OAuthRegisterController
    {
        public function hasDefault(string $default): bool
        {
            return $this->hasDefaultClientScopes(new Client, $default);
        }
    };

    expect($controller->hasDefault($default))->toBe($expected);
})->with([
    'empty' => ['', false],
    'null' => ['NULL', false],
    'sql server null' => ['(NULL)', false],
    'postgres null' => ['NULL::json', false],
    'quoted' => ["'[]'", true],
    'sql server' => ["('[]')", true],
    'postgres' => ["'[]'::json", true],
    'mysql expression' => ['(json_array())', true],
    'mysql charset literal' => ["_utf8mb4'[]'", true],
]);

it('returns a server error when the stateless client cannot be created', function (): void {
    ensureMockClientRepository();
    createOauthClientsTable(withScopesColumn: false);
    app()->instance(ClientRepository::class, new class extends ClientRepository
    {
        public function createStatelessAuthorizationCodeGrantClient(string $name, array $redirectUris, array $attributes = []): string
        {
            throw new RuntimeException('Encryption failed.');
        }
    });
    (new Registrar)->oauthRoutes();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
    ])->assertStatus(500)->assertExactJson([
        'error' => 'server_error',
        'error_description' => 'The client could not be registered.',
    ]);
});

it('registers the client metadata resolver and advertises support', function (): void {
    ensureMockClientRepository();
    installPassportVersion('13.15.0.0');
    createOauthClientsTable(withScopesColumn: false);
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');
    config()->set('mcp.client_metadata_documents', true);

    (new Registrar)->oauthRoutes();

    expect((new ReflectionFunction(Passport::$clientResolver))->getClosureThis())->toBeInstanceOf(ClientMetadataResolver::class);

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('client_id_metadata_document_supported', true);
});

it('does not register the client metadata resolver when the option is off', function (): void {
    ensureMockClientRepository();
    installPassportVersion('13.15.0.0');
    config()->set('mcp.client_metadata_documents', false);

    (new Registrar)->oauthRoutes();

    expect(Passport::$clientResolver)->toBeNull();
});

it('does not advertise client metadata documents when they cannot be used', function (Closure $setup): void {
    ensureMockClientRepository();
    installPassportVersion('13.15.0.0');
    createOauthClientsTable(withScopesColumn: false);
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');
    config()->set('mcp.client_metadata_documents', true);

    $setup();
    (new Registrar)->oauthRoutes();

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonMissingPath('client_id_metadata_document_supported');
})->with([
    'disabled' => [fn () => config()->set('mcp.client_metadata_documents', false)],
    'older passport' => [fn () => installPassportVersion('13.14.0.0')],
    'no client uuids' => [fn (): false => Passport::$clientUuids = false],
    'proxy' => [fn (): bool => putenv('HTTPS_PROXY=http://proxy.test:3128')],
    'no grant types column' => [fn () => createOauthClientsTable(withScopesColumn: false, withGrantTypesColumn: false)],
    'custom client lookup' => [fn () => app()->instance(ClientRepository::class, new class extends ClientRepository
    {
        public function find(string|int $id): ?Client
        {
            return null;
        }
    })],
]);

it('stops advertising client metadata documents once they are disabled', function (): void {
    ensureMockClientRepository();
    installPassportVersion('13.15.0.0');
    createOauthClientsTable(withScopesColumn: false);
    Route::get('/oauth/authorize')->name('passport.authorizations.authorize');
    Route::post('/oauth/token')->name('passport.token');
    config()->set('mcp.client_metadata_documents', true);

    (new Registrar)->oauthRoutes();
    config()->set('mcp.client_metadata_documents', false);

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonMissingPath('client_id_metadata_document_supported');
});

it('registers a confidential client when a secret auth method is requested', function (string $method): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'client_name' => 'Copilot',
        'redirect_uris' => ['http://localhost:3000/callback'],
        'token_endpoint_auth_method' => $method,
    ])->assertCreated()->assertExactJson([
        'client_id' => 'test-client-id',
        'grant_types' => ['authorization_code'],
        'response_types' => ['code'],
        'redirect_uris' => ['http://localhost:3000/callback'],
        'scope' => 'mcp:use',
        'token_endpoint_auth_method' => $method,
        'client_secret' => 'test-secret',
        'client_secret_expires_at' => 0,
    ])->assertHeader('Cache-Control', 'no-store, private');
})->with(['client_secret_basic', 'client_secret_post']);

it('registers a public client for none, a missing or an unsupported auth method', function (array $request): void {
    prepareOauthRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
        ...$request,
    ])->assertCreated()
        ->assertJsonPath('token_endpoint_auth_method', 'none')
        ->assertJsonMissingPath('client_secret')
        ->assertJsonMissingPath('client_secret_expires_at');
})->with([
    'none' => [['token_endpoint_auth_method' => 'none']],
    'missing' => [[]],
    'null' => [['token_endpoint_auth_method' => null]],
    'unsupported' => [['token_endpoint_auth_method' => 'private_key_jwt']],
]);

it('stores confidential clients even when stateless clients are available', function (): void {
    $repository = prepareStatelessRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
        'token_endpoint_auth_method' => 'client_secret_post',
    ])->assertCreated()
        ->assertJsonPath('client_id', 'test-client-id')
        ->assertJsonPath('client_secret', 'test-secret');

    expect($repository->calls)->toBe([]);
});

it('keeps using stateless clients for public registrations', function (): void {
    $repository = prepareStatelessRegistration();

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
        'token_endpoint_auth_method' => 'none',
    ])->assertCreated()
        ->assertJsonPath('client_id', 'sc_1')
        ->assertJsonMissingPath('client_secret');

    expect($repository->calls)->toHaveCount(1);
});

it('removes the stored client when a confidential client comes back without a plain secret', function (): void {
    prepareOauthRegistration();
    app()->instance(ClientRepository::class, new class
    {
        public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, $user = null, bool $enableDeviceFlow = false): Model
        {
            $client = Passport::client()->forceFill([
                'id' => 'test-client-id',
                'name' => $name,
                'grant_types' => ['authorization_code'],
                'redirect_uris' => $redirectUris,
            ]);
            $client->save();

            return $client;
        }
    });

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
        'token_endpoint_auth_method' => 'client_secret_basic',
    ])->assertStatus(500)->assertExactJson([
        'error' => 'server_error',
        'error_description' => 'The client could not be registered.',
    ]);

    expect(Passport::client()->newQuery()->count())->toBe(0);
});

it('rejects a non-string token endpoint auth method', function (): void {
    ensureMockClientRepository();
    (new Registrar)->oauthRoutes();
    $this->app->instance(ClientRepository::class, new ClientRepository);

    $this->postJson('/oauth/register', [
        'redirect_uris' => ['http://localhost:3000/callback'],
        'token_endpoint_auth_method' => ['client_secret_post'],
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_client_metadata');
});
