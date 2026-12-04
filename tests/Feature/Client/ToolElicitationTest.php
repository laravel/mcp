<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Client;
use Laravel\Mcp\Client\Schema\ClientCapabilities;
use Laravel\Mcp\Client\Schema\PromptResult;
use Laravel\Mcp\Client\Schema\ResourceReadResult;
use Laravel\Mcp\Client\Schema\ToolResult;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Enums\ProtocolVersion;
use Laravel\Mcp\Exceptions\ClientException;
use Laravel\Mcp\WebClient;

it('returns pending input and lets the application explicitly resume the tool on a fresh client', function (): void {
    $url = 'https://mcp.test/mcp';
    $inputRequests = [
        'approval' => [
            'method' => 'elicitation/create',
            'params' => [
                'mode' => 'form',
                'message' => 'Approve this change?',
                'requestedSchema' => ['type' => 'object', 'properties' => ['approved' => ['type' => 'boolean']]],
            ],
        ],
    ];
    $responses = ['approval' => ['action' => 'accept', 'content' => ['approved' => true]]];
    $headers = ['Content-Type' => 'application/json'];

    Http::preventStrayRequests();
    Http::fakeSequence($url)
        ->push(discoverResponse(), 200, $headers)
        ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['tools' => []]], 200, $headers)
        ->push(['jsonrpc' => '2.0', 'id' => 3, 'result' => [
            'resultType' => 'input_required',
            'requestState' => 'opaque-state',
            'inputRequests' => $inputRequests,
        ]], 200, $headers)
        ->push(discoverResponse(), 200, $headers)
        ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => [
            'resultType' => 'complete',
            'content' => [['type' => 'text', 'text' => 'Updated.']],
        ]], 200, $headers);

    $client = Client::web($url)->withCapabilities(new ClientCapabilities(elicitationForm: true));
    $client->tools();

    $arguments = ['id' => 'item-1'];
    $pending = $client->callTool('update-item', $arguments);

    expect($pending->resultType)->toBe('input_required')
        ->and($pending->requestState)->toBe('opaque-state')
        ->and($pending->inputRequests)->toBe($inputRequests);

    Http::assertSentCount(3);

    $result = Client::web($url)->withCapabilities(new ClientCapabilities(elicitationForm: true))
        ->callTool('update-item', $arguments, requestState: $pending->requestState, inputResponses: $responses);

    expect($result->resultType)->toBe('complete')
        ->and($result->text())->toBe('Updated.');

    Http::assertSentCount(5);

    $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
    foreach ($requests as $request) {
        $body = json_decode($request->body());

        expect($body->params->_meta->{MetaKey::CLIENT_CAPABILITIES->value}->elicitation->form)
            ->toBeInstanceOf(stdClass::class);
    }

    expect($requests[1]['method'])->toBe('tools/list')
        ->and($requests[2]['method'])->toBe('tools/call')
        ->and($requests[2]['params'])->not->toHaveKey('requestState')
        ->and($requests[2]['params'])->not->toHaveKey('inputResponses')
        ->and($requests[4]['method'])->toBe('tools/call')
        ->and($requests[4]['params']['name'])->toBe('update-item')
        ->and($requests[4]['params']['arguments'])->toBe($arguments)
        ->and($requests[4]['params']['requestState'])->toBe('opaque-state')
        ->and($requests[4]['params']['inputResponses'])->toBe($responses);
});

it('advertises the configured elicitation modes on every stateless request', function (ClientCapabilities $capabilities, string $json): void {
    $url = 'https://mcp.test/mcp';
    $headers = ['Content-Type' => 'application/json'];

    Http::preventStrayRequests();
    Http::fakeSequence($url)
        ->push(discoverResponse(), 200, $headers)
        ->push(toolCallResponse(2, 'done'), 200, $headers);

    expect(Client::web($url)->withCapabilities($capabilities)->callTool('update-item')->text())->toBe('done');

    foreach (Http::recorded() as [$request]) {
        $body = json_decode($request->body());
        expect(json_encode($body->params->_meta->{MetaKey::CLIENT_CAPABILITIES->value}))->toBe($json);
    }
})->with([
    [new ClientCapabilities, '{}'],
    [new ClientCapabilities(elicitation: true), '{"elicitation":{}}'],
    [new ClientCapabilities(elicitationForm: true), '{"elicitation":{"form":{}}}'],
    [new ClientCapabilities(elicitationUrl: true), '{"elicitation":{"url":{}}}'],
    [new ClientCapabilities(elicitationForm: true, elicitationUrl: true), '{"elicitation":{"form":{},"url":{}}}'],
]);

it('keeps the input fields independent of the result type', function (string $class): void {
    $result = $class::from([
        'resultType' => 'vendor/custom',
        'inputRequests' => ['question' => ['method' => 'vendor/question']],
        'requestState' => 'opaque',
    ]);

    expect($result->resultType)->toBe('vendor/custom')
        ->and($result->inputRequests)->toBe(['question' => ['method' => 'vendor/question']])
        ->and($result->requestState)->toBe('opaque');
})->with([ToolResult::class, PromptResult::class, ResourceReadResult::class]);

it('does not resume a disallowed tool', function (): void {
    Http::preventStrayRequests();

    $client = Client::web('https://mcp.test/mcp')->withCapabilities(new ClientCapabilities(elicitationForm: true))->onlyTools(['allowed']);

    expect(fn (): ToolResult => $client->callTool('blocked', [], requestState: 'opaque-state'))
        ->toThrow(ClientException::class, 'MCP tool [blocked] is not allowed on this client.');

    Http::assertNothingSent();
});

it('passes explicit continuation parameters through without changing legacy initialization', function (): void {
    $url = 'https://mcp.test/mcp';
    $headers = ['Content-Type' => 'application/json'];
    Http::fakeSequence($url)
        ->push(initializeResponse(), 200, $headers)
        ->push('', 202)
        ->push(toolCallResponse(2, 'done'), 200, $headers);

    $client = Client::web($url)->withCapabilities(new ClientCapabilities(elicitationForm: true))->withProtocolVersion(ProtocolVersion::V2025_11_25);
    $client->callTool('update-item', requestState: 'opaque', inputResponses: []);

    $requests = Http::recorded();
    expect(json_encode(json_decode($requests[0][0]->body())->params->capabilities))->toBe('{}')
        ->and($requests[2][0]['params']['requestState'])->toBe('opaque')
        ->and(json_encode(json_decode($requests[2][0]->body())->params->inputResponses))->toBe('{}');
});

it('continues prompts and resources across multiple rounds on fresh clients', function (string $method): void {
    $url = 'https://mcp.test/mcp';
    $headers = ['Content-Type' => 'application/json'];
    $forms = ['format' => ['method' => 'elicitation/create', 'params' => ['mode' => 'form']]];
    $responses = ['format' => ['action' => 'accept', 'content' => ['format' => 'csv']]];
    $prompt = $method === 'prompts/get';
    $arguments = ['report' => '42'];
    $uri = 'file://report';
    $done = $prompt
        ? ['messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => 'ready']]]]
        : ['contents' => [['uri' => $uri, 'text' => 'ready']]];

    Http::preventStrayRequests();
    $sequence = Http::fakeSequence($url);
    foreach ([
        ['resultType' => 'input_required', 'inputRequests' => $forms, '_meta' => ['round' => 1]],
        ['resultType' => 'input_required', 'requestState' => 'opaque'],
        $done,
    ] as $reply) {
        $sequence->push(discoverResponse(), 200, $headers)
            ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => $reply], 200, $headers);
    }

    $client = fn (): WebClient => Client::web($url)->withCapabilities(new ClientCapabilities(elicitationForm: true))->withCache();
    $first = $prompt ? $client()->getPrompt('report', $arguments) : $client()->readResource($uri);
    expect($first->resultType)->toBe('input_required')
        ->and($first->inputRequests)->toBe($forms)
        ->and($first->meta)->toBe(['round' => 1]);

    $second = $prompt ? $client()->getPrompt('report', $arguments, inputResponses: $responses)
        : $client()->readResource($uri, inputResponses: $responses);
    expect($second->resultType)->toBe('input_required')->and($second->requestState)->toBe('opaque');

    $final = $prompt ? $client()->getPrompt('report', $arguments, requestState: $second->requestState)
        : $client()->readResource($uri, requestState: $second->requestState);
    expect($final->resultType)->toBe('complete')->and((string) $final)->toBe('ready');

    $original = $prompt ? ['name' => 'report', 'arguments' => $arguments] : ['uri' => $uri];
    foreach ([1 => [], 3 => ['inputResponses' => $responses], 5 => ['requestState' => 'opaque']] as $i => $extra) {
        $request = Http::recorded()[$i][0];
        $params = $request['params'];
        expect($params['_meta'][MetaKey::CLIENT_CAPABILITIES->value])->toHaveKey('elicitation.form');
        unset($params['_meta']);
        expect($request['method'])->toBe($method)->and($params)->toBe([...$original, ...$extra]);
    }
})->with(['prompts/get', 'resources/read']);
