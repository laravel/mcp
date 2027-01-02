<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server\OAuth;

use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Mcp\Client\Exceptions\OAuthException;
use Laravel\Mcp\Client\OAuth\AuthServerDiscovery;
use Laravel\Mcp\Client\OAuth\Concerns\InteractsWithOAuthEndpoints;
use Laravel\Mcp\Server\Concerns\ValidatesClientMetadata;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;

class ClientMetadataResolver
{
    use InteractsWithOAuthEndpoints;
    use ValidatesClientMetadata;

    public function __construct()
    {
        $this->maxOAuthResponseSize = 5120;
    }

    public function __invoke(string $id, ?Model $stored): ?Model
    {
        if (! class_exists(Passport::class) || ! $this->isMetadataUrl($id) || (! $stored instanceof Model && ! $this->canStoreClients())) {
            return null;
        }

        $metadata = $this->metadata($id);
        $permitted = is_array($metadata) ? $this->permitted($metadata) : null;

        if ($permitted === null && ! $stored instanceof Model) {
            return null;
        }

        $attributes = $permitted === null ? [] : [
            'name' => $permitted['client_name'],
            'logo_uri' => $permitted['logo_uri'] ?? null,
            'client_uri' => $permitted['client_uri'] ?? null,
        ];

        $redirectUris = $metadata === null
            ? $this->permittedRedirectUris(Cache::get($this->cacheKey($id).':redirect-uris'))
            : ($permitted['redirect_uris'] ?? []);

        if (! $stored instanceof Model) {
            return Passport::client()->forceFill([
                ...$attributes,
                'redirect_uris' => $this->withRequestedLocalhostPort($redirectUris),
                'scopes' => [Registrar::OAUTH_SCOPE],
            ]);
        }

        $redirectUris = array_values(array_intersect($redirectUris, Arr::wrap($stored->getAttribute('redirect_uris'))));

        if ($redirectUris === []) {
            return $stored->forceFill(['revoked' => true]);
        }

        $columns = once(fn (): array => $stored->getConnection()->getSchemaBuilder()->getColumnListing($stored->getTable()));

        $stored->forceFill(Arr::only($attributes, $columns));

        if ($stored->isDirty()) {
            $stored->save();
        }

        $stored->setAttribute('redirect_uris', $this->withRequestedLocalhostPort($redirectUris))->syncOriginalAttribute('redirect_uris');

        return $stored;
    }

    public function canStoreClients(): bool
    {
        if (! class_exists(Passport::class)) {
            return false;
        }

        $client = Passport::client();

        return once(fn (): bool => in_array('grant_types', $client->getConnection()->getSchemaBuilder()->getColumnListing($client->getTable()), true));
    }

    protected function isMetadataUrl(string $id): bool
    {
        if (! str_starts_with($id, 'https://') || ! Str::isUrl($id, ['https'])) {
            return false;
        }

        $parts = parse_url($id);

        if (! is_array($parts) || isset($parts['user']) || isset($parts['fragment']) || ($parts['port'] ?? 443) !== 443 || ! $this->isFetchableHost($parts['host'] ?? '')) {
            return false;
        }

        $segments = array_map(rawurldecode(...), explode('/', $parts['path'] ?? ''));

        return trim($parts['path'] ?? '', '/') !== '' && array_intersect($segments, ['.', '..']) === [];
    }

    protected function isFetchableHost(string $host): bool
    {
        return preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9._-]*[a-z0-9])$/iD', $host) === 1 && ! $this->isOwnHost($host);
    }

    protected function isOwnHost(string $host): bool
    {
        return collect([url('/'), (string) config('mcp.authorization_server')])->contains(
            fn (string $url): bool => strtolower(rtrim((string) parse_url($url, PHP_URL_HOST), '.')) === strtolower($host)
        );
    }

    protected function cacheKey(string $url): string
    {
        return 'mcp:client-metadata:'.hash('sha256', $url);
    }

    /**
     * @return array<string, mixed>|false|null
     */
    protected function metadata(string $url): array|false|null
    {
        $key = $this->cacheKey($url);
        $cached = Cache::get($key);
        $cached = is_array($cached) ? $cached : null;

        if ($cached !== null && $cached['expires_at'] > now()->getTimestamp()) {
            return $cached['metadata'];
        }

        if (! RateLimiter::attempt('mcp:client-metadata:'.request()->ip(), 60, fn (): true => true)
            || ! RateLimiter::attempt('mcp:client-metadata:'.strtolower((string) parse_url($url, PHP_URL_HOST)).':'.request()->ip(), 30, fn (): true => true)) {
            return $cached['metadata'] ?? null;
        }

        $slot = $this->acquireFetchSlot();

        if ($slot === false) {
            return $cached['metadata'] ?? null;
        }

        try {
            $discovery = Container::getInstance()->make(AuthServerDiscovery::class);
            $discovery->requirePublic($url);

            $response = $discovery->pin($this->oAuthRequest())
                ->withOptions(['decode_content' => false])
                ->withHeaders(array_filter(['If-None-Match' => $cached['etag'] ?? null]))
                ->get($url);
        } catch (ConnectionException|TransferException|MalformedUriException|OAuthException) {
            return $cached['metadata'] ?? null;
        } finally {
            $slot?->release();
        }

        if ($response->serverError() || $response->status() === 429) {
            return $cached['metadata'] ?? null;
        }

        $metadata = $response->status() === 304 && $cached !== null
            ? $cached['metadata']
            : $this->validate($url, $response);

        if ($metadata === null) {
            Cache::forget($key);
            Cache::forget($key.':redirect-uris');

            return false;
        }

        if (Str::contains(strtolower($response->header('Cache-Control')), 'no-store')) {
            Cache::forget($key);
            Cache::put($key.':redirect-uris', $metadata['redirect_uris'], now()->addDay());

            return $metadata;
        }

        Cache::put($key, [
            'metadata' => $metadata,
            'etag' => $response->header('ETag') ?: ($response->status() === 304 ? ($cached['etag'] ?? null) : null),
            'expires_at' => now()->getTimestamp() + $this->freshness($response),
        ], now()->addDay());

        return $metadata;
    }

    protected function acquireFetchSlot(): Lock|false|null
    {
        $store = Cache::getStore();

        if (! $store instanceof LockProvider) {
            return null;
        }

        foreach (range(1, 5) as $slot) {
            $lock = $store->lock('mcp:client-metadata:'.request()->ip().':slot:'.$slot, 60);

            if ($lock->get()) {
                return $lock;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function validate(string $url, Response $response): ?array
    {
        if ($response->status() !== 200 || strlen($response->body()) > $this->maxOAuthResponseSize) {
            return null;
        }

        $document = $response->json();

        if (! is_array($document)
            || ($document['client_id'] ?? null) !== $url
            || blank($document['client_name'] ?? null)
            || in_array($document['token_endpoint_auth_method'] ?? null, ['client_secret_basic', 'client_secret_post', 'client_secret_jwt'], true)
            || ! in_array('none', (array) ($document['token_endpoint_auth_methods_supported'] ?? $document['token_endpoint_auth_method'] ?? 'none'), true)
            || ! in_array('authorization_code', (array) ($document['grant_types'] ?? ['authorization_code']), true)
            || ! in_array('code', (array) ($document['response_types'] ?? ['code']), true)
            || array_key_exists('client_secret', $document)
            || array_key_exists('client_secret_expires_at', $document)) {
            return null;
        }

        return $this->permitted($document) === null
            ? null
            : Arr::only($document, ['client_name', 'redirect_uris', 'logo_uri', 'client_uri']);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>|null
     */
    protected function permitted(array $document): ?array
    {
        $validator = Validator::make([
            ...$document,
            'redirect_uris' => $this->permittedRedirectUris($document['redirect_uris'] ?? null),
        ], $this->clientMetadataRules());

        return $validator->fails() ? null : Arr::except($validator->validated(), ['name']);
    }

    /**
     * @return array<int, string>
     */
    protected function permittedRedirectUris(mixed $redirectUris): array
    {
        return array_values(array_filter(
            is_array($redirectUris) ? $redirectUris : [],
            fn (mixed $uri): bool => is_string($uri) && $this->isValidRedirectUri($uri) && $this->isPermittedRedirectUri($uri),
        ));
    }

    /**
     * @param  array<int, string>  $redirectUris
     * @return array<int, string>
     */
    protected function withRequestedLocalhostPort(array $redirectUris): array
    {
        $request = request();
        $approving = $request->routeIs('passport.authorizations.approve');
        $session = $request->hasSession() ? $request->session() : null;
        $requested = $approving ? $session?->get('mcp.localhost_redirect_uri') : $request->input('redirect_uri');

        if (! is_string($requested)
            || in_array($requested, $redirectUris, true)
            || ! $this->isPermittedRedirectUri($requested)
            || ! in_array($this->withoutLocalhostPort($requested), array_map($this->withoutLocalhostPort(...), $redirectUris), true)) {
            return $redirectUris;
        }

        if (! $approving) {
            $session?->put('mcp.localhost_redirect_uri', $requested);
        }

        return [...$redirectUris, $requested];
    }

    protected function withoutLocalhostPort(string $uri): string
    {
        return (string) preg_replace('#^http://localhost:\d{1,5}(?=[/?]|$)#D', 'http://localhost', $uri);
    }

    protected function freshness(Response $response): int
    {
        $cacheControl = strtolower($response->header('Cache-Control'));

        if (Str::contains($cacheControl, ['no-store', 'no-cache'])) {
            return 0;
        }

        return preg_match('/max-age=(\d+)/', $cacheControl, $matches) === 1
            ? min((int) $matches[1], 86400)
            : 300;
    }
}
