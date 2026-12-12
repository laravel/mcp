<?php

use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Schema\Implementation;
use Laravel\Mcp\Server\Methods\GetPrompt;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Tests\Fixtures\PromptWithResultMetaPrompt;
use Tests\Fixtures\ReviewMyCodePrompt;
use Tests\Fixtures\TellMeHiPrompt;

it('returns a valid get prompt response', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'review-my-code-prompt',
            'arguments' => [],
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [ReviewMyCodePrompt::class],
    );

    $method = new GetPrompt;

    $response = $method->handle($request, $context);

    expect($response)->toBeInstanceOf(JsonRpcResponse::class);
    $payload = $response->toArray();
    expect($payload['id'])->toEqual(1);
    expect($payload['result'])->toEqual([
        'description' => 'Instructions for how to review my code',
        'messages' => [
            [
                'role' => 'user',
                'content' => [
                    'type' => 'text',
                    'text' => 'Here are the instructions on how to review my code',
                ],
            ],
        ],
    ]);
});

it('resolves the handle method from the IOC container', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'tell-me-hi-prompt',
            'arguments' => [],
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [TellMeHiPrompt::class],
    );

    $method = new GetPrompt;

    $response = $method->handle($request, $context);

    expect($response)->toBeInstanceOf(JsonRpcResponse::class);
    $payload = $response->toArray();
    expect($payload['id'])->toEqual(1);
    expect($payload['result'])->toEqual([
        'description' => 'Instructions for how too tell me hi',
        'messages' => [
            [
                'role' => 'user',
                'content' => [
                    'type' => 'text',
                    'text' => 'Here are the instructions on how to tell me hi',
                ],
            ],
        ],
    ]);
});

it('throws exception when name parameter is missing', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'arguments' => [],
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [ReviewMyCodePrompt::class],
    );

    $method = new GetPrompt;

    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Missing [name] parameter.');

    $method->handle($request, $context);
});

it('throws exception when prompt not found', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'non-existent-prompt',
            'arguments' => [],
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [ReviewMyCodePrompt::class],
    );

    $method = new GetPrompt;

    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Prompt [non-existent-prompt] not found.');

    $method->handle($request, $context);
});

it('passes arguments to prompt handler', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'review-my-code-prompt',
            'arguments' => ['test_arg' => 'test_value'],
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [ReviewMyCodePrompt::class],
    );

    $method = new GetPrompt;

    $response = $method->handle($request, $context);

    expect($response)->toBeInstanceOf(JsonRpcResponse::class);
    $payload = $response->toArray();
    expect($payload['id'])->toEqual(1);
    expect($payload['result'])->toHaveKey('description');
    expect($payload['result'])->toHaveKey('messages');
});

it('returns a prompt result with result-level meta when using ResponseFactory', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'prompt-with-result-meta-prompt',
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [PromptWithResultMetaPrompt::class],
    );

    $method = new GetPrompt;

    $response = $method->handle($request, $context);

    $payload = $response->toArray();

    expect($payload)
        ->toBeArray()
        ->id->toBe(1)
        ->result->toMatchArray([
            '_meta' => [
                'prompt_version' => '2.0',
                'last_updated' => '2025-01-01',
            ],
            'description' => 'Prompt with result-level meta',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        'type' => 'text',
                        'text' => 'Prompt instructions with result meta',
                        '_meta' => [
                            'key' => 'value',
                        ],
                    ],
                ],
            ],
        ]);
});

it('throws -32603 when prompt handler throws a generic exception', function (): void {
    config(['app.debug' => true]);

    $prompt = new class extends Prompt
    {
        protected string $description = 'Failing prompt';

        public function handle(Request $request): Response
        {
            throw new RuntimeException('Unexpected failure.');
        }
    };

    $promptClass = $prompt::class;
    app()->instance($promptClass, $prompt);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => ['name' => $prompt->name(), 'arguments' => []],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: '',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [$promptClass],
    );

    try {
        (new GetPrompt)->handle($request, $context);
        $this->fail('Expected JsonRpcException to be thrown');
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->getCode())->toBe(-32603)
            ->and($jsonRpcException->getMessage())->toContain('Unexpected failure.');
    }
});

it('includes exception message in prompt error when APP_DEBUG is true', function (): void {
    config(['app.debug' => true]);

    $prompt = new class extends Prompt
    {
        protected string $description = 'Failing prompt';

        public function handle(Request $request): Response
        {
            throw new RuntimeException('Debug me.');
        }
    };

    $promptClass = $prompt::class;
    app()->instance($promptClass, $prompt);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => ['name' => $prompt->name(), 'arguments' => []],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: '',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [$promptClass],
    );

    try {
        (new GetPrompt)->handle($request, $context);
        $this->fail('Expected JsonRpcException to be thrown');
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->getCode())->toBe(-32603)
            ->and($jsonRpcException->getMessage())->toBe('Debug me.');
    }
});

it('returns plain message in prompt error when APP_DEBUG is false', function (): void {
    config(['app.debug' => false]);

    $prompt = new class extends Prompt
    {
        protected string $description = 'Failing prompt';

        public function handle(Request $request): Response
        {
            throw new RuntimeException('Plain message only.');
        }
    };

    $promptClass = $prompt::class;
    app()->instance($promptClass, $prompt);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => ['name' => $prompt->name(), 'arguments' => []],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: '',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [$promptClass],
    );

    try {
        (new GetPrompt)->handle($request, $context);
        $this->fail('Expected JsonRpcException to be thrown');
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->getCode())->toBe(-32603)
            ->and($jsonRpcException->getMessage())->toBe('An internal server error occurred.');
    }
});

it('rejects a wrongly typed name parameter', function (mixed $name): void {
    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [],
    );

    expect(fn (): mixed => (new GetPrompt)->handle(new JsonRpcRequest(1, 'prompts/get', ['name' => $name]), $context))
        ->toThrow(JsonRpcException::class, 'The name field must be a string.');
})->with([
    'array' => [['x']],
    'int' => [1],
]);

it('returns embedded resources in prompt messages', function (): void {
    $prompt = new class extends Prompt
    {
        protected string $description = 'Summarize the standup notes';

        public function handle(Request $request): ResponseFactory
        {
            return Response::make([
                Response::text('Summarize these notes.'),
                Response::text('# Standup')->asResource('file:///notes/standup.md', 'text/markdown'),
            ]);
        }
    };

    $promptClass = $prompt::class;
    app()->instance($promptClass, $prompt);

    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => ['name' => $prompt->name(), 'arguments' => []],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: '',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [$promptClass],
    );

    $payload = (new GetPrompt)->handle($request, $context)->toArray();

    expect($payload['result']['messages'])->toEqual([
        [
            'role' => 'user',
            'content' => ['type' => 'text', 'text' => 'Summarize these notes.'],
        ],
        [
            'role' => 'user',
            'content' => [
                'type' => 'resource',
                'resource' => [
                    'uri' => 'file:///notes/standup.md',
                    'mimeType' => 'text/markdown',
                    'text' => '# Standup',
                ],
            ],
        ],
    ]);
});

class GreetUserPrompt extends Prompt
{
    public function arguments(): array
    {
        return [
            new Argument('name', 'The name of the user to greet.', required: true),
            new Argument('tone', 'The tone of the greeting.'),
        ];
    }

    public function handle(): Response
    {
        return Response::text('Say hello to the user.');
    }
}

it('rejects a prompt request that is missing a required argument', function (array $arguments): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'greet-user-prompt',
            'arguments' => $arguments,
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [GreetUserPrompt::class],
    );

    try {
        (new GetPrompt)->handle($request, $context);

        $this->fail('Expected a JsonRpcException to be thrown.');
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->getCode())->toBe(-32602)
            ->and($jsonRpcException->getMessage())->toBe('Invalid params: Missing required arguments [name] for prompt [greet-user-prompt].');
    }
})->with([
    'no arguments' => [[]],
    'only optional arguments' => [['tone' => 'casual']],
    'null value' => [['name' => null]],
]);

it('passes a prompt request that includes every required argument', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'prompts/get',
        'params' => [
            'name' => 'greet-user-prompt',
            'arguments' => ['name' => 'Taylor'],
        ],
    ]);

    $context = new ServerContext(
        supportedProtocolVersions: ['2025-03-26'],
        serverCapabilities: [],
        implementation: new Implementation('Test Server', '1.0.0'),
        instructions: 'Test instructions',
        maxPaginationLength: 50,
        defaultPaginationLength: 10,
        tools: [],
        resources: [],
        prompts: [GreetUserPrompt::class],
    );

    $payload = (new GetPrompt)->handle($request, $context)->toArray();

    expect($payload['result']['messages'][0]['content']['text'])->toBe('Say hello to the user.');
});
