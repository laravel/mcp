<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

it('shows the host providing the client metadata document', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json']),
        ['redirect_uris' => ['https://client.example.com/callback']],
    );

    expect($html)->toContain('Client details provided by client.example.com')
        ->and($html)->not->toContain('This application runs on your device.');
});

it('warns when a metadata document client only redirects to localhost', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json']),
        ['redirect_uris' => ['http://localhost:3000/callback', 'http://127.0.0.1/callback']],
    );

    expect($html)->toContain('This application runs on your device.');
});

it('warns when a metadata document client redirects to an uppercase localhost', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(
        Request::create('/oauth/authorize', 'GET', ['client_id' => 'https://client.example.com/metadata.json']),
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
