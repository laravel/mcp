<?php

declare(strict_types=1);

use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Transport\JsonRpcRequest;

it('can create a message from valid json', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'echo',
            'arguments' => [
                'message' => 'Hello, world!',
            ],
        ],
    ]);

    expect($request)->toBeInstanceOf(JsonRpcRequest::class)
        ->and($request->id)->toEqual(1)
        ->and($request->method)->toEqual('tools/call')
        ->and($request->params)->toEqual(['name' => 'echo', 'arguments' => ['message' => 'Hello, world!']]);
});

it('throws exception for missing jsonrpc version', function (): void {
    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Invalid Request: The [jsonrpc] member must be exactly [2.0].');
    $this->expectExceptionCode(-32600);

    JsonRpcRequest::from([
        'id' => 1,
        'method' => 'initialize',
    ]);
});

it('throws exception for incorrect jsonrpc version', function (): void {
    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Invalid Request: The [jsonrpc] member must be exactly [2.0].');
    $this->expectExceptionCode(-32600);

    JsonRpcRequest::from([
        'jsonrpc' => '1.0',
        'id' => 1,
        'method' => 'initialize',
    ]);
});

it('throws exception for invalid id type', function (): void {
    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Invalid Request: The [id] member must be a string, number.');
    $this->expectExceptionCode(-32600);

    JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1.5,
        'method' => 'initialize',
    ]);
});

it('throws exception for missing method', function (): void {
    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Invalid Request: The [method] member is required and must be a string.');
    $this->expectExceptionCode(-32600);

    JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
    ]);
});

it('throws exception for non string method', function (): void {
    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Invalid Request: The [method] member is required and must be a string.');
    $this->expectExceptionCode(-32600);

    JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 123,
    ]);
});

it('throws exception for invalid params type', function (mixed $params): void {
    $this->expectException(JsonRpcException::class);
    $this->expectExceptionMessage('Invalid params: The [params] member must be an object.');
    $this->expectExceptionCode(-32602);

    JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => $params,
    ]);
})->with([
    'string' => ['invalid'],
    'integer' => [1],
    'boolean' => [true],
    'null' => [null],
    'list' => [[1, 2, 3]],
]);

it('defaults params to empty array and supports getters', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 'abc',
        'method' => 'something/do',
        // no params
    ]);

    expect($request->params)->toEqual([])
        ->and($request->get('missing', 'default'))->toEqual('default')
        ->and($request->cursor())->toBeNull();

    $requestWithCursor = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'other',
        'params' => ['cursor' => 'CUR123', 'foo' => 'bar'],
    ]);

    expect($requestWithCursor->cursor())->toEqual('CUR123')
        ->and($requestWithCursor->get('foo'))->toEqual('bar');
});

it('extracts _meta from params', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'echo',
            '_meta' => [
                'progressToken' => 'token-123',
                'customKey' => 'customValue',
            ],
        ],
    ]);

    expect($request->meta())->toEqual([
        'progressToken' => 'token-123',
        'customKey' => 'customValue',
    ])
        ->and($request->params)->toHaveKey('_meta')
        ->and($request->params)->toHaveKey('name', 'echo');
});

it('has null meta when not provided', function (): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'echo',
        ],
    ]);

    expect($request->meta())->toBeNull();
});

it('passes meta to Request object', function (): void {
    $jsonRpcRequest = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'arguments' => ['message' => 'Hello'],
            '_meta' => ['requestId' => '456'],
        ],
    ]);

    $request = $jsonRpcRequest->toRequest();

    expect($request->meta())->toEqual(['requestId' => '456']);
});

it('throws exception for invalid arguments type', function (mixed $arguments): void {
    $request = JsonRpcRequest::from([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'echo',
            'arguments' => $arguments,
        ],
    ]);

    expect(fn (): Request => $request->toRequest())
        ->toThrow(JsonRpcException::class, 'Invalid params: The [arguments] member must be an object.', -32602);
})->with([
    'string' => ['invalid'],
    'integer' => [1],
    'boolean' => [true],
    'null' => [null],
    'list' => [[1, 2, 3]],
]);

it('serializes to an array with params when present', function (): void {
    $request = new JsonRpcRequest(1, 'tools/call', ['name' => 'echo']);

    expect($request->toArray())->toEqual([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'echo'],
    ]);
});

it('omits empty params when serializing', function (): void {
    $request = new JsonRpcRequest(2, 'ping', []);

    expect($request->toArray())->toEqual([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'ping',
    ]);
});

it('serializes to json', function (): void {
    $request = new JsonRpcRequest(3, 'ping', []);

    expect($request->toJson())->toEqual('{"jsonrpc":"2.0","id":3,"method":"ping"}');
});

it('mirrors the method into a header', function (): void {
    $request = new JsonRpcRequest(1, 'tools/list', []);

    expect($request->mirroredHeaders())->toEqual(['Mcp-Method' => 'tools/list'])
        ->and($request->requiresName())->toBeFalse()
        ->and($request->name())->toBeNull();
});

it('mirrors the named target into a header', function (string $method, string $key, string $value): void {
    $request = new JsonRpcRequest(1, $method, [$key => $value]);

    expect($request->mirroredHeaders())->toEqual([
        'Mcp-Method' => $method,
        'Mcp-Name' => $value,
    ])
        ->and($request->requiresName())->toBeTrue()
        ->and($request->name())->toBe($value);
})->with([
    ['tools/call', 'name', 'get_weather'],
    ['prompts/get', 'name', 'summarize'],
    ['resources/read', 'uri', 'file:///projects/myapp/config.json'],
    ['tasks/get', 'taskId', '786512e2-9e0d-44bd-8f29-789f320fe840'],
    ['tasks/update', 'taskId', '786512e2-9e0d-44bd-8f29-789f320fe840'],
    ['tasks/cancel', 'taskId', '786512e2-9e0d-44bd-8f29-789f320fe840'],
]);

it('encodes a mirrored name that is not header safe', function (): void {
    $request = new JsonRpcRequest(1, 'tools/call', ['name' => 'Hello, 世界']);

    expect($request->mirroredHeaders()['Mcp-Name'])->toBe('=?base64?SGVsbG8sIOS4lueVjA==?=');
});

it('omits the name header when the body carries no usable name', function (): void {
    $request = new JsonRpcRequest(1, 'tools/call', ['name' => 123]);

    expect($request->mirroredHeaders())->toEqual(['Mcp-Method' => 'tools/call'])
        ->and($request->requiresName())->toBeTrue()
        ->and($request->name())->toBeNull();
});

it('validates params and returns the validated data', function (): void {
    $request = new JsonRpcRequest(1, 'tools/list', ['cursor' => 'abc']);

    expect($request->validate(['cursor' => ['nullable', 'string']]))->toBe(['cursor' => 'abc']);
});

it('throws invalid params carrying the request id when validation fails', function (): void {
    $request = new JsonRpcRequest(7, 'tools/list', ['cursor' => 1]);

    try {
        $request->validate(['cursor' => ['nullable', 'string']]);
    } catch (JsonRpcException $jsonRpcException) {
        expect($jsonRpcException->toJsonRpcResponse()->toArray())->toBe([
            'jsonrpc' => '2.0',
            'id' => 7,
            'error' => [
                'code' => -32602,
                'message' => 'The cursor field must be a string.',
            ],
        ]);

        return;
    }

    $this->fail('Expected a JsonRpcException.');
});
