<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\ClientRepository;

function renderAuthorize(Request $request, array $client = [], array $scopes = []): string
{
    Route::delete('/oauth/authorize', fn (): null => null)->name('passport.authorizations.deny');
    Route::post('/oauth/authorize', fn (): null => null)->name('passport.authorizations.approve');

    app()->instance('request', $request);

    return view('mcp::authorize', [
        'client' => (object) ['id' => 'client-1', 'name' => 'Example', ...$client],
        'user' => (object) ['email' => 'user@example.com'],
        'scopes' => $scopes,
        'authToken' => 'token',
        'request' => $request,
    ])->render();
}

it('shows the requested redirect uri', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(Request::create('/oauth/authorize', 'GET', ['redirect_uri' => 'https://app.example.com/callback']));

    expect($html)->toContain('You will be redirected to')
        ->and($html)->toContain('app.example.com')
        ->and($html)->toContain('https://app.example.com/callback');
});

it('falls back to the registered redirect uri', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(Request::create('/oauth/authorize'), ['redirect_uris' => ['https://registered.example.com/cb']]);

    expect($html)->toContain('registered.example.com');
});

it('translates the page into the application locale', function (): void {
    $this->withoutVite();

    app('translator')->addJsonPath(__DIR__.'/../../Fixtures/lang');
    app()->setLocale('pl');

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['redirect_uri' => 'https://app.example.com/callback']),
        scopes: [(object) ['description' => 'Use MCP']],
    );

    expect($html)->toContain('<title>Autoryzacja aplikacji - ')
        ->and($html)->toContain('content="Autoryzacja MCP"')
        ->and($html)->toContain('Autoryzuj Example')
        ->and($html)->toContain('Ta aplikacja będzie mogła:<br/>Korzystać z dostępnych funkcji MCP.')
        ->and($html)->toContain('Nastąpi przekierowanie do https://app.example.com/callback')
        ->and($html)->toContain('Zalogowano jako:')
        ->and($html)->toContain('Uprawnienia:')
        ->and($html)->toContain('Anuluj')
        ->and($html)->toContain('<span id="authorizeText">Autoryzuj</span>')
        ->and($html)->toContain('authorizeText.textContent = "Autoryzowanie...";');
});

it('escapes the redirect uri', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(Request::create('/oauth/authorize', 'GET', ['redirect_uri' => 'https://x.test/<script>alert(1)</script>']));

    expect($html)->not->toContain('<script>alert(1)</script>');
});

it('falls back to the starter kit theme for every theme color it uses', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(Request::create('/oauth/authorize'), ['client_uri' => 'https://example.com'], [(object) ['description' => 'Use MCP']]);

    preg_match_all('/class="([^"]*)"/', $html, $classes);
    preg_match('/@layer components \{(.*)<\/style>/s', $html, $components);
    preg_match('/:where\(:root\) \{([^}]*)\}/', $html, $light);
    preg_match('/:where\(\.dark\) \{([^}]*)\}/', $html, $dark);

    $themeClasses = collect($classes[1])
        ->flatMap(fn (string $list): array => preg_split('/\s+/', $list, -1, PREG_SPLIT_NO_EMPTY))
        ->filter(fn (string $class): bool => preg_match('/-(background|foreground|card|popover|primary|secondary|muted|accent|destructive|border|input|ring|sidebar|chart-\d)(\/\d+)?$/', $class) === 1)
        ->unique();

    expect($themeClasses)->not->toBeEmpty()
        ->and($components)->toHaveCount(2)
        ->and($light)->toHaveCount(2)
        ->and($dark)->toHaveCount(2);

    foreach ($themeClasses as $class) {
        expect($components[1])->toMatch('/'.preg_quote('.'.addcslashes($class, ':/'), '/').'(:[a-z-]+)? \{/');
    }

    preg_match_all('/var\((--color-[a-z-]+)\)/', $html, $tokens);

    foreach (array_unique($tokens[1]) as $token) {
        expect($light[1])->toContain("{$token}:")
            ->and($dark[1])->toContain("{$token}:");
    }
});

it('shows the host providing the client metadata document', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', 'redirect_uri' => 'https://client.example.com/callback']),
        ['redirect_uris' => ['https://client.example.com/callback']],
    );

    expect($html)->toContain('Client details provided by client.example.com')
        ->and($html)->not->toContain('This application runs on your device.');
});

it('does not warn when a metadata document client redirects to a remote http host', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', 'redirect_uri' => 'http://app.example.com/callback']),
        ['redirect_uris' => ['http://app.example.com/callback']],
    );

    expect($html)->toContain('Client details provided by client.example.com')
        ->and($html)->not->toContain('This application runs on your device.');
});

it('warns when a metadata document client only redirects to localhost', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', 'redirect_uri' => 'http://localhost:3000/callback']),
        ['redirect_uris' => ['http://localhost:3000/callback', 'http://127.0.0.1/callback']],
    );

    expect($html)->toContain('This application runs on your device.');
});

it('warns when a metadata document client redirects to an uppercase localhost', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', 'redirect_uri' => 'http://LOCALHOST:3000/callback']),
        ['redirect_uris' => ['http://LOCALHOST:3000/callback']],
    );

    expect($html)->toContain('This application runs on your device.');
});

it('does not show metadata document details for other clients', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'client-1']),
        ['redirect_uris' => ['http://localhost:3000/callback']],
    );

    expect($html)->not->toContain('Client details provided by')
        ->and($html)->not->toContain('This application runs on your device.');
});

it('warns when the request redirects to a custom scheme the client lists beside a remote uri', function (): void {
    $this->withoutVite();
    config()->set('mcp.custom_schemes', ['cursor']);

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', 'redirect_uri' => 'cursor://callback']),
        ['redirect_uris' => ['https://client.example.com/callback', 'cursor://callback']],
    );

    expect($html)->toContain('This application runs on your device.');
});

it('warns when a metadata document client only redirects to a custom scheme', function (): void {
    $this->withoutVite();
    config()->set('mcp.custom_schemes', ['cursor']);

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', 'redirect_uri' => 'cursor://callback']),
        ['redirect_uris' => ['cursor://callback']],
    );

    expect($html)->toContain('This application runs on your device.');
});

it('shows the redirect uri from the current metadata document when the request has none', function (array $query): void {
    $this->withoutVite();

    app()->instance(ClientRepository::class, new class
    {
        public function find(string $id): stdClass
        {
            return (object) ['redirect_uris' => $id === 'https://client.example.com/metadata.json' ? ['http://localhost:3000/current'] : []];
        }
    });

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json', ...$query]),
        ['redirect_uris' => ['https://client.example.com/dropped', 'http://localhost:3000/current']],
    );

    expect($html)->toContain('You will be redirected to http://localhost:3000/current')
        ->and($html)->toContain('This application runs on your device.')
        ->and($html)->not->toContain('https://client.example.com/dropped');
})->with([
    'missing' => [[]],
    'empty' => [['redirect_uri' => '']],
]);
