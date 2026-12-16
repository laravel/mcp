<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Enums\ClientCapability;
use Laravel\Mcp\Enums\ElicitationAction;
use Laravel\Mcp\Enums\ErrorCode;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Enums\ProtocolVersion;
use Laravel\Mcp\Exceptions\InputRequiredException;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Elicitations\ElicitResponse;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Transport\JsonRpcRequest;
use stdClass;
use Tests\Fixtures\ExampleServer;

class ElicitationServer extends Server
{
    protected array $tools = [
        ElicitationTool::class,
        StreamingElicitationTool::class,
        MultiRoundElicitationTool::class,
        SimultaneousInputsTool::class,
        RememberingTool::class,
        SharedStateTool::class,
        SamplingTool::class,
        RootsTool::class,
        SamplingWithToolsTool::class,
        TwoInstanceElicitationTool::class,
        UnserializableStateTool::class,
        EnumElicitationTool::class,
        AskThenRootsTool::class,
        ContentElicitationTool::class,
    ];

    protected array $prompts = [ElicitationPrompt::class];

    protected array $resources = [ElicitationResource::class];
}

class ElicitationTool extends Tool
{
    public function handle(Request $request): Response
    {
        $response = $request->ask('Your GitHub username', fn (JsonSchema $schema): array => [
            'name' => $schema->string()->required(),
        ]);

        if ($response->declined()) {
            return Response::error('Declined');
        }

        if ($response->cancelled()) {
            return Response::error('Cancelled');
        }

        return Response::text("Hi {$response['name']}");
    }
}

class StreamingElicitationTool extends Tool
{
    public function handle(Request $request): Generator
    {
        $response = $request->ask('Choose a release', [
            'type' => 'object',
            'properties' => ['release' => ['type' => 'string']],
            'required' => ['release'],
        ]);

        yield Response::text("Release {$response['release']}");
    }
}

class MultiRoundElicitationTool extends Tool
{
    public function handle(Request $request): Response
    {
        $schema = fn (JsonSchema $schema): array => ['value' => $schema->string()->required()];

        $first = $request->ask('First value', $schema, 'first');
        $second = $request->ask('Second value', $schema, 'second');

        return Response::text("{$first['value']} then {$second['value']}");
    }
}

class ElicitationPrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        $response = $request->ask('Pick a topic', [
            'type' => 'object',
            'properties' => ['topic' => ['type' => 'string']],
        ]);

        return Response::text("Explain {$response['topic']}");
    }
}

class ElicitationResource extends Resource
{
    public function handle(Request $request): Response
    {
        $response = $request->ask('Pick a locale', [
            'type' => 'object',
            'properties' => ['locale' => ['type' => 'string']],
        ]);

        return Response::text("Locale {$response['locale']}");
    }
}

function inputCapabilities(): array
{
    return ['elicitation' => ['form' => []], 'sampling' => [], 'roots' => []];
}

function elicitationMeta(array $elicitation = ['form' => []]): array
{
    return [
        MetaKey::PROTOCOL_VERSION->value => ProtocolVersion::LATEST->value,
        MetaKey::CLIENT_CAPABILITIES->value => ['elicitation' => $elicitation],
    ];
}

it('elicits and accepts form input', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ElicitationTool::class)
        ->assertInputRequired()
        ->assertElicits('Your GitHub username')
        ->respond(['name' => 'octocat'])
        ->assertSee('Hi octocat')
        ->assertOk();
});

it('exposes declined and cancelled form input', function (string $action, string $message): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ElicitationTool::class)
        ->respond([], $action)
        ->assertHasErrors([$message]);
})->with([
    ['decline', 'Declined'],
    ['cancel', 'Cancelled'],
]);

it('keeps earlier answers across elicitation rounds', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(MultiRoundElicitationTool::class)
        ->assertElicits('First value')
        ->respond(['value' => 'one'])
        ->assertElicits('Second value')
        ->respond(['value' => 'two'])
        ->assertSee('one then two');
});

it('round trips and integrity checks the request state', function (): void {
    $request = fn (string $name, string $requestState): JsonRpcRequest => JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => $name,
            'arguments' => [],
            'requestState' => $requestState,
        ],
    ]);

    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'multi-round-elicitation-tool']))
        ->encodeRequestState(['first' => ['action' => 'accept']]);

    expect($request('multi-round-elicitation-tool', $issued)->toRequest()->inputResponses())
        ->toBe(['first' => ['action' => 'accept']]);

    expect(fn (): Request => $request('multi-round-elicitation-tool', 'tampered')->toRequest())
        ->toThrow(JsonRpcException::class, 'failed integrity verification');

    expect(fn (): Request => $request('elicitation-tool', $issued)->toRequest())
        ->toThrow(JsonRpcException::class, 'issued for a different request');

    Carbon::setTestNow(Carbon::now()->addHours(2));

    expect(fn (): Request => $request('multi-round-elicitation-tool', $issued)->toRequest())
        ->toThrow(JsonRpcException::class, 'has expired');

    Carbon::setTestNow();
});

it('supports elicitation from generators', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(StreamingElicitationTool::class)
        ->assertInputRequired()
        ->respond(['release' => 'v2.0.0'])
        ->assertSee('Release v2.0.0');
});

it('supports elicitation from prompts and resources', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->prompt(ElicitationPrompt::class)
        ->assertInputRequired()
        ->respond(['topic' => 'MRTR'])
        ->assertSee('Explain MRTR');

    ElicitationServer::withClientCapabilities(inputCapabilities())->resource(ElicitationResource::class)
        ->assertInputRequired()
        ->respond(['locale' => 'en'])
        ->assertSee('Locale en');
});

it('keys default elicitations per call and stably across replays', function (): void {
    $schema = fn (JsonSchema $schema): array => ['name' => $schema->string()->required()];
    $keyFor = function (Request $request, ?string $key = null) use ($schema): string {
        try {
            $request->ask('Name', $schema, $key);
        } catch (InputRequiredException $inputRequiredException) {
            return (string) array_key_first($inputRequiredException->inputRequests());
        }

        throw new RuntimeException('The request did not require input.');
    };

    $shared = new Request(meta: elicitationMeta());

    expect($keyFor(new Request(meta: elicitationMeta())))
        ->toBe($keyFor(new Request(meta: elicitationMeta())))
        ->and($keyFor($shared))->not->toBe($keyFor($shared))
        ->and($keyFor(new Request(meta: elicitationMeta()), 'name'))->toBe('name');
});

it('matches numeric elicitation keys the client echoes back', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'elicitation-tool',
            'arguments' => [],
            '_meta' => elicitationMeta(),
            'requestState' => (new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'elicitation-tool']))
                ->encodeRequestState(['7' => ['action' => 'accept', 'content' => ['value' => 'kept']]], [], ['9' => 'elicitation/create']),
            'inputResponses' => json_decode('{"9":{"action":"accept","content":{"value":"fresh"}}}', true),
        ],
    ])->toRequest();

    expect($request->inputResponses())->toHaveKeys(['7', '9'])
        ->and($request->ask('Pick', $schema = ['type' => 'object', 'properties' => ['value' => ['type' => 'string']]], '9')->get('value'))->toBe('fresh')
        ->and($request->ask('Pick', $schema, '7')->get('value'))->toBe('kept');
});

it('gates form elicitation by client capability', function (): void {
    $legacy = new Request(meta: elicitationMeta([]));
    $unsupported = new Request;

    expect($legacy->clientSupports('elicitation'))->toBeTrue()
        ->and($legacy->clientSupports(ClientCapability::Elicitation))->toBeTrue()
        ->and($legacy->clientSupports(ClientCapability::ElicitationForm))->toBeTrue()
        ->and($legacy->clientSupports(ClientCapability::ElicitationUrl))->toBeFalse()
        ->and($legacy->canAsk())->toBeTrue()
        ->and($unsupported->canAsk())->toBeFalse()
        ->and((new Request(meta: elicitationMeta(['url' => []])))->canAsk())->toBeFalse();
});

it('reports a missing client capability as a protocol error', function (string $tool, array $capabilities, array $required): void {
    ElicitationServer::withClientCapabilities($capabilities)
        ->tool($tool)
        ->assertErrorCode(
            ErrorCode::MISSING_REQUIRED_CLIENT_CAPABILITY->value,
            ['requiredCapabilities' => $required],
        )
        ->assertHasErrors(['The client did not declare the capabilities this request requires.']);
})->with([
    'elicitation' => [ElicitationTool::class, [], ['elicitation' => ['form' => []]]],
    'form only declared as url' => [ElicitationTool::class, ['elicitation' => ['url' => []]], ['elicitation' => ['form' => []]]],
    'sampling' => [SamplingTool::class, [], ['sampling' => []]],
    'roots' => [RootsTool::class, [], ['roots' => []]],
    'tool enabled sampling' => [SamplingWithToolsTool::class, ['sampling' => []], ['sampling' => ['tools' => []]]],
]);

it('refuses input requests from legacy clients', function (): void {
    $inputRequiredException = new InputRequiredException([
        'name' => ['method' => 'elicitation/create', 'params' => ['mode' => 'form', 'message' => 'Name', 'requestedSchema' => ['type' => 'object']]],
    ]);

    try {
        $inputRequiredException->toJsonRpcResponse(new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'elicitation-tool']));
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->getCode())->toBe(ErrorCode::INVALID_REQUEST->value)
            ->and($jsonRpcException->getMessage())->toBe('This request requires additional input, which needs protocol version [2026-07-28] or later.')
            ->and($jsonRpcException->data())->toBeNull();

        return;
    }

    $this->fail('Expected the input request to be refused.');
});

it('allows tool enabled sampling once the client declares it', function (): void {
    ElicitationServer::withClientCapabilities(['sampling' => ['tools' => []]])
        ->tool(SamplingWithToolsTool::class)
        ->assertInputRequired();
});

it('wraps input responses and validates accepted content', function (): void {
    $response = ElicitResponse::from([
        'action' => 'accept',
        'content' => ['email' => 'octocat@example.com'],
    ]);

    expect($response->action())->toBe(ElicitationAction::Accept)
        ->and($response->accepted())->toBeTrue()
        ->and($response->declined())->toBeFalse()
        ->and($response->cancelled())->toBeFalse()
        ->and($response->get('email'))->toBe('octocat@example.com')
        ->and($response['email'])->toBe('octocat@example.com')
        ->and($response->validate(['email' => 'required|email']))->toBe([
            'email' => 'octocat@example.com',
        ]);

    expect(fn (): array => $response->validate(['email' => 'required|url']))
        ->toThrow(ValidationException::class);

    $declined = ElicitResponse::from(['action' => 'decline']);

    expect(fn (): mixed => $declined->get('email'))
        ->toThrow(LogicException::class, 'The elicitation was not accepted.')
        ->and(fn (): array => $declined->validate(['email' => 'required']))
        ->toThrow(LogicException::class, 'The elicitation was not accepted.')
        ->and(isset($declined['email']))->toBeFalse();

    expect(function () use ($response): void {
        $response['email'] = 'other@example.com';
    })->toThrow(LogicException::class, 'Elicitation responses are immutable.')
        ->and(function () use ($response): void {
            unset($response['email']);
        })->toThrow(LogicException::class, 'Elicitation responses are immutable.');
});

class SimultaneousInputsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $responses = $request->inputResponses();

        if (! isset($responses['first'], $responses['second'])) {
            throw new InputRequiredException([
                'first' => ['method' => 'elicitation/create', 'params' => ['mode' => 'form', 'message' => 'First']],
                'second' => ['method' => 'elicitation/create', 'params' => ['mode' => 'form', 'message' => 'Second']],
            ], $responses);
        }

        return Response::text("{$responses['first']['content']['value']} and {$responses['second']['content']['value']}");
    }
}

it('answers each simultaneous input request in turn', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(SimultaneousInputsTool::class)
        ->assertInputRequired()
        ->respond(['value' => 'one'], key: 'first')
        ->assertInputRequired()
        ->respond(['value' => 'two'], key: 'second')
        ->assertSee('one and two');
});

it('rejects a malformed input response at the json rpc boundary', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'elicitation-tool',
            'arguments' => [],
            'inputResponses' => ['picked' => 'nope'],
        ],
    ]);

    expect(fn (): Request => $request->toRequest())
        ->toThrow(JsonRpcException::class, 'Invalid params: The [inputResponses.picked] member must be an object.');
});

it('rejects an elicitation response with an unusable action', function (mixed $action, string $message): void {
    expect(fn (): ElicitResponse => ElicitResponse::from(['action' => $action, 'content' => ['name' => 'octocat']]))
        ->toThrow(JsonRpcException::class, $message);
})->with([
    'unknown' => ['maybe', 'The elicitation response action [maybe] must be one of [accept, decline, cancel].'],
    'missing' => [null, 'The elicitation response action [null] must be one of [accept, decline, cancel].'],
    'wrong type' => [true, 'The elicitation response action [bool] must be one of [accept, decline, cancel].'],
]);

it('rejects accepted content that is not an object', function (): void {
    expect(fn (): ElicitResponse => ElicitResponse::from(['action' => 'accept', 'content' => 'octocat']))
        ->toThrow(JsonRpcException::class, 'The elicitation response content must be an object.');

    expect(ElicitResponse::from(['action' => 'accept'])->content())->toBe([]);
});

it('serializes an empty requested schema properties as an object', function (): void {
    $request = new Request(meta: elicitationMeta());

    $inputRequests = [];

    try {
        $request->ask('Pick', ['type' => 'object', 'properties' => []]);
    } catch (InputRequiredException $inputRequiredException) {
        $inputRequests = $inputRequiredException->inputRequests();
    }

    expect($inputRequests)->toHaveCount(1)
        ->and(json_encode($inputRequests[array_key_first($inputRequests)]['params']['requestedSchema']))
        ->toContain('"properties":{}');
});

class RememberingTool extends Tool
{
    public static int $sideEffects = 0;

    public function handle(Request $request): Response
    {
        $order = $request->remember('order', function (): string {
            static::$sideEffects++;

            return 'order-'.static::$sideEffects;
        });

        $confirm = $request->ask('Confirm the order', fn (JsonSchema $schema): array => [
            'ok' => $schema->boolean()->required(),
        ], 'confirm');

        return Response::text("{$order} confirmed: ".($confirm['ok'] ? 'yes' : 'no'));
    }
}

class SharedStateTool extends Tool
{
    public static int $sideEffects = 0;

    public function handle(Request $request): Response
    {
        $order = $request->remember('order', function (): string {
            static::$sideEffects++;

            return 'order-'.static::$sideEffects;
        });

        $confirm = app(Request::class)->ask('Confirm the order', fn (JsonSchema $schema): array => [
            'ok' => $schema->boolean()->required(),
        ], 'confirm');

        return Response::text("{$order} confirmed: ".($confirm['ok'] ? 'yes' : 'no'));
    }
}

class SamplingTool extends Tool
{
    public function handle(Request $request): Response
    {
        $completion = $request->inputResponses()['completion'] ?? throw new InputRequiredException([
            'completion' => ['method' => 'sampling/createMessage', 'params' => [
                'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Say hello.']]],
                'systemPrompt' => 'Be terse.',
                'maxTokens' => 100,
            ]],
        ], $request->inputResponses());

        return Response::text('Model said: '.$completion['content']['text']);
    }
}

class RootsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $roots = $request->inputResponses()['roots'] ?? throw new InputRequiredException([
            'roots' => ['method' => 'roots/list', 'params' => []],
        ], $request->inputResponses());

        return Response::text('Roots: '.implode(', ', array_column($roots['roots'], 'uri')));
    }
}

class SamplingWithToolsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $completion = $request->inputResponses()['completion'] ?? throw new InputRequiredException([
            'completion' => ['method' => 'sampling/createMessage', 'params' => [
                'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Check the weather.']]],
                'maxTokens' => 100,
                'tools' => [['name' => 'get_weather', 'inputSchema' => ['type' => 'object']]],
                'toolChoice' => ['mode' => 'auto'],
            ]],
        ], $request->inputResponses());

        return Response::text('Model said: '.$completion['content']['text']);
    }
}

it('runs a side effect once across elicitation rounds', function (): void {
    RememberingTool::$sideEffects = 0;

    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(RememberingTool::class)
        ->assertInputRequired()
        ->respond(['ok' => true])
        ->assertSee('order-1 confirmed: yes');

    expect(RememberingTool::$sideEffects)->toBe(1);
});

it('shares handler state between every request instance in a round', function (): void {
    SharedStateTool::$sideEffects = 0;

    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(SharedStateTool::class)
        ->assertInputRequired()
        ->respond(['ok' => true])
        ->assertSee('order-1 confirmed: yes');

    expect(SharedStateTool::$sideEffects)->toBe(1);
});

it('serializes numeric input request keys as an object', function (): void {
    $response = (new InputRequiredException([
        '0' => ['method' => 'roots/list', 'params' => []],
        '1' => ['method' => 'roots/list', 'params' => []],
    ]))->toJsonRpcResponse(new JsonRpcRequest(
        id: 1,
        method: 'tools/call',
        params: ['name' => 'roots-tool', '_meta' => [MetaKey::PROTOCOL_VERSION->value => ProtocolVersion::LATEST->value, MetaKey::CLIENT_CAPABILITIES->value => ['roots' => []]]],
    ));

    expect($response->toJson())->toContain('"inputRequests":{"0":');
});

it('seals handler state into the request state', function (): void {
    $request = new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'remembering-tool']);

    $decoded = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [
            'name' => 'remembering-tool',
            'requestState' => $request->encodeRequestState([], ['order' => 'order-1']),
        ],
    ])->toRequest();

    expect($decoded->state())->toBe(['order' => 'order-1'])
        ->and($decoded->remember('order', fn (): string => 'never-called'))->toBe('order-1');
});

it('binds the request state to the original arguments', function (): void {
    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: [
        'name' => 'elicitation-tool',
        'arguments' => ['amount' => 1],
    ]))->encodeRequestState([]);

    $replay = fn (array $arguments): Request => JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'elicitation-tool', 'arguments' => $arguments, 'requestState' => $issued],
    ])->toRequest();

    expect($replay(['amount' => 1])->state())->toBe([])
        ->and(fn (): Request => $replay(['amount' => 1_000_000]))
        ->toThrow(JsonRpcException::class, 'issued for a different request');
});

it('binds the request state to the server that issued it', function (): void {
    $params = ['name' => 'elicitation-tool'];

    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: $params))
        ->forServer(ElicitationServer::class)
        ->encodeRequestState([]);

    $replay = fn (string $server): Request => JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [...$params, 'requestState' => $issued],
    ])->forServer($server)->toRequest();

    expect($replay(ElicitationServer::class)->state())->toBe([])
        ->and(fn (): Request => $replay(ExampleServer::class))
        ->toThrow(JsonRpcException::class, 'issued for a different request');
});

it('ignores argument key order when binding the request state', function (): void {
    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: [
        'name' => 'elicitation-tool',
        'arguments' => ['a' => 1, 'b' => 2],
    ]))->encodeRequestState(['first' => ['action' => 'accept']]);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'elicitation-tool', 'arguments' => ['b' => 2, 'a' => 1], 'requestState' => $issued],
    ])->toRequest();

    expect($request->inputResponses())->toBe(['first' => ['action' => 'accept']]);
});

it('requests a sampling turn', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(SamplingTool::class)
        ->assertInputRequired()
        ->respondWith([
            'role' => 'assistant',
            'content' => ['type' => 'text', 'text' => 'Hello.'],
            'model' => 'claude-sonnet-5',
            'stopReason' => 'endTurn',
        ], 'completion')
        ->assertSee('Model said: Hello.');
});

it('requests the client roots', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(RootsTool::class)
        ->assertInputRequired()
        ->respondWith(['roots' => [['uri' => 'file:///app', 'name' => 'app']]], 'roots')
        ->assertSee('Roots: file:///app');
});

it('reports every missing capability in one protocol error', function (): void {
    $inputRequiredException = new InputRequiredException([
        'ask' => ['method' => 'elicitation/create', 'params' => ['mode' => 'form', 'message' => 'Who?']],
        'roots' => ['method' => 'roots/list', 'params' => []],
    ]);

    try {
        $inputRequiredException->toJsonRpcResponse(new JsonRpcRequest(
            id: 1,
            method: 'tools/call',
            params: ['name' => 'elicitation-tool', '_meta' => elicitationMeta()],
        ));
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->getCode())->toBe(ErrorCode::MISSING_REQUIRED_CLIENT_CAPABILITY->value)
            ->and(json_decode((string) json_encode($jsonRpcException->data()), true))
            ->toBe(['requiredCapabilities' => ['roots' => []]]);

        return;
    }

    throw new RuntimeException('The missing capability was not reported.');
});

it('rejects form schemas the specification does not allow', function (array $properties, string $message): void {
    $request = new Request(meta: elicitationMeta());

    expect(fn (): ElicitResponse => $request->ask('Pick', ['type' => 'object', 'properties' => $properties]))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'nested object' => [['profile' => ['type' => 'object']], 'The [profile] property must be a primitive.'],
    'free array' => [['tags' => ['type' => 'array', 'items' => ['type' => 'string']]], 'The [tags] property must be an enum array.'],
]);

it('allows enum arrays in form schemas', function (): void {
    $request = new Request(meta: elicitationMeta());

    expect(fn (): ElicitResponse => $request->ask('Pick', [
        'type' => 'object',
        'properties' => ['tags' => ['type' => 'array', 'items' => ['enum' => ['a', 'b']]]],
    ]))->toThrow(InputRequiredException::class);
});

it('returns the given default when the elicitation was not accepted', function (): void {
    $declined = ElicitResponse::from(['action' => 'decline']);

    expect($declined->get('name', 'anonymous'))->toBe('anonymous')
        ->and($declined->content())->toBe([])
        ->and(fn (): mixed => $declined->get('name'))->toThrow(LogicException::class);
});

it('declines and cancels through the test helpers', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ElicitationTool::class)->decline()->assertHasErrors(['Declined']);
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ElicitationTool::class)->cancel()->assertHasErrors(['Cancelled']);
});

class TwoInstanceElicitationTool extends Tool
{
    public function handle(Request $request): Response
    {
        $schema = fn (JsonSchema $schema): array => ['value' => $schema->string()->required()];

        $first = $request->ask('Same question', $schema);
        $second = app(Request::class)->ask('Same question', $schema);

        return Response::text("{$first['value']} then {$second['value']}");
    }
}

class UnserializableStateTool extends Tool
{
    public function handle(Request $request): Response
    {
        $request->remember('formatter', fn (): array => ['nested' => ['callback' => fn (string $value): string => $value]]);

        return Response::text('never reached');
    }
}

class EnumElicitationTool extends Tool
{
    public function handle(Request $request): Response
    {
        $response = $request->ask('Pick your colours', [
            'type' => 'object',
            'properties' => [
                'colour' => ['type' => 'string', 'enum' => ['red', 'green']],
                'shade' => ['type' => 'string', 'oneOf' => [
                    ['const' => '#fff', 'title' => 'Light'],
                    ['const' => '#000', 'title' => 'Dark'],
                ]],
                'tags' => ['type' => 'array', 'items' => ['enum' => ['a', 'b']]],
            ],
            'required' => ['colour'],
        ], 'colours');

        return Response::text("{$response['colour']} {$response['shade']}");
    }
}

it('keys each request instance separately within a round', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(TwoInstanceElicitationTool::class)
        ->assertInputRequired()
        ->respond(['value' => 'first'])
        ->assertInputRequired()
        ->respond(['value' => 'second'])
        ->assertSee('first then second');
});

it('validates accepted content against the requested schema', function (array $content, string $message): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ElicitationTool::class)
        ->respond($content)
        ->assertHasErrors([$message]);
})->with([
    'missing required' => [[], 'The name field must be present.'],
    'wrong type' => [['name' => ['a' => 1]], 'The name field must be a string.'],
]);

it('rejects state that cannot be sealed as json', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(UnserializableStateTool::class)
        ->assertHasErrors(['The remembered [formatter] value must be JSON serializable.']);
});

it('validates accepted content against the allowed enum values', function (array $content, string $message): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(EnumElicitationTool::class)
        ->respond($content, key: 'colours')
        ->assertHasErrors([$message]);
})->with([
    'outside enum' => [['colour' => 'purple'], 'The selected colour is invalid.'],
    'outside one of' => [['colour' => 'red', 'shade' => '#f00'], 'The selected shade is invalid.'],
    'outside item enum' => [['colour' => 'red', 'tags' => ['a', 'z']], 'The selected tags.1 is invalid.'],
]);

it('accepts content matching the allowed enum values', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(EnumElicitationTool::class)
        ->respond(['colour' => 'green', 'shade' => '#000', 'tags' => ['a']], key: 'colours')
        ->assertSee('green #000');
});

it('refuses to request input on methods the specification does not allow', function (): void {
    $inputRequiredException = new InputRequiredException([
        'confirm' => ['method' => 'elicitation/create', 'params' => []],
    ]);

    expect(fn (): mixed => $inputRequiredException->toJsonRpcResponse(
        new JsonRpcRequest(id: 1, method: 'completion/complete', params: []),
    ))->toThrow(JsonRpcException::class, 'The [completion/complete] method may not request additional input.');
});

it('keeps a sealed answer when the retry tries to change it', function (): void {
    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'elicitation-tool']))
        ->encodeRequestState(['first' => ['action' => 'accept', 'content' => ['value' => 'sealed']]], [], ['second' => 'elicitation/create']);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [
            'name' => 'elicitation-tool',
            'requestState' => $issued,
            'inputResponses' => [
                'first' => ['action' => 'accept', 'content' => ['value' => 'tampered']],
                'second' => ['action' => 'accept', 'content' => ['value' => 'answered']],
            ],
        ],
    ])->toRequest();

    expect($request->inputResponses())->toBe([
        'first' => ['action' => 'accept', 'content' => ['value' => 'sealed']],
        'second' => ['action' => 'accept', 'content' => ['value' => 'answered']],
    ]);
});

it('ignores an input response the server never requested', function (): void {
    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'multi-round-elicitation-tool']))
        ->encodeRequestState([], [], ['first' => 'elicitation/create']);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [
            'name' => 'multi-round-elicitation-tool',
            'requestState' => $issued,
            'inputResponses' => [
                'first' => ['action' => 'accept', 'content' => ['value' => 'one']],
                'second' => ['action' => 'accept', 'content' => ['value' => 'unsolicited']],
            ],
        ],
    ])->toRequest();

    expect($request->inputResponses())->toBe(['first' => ['action' => 'accept', 'content' => ['value' => 'one']]]);
});

it('ignores input responses sent without the request state', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [
            'name' => 'multi-round-elicitation-tool',
            'inputResponses' => [
                'first' => ['action' => 'accept', 'content' => ['value' => 'forged']],
                'second' => ['action' => 'accept', 'content' => ['value' => 'never shown']],
            ],
        ],
    ])->toRequest();

    expect($request->inputResponses())->toBe([]);
});

it('keeps the default key when only the message changes between rounds', function (): void {
    $keyFor = function (string $message): string {
        try {
            (new Request(meta: elicitationMeta()))->ask($message, ['type' => 'object']);
        } catch (InputRequiredException $inputRequiredException) {
            return (string) array_key_first($inputRequiredException->inputRequests());
        }

        throw new RuntimeException('The request did not require input.');
    };

    expect($keyFor('Delete 3 rows?'))->toBe($keyFor('Delete 4 rows?'));
});

it('treats required as presence and minLength as non empty', function (): void {
    $rules = ElicitResponse::rulesFor([
        'nickname' => ['type' => 'string'],
        'name' => ['type' => 'string', 'minLength' => 1],
    ], ['nickname', 'name']);

    expect(ElicitResponse::from(['action' => 'accept', 'content' => ['nickname' => '', 'name' => 'a']])->validate($rules))
        ->toBe(['nickname' => '', 'name' => 'a'])
        ->and(fn (): array => ElicitResponse::from(['action' => 'accept', 'content' => ['nickname' => '', 'name' => '']])->validate($rules))
        ->toThrow(ValidationException::class);
});

it('rejects malformed multi round trip parameters', function (array $params, string $message): void {
    expect(fn (): Request => JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'elicitation-tool', ...$params],
    ])->toRequest())->toThrow(JsonRpcException::class, $message);
})->with([
    'string input responses' => [['inputResponses' => 'invalid'], 'The [inputResponses] member must be an object.'],
    'listed input responses' => [['inputResponses' => [['action' => 'accept']]], 'The [inputResponses] member must be an object.'],
    'null input responses' => [['inputResponses' => null], 'The [inputResponses] member must be an object.'],
    'numeric request state' => [['requestState' => 123], 'The [requestState] member must be a string.'],
    'null request state' => [['requestState' => null], 'The [requestState] member must be a string.'],
]);

it('rejects form schemas outside the restricted grammar', function (array $schema, string $message): void {
    $request = new Request(meta: elicitationMeta());

    expect(fn (): ElicitResponse => $request->ask('Pick', $schema))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'non object root' => [['type' => 'string'], 'Form elicitation schemas must declare a root type of [object].'],
    'unknown type' => [
        ['type' => 'object', 'properties' => ['when' => ['type' => 'timestamp']]],
        'The [when] property must declare one of the [string, number, integer, boolean] types.',
    ],
    'missing type' => [
        ['type' => 'object', 'properties' => ['when' => ['description' => 'When?']]],
        'The [when] property must declare one of the [string, number, integer, boolean] types.',
    ],
    'empty enum array' => [
        ['type' => 'object', 'properties' => ['tags' => ['type' => 'array', 'items' => ['enum' => []]]]],
        'The [tags] property must be an enum array.',
    ],
    'undeclared required' => [
        ['type' => 'object', 'properties' => ['name' => ['type' => 'string']], 'required' => ['nope']],
        'The [required] member may only list declared properties.',
    ],
]);

it('validates accepted content against the schema constraints', function (): void {
    $rules = ElicitResponse::rulesFor([
        'name' => ['type' => 'string', 'minLength' => 3],
        'email' => ['type' => 'string', 'format' => 'email'],
        'age' => ['type' => 'integer', 'minimum' => 18, 'maximum' => 120],
        'tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['enum' => ['a', 'b', 'c']]],
    ], ['name']);

    expect(fn (): array => ElicitResponse::from([
        'action' => 'accept',
        'content' => ['name' => 'ab', 'email' => 'nope', 'age' => 7, 'tags' => ['a', 'b', 'c']],
    ])->validate($rules))->toThrow(ValidationException::class);

    expect(ElicitResponse::from([
        'action' => 'accept',
        'content' => ['name' => 'octocat', 'email' => 'octocat@example.com', 'age' => 30, 'tags' => ['a']],
    ])->validate($rules))->toHaveKeys(['name', 'email', 'age', 'tags']);
});

it('seals the request state as json rather than php serialization', function (): void {
    $state = (new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'elicitation-tool']))
        ->encodeRequestState(['confirm' => ['action' => 'accept']], ['order' => 'order-1']);

    expect(json_decode(decrypt($state, false), true))
        ->toMatchArray([
            'inputResponses' => ['confirm' => ['action' => 'accept']],
            'state' => ['order' => 'order-1'],
        ]);
});

class AskThenRootsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $name = $request->ask('Your name', fn (JsonSchema $schema): array => [
            'name' => $schema->string()->required(),
        ], 'name');

        $roots = $request->inputResponses()['roots'] ?? throw new InputRequiredException([
            'roots' => ['method' => 'roots/list', 'params' => []],
        ]);

        return Response::text("{$name['name']}: ".implode(', ', array_column($roots['roots'], 'uri')));
    }
}

class ContentElicitationTool extends Tool
{
    public function handle(Request $request): Response
    {
        $response = $request->ask('Your name', fn (JsonSchema $schema): array => [
            'name' => $schema->string()->required(),
        ]);

        return Response::text((string) json_encode($response->content()));
    }
}

it('keeps earlier answers when a handler throws for more input directly', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(AskThenRootsTool::class)
        ->respond(['name' => 'octocat'], key: 'name')
        ->assertInputRequired()
        ->respondWith(['roots' => [['uri' => 'file:///app']]], 'roots')
        ->assertSee('octocat: file:///app');
});

it('rejects an unusable elicitation response as invalid params', function (mixed $action, mixed $content): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ElicitationTool::class)
        ->respond($content, $action)
        ->assertErrorCode(ErrorCode::INVALID_PARAMS->value);
})->with([
    'unknown action' => ['maybe', ['name' => 'octocat']],
    'non object content' => ['accept', 'octocat'],
]);

it('rejects content that only loosely matches the requested types', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(RememberingTool::class)
        ->respond(['ok' => '1'])
        ->assertHasErrors(['The ok field must be of type boolean.']);
});

it('drops content the requested schema does not declare', function (): void {
    ElicitationServer::withClientCapabilities(inputCapabilities())->tool(ContentElicitationTool::class)
        ->respond(['name' => 'octocat', 'admin' => true])
        ->assertSee('{"name":"octocat"}');
});

it('validates the date format as a full date', function (): void {
    $rules = ElicitResponse::rulesFor(['when' => ['type' => 'string', 'format' => 'date']], ['when']);

    expect(ElicitResponse::from(['action' => 'accept', 'content' => ['when' => '2026-09-30']])->validate($rules))
        ->toBe(['when' => '2026-09-30'])
        ->and(fn (): array => ElicitResponse::from(['action' => 'accept', 'content' => ['when' => '09/30/2026']])->validate($rules))
        ->toThrow(ValidationException::class);
});

it('binds the request state to the oauth client', function (): void {
    $userWithClient = fn (string $clientId): GenericUser => new class(['id' => 1, 'client' => $clientId]) extends GenericUser
    {
        public function token(): stdClass
        {
            return (object) ['client_id' => $this->client];
        }
    };

    $params = ['name' => 'elicitation-tool'];

    $this->actingAs($userWithClient('client-a'));
    $issued = (new JsonRpcRequest(id: 1, method: 'tools/call', params: $params))->encodeRequestState([]);

    $replay = fn (): Request => JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => [...$params, 'requestState' => $issued],
    ])->toRequest();

    expect($replay()->state())->toBe([]);

    $this->actingAs($userWithClient('client-b'));

    expect($replay)->toThrow(JsonRpcException::class, 'issued for a different request');
});

it('refuses input requests the specification does not define', function (): void {
    $inputRequiredException = new InputRequiredException([
        'custom' => ['method' => 'custom/ask', 'params' => []],
    ]);

    expect(fn (): mixed => $inputRequiredException->toJsonRpcResponse(
        new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => 'elicitation-tool', '_meta' => elicitationMeta()]),
    ))->toThrow(InvalidArgumentException::class, 'The [custom/ask] input request is not supported.');
});
