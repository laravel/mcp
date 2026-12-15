<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server\Http\Controllers;

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;
use ReflectionMethod;
use RuntimeException;
use Throwable;

class OAuthRegisterController
{
    /**
     * Register a new OAuth client for a third-party application.
     *
     * @throws BindingResolutionException
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->rules());

        if ($validator->fails()) {
            $errors = $validator->errors();
            $redirectError = $errors->first('redirect_uris*');

            return response()->json([
                'error' => $redirectError !== '' ? 'invalid_redirect_uri' : 'invalid_client_metadata',
                'error_description' => $redirectError !== '' ? $redirectError : $errors->first(),
            ], 400);
        }

        $validated = $validator->validated();
        $validated['redirect_uris'] = array_values($validated['redirect_uris']);

        if (class_exists('Laravel\Passport\ClientRepository') === false) {
            return response()->json([
                'error' => 'server_error',
                'error_description' => 'OAuth support (Passport) is not installed.',
            ], 500);
        }

        $clients = Container::getInstance()->make(
            'Laravel\Passport\ClientRepository'
        );

        $authMethod = in_array($validated['token_endpoint_auth_method'] ?? null, ['client_secret_basic', 'client_secret_post'], true)
            ? $validated['token_endpoint_auth_method']
            : 'none';
        $confidential = $authMethod !== 'none';

        try {
            $statelessClient = $confidential ? null : $this->statelessClientModel($clients);

            if ($statelessClient instanceof Model) {
                return $this->registerStatelessClient($clients, $statelessClient, $validated);
            }

            $client = $clients->createAuthorizationCodeGrantClient(
                name: $this->resolveClientName($validated),
                redirectUris: $validated['redirect_uris'],
                confidential: $confidential,
                enableDeviceFlow: false,
            );

            $secret = $client->plainSecret ?? null;

            if ($confidential && (! is_string($secret) || $secret === '')) {
                if ($client instanceof Model) {
                    $client->delete();
                }

                throw new RuntimeException('The client repository did not return a plain client secret.');
            }

            $this->grantMcpScope($client);

            $metadata = $this->persistClientMetadata($client, $validated);
        } catch (Throwable $throwable) {
            report($throwable);

            return response()->json([
                'error' => 'server_error',
                'error_description' => 'The client could not be registered.',
            ], 500);
        }

        return response()->json([
            'client_id' => (string) $client->id,
            'grant_types' => $client->grant_types,
            'response_types' => ['code'],
            'redirect_uris' => $client->redirect_uris,
            'scope' => Registrar::OAUTH_SCOPE,
            'token_endpoint_auth_method' => $authMethod,
            ...($confidential ? ['client_secret' => $secret, 'client_secret_expires_at' => 0] : []),
            ...$metadata,
        ], 201)->header('Cache-Control', 'no-store');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_name' => ['nullable', 'string', 'min:1', 'max:255'],
            'name' => ['nullable', 'string', 'min:1', 'max:255'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:10'],
            'redirect_uris.*' => ['bail', 'required', 'string', 'max:1024', function (string $attribute, $value, $fail): void {
                if (! $this->isValidRedirectUri($value)) {
                    $fail($attribute.' is not a valid URL.');

                    return;
                }

                if (! in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true)) {
                    return;
                }

                if (in_array('*', config('mcp.redirect_domains', []), true)) {
                    return;
                }

                if ($this->hasLocalhostDomain() && $this->isLocalhostUrl($value)) {
                    return;
                }

                if (! $this->matchesRedirectDomain($value)) {
                    $fail($attribute.' is not a permitted redirect domain.');
                }
            }],
            'logo_uri' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'client_uri' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'token_endpoint_auth_method' => ['nullable', 'string'],
        ];
    }

    protected function statelessClientModel(mixed $clients): ?Model
    {
        if (! config('mcp.stateless_clients', true)
            || ! method_exists($clients, 'createStatelessAuthorizationCodeGrantClient')
            || $this->customizesClientCreation($clients)
            || ! class_exists(Passport::class)
            || ! Passport::$clientUuids) {
            return null;
        }

        $client = Passport::client();
        $columns = array_column($client->getConnection()->getSchemaBuilder()->getColumns($client->getTable()), null, 'name');

        if (! isset($columns['grant_types'])
            || $this->hasDefaultClientScopes($client, $columns['scopes']['default'] ?? null)
            || $this->hasClientCreationListeners($client)) {
            return null;
        }

        return $client;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function registerStatelessClient(mixed $clients, Model $client, array $validated): JsonResponse
    {
        $supported = $this->supportedMetadataColumns($client);
        $metadata = array_filter(Arr::only($validated, $supported));

        $clientId = $clients->createStatelessAuthorizationCodeGrantClient(
            $this->resolveClientName($validated),
            $validated['redirect_uris'],
            $metadata,
        );

        return response()->json([
            'client_id' => (string) $clientId,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'redirect_uris' => $validated['redirect_uris'],
            'scope' => Registrar::OAUTH_SCOPE,
            'token_endpoint_auth_method' => 'none',
            ...array_filter($client->forceFill($metadata)->only($supported)),
        ], 201);
    }

    protected function customizesClientCreation(object|string $clients): bool
    {
        return collect(['createAuthorizationCodeGrantClient', 'create'])->contains(
            fn (string $method): bool => (new ReflectionMethod($clients, $method))->class !== 'Laravel\Passport\ClientRepository'
        );
    }

    protected function hasDefaultClientScopes(Model $client, mixed $default): bool
    {
        if (($client->getAttributes()['scopes'] ?? null) !== null) {
            return true;
        }

        if (! is_string($default)) {
            return false;
        }

        return ! in_array(strtolower(Str::before(trim($default, " \t\n\r()"), '::')), ['', 'null'], true);
    }

    protected function hasClientCreationListeners(Model $client): bool
    {
        $dispatcher = $client::getEventDispatcher();

        if (! $dispatcher instanceof Dispatcher) {
            return false;
        }

        $listeners = $dispatcher->getRawListeners();

        return collect(['creating', 'created', 'saving', 'saved'])->contains(
            fn (string $event): bool => ($listeners["eloquent.{$event}: ".$client::class] ?? []) !== []
        );
    }

    protected function grantMcpScope(mixed $client): void
    {
        if (! $client instanceof Model) {
            return;
        }

        $scopes = $client->refresh()->getAttribute('scopes');

        if (! is_array($scopes) || in_array(Registrar::OAUTH_SCOPE, $scopes, true)) {
            return;
        }

        $client->forceFill(['scopes' => [...$scopes, Registrar::OAUTH_SCOPE]])->save();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function persistClientMetadata(mixed $client, array $validated): array
    {
        if (! $client instanceof Model) {
            return [];
        }

        $supported = $this->supportedMetadataColumns($client);
        $metadata = array_filter(Arr::only($validated, $supported));

        if ($metadata !== []) {
            $client->forceFill($metadata)->save();
        }

        return array_filter($client->only($supported));
    }

    /**
     * @return array<int, string>
     */
    protected function supportedMetadataColumns(Model $client): array
    {
        $columns = $client->getConnection()->getSchemaBuilder()->getColumnListing($client->getTable());

        return array_values(array_intersect(['logo_uri', 'client_uri'], $columns));
    }

    /**
     * Resolve the client name, falling back to the redirect host or a default.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function resolveClientName(array $validated): string
    {
        return $validated['client_name']
            ?? $validated['name']
            ?? (parse_url((string) ($validated['redirect_uris'][0] ?? ''), PHP_URL_HOST) ?: 'MCP Client');
    }

    protected function isValidRedirectUri(string $value): bool
    {
        $scheme = parse_url($value, PHP_URL_SCHEME);

        if (! is_string($scheme)) {
            return false;
        }

        if (parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null) {
            return false;
        }

        if (in_array($scheme, ['http', 'https'], true)) {
            return Str::isUrl($value, ['http', 'https']);
        }

        /** @var array<int, string> */
        $allowedSchemes = config('mcp.custom_schemes', []);
        $host = parse_url($value, PHP_URL_HOST);

        return in_array($scheme, $allowedSchemes, true) && is_string($host) && $host !== '';
    }

    protected function isLocalhostUrl(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || ($parts['scheme'] ?? null) !== 'http' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return in_array($parts['host'] ?? null, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /**
     * Get the allowed redirect domains.
     *
     * @return array<int, string>
     */
    protected function allowedDomains(): array
    {
        /** @var array<int, string> */
        $allowedDomains = config('mcp.redirect_domains', []);

        return collect($allowedDomains)
            ->map(fn (string $domain): string => Str::contains($domain, '*') || Str::endsWith($domain, '/')
                ? $domain
                : "{$domain}/"
            )
            ->all();
    }

    private function matchesRedirectDomain(string $value): bool
    {
        $redirect = parse_url($value);

        return collect($this->allowedDomains())->contains(function (string $domain) use ($value, $redirect): bool {
            if (! Str::contains($domain, '*')) {
                return Str::startsWith($value, $domain);
            }

            $pattern = parse_url($domain);

            if (! isset($pattern['host'], $redirect['host'])) {
                return false;
            }

            $path = $redirect['path'] ?? '';

            return Str::is($pattern['host'], $redirect['host'], ignoreCase: true)
                && Str::is($pattern['path'] ?? '*', $path)
                && Str::is($pattern['query'] ?? '*', $redirect['query'] ?? '')
                && preg_match('#(^|[/\\\\])\.\.?([/\\\\]|$)#', rawurldecode($path)) === 0
                && Arr::except($pattern, ['host', 'path', 'query']) === Arr::except($redirect, ['host', 'path', 'query']);
        });
    }

    private function hasLocalhostDomain(): bool
    {
        /** @var array<int, string> */
        $domains = config('mcp.redirect_domains', []);

        return collect($domains)->contains(fn (string $domain): bool => in_array(
            rtrim(Str::after($domain, '://'), '/'),
            ['localhost', '127.0.0.1', '[::1]'],
            true,
        ));
    }
}
