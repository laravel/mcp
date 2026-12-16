<?php

declare(strict_types=1);

namespace Laravel\Mcp;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\JsonSchema\JsonSchema as JsonSchemaFactory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\InteractsWithData;
use Illuminate\Support\Traits\Macroable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Mcp\Enums\ClientCapability;
use Laravel\Mcp\Enums\ElicitationAction;
use Laravel\Mcp\Enums\Extension;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Exceptions\InputRequiredException;
use Laravel\Mcp\Server\Elicitations\ElicitResponse;

/**
 * @implements Arrayable<string, mixed>
 */
class Request implements Arrayable
{
    use Conditionable;
    use InteractsWithData;
    use Macroable;

    protected int $elicitations = 0;

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>|null  $meta
     * @param  array<string, mixed>  $inputResponses
     * @param  array<string, mixed>  $state
     */
    public function __construct(
        protected array $arguments = [],
        protected ?array $meta = null,
        protected ?string $uri = null,
        protected array $inputResponses = [],
        protected array $state = [],
    ) {
        //
    }

    /**
     * @param  array<array-key, string>|array-key|null  $keys
     * @return array<string, mixed>
     */
    public function all(mixed $keys = null): array
    {
        if (is_null($keys)) {
            return $this->data();
        }

        return array_intersect_key($this->data(), array_flip(is_array($keys) ? $keys : func_get_args()));
    }

    protected function data(mixed $key = null, mixed $default = null): mixed
    {
        return data_get($this->arguments, $key, $default);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data($key, $default);
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function merge(array $data): static
    {
        $this->arguments = array_merge($this->arguments, $data);

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->arguments;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, mixed>  $messages
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $rules, array $messages = [], array $attributes = []): array
    {
        return Validator::validate($this->all(), $rules, $messages, $attributes);
    }

    public function user(?string $guard = null): ?Authenticatable
    {
        $auth = Container::getInstance()->make('auth');

        return call_user_func($auth->userResolver(), $guard);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function meta(): ?array
    {
        return $this->meta;
    }

    public function uri(): ?string
    {
        return $this->uri;
    }

    /**
     * @return array<string, mixed>
     */
    public function inputResponses(): array
    {
        return $this->inputResponses;
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return $this->state;
    }

    public function shareStateWith(self $request): void
    {
        $this->state = &$request->state;
        $this->elicitations = &$request->elicitations;
    }

    public function remember(string $key, Closure $callback): mixed
    {
        if (! array_key_exists($key, $this->state)) {
            $value = $callback();

            foreach (is_array($value) ? Arr::flatten($value) : [$value] as $leaf) {
                if (! is_null($leaf) && ! is_scalar($leaf)) {
                    throw new InvalidArgumentException("The remembered [{$key}] value must be JSON serializable.");
                }
            }

            $this->state[$key] = $value;
        }

        return $this->state[$key];
    }

    /**
     * @param  Closure(JsonSchema): array<string, mixed>|array<string, mixed>  $schema
     */
    public function ask(string $message, Closure|array $schema, ?string $key = null): ElicitResponse
    {
        $requestedSchema = $schema instanceof Closure
            ? JsonSchemaFactory::object($schema)->toArray()
            : $schema;

        ElicitResponse::assertFormSchema($requestedSchema);

        $properties = (array) ($requestedSchema['properties'] ?? []);
        $required = (array) ($requestedSchema['required'] ?? []);

        $requestedSchema['type'] ??= 'object';
        $requestedSchema['properties'] = (object) $properties;

        $response = ElicitResponse::from($this->resolveInput([
            'method' => 'elicitation/create',
            'params' => [
                'mode' => 'form',
                'message' => $message,
                'requestedSchema' => $requestedSchema,
            ],
        ], $key));

        return $response->accepted()
            ? new ElicitResponse(ElicitationAction::Accept, $response->validate(ElicitResponse::rulesFor($properties, $required)))
            : $response;
    }

    public function canAsk(): bool
    {
        return $this->clientSupports(ClientCapability::ElicitationForm);
    }

    public function clientSupports(ClientCapability|string $capability): bool
    {
        $capability = $capability instanceof ClientCapability ? $capability->value : $capability;
        $capabilities = $this->meta[MetaKey::CLIENT_CAPABILITIES->value] ?? [];

        if ($capability === ClientCapability::ElicitationForm->value && data_get($capabilities, ClientCapability::Elicitation->value) === []) {
            return true;
        }

        $declared = data_get($capabilities, $capability);

        return is_bool($declared) ? $declared : is_array($declared);
    }

    public function clientSupportsExtension(Extension|string $extension): bool
    {
        $extension = $extension instanceof Extension ? $extension->value : $extension;

        return is_array(data_get($this->meta[MetaKey::CLIENT_CAPABILITIES->value] ?? [], ['extensions', $extension]));
    }

    /**
     * @param  array{method: string, params: array<string, mixed>}  $inputRequest
     * @return array<string, mixed>
     */
    protected function resolveInput(array $inputRequest, ?string $key): array
    {
        $key ??= hash('sha256', json_encode([$inputRequest['method'], Arr::except($inputRequest['params'], 'message')]).$this->elicitations++);

        if (array_key_exists($key, $this->inputResponses)) {
            return $this->inputResponses[$key];
        }

        throw new InputRequiredException([$key => $inputRequest], $this->inputResponses, $this->state);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function setArguments(array $arguments): void
    {
        $this->arguments = $arguments;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function setMeta(?array $meta): void
    {
        $this->meta = $meta;
    }

    /**
     * @param  array<string, mixed>  $inputResponses
     */
    public function setInputResponses(array $inputResponses): void
    {
        $this->inputResponses = $inputResponses;
    }

    public function setUri(?string $uri): void
    {
        $this->uri = $uri;
    }
}
