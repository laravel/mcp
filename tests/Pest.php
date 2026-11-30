<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Client\OAuth\AuthServerDiscovery;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Tests\Fixtures\ArrayTransport;
use Tests\Fixtures\ExampleServer;
use Tests\TestCase;

uses(TestCase::class)
    ->beforeEach(function (): void {
        config()->set('app.debug', true);
        config()->set('cache.default', 'array');

        AuthServerDiscovery::resolveHostsUsing(fn (string $host): array => ['93.184.216.34']);
    })
    ->afterEach(function (): void {
        AuthServerDiscovery::resolveHostsUsing(null);
        AddWwwAuthenticateHeader::resolveResourceMetadataUrlUsing(null);
    })->in('Unit', 'Feature');

uses()->beforeEach(function (): void {
    $this->beforeApplicationDestroyed(lockSharedFilesystem());

    $directory = app_path('Mcp');
    $filesystem = new Filesystem;

    if ($filesystem->isDirectory($directory)) {
        $filesystem->deleteDirectory($directory);
    }
})->in('Feature/Console');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function protocolMeta(): array
{
    return [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
        'io.modelcontextprotocol/clientCapabilities' => [],
    ];
}

function mcpHeaders(array $message): array
{
    $params = $message['params'] ?? [];

    $name = match ($message['method']) {
        'tools/call', 'prompts/get' => $params['name'] ?? null,
        'resources/read' => $params['uri'] ?? null,
        'tasks/get', 'tasks/update', 'tasks/cancel' => $params['taskId'] ?? null,
        default => null,
    };

    return array_filter([
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => $message['method'],
        'Mcp-Name' => $name,
    ], fn (?string $value): bool => $value !== null);
}

function initializeMessage(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 456,
        'method' => 'initialize',
        'params' => [],
    ];
}

function discoverMessage(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 456,
        'method' => 'server/discover',
        'params' => [
            '_meta' => protocolMeta(),
        ],
    ];
}

function expectedDiscoverResponse(): array
{
    $server = new ExampleServer(new ArrayTransport);

    [$capabilities, $instructions] = (fn (): array => [
        $this->capabilities,
        $this->instructions,
    ])->call($server);

    return [
        'jsonrpc' => '2.0',
        'id' => 456,
        'result' => [
            'resultType' => 'complete',
            'ttlMs' => 0,
            'cacheScope' => 'private',
            'supportedVersions' => ['2026-07-28'],
            'capabilities' => $capabilities,
            'instructions' => $instructions,
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => [
                    'name' => 'Laravel MCP Server',
                    'version' => '0.0.1',
                ],
            ],
        ],
    ];
}

function initializeResponse(int $id = 1, string $version = '2025-11-25'): string
{
    return json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => [
            'protocolVersion' => $version,
            'capabilities' => new stdClass,
            'serverInfo' => ['name' => 'Test Server', 'version' => '1.0.0'],
        ],
    ]);
}

/**
 * @param  array<int, string>  $supportedVersions
 */
function discoverResponse(int $id = 1, array $supportedVersions = ['2026-07-28']): string
{
    return json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => [
            'resultType' => 'complete',
            'supportedVersions' => $supportedVersions,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'instructions' => 'Be nice.',
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => ['name' => 'Test Server', 'version' => '1.0.0'],
            ],
        ],
    ]);
}

function legacyEndpoint(): ResponseSequence
{
    return Http::fakeSequence()->push('Bad Request', 400);
}

function methodNotFoundResponse(int $id = 1): string
{
    return json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'error' => ['code' => -32601, 'message' => 'Method not found.'],
    ]);
}

function toolCallResponse(int $id, string $text): string
{
    return (string) json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => [
            'resultType' => 'complete',
            'content' => [['type' => 'text', 'text' => $text]],
            'isError' => false,
        ],
    ]);
}

function pingResponse(int $id): string
{
    return json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => new stdClass,
    ]);
}

function listToolsMessage(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => [
            '_meta' => protocolMeta(),
        ],
    ];
}

function expectedListToolsResponse(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'result' => [
            'resultType' => 'complete',
            'ttlMs' => 0,
            'cacheScope' => 'private',
            'tools' => [
                [
                    'name' => 'say-hi-tool',
                    'description' => 'This tool says hello to a person',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => [
                                'type' => 'string',
                                'description' => 'The name of the person to greet',
                            ],
                        ],
                        'required' => ['name'],
                    ],
                    'annotations' => ['title' => 'Say Hi Tool'],
                    'title' => 'Say Hi Tool',
                ],
                [
                    'name' => 'streaming-tool',
                    'description' => 'A tool that streams multiple responses.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'count' => [
                                'type' => 'integer',
                                'description' => 'Number of messages to stream.',
                            ],
                        ],
                        'required' => ['count'],
                    ],
                    'annotations' => ['title' => 'Streaming Tool'],
                    'title' => 'Streaming Tool',
                ],
            ],
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => [
                    'name' => 'Laravel MCP Server',
                    'version' => '0.0.1',
                ],
            ],
        ],
    ];
}

function listResourcesMessage(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'resources/list',
        'params' => [
            '_meta' => protocolMeta(),
        ],
    ];
}

function expectedListResourcesResponse(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'result' => [
            'resultType' => 'complete',
            'ttlMs' => 0,
            'cacheScope' => 'private',
            'resources' => [
                [
                    'name' => 'last-log-line-resource',
                    'title' => 'Last Log Line Resource',
                    'description' => 'The last line of the log file',
                    'uri' => 'file://resources/last-log-line-resource',
                    'mimeType' => 'text/plain',
                ],
                [
                    'name' => 'daily-plan-resource',
                    'title' => 'Daily Plan Resource',
                    'description' => 'The plan for the day',
                    'uri' => 'file://resources/daily-plan.md',
                    'mimeType' => 'text/markdown',
                ],
                [
                    'name' => 'recent-meeting-recording-resource',
                    'title' => 'Recent Meeting Recording Resource',
                    'description' => 'The most recent meeting recording',
                    'uri' => 'file://resources/recent-meeting-recording.mp4',
                    'mimeType' => 'video/mp4',
                ],
            ],
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => [
                    'name' => 'Laravel MCP Server',
                    'version' => '0.0.1',
                ],
            ],
        ],
    ];
}

function callToolMessage(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'say-hi-tool',
            'arguments' => [
                'name' => 'John Doe',
            ],
            '_meta' => protocolMeta(),
        ],
    ];
}

function mirroredHeaderToolMessage(array $arguments): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 7,
        'method' => 'tools/call',
        'params' => [
            'name' => 'mirrored-header-tool',
            'arguments' => $arguments,
            '_meta' => protocolMeta(),
        ],
    ];
}

function readResourceMessage(string $uri = 'file://resources/last-log-line-resource'): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 123,
        'method' => 'resources/read',
        'params' => [
            'uri' => $uri,
            '_meta' => protocolMeta(),
        ],
    ];
}

function expectedReadResourceResponse(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 123,
        'result' => [
            'resultType' => 'complete',
            'ttlMs' => 0,
            'cacheScope' => 'private',
            'contents' => [[
                'text' => '2025-07-02 12:00:00 Error: Something went wrong.',
                'uri' => 'file://resources/last-log-line-resource',
                'mimeType' => 'text/plain',
            ]],
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => [
                    'name' => 'Laravel MCP Server',
                    'version' => '0.0.1',
                ],
            ],
        ],
    ];
}

function expectedCallToolResponse(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'result' => [
            'resultType' => 'complete',
            'content' => [[
                'type' => 'text',
                'text' => 'Hello, John Doe!',
            ]],
            'isError' => false,
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => [
                    'name' => 'Laravel MCP Server',
                    'version' => '0.0.1',
                ],
            ],
        ],
    ];
}

function callStreamingToolMessage(int $count = 2): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [
            'name' => 'streaming-tool',
            'arguments' => [
                'count' => $count,
            ],
            '_meta' => protocolMeta(),
        ],
    ];
}

function expectedStreamingToolResponse(int $count = 2): array
{
    $messages = [];

    for ($i = 1; $i <= $count; $i++) {
        $messages[] = [
            'jsonrpc' => '2.0',
            'method' => 'stream/progress',
            'params' => ['progress' => $i / $count * 100, 'message' => "Processing item {$i} of {$count}"],
        ];
    }

    $messages[] = [
        'jsonrpc' => '2.0',
        'id' => 2,
        'result' => [
            'resultType' => 'complete',
            'content' => [['type' => 'text', 'text' => "Finished streaming {$count} messages."]],
            'isError' => false,
            '_meta' => [
                'io.modelcontextprotocol/serverInfo' => [
                    'name' => 'Laravel MCP Server',
                    'version' => '0.0.1',
                ],
            ],
        ],
    ];

    return $messages;
}

function parseJsonRpcMessagesFromSseStream(string $content): array
{
    $messages = [];

    foreach (explode("\n\n", trim($content)) as $event) {
        $event = trim($event);

        if ($event === '') {
            continue;
        }

        $messages[] = json_decode(trim(substr($event, strlen('data: '))), true);
    }

    return $messages;
}

function sseStream(array $frames): string
{
    return collect($frames)
        ->map(fn (array $frame): string => 'data: '.json_encode($frame)."\n\n")
        ->implode('');
}

function parseJsonRpcMessagesFromStdout(string $output): array
{
    $jsonMessages = array_filter(explode("\n", trim($output)));

    $messages = [];

    foreach ($jsonMessages as $jsonMessage) {
        if (empty($jsonMessage)) {
            continue;
        }

        $messages[] = json_decode($jsonMessage, true);
    }

    return $messages;
}

function lockSharedFilesystem(): Closure
{
    $lock = fopen(sys_get_temp_dir().'/laravel-mcp-shared-filesystem.lock', 'c');

    flock($lock, LOCK_EX);

    return function () use ($lock): void {
        flock($lock, LOCK_UN);
        fclose($lock);
    };
}
