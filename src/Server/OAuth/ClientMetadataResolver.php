<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server\OAuth;

use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use Illuminate\Container\Container;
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
        $metadata = is_array($metadata) ? ($this->permitted($metadata) ?? false) : $metadata;

        if ($metadata === null) {
            return null;
        }

        if ($metadata === false) {
            return $stored?->forceFill(['revoked' => true]);
        }

        $attributes = [
            'name' => ($metadata['client_name'] ?? null) ?: parse_url($id, PHP_URL_HOST),
            'redirect_uris' => array_values($metadata['redirect_uris']),
            'logo_uri' => $metadata['logo_uri'] ?? null,
            'client_uri' => $metadata['client_uri'] ?? null,
        ];

        if (! $stored instanceof Model) {
            return Passport::client()->forceFill([...$attributes, 'scopes' => [Registrar::OAUTH_SCOPE]]);
        }

        $redirectUris = array_values(array_intersect($attributes['redirect_uris'], Arr::wrap($stored->getAttribute('redirect_uris'))));

        if ($redirectUris === []) {
            return $stored->forceFill(['revoked' => true]);
        }

        $columns = once(fn (): array => $stored->getConnection()->getSchemaBuilder()->getColumnListing($stored->getTable()));

        $stored->forceFill(Arr::only(Arr::except($attributes, ['redirect_uris']), $columns));

        if ($stored->isDirty()) {
            $stored->save();
        }

        $stored->setAttribute('redirect_uris', $redirectUris)->syncOriginalAttribute('redirect_uris');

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

        if (! is_array($parts) || isset($parts['user']) || isset($parts['fragment']) || ($parts['port'] ?? 443) !== 443 || $this->isOwnHost($parts['host'] ?? '')) {
            return false;
        }

        $segments = array_map(rawurldecode(...), explode('/', $parts['path'] ?? ''));

        return trim($parts['path'] ?? '', '/') !== '' && array_intersect($segments, ['.', '..']) === [];
    }

    protected function isOwnHost(string $host): bool
    {
        return in_array(strtolower($host), [
            parse_url(url('/'), PHP_URL_HOST),
            parse_url((string) config('mcp.authorization_server'), PHP_URL_HOST),
        ], true);
    }

    /**
     * @return array<string, mixed>|false|null
     */
    protected function metadata(string $url): array|false|null
    {
        $key = 'mcp:client-metadata:'.hash('sha256', $url);
        $cached = Cache::get($key);
        $cached = is_array($cached) ? $cached : null;

        if ($cached !== null && $cached['expires_at'] > now()->getTimestamp()) {
            return $cached['metadata'];
        }

        if (! RateLimiter::attempt('mcp:client-metadata:'.request()->ip(), 300, fn (): true => true)
            || ! RateLimiter::attempt('mcp:client-metadata:'.parse_url($url, PHP_URL_HOST).':'.request()->ip(), 30, fn (): true => true)) {
            return $cached['metadata'] ?? null;
        }

        try {
            $discovery = Container::getInstance()->make(AuthServerDiscovery::class);
            $discovery->requirePublic($url);

            $response = $discovery->pin($this->oAuthRequest())
                ->withHeaders(array_filter(['If-None-Match' => $cached['etag'] ?? null]))
                ->get($url);
        } catch (ConnectionException|TransferException|MalformedUriException|OAuthException) {
            return $cached['metadata'] ?? null;
        }

        if ($response->serverError() || $response->status() === 429) {
            return $cached['metadata'] ?? null;
        }

        $metadata = $response->status() === 304 && $cached !== null
            ? $cached['metadata']
            : $this->validate($url, $response);

        if ($metadata === null || Str::contains(strtolower($response->header('Cache-Control')), 'no-store')) {
            Cache::forget($key);

            return $metadata ?? false;
        }

        Cache::put($key, [
            'metadata' => $metadata,
            'etag' => $response->header('ETag') ?: ($response->status() === 304 ? ($cached['etag'] ?? null) : null),
            'expires_at' => now()->getTimestamp() + $this->freshness($response),
        ], now()->addDay());

        return $metadata;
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
            || ($document['token_endpoint_auth_method'] ?? 'none') !== 'none'
            || ! in_array('authorization_code', (array) ($document['grant_types'] ?? ['authorization_code']), true)
            || ! in_array('code', (array) ($document['response_types'] ?? ['code']), true)
            || array_key_exists('client_secret', $document)
            || array_key_exists('client_secret_expires_at', $document)) {
            return null;
        }

        return $this->permitted($document);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>|null
     */
    protected function permitted(array $document): ?array
    {
        $validator = Validator::make($document, $this->clientMetadataRules());

        return $validator->fails() ? null : Arr::except($validator->validated(), ['name']);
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
