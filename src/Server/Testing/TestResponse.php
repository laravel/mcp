<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server\Testing;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Arr;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use Illuminate\Testing\AssertableJsonString;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Mcp\Enums\ElicitationAction;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Primitive;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use PHPUnit\Framework\Assert;
use RuntimeException;

use function Illuminate\Support\enum_value;

class TestResponse
{
    use Conditionable;
    use Macroable;

    protected JsonRpcResponse $response;

    /**
     * @var array<int, JsonRpcResponse>
     */
    protected array $notifications = [];

    /**
     * @param  iterable<int, JsonRpcResponse>|JsonRpcResponse  $response
     */
    public function __construct(
        protected Primitive $primitive,
        iterable|JsonRpcResponse $response,
        protected ?Server $server = null,
        protected ?JsonRpcRequest $request = null,
    ) {
        $responses = is_iterable($response)
            ? iterator_to_array($response)
            : [$response];

        foreach ($responses as $response) {
            $content = $response->toArray();

            if (isset($content['id'])) {
                $this->response = $response;
            } else {
                $this->notifications[] = $response;
            }
        }
    }

    public function assertInputRequired(): static
    {
        Assert::assertSame(
            'input_required',
            $this->result()['resultType'] ?? null,
            'The response does not require additional input.',
        );

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public function assertErrorCode(int $code, ?array $data = null): static
    {
        $error = $this->response->toArray()['error'] ?? null;

        Assert::assertIsArray($error, 'The response is not a JSON-RPC error.');
        Assert::assertSame($code, $error['code'] ?? null, 'The response does not carry the expected error code.');

        if (! is_null($data)) {
            Assert::assertSame(
                $data,
                json_decode((string) json_encode($error['data'] ?? null), true),
                'The response does not carry the expected error data.',
            );
        }

        return $this;
    }

    public function assertElicits(string $message): static
    {
        Assert::assertTrue(
            collect($this->inputRequests())->contains(
                fn (array $request): bool => ($request['method'] ?? null) === 'elicitation/create'
                    && ($request['params']['message'] ?? null) === $message,
            ),
            "The response does not elicit [{$message}].",
        );

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function result(): array
    {
        return $this->response->toArray()['result'] ?? [];
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    protected function inputRequests(): array
    {
        $inputRequests = $this->result()['inputRequests'] ?? [];

        return is_array($inputRequests) || is_object($inputRequests) ? (array) $inputRequests : [];
    }

    public function decline(int|string|null $key = null): static
    {
        return $this->respond(null, ElicitationAction::Decline, $key);
    }

    public function cancel(int|string|null $key = null): static
    {
        return $this->respond(null, ElicitationAction::Cancel, $key);
    }

    public function respond(mixed $content, ElicitationAction|string $action = ElicitationAction::Accept, int|string|null $key = null): static
    {
        $inputResponse = ['action' => $action instanceof ElicitationAction ? $action->value : $action];

        if ($content !== null) {
            $inputResponse['content'] = $content;
        }

        return $this->respondWith($inputResponse, $key);
    }

    /**
     * @param  array<string, mixed>  $inputResponse
     */
    public function respondWith(array $inputResponse, int|string|null $key = null): static
    {
        if (! $this->server instanceof Server || ! $this->request instanceof JsonRpcRequest) {
            throw new RuntimeException('This response cannot be retried.');
        }

        $inputRequests = $this->inputRequests();
        $key ??= array_key_first($inputRequests);

        if ($key === null) {
            throw new RuntimeException('The response does not contain an input request.');
        }

        if (! array_key_exists($key, $inputRequests)) {
            throw new RuntimeException("The response does not contain an input request for [{$key}].");
        }

        $requestState = $this->result()['requestState'] ?? null;

        $request = clone $this->request;
        $inputResponses = $this->request->params['inputResponses'] ?? [];
        $request->params['inputResponses'] = [
            ...is_array($inputResponses) ? $inputResponses : [],
            $key => $inputResponse,
        ];

        if (is_string($requestState)) {
            $request->params['requestState'] = $requestState;
        }

        return new static($this->primitive, static::execute($this->server, $request), $this->server, $request);
    }

    /**
     * @internal
     */
    public static function execute(Server $server, JsonRpcRequest $request): mixed
    {
        try {
            return (fn (): iterable|JsonRpcResponse => $this->runMethodHandle($request, $this->createContext()))->call($server);
        } catch (JsonRpcException $jsonRpcException) {
            return $jsonRpcException->toJsonRpcResponse();
        }
    }

    /**
     * @param  array<string>|string  $text
     */
    public function assertSee(array|string $text): static
    {
        $seeable = collect([
            ...$this->content(),
            ...$this->errors(),
        ])->filter()->unique()->values()->all();

        foreach (is_array($text) ? $text : [$text] as $segment) {
            foreach ($seeable as $message) {
                if (str_contains($message, $segment)) {
                    continue 2;
                }
            }

            // @phpstan-ignore-next-line
            Assert::assertTrue(false, "The expected text [{$segment}] was not found in the response content.");
        }

        // @phpstan-ignore-next-line
        Assert::assertTrue(true);

        return $this;
    }

    /**
     * @param  array<string>|string  $text
     */
    public function assertDontSee(array|string $text): static
    {
        $seeable = collect([
            ...$this->content(),
            ...$this->errors(),
        ])->filter()->unique()->values()->all();

        foreach (is_array($text) ? $text : [$text] as $segment) {
            foreach ($seeable as $message) {
                if (str_contains($message, $segment)) {
                    // @phpstan-ignore-next-line
                    Assert::assertTrue(false, "The unexpected text [{$segment}] was found in the response content.");

                    return $this;
                }
            }
        }

        // @phpstan-ignore-next-line
        Assert::assertTrue(true);

        return $this;
    }

    /**
     * @param  array<string, mixed>|Closure(AssertableJson): mixed  $structuredContent
     */
    public function assertStructuredContent(Closure|array $structuredContent): static
    {
        $actual = $this->structuredContent();

        if ($structuredContent instanceof Closure) {
            Assert::assertNotNull($actual, 'The response does not contain any structured content.');

            $assertableJson = AssertableJson::fromArray($actual);

            $structuredContent($assertableJson);

            $assertableJson->interacted();

            return $this;
        }

        Assert::assertSame(
            $this->toJsonRepresentation($structuredContent),
            $actual,
            'The expected structured content does not match the actual structured content.'
        );

        return $this;
    }

    /**
     * @param  string|null  $key
     */
    public function assertStructuredContentCount(int $count, $key = null): static
    {
        $actual = $this->structuredContent();

        Assert::assertNotNull($actual, 'The response does not contain any structured content.');

        Assert::assertCount($count, data_get($actual, $key), "The expected structured content count [{$count}] does not match the actual count.");

        return $this;
    }

    /**
     * @param  string  $path
     * @param  mixed|Closure(mixed): bool  $expect
     */
    public function assertStructuredContentPath($path, $expect): static
    {
        $actual = $this->structuredContent();

        Assert::assertNotNull($actual, 'The response does not contain any structured content.');

        $value = data_get($actual, $path);

        if ($expect instanceof Closure) {
            Assert::assertTrue($expect($value), "The structured content at [{$path}] does not pass the given truth test.");

            return $this;
        }

        Assert::assertSame(
            enum_value($expect),
            $value,
            "The expected structured content at [{$path}] does not match the actual value."
        );

        return $this;
    }

    /**
     * @param  array<string, mixed>  $paths
     */
    public function assertStructuredContentPaths(array $paths): static
    {
        foreach ($paths as $path => $expected) {
            $this->assertStructuredContentPath($path, $expected);
        }

        return $this;
    }

    /**
     * @param  string  $path
     * @param  array<array-key, mixed>  $expect
     */
    public function assertStructuredContentPathCanonicalizing($path, array $expect): static
    {
        $this->assertableStructuredContent()->assertPathCanonicalizing($path, $expect);

        return $this;
    }

    /**
     * @param  array<string, array<array-key, mixed>>  $paths
     */
    public function assertStructuredContentPathsCanonicalizing(array $paths): static
    {
        foreach ($paths as $path => $expected) {
            $this->assertStructuredContentPathCanonicalizing($path, $expected);
        }

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function assertExactStructuredContent(array $data): static
    {
        $this->assertableStructuredContent()->assertExact($data);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function assertSimilarStructuredContent(array $data): static
    {
        $this->assertableStructuredContent()->assertSimilar($data);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function assertStructuredContentFragment(array $data): static
    {
        $this->assertableStructuredContent()->assertFragment($data);

        return $this;
    }

    /**
     * @param  array<array-key, array<array-key, mixed>>  $data
     */
    public function assertStructuredContentFragments(array $data): static
    {
        foreach ($data as $fragment) {
            $this->assertStructuredContentFragment($fragment);
        }

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  bool  $exact
     */
    public function assertStructuredContentMissing(array $data, $exact = false): static
    {
        $this->assertableStructuredContent()->assertMissing($data, $exact);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function assertStructuredContentMissingExact(array $data): static
    {
        $this->assertableStructuredContent()->assertMissingExact($data);

        return $this;
    }

    public function assertStructuredContentMissingPath(string $path): static
    {
        $this->assertableStructuredContent()->assertMissingPath($path);

        return $this;
    }

    /**
     * @param  array<int, string>  $paths
     */
    public function assertStructuredContentMissingPaths(array $paths): static
    {
        foreach ($paths as $path) {
            $this->assertStructuredContentMissingPath($path);
        }

        return $this;
    }

    /**
     * @param  array<array-key, mixed>|null  $structure
     * @param  array<array-key, mixed>|null  $responseData
     */
    public function assertStructuredContentStructure(?array $structure = null, ?array $responseData = null): static
    {
        $this->assertableStructuredContent()->assertStructure($structure, $responseData);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>|null  $structure
     * @param  array<array-key, mixed>|null  $responseData
     */
    public function assertExactStructuredContentStructure(?array $structure = null, ?array $responseData = null): static
    {
        $this->assertableStructuredContent()->assertStructure($structure, $responseData, true);

        return $this;
    }

    /**
     * @param  string|null  $key
     */
    public function assertStructuredContentIsArray($key = null): static
    {
        $data = $this->assertableStructuredContent()->json($key);

        $encodedData = json_encode($data, JSON_THROW_ON_ERROR);

        Assert::assertTrue(
            is_array($data)
            && str_starts_with($encodedData, '[')
            && str_ends_with($encodedData, ']'),
            'The structured content is not an array.'
        );

        return $this;
    }

    /**
     * @param  string|null  $key
     */
    public function assertStructuredContentIsObject($key = null): static
    {
        $data = $this->assertableStructuredContent()->json($key);

        $encodedData = json_encode($data, JSON_THROW_ON_ERROR);

        Assert::assertTrue(
            is_array($data)
            && str_starts_with($encodedData, '{')
            && str_ends_with($encodedData, '}'),
            'The structured content is not an object.'
        );

        return $this;
    }

    public function assertNotificationCount(int $count): static
    {
        Assert::assertCount($count, $this->notifications, "The expected number of notifications [{$count}] does not match the actual count.");

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $params
     */
    public function assertSentNotification(string $method, ?array $params = null): static
    {
        foreach ($this->notifications as $notification) {
            $content = $notification->toArray();

            if ($content['method'] === $method && (is_array($params) === false || $this->toJsonRepresentation($content['params']) === $this->toJsonRepresentation($params))) {
                Assert::assertTrue(true); // @phpstan-ignore-line

                return $this;
            }
        }

        Assert::fail("The expected notification [{$method}], but it was not found.");
    }

    public function assertSentProgress(int|float $progress, int|float|null $total = null, ?string $message = null): static
    {
        $expected = Arr::whereNotNull(['progress' => $progress, 'total' => $total, 'message' => $message]);

        foreach ($this->notifications as $notification) {
            $content = $notification->toArray();

            if ($content['method'] === 'notifications/progress' && Arr::except($content['params'], 'progressToken') === $expected) {
                Assert::assertTrue(true); // @phpstan-ignore-line

                return $this;
            }
        }

        Assert::fail("The expected progress [{$progress}] was not sent.");
    }

    public function assertName(string $name): static
    {
        Assert::assertEquals(
            $name,
            $this->primitive->name(),
            "The expected name [{$name}] does not match the actual name [{$this->primitive->name()}].",
        );

        return $this;
    }

    public function assertTitle(string $title): static
    {
        Assert::assertEquals(
            $title,
            $this->primitive->title(),
            "The expected title [{$title}] does not match the actual title [{$this->primitive->title()}].",
        );

        return $this;
    }

    public function assertDescription(string $description): static
    {
        Assert::assertEquals(
            $description,
            $this->primitive->description(),
            "The expected description [{$description}] does not match the actual description [{$this->primitive->description()}].",
        );

        return $this;
    }

    public function assertOk(): static
    {
        return $this->assertHasNoErrors();
    }

    public function assertNotRegistered(): static
    {
        [$primitiveType, $primitiveIdentifier] = match (true) {
            $this->primitive instanceof Tool => ['tool', $this->primitive->name()],
            $this->primitive instanceof Prompt => ['prompt', $this->primitive->name()],
            $this->primitive instanceof Resource => ['resource', $this->primitive->uri()],
            default => throw new RuntimeException('This primitive type is not supported.'),
        };

        Assert::assertTrue(
            count(array_filter($this->errors(), fn (string $error): bool => str_contains($error, ucfirst($primitiveType).' ['.$primitiveIdentifier.'] not found.'))) > 0,
            'The '.$primitiveType.' ['.$this->primitive::class.'] is registered.',
        );

        return $this;
    }

    public function assertHasNoErrors(): static
    {
        Assert::assertSame([], $this->errors(), 'The response has errors.');

        return $this;
    }

    /**
     * @param  array<string>  $messages
     */
    public function assertHasErrors(array $messages = []): static
    {
        $errors = $this->errors();

        Assert::assertNotEmpty($errors, 'The response has no errors.');

        foreach ($messages as $message) {
            foreach ($errors as $error) {
                if (str_contains($error, $message)) {
                    continue 2;
                }
            }

            Assert::fail("The expected error message [{$message}] was not found in the response.");
        }

        return $this;
    }

    public function assertAuthenticated(?string $guard = null): static
    {
        Assert::assertTrue($this->isAuthenticated($guard), 'The user is not authenticated');

        return $this;
    }

    public function assertGuest(?string $guard = null): static
    {
        Assert::assertFalse($this->isAuthenticated($guard), 'The user is authenticated');

        return $this;
    }

    public function assertAuthenticatedAs(Authenticatable $user, ?string $guard = null): static
    {
        $expected = Container::getInstance()->make('auth')->guard($guard)->user();

        Assert::assertNotNull($expected, 'The current user is not authenticated.');

        Assert::assertInstanceOf(
            $expected::class, $user,
            'The currently authenticated user is not who was expected'
        );

        Assert::assertSame(
            $expected->getAuthIdentifier(), $user->getAuthIdentifier(),
            'The currently authenticated user is not who was expected'
        );

        return $this;
    }

    protected function isAuthenticated(?string $guard = null): bool
    {
        return Container::getInstance()->make('auth')->guard($guard)->check();
    }

    /**
     * @param  array<int, string>  $expectedValues
     */
    public function assertHasCompletions(array $expectedValues = []): static
    {
        $actualValues = $this->completionValues();

        Assert::assertNotNull(
            $this->response->toArray()['result']['completion'] ?? null,
            'No completion data found in response.'
        );

        foreach ($expectedValues as $expected) {
            Assert::assertContains(
                $expected,
                $actualValues,
                "Expected completion value [{$expected}] not found."
            );
        }

        return $this;
    }

    /**
     * @param  array<int, string>  $values
     */
    public function assertCompletionValues(array $values): static
    {
        Assert::assertEquals(
            $values,
            $this->completionValues(),
            'Completion values do not match expected values.'
        );

        return $this;
    }

    public function assertCompletionCount(int $count): static
    {
        $values = $this->completionValues();

        Assert::assertCount(
            $count,
            $values,
            "Expected {$count} completions, but got ".count($values)
        );

        return $this;
    }

    public function dd(): void
    {
        dd($this->response->toArray());
    }

    public function dump(): static
    {
        dump($this->response->toArray());

        return $this;
    }

    public function ddErrors(): void
    {
        dd($this->errors());
    }

    /**
     * @return array<int, string>
     */
    protected function content(): array
    {
        return (match (true) {
            // @phpstan-ignore-next-line
            $this->primitive instanceof Tool => collect($this->response->toArray()['result']['content'] ?? [])
                ->map(fn (array $message): string => $message['text'] ?? $message['data'] ?? $message['resource']['text'] ?? $message['resource']['blob'] ?? ''),
            // @phpstan-ignore-next-line
            $this->primitive instanceof Prompt => collect($this->response->toArray()['result']['messages'] ?? [])
                ->map(fn (array $message): array => $message['content'])
                ->map(fn (array $content): string => $content['text'] ?? $content['data'] ?? $content['resource']['text'] ?? $content['resource']['blob'] ?? ''),
            // @phpstan-ignore-next-line
            $this->primitive instanceof Resource => collect($this->response->toArray()['result']['contents'] ?? [])
                ->map(fn (array $item): string => $item['text'] ?? $item['blob'] ?? ''),
            default => throw new RuntimeException('This primitive type is not supported.'),
        })->filter()->unique()->values()->all();
    }

    /**
     * @return array<int, string>
     */
    protected function errors(): array
    {
        $response = $this->response->toArray();

        if (data_get($response, 'result.isError', false)) {
            return $this->content();
        }

        if (array_key_exists('error', $response)) {
            return [$response['error']['message']];
        }

        return [];
    }

    /**
     * @return array<int, string>
     */
    protected function completionValues(): array
    {
        $response = $this->response->toArray();

        return $response['result']['completion']['values'] ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function structuredContent(): ?array
    {
        $structuredContent = $this->response->toArray()['result']['structuredContent'] ?? null;

        if (is_array($structuredContent) === false) {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        $decoded = $this->toJsonRepresentation($structuredContent);

        return $decoded;
    }

    protected function assertableStructuredContent(): AssertableJsonString
    {
        $actual = $this->structuredContent();

        Assert::assertNotNull($actual, 'The response does not contain any structured content.');

        return new AssertableJsonString($actual);
    }

    protected function toJsonRepresentation(mixed $value): mixed
    {
        return json_decode(
            json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
