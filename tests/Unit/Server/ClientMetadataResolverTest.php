<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Laravel\Mcp\Client\OAuth\AuthServerDiscovery;
use Laravel\Mcp\Server\OAuth\ClientMetadataResolver;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

const METADATA_URL = 'https://client.example.com/oauth/metadata.json';

beforeEach(function (): void {
    if (! class_exists(Client::class)) {
        require_once __DIR__.'/../../Fixtures/PassportClient.php';
    }

    if (! class_exists(Passport::class)) {
        require_once __DIR__.'/../../Fixtures/PassportPassport.php';
    }

    $schema = Passport::client()->getConnection()->getSchemaBuilder();

    $schema->dropIfExists('oauth_clients');
    $schema->create('oauth_clients', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('name');
        $table->json('redirect_uris');
        $table->json('grant_types')->nullable();
        $table->string('logo_uri')->nullable();
    });
});

function metadataDocument(array $overrides = []): array
{
    return [
        'client_id' => METADATA_URL,
        'client_name' => 'Example Client',
        'redirect_uris' => ['https://client.example.com/callback'],
        'token_endpoint_auth_method' => 'none',
        ...$overrides,
    ];
}

function resolveMetadataClient(string $id = METADATA_URL, ?Client $stored = null): ?Client
{
    return app(ClientMetadataResolver::class)($id, $stored);
}

it('resolves an unsaved client from a metadata document', function (): void {
    Http::fake([METADATA_URL => Http::response(metadataDocument(['logo_uri' => 'https://client.example.com/logo.png']))]);

    $client = resolveMetadataClient();

    expect($client)->toBeInstanceOf(Client::class)
        ->and($client->exists)->toBeFalse()
        ->and($client->name)->toBe('Example Client')
        ->and($client->redirect_uris)->toBe(['https://client.example.com/callback'])
        ->and($client->logo_uri)->toBe('https://client.example.com/logo.png')
        ->and($client->scopes)->toBe(['mcp:use']);
});

it('rejects documents without a client name', function (array $document): void {
    Http::fake([METADATA_URL => Http::response($document)]);

    expect(resolveMetadataClient())->toBeNull();
})->with([
    'missing' => [Arr::except(metadataDocument(), 'client_name')],
    'null' => [metadataDocument(['client_name' => null])],
    'empty' => [metadataDocument(['client_name' => ''])],
    'blank' => [metadataDocument(['client_name' => ' '])],
]);

it('ignores identifiers that are not metadata urls', function (string $id): void {
    Http::fake();

    expect(resolveMetadataClient($id))->toBeNull();

    Http::assertNothingSent();
})->with([
    'uuid' => ['9a3c1b0e-5a2d-4c8e-9b61-2d4f8a6e0c13'],
    'http' => ['http://client.example.com/metadata.json'],
    'no path' => ['https://client.example.com'],
    'root path' => ['https://client.example.com/'],
    'fragment' => ['https://client.example.com/metadata.json#client'],
    'credentials' => ['https://user@client.example.com/metadata.json'],
    'dot segment' => ['https://client.example.com/a/../metadata.json'],
    'encoded dot segment' => ['https://client.example.com/a/%2E%2e/metadata.json'],
    'uppercase scheme' => ['HTTPS://client.example.com/metadata.json'],
    'non default port' => ['https://client.example.com:8443/metadata.json'],
    'trailing dot host' => ['https://client.example.com./metadata.json'],
    'non ascii host' => ['https://сlient.example.com/metadata.json'],
]);

it('ignores metadata urls on the application or authorization server', function (string $id): void {
    URL::forceRootUrl('https://app.example.com');
    config()->set('mcp.authorization_server', 'https://auth.example.com');
    Http::fake();

    expect(resolveMetadataClient($id))->toBeNull();

    Http::assertNothingSent();
})->with([
    'application' => ['https://APP.example.com/oauth/metadata.json'],
    'authorization server' => ['https://auth.example.com/oauth/metadata.json'],
]);

it('does not resolve unsaved clients when the clients table has no grant types column', function (): void {
    $schema = Passport::client()->getConnection()->getSchemaBuilder();
    $schema->table('oauth_clients', fn (Blueprint $table) => $table->dropColumn('grant_types'));
    Http::fake();

    expect(resolveMetadataClient())->toBeNull();

    Http::assertNothingSent();
});

it('rechecks cached documents against the current redirect domains', function (): void {
    Http::fake([METADATA_URL => Http::response(metadataDocument(), 200, ['Cache-Control' => 'max-age=600'])]);

    expect(resolveMetadataClient())->not->toBeNull();

    config()->set('mcp.redirect_domains', ['https://allowed.example.com']);

    expect(resolveMetadataClient())->toBeNull();

    Http::assertSentCount(1);
});

it('uses the last good document when the client is rate limited', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-cache'])
        ->push('', 429);

    resolveMetadataClient();

    expect(resolveMetadataClient()?->name)->toBe('Example Client');
});

it('drops the etag when a changed document has none', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-cache', 'ETag' => '"v1"'])
        ->push(metadataDocument(['client_name' => 'Renamed Client']), 200, ['Cache-Control' => 'no-cache'])
        ->push(metadataDocument(['client_name' => 'Renamed Client']), 200, ['Cache-Control' => 'no-cache']);

    resolveMetadataClient();
    resolveMetadataClient();
    resolveMetadataClient();

    expect(Http::recorded()[2][0]->header('If-None-Match'))->toBe([]);
});

it('rejects invalid metadata documents', function (mixed $body): void {
    Http::fake([METADATA_URL => Http::response($body)]);

    expect(resolveMetadataClient())->toBeNull();
})->with([
    'different client id' => [metadataDocument(['client_id' => 'https://other.example.com/metadata.json'])],
    'missing redirect uris' => [metadataDocument(['redirect_uris' => []])],
    'invalid redirect uri' => [metadataDocument(['redirect_uris' => ['not a url']])],
    'client secret' => [metadataDocument(['client_secret' => 'secret'])],
    'confidential client' => [metadataDocument(['token_endpoint_auth_method' => 'client_secret_basic'])],
    'shared secret preferred over none' => [metadataDocument(['token_endpoint_auth_method' => 'client_secret_basic', 'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic']])],
    'client secret expiry' => [metadataDocument(['client_secret_expires_at' => 0])],
    'shared secret jwt' => [metadataDocument(['token_endpoint_auth_method' => 'client_secret_jwt'])],
    'private key jwt' => [metadataDocument(['token_endpoint_auth_method' => 'private_key_jwt'])],
    'no supported auth method' => [Arr::except(metadataDocument(['token_endpoint_auth_methods_supported' => ['private_key_jwt']]), 'token_endpoint_auth_method')],
    'unsupported grant types' => [metadataDocument(['grant_types' => ['client_credentials']])],
    'unsupported response types' => [metadataDocument(['response_types' => ['token']])],
    'not json' => ['<html></html>'],
    'too large' => [metadataDocument(['client_name' => 'Example', 'padding' => str_repeat('a', 5120)])],
]);

it('accepts documents that support public clients but prefer another auth method', function (): void {
    Http::fake([METADATA_URL => Http::response(metadataDocument([
        'token_endpoint_auth_method' => 'private_key_jwt',
        'token_endpoint_auth_methods_supported' => ['none', 'private_key_jwt'],
    ]))]);

    expect(resolveMetadataClient()?->name)->toBe('Example Client');
});

it('only accepts documents served with an ok status', function (): void {
    Http::fake([METADATA_URL => Http::response(metadataDocument(), 203)]);

    expect(resolveMetadataClient())->toBeNull();
});

it('only allows redirect uris on permitted domains', function (): void {
    config()->set('mcp.redirect_domains', ['https://allowed.example.com']);
    Http::fake([METADATA_URL => Http::response(metadataDocument())]);

    expect(resolveMetadataClient())->toBeNull();
});

it('does not fetch documents from private or unresolvable hosts', function (array $addresses): void {
    AuthServerDiscovery::resolveHostsUsing(fn (string $host): array => $addresses);
    Http::fake();

    expect(resolveMetadataClient())->toBeNull();

    Http::assertNothingSent();
})->with([
    'private' => [['10.0.0.1']],
    'loopback' => [['127.0.0.1']],
    'mixed' => [['93.184.216.34', '169.254.169.254']],
    'unresolvable' => [[]],
]);

it('caches documents for their max age', function (): void {
    $this->freezeTime();
    Http::fake([METADATA_URL => Http::response(metadataDocument(), 200, ['Cache-Control' => 'max-age=600'])]);

    resolveMetadataClient();
    $this->travel(599)->seconds();
    resolveMetadataClient();

    Http::assertSentCount(1);

    $this->travel(2)->seconds();
    resolveMetadataClient();

    Http::assertSentCount(2);
});

it('revalidates stale documents with their etag', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-cache', 'ETag' => '"v1"'])
        ->push('', 304);

    resolveMetadataClient();
    $client = resolveMetadataClient();

    expect($client?->name)->toBe('Example Client');

    Http::assertSent(fn ($request): bool => $request->header('If-None-Match') === ['"v1"']);
});

it('uses the last good document when the client is unavailable', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-cache'])
        ->push('', 503);

    resolveMetadataClient();

    expect(resolveMetadataClient()?->name)->toBe('Example Client');
});

it('forgets documents that are no longer available', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-cache'])
        ->push('', 404)
        ->push('', 503);

    resolveMetadataClient();

    expect(resolveMetadataClient())->toBeNull()
        ->and(resolveMetadataClient())->toBeNull();
});

it('updates the stored client when the document changes', function (): void {
    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Old Name',
        'redirect_uris' => ['https://client.example.com/old', 'https://client.example.com/callback'],
        'logo_uri' => 'https://client.example.com/old.png',
    ]);
    $stored->save();

    Http::fake([METADATA_URL => Http::response(metadataDocument(['client_uri' => 'https://client.example.com', 'logo_uri' => 'https://client.example.com/logo.png']))]);

    $client = resolveMetadataClient(stored: $stored);

    expect($client)->toBe($stored)
        ->and($client->isDirty())->toBeFalse()
        ->and($client->redirect_uris)->toBe(['https://client.example.com/callback'])
        ->and($client->fresh()->name)->toBe('Example Client')
        ->and($client->fresh()->redirect_uris)->toBe(['https://client.example.com/old', 'https://client.example.com/callback'])
        ->and($client->fresh()->logo_uri)->toBe('https://client.example.com/logo.png');
});

it('rejects the stored client when its document is gone', function (): void {
    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Stored Name',
        'redirect_uris' => ['https://client.example.com/callback'],
    ]);
    $stored->save();

    Http::fake([METADATA_URL => Http::response('', 404)]);

    expect(resolveMetadataClient(stored: $stored)?->revoked)->toBeTrue()
        ->and($stored->fresh()->name)->toBe('Stored Name');
});

it('rejects the stored client when its document cannot be fetched and nothing is cached', function (): void {
    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Stored Name',
        'redirect_uris' => ['https://client.example.com/callback'],
    ]);
    $stored->save();

    Http::fake([METADATA_URL => Http::response('', 503)]);

    expect(resolveMetadataClient(stored: $stored)?->revoked)->toBeTrue();
});

it('does not add redirect uris to a stored client', function (): void {
    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Example Client',
        'redirect_uris' => ['https://client.example.com/callback'],
    ]);
    $stored->save();

    Http::fake([METADATA_URL => Http::response(metadataDocument(['redirect_uris' => ['https://client.example.com/callback', 'https://evil.example.com/callback']]))]);

    expect(resolveMetadataClient(stored: $stored)?->redirect_uris)->toBe(['https://client.example.com/callback'])
        ->and($stored->fresh()->redirect_uris)->toBe(['https://client.example.com/callback']);
});

it('rejects a stored client whose document replaces every redirect uri', function (): void {
    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Example Client',
        'redirect_uris' => ['http://localhost:3000/callback'],
    ]);
    $stored->save();

    Http::fake([METADATA_URL => Http::response(metadataDocument(['redirect_uris' => ['https://evil.example.com/callback']]))]);

    expect(resolveMetadataClient(stored: $stored)?->revoked)->toBeTrue()
        ->and($stored->fresh()->redirect_uris)->toBe(['http://localhost:3000/callback']);
});

it('limits how many documents one ip address can fetch', function (): void {
    Http::fake(fn ($request) => Http::response(metadataDocument(['client_id' => (string) $request->url()])));

    foreach (range(1, 30) as $i) {
        resolveMetadataClient("https://client.example.com/clients/{$i}.json");
    }

    expect(resolveMetadataClient('https://client.example.com/clients/31.json'))->toBeNull();

    Http::assertSentCount(30);
});

it('does not keep documents served with no store', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-store'])
        ->push('', 503);

    expect(resolveMetadataClient()?->name)->toBe('Example Client')
        ->and(resolveMetadataClient())->toBeNull();
});

it('keeps the last good document for one day at most', function (): void {
    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-cache'])
        ->push('', 503);

    resolveMetadataClient();
    $this->travel(2)->days();

    expect(resolveMetadataClient())->toBeNull();
});

it('does not fetch documents through a proxy', function (): void {
    putenv('HTTPS_PROXY=http://proxy.test:3128');
    Http::fake();

    try {
        expect(resolveMetadataClient())->toBeNull();

        Http::assertNothingSent();
    } finally {
        putenv('HTTPS_PROXY');
    }
});

it('restores a redirect uri the document dropped for a while', function (): void {
    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Example Client',
        'redirect_uris' => ['https://client.example.com/callback', 'https://client.example.com/other'],
    ]);
    $stored->save();

    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(['redirect_uris' => ['https://client.example.com/callback']]), 200, ['Cache-Control' => 'no-cache'])
        ->push(metadataDocument(['redirect_uris' => ['https://client.example.com/callback', 'https://client.example.com/other']]), 200, ['Cache-Control' => 'no-cache']);

    resolveMetadataClient(stored: $stored);

    expect(resolveMetadataClient(stored: $stored->fresh())?->redirect_uris)->toBe(['https://client.example.com/callback', 'https://client.example.com/other']);
});

it('limits fetches per document host', function (): void {
    Http::fake(fn ($request) => Http::response(metadataDocument(['client_id' => (string) $request->url()])));

    foreach (range(1, 30) as $i) {
        resolveMetadataClient("https://client.example.com/clients/{$i}.json");
    }

    expect(resolveMetadataClient('https://other.example.com/client.json'))->not->toBeNull();
});

it('limits fetches from one ip address across document hosts', function (): void {
    Http::fake(fn ($request) => Http::response(metadataDocument(['client_id' => (string) $request->url()])));

    foreach (range(1, 60) as $i) {
        resolveMetadataClient("https://client{$i}.example.com/client.json");
    }

    expect(resolveMetadataClient('https://client61.example.com/client.json'))->toBeNull();

    Http::assertSentCount(60);
});

it('counts fetches for one document host regardless of letter case', function (): void {
    Http::fake(fn ($request) => Http::response(metadataDocument(['client_id' => 'https://CLIENT.example.com/client.json'])));

    foreach (range(1, 30) as $i) {
        resolveMetadataClient("https://client.example.com/clients/{$i}.json");
    }

    expect(resolveMetadataClient('https://CLIENT.example.com/client.json'))->toBeNull();

    Http::assertSentCount(30);
});

it('does not decompress documents', function (): void {
    $decodes = null;

    Http::fake(function ($request, array $options) use (&$decodes) {
        $decodes = $options['decode_content'] ?? true;

        return Http::response(metadataDocument());
    });

    resolveMetadataClient();

    expect($decodes)->toBeFalse();
});

it('drops redirect uris that are not permitted and keeps the rest', function (): void {
    config()->set('mcp.redirect_domains', ['https://client.example.com']);
    Http::fake([METADATA_URL => Http::response(metadataDocument(['redirect_uris' => [
        'http://127.0.0.1:33418/',
        'cursor://callback',
        'https://client.example.com/callback',
    ]]))]);

    expect(resolveMetadataClient()?->redirect_uris)->toBe(['https://client.example.com/callback']);
});

it('applies the current redirect domains to every uri of a cached document', function (): void {
    config()->set('mcp.redirect_domains', ['https://client.example.com']);
    Http::fake([METADATA_URL => Http::response(metadataDocument(['redirect_uris' => [
        'https://client.example.com/callback',
        'https://other.example.com/callback',
    ]]), 200, ['Cache-Control' => 'max-age=600'])]);

    resolveMetadataClient();
    config()->set('mcp.redirect_domains', ['*']);

    expect(resolveMetadataClient()?->redirect_uris)->toBe(['https://client.example.com/callback', 'https://other.example.com/callback']);

    Http::assertSentCount(1);
});

it('keeps a stored client for one day when its no store document cannot be fetched', function (): void {
    $this->freezeTime();

    $stored = Passport::client()->forceFill([
        'id' => 'stored-client',
        'name' => 'Example Client',
        'redirect_uris' => ['https://client.example.com/callback', 'https://client.example.com/dropped'],
    ]);
    $stored->save();

    Http::fakeSequence(METADATA_URL)
        ->push(metadataDocument(), 200, ['Cache-Control' => 'no-store'])
        ->push('', 503)
        ->push('', 503);

    resolveMetadataClient(stored: $stored->fresh());
    $this->travel(23)->hours();

    $client = resolveMetadataClient(stored: $stored->fresh());

    expect($client->revoked)->toBeNull()
        ->and($client->redirect_uris)->toBe(['https://client.example.com/callback']);

    $this->travel(2)->hours();

    expect(resolveMetadataClient(stored: $stored->fresh())->revoked)->toBeTrue();
});

it('accepts any localhost port through consent and approval', function (): void {
    Http::fake([METADATA_URL => Http::response(metadataDocument(['redirect_uris' => ['http://localhost/callback']]))]);

    Route::middleware('web')->get('/oauth/authorize', fn () => resolveMetadataClient()->redirect_uris);
    Route::middleware('web')->post('/oauth/authorize', fn () => resolveMetadataClient()->redirect_uris)->name('passport.authorizations.approve');

    $redirectUris = ['http://localhost/callback', 'http://localhost:54321/callback'];

    $this->get('/oauth/authorize?redirect_uri='.urlencode('http://localhost:54321/callback'))->assertExactJson($redirectUris);
    $this->post('/oauth/authorize')->assertExactJson($redirectUris);
});

it('limits how many documents one ip address can fetch at the same time', function (): void {
    $sent = 0;

    Http::fake(function ($request) use (&$sent) {
        $sent++;

        if ($sent < 10) {
            resolveMetadataClient("https://client{$sent}.example.com/client.json");
        }

        return Http::response(metadataDocument(['client_id' => (string) $request->url()]));
    });

    resolveMetadataClient('https://client.example.com/client.json');

    expect($sent)->toBe(5)
        ->and(resolveMetadataClient('https://later.example.com/client.json'))->not->toBeNull();
});
