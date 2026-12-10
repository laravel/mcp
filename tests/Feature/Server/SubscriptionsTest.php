<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Tests\Fixtures\ArrayTransport;
use Tests\Fixtures\ExampleServer;
use Tests\Fixtures\ListChangedServer;

/**
 * @param  class-string<Server>  $server
 */
function listenMessages(array $notifications, string $server = ExampleServer::class, ?Transport $transport = null): array
{
    $transport ??= new ArrayTransport;

    (new $server($transport))->start();

    ($transport->handler)((string) json_encode([
        'jsonrpc' => '2.0',
        'id' => 7,
        'method' => 'subscriptions/listen',
        'params' => [
            '_meta' => protocolMeta(),
            'notifications' => $notifications,
        ],
    ]));

    return array_map(fn (string $sent): array => json_decode($sent, true), $transport->sent);
}

it('acknowledges an empty filter first and carries the subscription id', function (): void {
    $messages = listenMessages(['toolsListChanged' => true]);

    expect($messages[0]['method'])->toBe('notifications/subscriptions/acknowledged');
    expect($messages[0]['params']['_meta']['io.modelcontextprotocol/subscriptionId'])->toBe(7);
    expect($messages[0]['params']['notifications'])->toBe([]);
});

it('closes the subscription immediately with an empty result', function (): void {
    $messages = listenMessages(['toolsListChanged' => true, 'resourceSubscriptions' => ['file://a']]);

    expect($messages)->toHaveCount(2);

    $last = end($messages);

    expect($last['id'])->toBe(7);
    expect($last['result']['_meta']['io.modelcontextprotocol/subscriptionId'])->toBe(7);
});

it('acknowledges only the notifications the server declared', function (): void {
    $messages = listenMessages([
        'toolsListChanged' => true,
        'promptsListChanged' => true,
        'resourcesListChanged' => true,
        'resourceSubscriptions' => ['file://a'],
    ], ListChangedServer::class);

    expect($messages[0]['method'])->toBe('notifications/subscriptions/acknowledged');
    expect($messages[0]['params']['notifications'])->toBe(['toolsListChanged' => true]);
});

it('streams the requested list changed notifications before closing', function (): void {
    $messages = listenMessages(['toolsListChanged' => true], ListChangedServer::class);

    expect($messages)->toHaveCount(4);

    expect($messages[1])->toBe([
        'jsonrpc' => '2.0',
        'method' => 'notifications/tools/list_changed',
        'params' => ['_meta' => ['io.modelcontextprotocol/subscriptionId' => 7]],
    ]);

    expect($messages[2]['method'])->toBe('notifications/tools/list_changed');
    expect($messages[2]['params']['_meta'])->toBe([
        'reason' => 'deploy',
        'io.modelcontextprotocol/subscriptionId' => 7,
    ]);

    expect($messages[3]['id'])->toBe(7);
    expect($messages[3]['result']['resultType'])->toBe('complete');
    expect($messages[3]['result']['_meta']['io.modelcontextprotocol/subscriptionId'])->toBe(7);
});

it('does not run the subscriptions hook when nothing was requested', function (): void {
    $transport = new ArrayTransport;
    $server = new ListChangedServer($transport);
    $server->start();

    ($transport->handler)((string) json_encode([
        'jsonrpc' => '2.0',
        'id' => 7,
        'method' => 'subscriptions/listen',
        'params' => ['_meta' => protocolMeta(), 'notifications' => ['promptsListChanged' => true]],
    ]));

    expect($transport->sent)->toHaveCount(2)
        ->and($server->subscription)->toBeNull();
});

it('exposes the honored filter to the subscriptions hook', function (): void {
    $transport = new ArrayTransport;
    $server = new ListChangedServer($transport);
    $server->start();

    ($transport->handler)((string) json_encode([
        'jsonrpc' => '2.0',
        'id' => 'listen-1',
        'method' => 'subscriptions/listen',
        'params' => ['_meta' => protocolMeta(), 'notifications' => ['toolsListChanged' => true, 'promptsListChanged' => true]],
    ]));

    expect($server->subscription->id)->toBe('listen-1')
        ->and($server->subscription->wants('notifications/tools/list_changed'))->toBeTrue()
        ->and($server->subscription->wants('notifications/prompts/list_changed'))->toBeFalse()
        ->and($server->subscription->wants('notifications/progress'))->toBeFalse();
});

it('acknowledges an empty filter and closes immediately over stdio', function (): void {
    $transport = new class extends StdioTransport
    {
        public ?Closure $handler = null;

        public array $sent = [];

        public function send(string $message): void
        {
            $this->sent[] = $message;
        }
    };

    $messages = listenMessages(['toolsListChanged' => true], ListChangedServer::class, $transport);

    expect($messages)->toHaveCount(2);
    expect($messages[0]['params']['notifications'])->toBe([]);
    expect($messages[1]['id'])->toBe(7);
});

it('advertises the list changed capability the server declared', function (): void {
    $context = (new ListChangedServer(new ArrayTransport))->createContext();

    expect($context->serverCapabilities['tools'])->toBe(['listChanged' => true])
        ->and($context->hasCapability('tools.listChanged'))->toBeTrue()
        ->and($context->hasCapability('prompts.listChanged'))->toBeFalse()
        ->and($context->hasCapability('resources.listChanged'))->toBeFalse()
        ->and($context->hasCapability('tools'))->toBeTrue();
});

it('streams list changed notifications over http', function (): void {
    Mcp::web('list-changed-mcp', ListChangedServer::class);

    $message = [
        'jsonrpc' => '2.0',
        'id' => 9,
        'method' => 'subscriptions/listen',
        'params' => ['_meta' => protocolMeta(), 'notifications' => ['toolsListChanged' => true]],
    ];

    $response = $this->postJson('list-changed-mcp', $message, [...mcpHeaders($message), 'Accept' => 'application/json, text/event-stream']);

    $response->assertStatus(200);

    expect(strtolower((string) $response->headers->get('Content-Type')))->toBe('text/event-stream; charset=utf-8');

    $messages = parseJsonRpcMessagesFromSseStream($response->streamedContent());

    expect(array_column($messages, 'method'))->toBe([
        'notifications/subscriptions/acknowledged',
        'notifications/tools/list_changed',
        'notifications/tools/list_changed',
    ])->and(end($messages)['id'])->toBe(9);
});
