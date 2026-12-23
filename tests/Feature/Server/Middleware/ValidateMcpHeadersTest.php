<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Methods\ListTools;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

it('accepts a request whose headers mirror the body', function (): void {
    $response = $this->postJson('test-mcp', $message = callToolMessage(), mcpHeaders($message));

    $response->assertStatus(200);
});

it('rejects a request missing a required header', function (string $header): void {
    $message = callToolMessage();
    $headers = mcpHeaders($message);
    unset($headers[$header]);

    $response = $this->postJson('test-mcp', $message, $headers);

    $response->assertStatus(400);

    expect($response->json())->toEqual([
        'jsonrpc' => '2.0',
        'id' => $message['id'],
        'error' => [
            'code' => -32020,
            'message' => "Header mismatch: The [{$header}] header is required.",
        ],
    ]);
})->with(['MCP-Protocol-Version', 'Mcp-Method', 'Mcp-Name']);

it('rejects a request whose header contradicts the body', function (): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'Mcp-Name' => 'some-other-tool',
    ]);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32020,
        'message' => "Header mismatch: The [Mcp-Name] header value [some-other-tool] does not match the request body value [{$message['params']['name']}].",
    ]);
});

it('rejects a protocol version header that contradicts the body meta', function (): void {
    $message = listToolsMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'MCP-Protocol-Version' => '2025-11-25',
    ]);

    $response->assertStatus(400);

    expect($response->json('error.code'))->toBe(-32020);
});

it('ignores whitespace surrounding a header value', function (string $header): void {
    $message = callToolMessage();
    $headers = mcpHeaders($message);

    $headers[$header] = " \t{$headers[$header]}  ";

    $response = $this->postJson('test-mcp', $message, $headers);

    $response->assertStatus(200);
})->with(['MCP-Protocol-Version', 'Mcp-Method', 'Mcp-Name']);

it('rejects a request without metadata that sends a stateless protocol version header', function (): void {
    $message = ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'server/discover', 'params' => []];

    $response = $this->postJson('test-mcp', $message, mcpHeaders($message));

    $response->assertStatus(400);

    expect($response->json())->toEqual([
        'jsonrpc' => '2.0',
        'id' => 3,
        'error' => [
            'code' => -32602,
            'message' => 'Invalid params: The request [_meta] is missing the required [io.modelcontextprotocol/protocolVersion] member.',
        ],
    ]);
});

it('answers the removed lifecycle methods with a 404 on a stateless request', function (string $method): void {
    $message = [
        'jsonrpc' => '2.0',
        'id' => 9,
        'method' => $method,
        'params' => ['_meta' => protocolMeta()],
    ];

    $response = $this->postJson('test-mcp', $message, mcpHeaders($message));

    $response->assertStatus(404);

    expect($response->json('error'))->toEqual([
        'code' => -32601,
        'message' => "The method [{$method}] was not found.",
    ]);
})->with(['initialize', 'ping']);

it('decodes a base64 sentinel name header before comparing it', function (): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'Mcp-Name' => '=?base64?'.base64_encode((string) $message['params']['name']).'?=',
    ]);

    $response->assertStatus(200);
});

it('rejects a base64 name header that decodes to invalid UTF-8', function (): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'Mcp-Name' => '=?base64?/w==?=',
    ]);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32020,
        'message' => "Header mismatch: The [Mcp-Name] header value [=?base64?/w==?=] does not match the request body value [{$message['params']['name']}].",
    ]);
});

it('rejects a header carrying invalid UTF-8 bytes', function (string $header): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        $header => "\xFF",
    ]);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32020,
        'message' => "Header mismatch: The [{$header}] header value contains invalid characters.",
    ]);
})->with(['MCP-Protocol-Version', 'Mcp-Method', 'Mcp-Name']);

it('quotes a non-ASCII name header decoded in the mismatch message', function (): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'Mcp-Name' => '=?base64?SGVsbG8sIOS4lueVjA==?=',
    ]);

    $response->assertStatus(400);

    expect($response->json('error.message'))->toBe("Header mismatch: The [Mcp-Name] header value [Hello, 世界] does not match the request body value [{$message['params']['name']}].");
});

it('encodes a decoded name header carrying control characters in the mismatch message', function (): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'Mcp-Name' => '=?base64?'.base64_encode("a\nb").'?=',
    ]);

    $response->assertStatus(400);

    expect($response->json('error.message'))->toBe('Header mismatch: The [Mcp-Name] header value [=?base64?'.base64_encode("a\nb")."?=] does not match the request body value [{$message['params']['name']}].");
});

it('validates the name header of task requests against the task id', function (string $method): void {
    $message = [
        'jsonrpc' => '2.0',
        'id' => 7,
        'method' => $method,
        'params' => ['taskId' => 'task-123', '_meta' => protocolMeta()],
    ];

    expect(mcpHeaders($message))->toHaveKey('Mcp-Name', 'task-123');

    $this->postJson('test-mcp', $message, mcpHeaders($message))
        ->assertStatus(404)
        ->assertJsonPath('error.code', -32601);

    $this->postJson('test-mcp', $message, [...mcpHeaders($message), 'Mcp-Name' => 'task-456'])
        ->assertStatus(400)
        ->assertJsonPath('error.code', -32020)
        ->assertJsonPath('error.message', 'Header mismatch: The [Mcp-Name] header value [task-456] does not match the request body value [task-123].');

    $headers = mcpHeaders($message);
    unset($headers['Mcp-Name']);

    $this->postJson('test-mcp', $message, $headers)
        ->assertStatus(400)
        ->assertJsonPath('error.message', 'Header mismatch: The [Mcp-Name] header is required.');
})->with(['tasks/get', 'tasks/update', 'tasks/cancel']);

it('does not require a name header for methods without a named target', function (): void {
    $message = listToolsMessage();

    $response = $this->postJson('test-mcp', $message, mcpHeaders($message));

    $response->assertStatus(200);

    expect(mcpHeaders($message))->not->toHaveKey('Mcp-Name');
});

it('answers an unsupported protocol version with a 400', function (): void {
    $message = listToolsMessage();
    $message['params']['_meta']['io.modelcontextprotocol/protocolVersion'] = '2025-11-25';

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'MCP-Protocol-Version' => '2025-11-25',
    ]);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32022,
        'message' => 'Unsupported protocol version',
        'data' => [
            'supported' => ['2026-07-28'],
            'requested' => '2025-11-25',
        ],
    ]);
});

it('answers missing protocol metadata with a 400', function (): void {
    $message = listToolsMessage();
    unset($message['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);

    $response = $this->postJson('test-mcp', $message, mcpHeaders($message));

    $response->assertStatus(400);

    expect($response->json('error.code'))->toBe(-32602);
});

it('answers an unknown method with a 404', function (): void {
    $message = [
        'jsonrpc' => '2.0',
        'id' => 9,
        'method' => 'unknown/method',
        'params' => ['_meta' => protocolMeta()],
    ];

    $response = $this->postJson('test-mcp', $message, mcpHeaders($message));

    $response->assertStatus(404);

    expect($response->json('error.code'))->toBe(-32601);
});

it('requires the protocol version header even when the body omits the meta member', function (): void {
    $message = listToolsMessage();
    unset($message['params']['_meta']['io.modelcontextprotocol/protocolVersion']);

    $headers = mcpHeaders($message);
    unset($headers['MCP-Protocol-Version']);

    $response = $this->postJson('test-mcp', $message, $headers);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32020,
        'message' => 'Header mismatch: The [MCP-Protocol-Version] header is required.',
    ]);
});

it('skips header validation for a legacy request without protocol metadata', function (): void {
    $response = $this->postJson('test-mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list', 'params' => []]);

    $response->assertStatus(200);

    expect($response->json('result.tools'))->not->toBeEmpty();
});

it('rejects a legacy request whose method or name headers do not match the body', function (array $headers, string $error): void {
    $message = callToolMessage();
    unset($message['params']['_meta']);

    $response = $this->postJson('test-mcp', $message, [...$headers, 'MCP-Protocol-Version' => '2025-11-25']);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual(['code' => -32020, 'message' => $error]);
})->with([
    'name' => [['Mcp-Method' => 'tools/call', 'Mcp-Name' => 'other-tool'], 'Header mismatch: The [Mcp-Name] header value [other-tool] does not match the request body value [say-hi-tool].'],
    'method' => [['Mcp-Method' => 'tools/list'], 'Header mismatch: The [Mcp-Method] header value [tools/list] does not match the request body value [tools/call].'],
]);

it('serves a legacy request whose method and name headers match the body', function (): void {
    $message = callToolMessage();
    unset($message['params']['_meta']);

    $this->postJson('test-mcp', $message, ['Mcp-Method' => 'tools/call', 'Mcp-Name' => 'say-hi-tool'])
        ->assertOk()->assertJsonPath('result.content.0.text', 'Hello, John Doe!');
});

it('serves tools after the legacy initialize handshake', function (string $version, bool $withHeader): void {
    $this->postJson('test-mcp', [...initializeMessage(), 'params' => [
        'protocolVersion' => $version,
        'capabilities' => (object) [],
        'clientInfo' => ['name' => 'test-client', 'version' => '1.0.0'],
    ]])->assertOk()->assertJsonPath('result.protocolVersion', $version);

    $headers = $withHeader ? ['MCP-Protocol-Version' => $version] : [];

    $this->postJson('test-mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $headers)
        ->assertStatus(202);

    $response = $this->postJson('test-mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list', 'params' => []], $headers);

    $response->assertStatus(200);

    expect(array_column($response->json('result.tools'), 'name'))->toContain('say-hi-tool');

    $message = callToolMessage();
    unset($message['params']['_meta']);

    $this->postJson('test-mcp', $message, $headers)
        ->assertOk()->assertJsonPath('result.content.0.text', 'Hello, John Doe!');
})->with(['2025-11-25', '2025-06-18', '2025-03-26'])->with([true, false]);

it('answers a legacy request carrying an unsupported protocol version header with a 400', function (): void {
    $response = $this->postJson('test-mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list', 'params' => []], [
        'MCP-Protocol-Version' => '1900-01-01',
    ]);

    $response->assertStatus(400);

    expect($response->json())->toEqual([
        'jsonrpc' => '2.0',
        'id' => 3,
        'error' => [
            'code' => -32022,
            'message' => 'Unsupported protocol version',
            'data' => [
                'supported' => ['2025-11-25', '2025-06-18', '2025-03-26'],
                'requested' => '1900-01-01',
            ],
        ],
    ]);
});

it('answers a legacy request carrying an invalid UTF-8 protocol version header with a 400', function (): void {
    $response = $this->postJson('test-mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list', 'params' => []], [
        'MCP-Protocol-Version' => "\xFF",
    ]);

    $response->assertStatus(400);

    expect($response->json())->toEqual([
        'jsonrpc' => '2.0',
        'id' => 3,
        'error' => [
            'code' => -32022,
            'message' => 'Unsupported protocol version',
            'data' => [
                'supported' => ['2025-11-25', '2025-06-18', '2025-03-26'],
                'requested' => '=?base64?/w==?=',
            ],
        ],
    ]);
});

it('answers a legacy request whose numeric id overflows to infinity with a 400', function (): void {
    $response = $this->call('POST', 'test-mcp', server: $this->transformHeadersToServerVars([
        'Content-Type' => 'application/json',
        'MCP-Protocol-Version' => '1900-01-01',
    ]), content: '{"jsonrpc":"2.0","id":1e999,"method":"ping"}');

    $response->assertStatus(400);

    expect($response->json())->toEqual([
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => [
            'code' => -32022,
            'message' => 'Unsupported protocol version',
            'data' => [
                'supported' => ['2025-11-25', '2025-06-18', '2025-03-26'],
                'requested' => '1900-01-01',
            ],
        ],
    ]);
});

it('rejects a request whose header contradicts the body and whose numeric id overflows to infinity', function (): void {
    $message = callToolMessage();

    $response = $this->call('POST', 'test-mcp', server: $this->transformHeadersToServerVars([
        ...mcpHeaders($message),
        'Content-Type' => 'application/json',
        'Mcp-Name' => 'some-other-tool',
    ]), content: str_replace('"id":1,', '"id":1e999,', (string) json_encode($message)));

    $response->assertStatus(400);

    expect($response->json('id'))->toBeNull()
        ->and($response->json('error.code'))->toBe(-32020);
});

it('requires the name header even when the body carries no usable name', function (): void {
    $message = callToolMessage();
    $message['params']['name'] = 123;

    $headers = mcpHeaders($message);
    unset($headers['Mcp-Name']);

    $response = $this->postJson('test-mcp', $message, $headers);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32020,
        'message' => 'Header mismatch: The [Mcp-Name] header is required.',
    ]);
});

it('does not decode the base64 sentinel on headers other than the name', function (): void {
    $message = callToolMessage();

    $response = $this->postJson('test-mcp', $message, [
        ...mcpHeaders($message),
        'Mcp-Method' => '=?base64?'.base64_encode('tools/call').'?=',
    ]);

    $response->assertStatus(400);

    expect($response->json('error'))->toEqual([
        'code' => -32020,
        'message' => 'Header mismatch: The [Mcp-Method] header value [=?base64?'.base64_encode('tools/call').'?=] does not match the request body value [tools/call].',
    ]);
});

it('answers an internal error with a 500', function (): void {
    config(['app.debug' => false]);

    $this->app->bind(ListTools::class, fn (): ListTools => new class extends ListTools
    {
        public function handle(JsonRpcRequest $request, ServerContext $context): JsonRpcResponse
        {
            throw new RuntimeException('Something exploded.');
        }
    });

    $message = listToolsMessage();

    $response = $this->postJson('test-mcp', $message, mcpHeaders($message));

    $response->assertStatus(500);

    expect($response->json('error'))->toEqual([
        'code' => -32603,
        'message' => 'Something went wrong while processing the request.',
    ]);
});
