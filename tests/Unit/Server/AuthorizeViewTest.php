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

it('falls back to built-in colors for every theme color it uses', function (): void {
    $this->withoutVite();

    $html = renderAuthorize(Request::create('/oauth/authorize'), scopes: [(object) ['description' => 'Use MCP']]);

    preg_match_all('/class="([^"]*)"/', $html, $matches);

    $themeClasses = collect($matches[1])
        ->flatMap(fn (string $classes): array => preg_split('/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY))
        ->filter(fn (string $class): bool => preg_match('/-(background|foreground|card|primary|muted|accent|input|ring)(\/\d+)?$/', $class) === 1)
        ->unique()
        ->values();

    expect($themeClasses)->not->toBeEmpty();

    foreach ($themeClasses as $class) {
        $selector = '.'.addcslashes($class, ':/');

        expect($html)->toMatch('/'.preg_quote($selector, '/').'(:[a-z-]+)? \{[^}]*var\(--color-[a-z-]+, var\(--mcp-/');
    }
});
