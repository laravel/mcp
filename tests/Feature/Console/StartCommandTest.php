<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Registrar;
use Symfony\Component\Process\Process;

use function Orchestra\Testbench\remote;

it('answers the legacy initialize handshake over http', function (): void {
    $response = $this->postJson('test-mcp', initializeMessage());

    $response->assertStatus(200);

    expect($response->json('result.protocolVersion'))->toBe('2025-11-25');
});

it('serves legacy requests without mcp headers over http', function (): void {
    $response = $this->postJson('test-mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => []]);

    $response->assertStatus(200);

    expect($response->json('result.tools'))->not->toBeEmpty();
});

it('does not return a session id over http', function (): void {
    /** @var TestResponse $response */
    $response = $this->postJson('test-mcp', $message = discoverMessage(), mcpHeaders($message));

    $response->assertStatus(200);
    $response->assertHeaderMissing('MCP-Session-Id');

    expect($response->json())->toEqual(expectedDiscoverResponse());
});

it('ignores an inbound session id header', function (): void {
    $response = $this->postJson('test-mcp', $message = listToolsMessage(), [
        ...mcpHeaders($message),
        'MCP-Session-Id' => 'stale-session',
    ]);

    $response->assertStatus(200);
    $response->assertHeaderMissing('MCP-Session-Id');

    expect($response->json())->toEqual(expectedListToolsResponse());
});

it('handles consecutive requests without any prior handshake', function (): void {
    $first = $this->postJson('test-mcp', $message = listToolsMessage(), mcpHeaders($message));
    $second = $this->postJson('test-mcp', $message = callToolMessage(), mcpHeaders($message));

    $first->assertStatus(200);
    $second->assertStatus(200);

    expect($first->json())->toEqual(expectedListToolsResponse());
    expect($second->json())->toEqual(expectedCallToolResponse());
});

it('can list resources over http', function (): void {
    $response = $this->postJson('test-mcp', $message = listResourcesMessage(), mcpHeaders($message));

    $response->assertStatus(200);

    expect($response->json())->toEqual(expectedListResourcesResponse());
});

it('can read a resource over http', function (): void {
    $response = $this->postJson('test-mcp', $message = readResourceMessage(), mcpHeaders($message));

    $response->assertStatus(200);

    expect($response->json())->toEqual(expectedReadResourceResponse());
});

it('can list tools over http', function (): void {
    $response = $this->postJson('test-mcp', $message = listToolsMessage(), mcpHeaders($message));

    $response->assertStatus(200);

    expect($response->json())->toEqual(expectedListToolsResponse());
});

it('can call a tool over http', function (): void {
    $response = $this->postJson('test-mcp', $message = callToolMessage(), mcpHeaders($message));

    $response->assertStatus(200);

    expect($response->json())->toEqual(expectedCallToolResponse());
});

it('can stream a tool response over http', function (): void {
    $response = $this->postJson(
        'test-mcp',
        $message = callStreamingToolMessage(),
        [...mcpHeaders($message), 'Accept' => 'text/event-stream'],
    );

    $response->assertStatus(200);

    expect(strtolower((string) $response->headers->get('Content-Type')))->toBe('text/event-stream; charset=utf-8');

    $content = $response->streamedContent();
    $messages = parseJsonRpcMessagesFromSseStream($content);

    expect($messages)->toEqual(expectedStreamingToolResponse());
});

it('can discover a server over stdio', function (): void {
    $process = remote(['mcp:start', 'test-mcp']);
    $process->setInput(json_encode(discoverMessage()));

    $process->run(function (string $type, string $output): void {
        expect($type)->toEqual(Process::OUT);
        expect(json_decode($output, true))->toEqual(expectedDiscoverResponse());
    });
    expect(true)->toBeTrue();
});

it('can list tools over stdio', function (): void {
    $process = remote(['mcp:start', 'test-mcp']);
    $process->setInput(json_encode(listToolsMessage()));

    $process->run();

    $output = json_decode($process->getOutput(), true);

    expect($output)->toEqual(expectedListToolsResponse());
});

it('can call a tool over stdio', function (): void {
    $process = remote(['mcp:start', 'test-mcp']);
    $process->setInput(json_encode(callToolMessage()));

    $process->run();

    $output = json_decode($process->getOutput(), true);

    expect($output)->toEqual(expectedCallToolResponse());
});

it('can call a tool with a large argument over stdio', function (): void {
    $message = callToolMessage();
    $message['params']['arguments']['name'] = str_repeat('a', 1024 * 1024);

    $process = remote(['mcp:start', 'test-mcp']);
    $process->setInput(json_encode($message));

    $process->run();

    $messages = parseJsonRpcMessagesFromStdout($process->getOutput());

    expect($messages)->toHaveCount(1)
        ->and($messages[0]['result']['content'][0]['text'])->toBe('Hello, '.str_repeat('a', 1024 * 1024).'!');
});

it('can stream a tool response over stdio', function (): void {
    $process = remote(['mcp:start', 'test-mcp']);
    $process->setInput(json_encode(callStreamingToolMessage()));

    $process->run();

    $output = $process->getOutput();
    $messages = parseJsonRpcMessagesFromStdout($output);

    expect($messages)->toEqual(expectedStreamingToolResponse());
});

it('can list dynamically added tools', function (): void {
    $response = $this->postJson('test-mcp-dynamic-tools', $message = listToolsMessage(), mcpHeaders($message));

    $response->assertStatus(200);

    expect($response->json())->toEqual(expectedListToolsResponse());
});

it('returns 405 for GET requests to MCP web routes', function (): void {
    $response = $this->get('test-mcp');

    $response->assertStatus(405);
    $response->assertHeader('Allow', 'POST');
});

it('returns 405 for DELETE requests to MCP web routes', function (): void {
    $response = $this->delete('test-mcp');

    $response->assertStatus(405);
    $response->assertHeader('Allow', 'POST');
});

it('returns OAuth WWW-Authenticate header when OAuth routes are enabled and response is 401', function (): void {
    // Enable OAuth routes which registers the 'mcp.oauth.protected-resource' route
    app(Registrar::class)->oauthRoutes();

    // Create a test route that returns 401 to trigger the middleware
    Route::post('test-oauth-401', fn () => response()->json(['error' => 'unauthorized'], 401))->middleware([AddWwwAuthenticateHeader::class]);

    $response = $this->postJson('test-oauth-401', []);

    $response->assertStatus(401);
    $response->assertHeader('WWW-Authenticate');

    $wwwAuth = $response->headers->get('WWW-Authenticate');
    expect($wwwAuth)->toContain('Bearer realm="mcp"');
    expect($wwwAuth)->toContain('resource_metadata="'.url('/.well-known/oauth-protected-resource/test-oauth-401').'"');
});

it('returns OAuth WWW-Authenticate header for nested MCP paths', function (): void {
    app(Registrar::class)->oauthRoutes();

    Route::post('mcp/nested/test-oauth-401', fn () => response()->json(['error' => 'unauthorized'], 401))
        ->middleware([AddWwwAuthenticateHeader::class]);

    $response = $this->postJson('mcp/nested/test-oauth-401', []);

    $response->assertStatus(401);
    $response->assertHeader('WWW-Authenticate');

    $wwwAuth = $response->headers->get('WWW-Authenticate');
    expect($wwwAuth)->toContain('Bearer realm="mcp"');
    expect($wwwAuth)->toContain(
        'resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp/nested/test-oauth-401').'"'
    );
});

it('returns Sanctum WWW-Authenticate header when OAuth routes are not enabled and response is 401', function (): void {
    // Create a test route that returns 401 to trigger the middleware
    Route::post('test-sanctum-401', fn () => response()->json(['error' => 'unauthorized'], 401))->middleware([AddWwwAuthenticateHeader::class]);

    $response = $this->postJson('test-sanctum-401', []);

    $response->assertStatus(401);
    $response->assertHeader('WWW-Authenticate');

    $wwwAuth = $response->headers->get('WWW-Authenticate');
    expect($wwwAuth)->toBe('Bearer realm="mcp", error="invalid_token"');
});

it('does not add WWW-Authenticate header when response is not 401', function (): void {
    app(Registrar::class)->oauthRoutes();

    $response = $this->postJson('test-mcp', $message = listToolsMessage(), mcpHeaders($message));

    $response->assertStatus(200);
    $response->assertHeaderMissing('WWW-Authenticate');
});
