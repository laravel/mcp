<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Http\Kernel;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Mcp\Server\Middleware\AddAuthorizationFramingHeaders;
use Laravel\Mcp\Server\OAuth\ClientMetadataResolver;
use Laravel\Passport\Passport;

it('registers mcp scope during boot', function (): void {
    if (! class_exists(Passport::class)) {
        require_once __DIR__.'/../../Fixtures/PassportPassport.php';
    }

    Passport::$scopes = ['custom' => 'Custom scope'];

    $provider = new McpServiceProvider($this->app);
    $provider->register();
    $provider->boot();

    $this->app->boot();

    expect(Passport::$scopes)->toHaveKey('mcp:use');
    expect(Passport::$scopes['custom'])->toBe('Custom scope');
});

it('registers the client metadata resolver during boot before cached routes are loaded', function (): void {
    if (! class_exists(Passport::class)) {
        require_once __DIR__.'/../../Fixtures/PassportPassport.php';
    }

    InstalledVersions::reload(['versions' => ['laravel/passport' => ['version' => '13.15.0.0']]]);
    Passport::resolveClientsUsing(null);
    config()->set('mcp.client_metadata_documents', true);

    $provider = new McpServiceProvider($this->app);
    $provider->register();
    $provider->boot();

    $this->app->boot();

    expect((new ReflectionFunction(Passport::$clientResolver))->getClosureThis())->toBeInstanceOf(ClientMetadataResolver::class);

    Passport::resolveClientsUsing(null);
    InstalledVersions::reload([]);
});

it('registers the authorization framing middleware globally', function (): void {
    expect(app(Kernel::class)->hasMiddleware(AddAuthorizationFramingHeaders::class))->toBeTrue();
});
