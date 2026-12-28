<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Container\Container;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Traits\Macroable;
use Laravel\Mcp\Client;
use Laravel\Mcp\Client\ClientManager;
use Laravel\Mcp\Client\OAuth\AuthServerDiscovery;
use Laravel\Mcp\Client\OAuth\OAuthRouteRegistrar;
use Laravel\Mcp\Client\OAuth\TokenSet;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Middleware\ReorderJsonAccept;
use Laravel\Mcp\Server\Middleware\ValidateMcpHeaders;
use Laravel\Mcp\Server\Middleware\ValidateOrigin;
use Laravel\Mcp\Server\OAuth\ClientMetadataResolver;
use Laravel\Mcp\Server\Transport\HttpTransport;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use ReflectionFunction;
use ReflectionMethod;

class Registrar
{
    use Macroable;

    public const OAUTH_SCOPE = 'mcp:use';

    /** @var array<string, callable> */
    protected array $localServers = [];

    /** @var array<string, Route> */
    protected array $httpServers = [];

    /**
     * @param  class-string<Server>  $serverClass
     */
    public function web(string $route, string $serverClass): Route
    {
        // https://modelcontextprotocol.io/specification/2025-11-25/basic/transports#listening-for-messages-from-the-server
        Router::get($route, fn (): Response => response('', 405)->header('Allow', 'POST'))
            ->middleware(ValidateOrigin::class);

        Router::delete($route, fn (): Response => response('', 405)->header('Allow', 'POST'))
            ->middleware(ValidateOrigin::class);

        $route = Router::post($route, static fn (): mixed => static::startServer(
            $serverClass,
            static fn (): HttpTransport => new HttpTransport(request()),
        ))->middleware([
            ValidateOrigin::class,
            ReorderJsonAccept::class,
            ValidateMcpHeaders::class,
            AddWwwAuthenticateHeader::class,
        ]);

        assert($route instanceof Route);

        $this->httpServers[$route->uri()] = $route;

        return $route;
    }

    /**
     * @param  class-string<Server>  $serverClass
     */
    public function local(string $handle, string $serverClass): void
    {
        $this->localServers[$handle] = fn (): mixed => static::startServer($serverClass, fn (): StdioTransport => new StdioTransport);
    }

    /**
     * @param  Closure(): Client  $factory
     */
    public function registerClient(string $name, Closure $factory): void
    {
        $this->clientManager()->registerClient($name, $factory);
    }

    public function client(string $name): Client
    {
        return $this->clientManager()->client($name);
    }

    /**
     * @param  Closure(string, TokenSet): mixed|array{0: class-string, 1: string}  $handler
     * @param  array<int, string>|string  $middleware
     * @param  array<string, mixed>  $clientMetadata
     */
    public function oAuthRoutesFor(
        string $client,
        Closure|array $handler,
        array|string $middleware = 'web',
        ?string $connectUri = null,
        ?string $callbackUri = null,
        ?string $clientMetadataUri = null,
        array $clientMetadata = [],
    ): void {
        (new OAuthRouteRegistrar)->register($client, $handler, $middleware, $connectUri, $callbackUri, $clientMetadataUri, $clientMetadata);
    }

    public function getLocalServer(string $handle): ?callable
    {
        return $this->localServers[$handle] ?? null;
    }

    public function getWebServer(string $route): ?Route
    {
        return $this->httpServers[$route] ?? null;
    }

    /**
     * @return array<string, callable|Route>
     */
    public function servers(): array
    {
        return array_merge(
            $this->localServers,
            $this->httpServers,
        );
    }

    public function oauthRoutes(string $oauthPrefix = 'oauth', bool $registration = true): void
    {
        static::ensureMcpScope();
        static::registerClientMetadataResolver();
        $hasExactProtectedResourceRoute = $this->hasGetRoute('.well-known/oauth-protected-resource');
        $hasExactAuthorizationServerRoute = $this->hasGetRoute('.well-known/oauth-authorization-server');

        if (! $hasExactProtectedResourceRoute) {
            Router::get('/.well-known/oauth-protected-resource', static fn () => response()->json(static::protectedResourceMetadata('')))
                ->name('mcp.oauth.protected-resource');
        }

        if (! $hasExactAuthorizationServerRoute) {
            Router::get('/.well-known/oauth-authorization-server', static fn () => response()->json(static::authorizationServerMetadata($oauthPrefix)))
                ->name('mcp.oauth.authorization-server');
        }

        Router::get('/.well-known/oauth-protected-resource/{path}', static function (Route $route) {
            $path = $route->parameter('path');

            return response()->json(static::protectedResourceMetadata(is_string($path) ? $path : ''));
        })
            ->where('path', '.*')
            ->name('mcp.oauth.protected-resource.nested');

        Router::get('/.well-known/oauth-authorization-server/{path}', static fn (string $path) => response()->json(static::authorizationServerMetadata($oauthPrefix)))
            ->where('path', '.*')
            ->name('mcp.oauth.authorization-server.nested');

        if ($registration) {
            Router::post($oauthPrefix.'/register', OAuthRegisterController::class)
                ->name('mcp.oauth.register');
        }
    }

    /**
     * @return array<string, array<int, string>|string|bool>
     */
    protected static function authorizationServerMetadata(string $oauthPrefix): array
    {
        return array_filter([
            'issuer' => config('mcp.authorization_server') ?? url('/'),
            'authorization_endpoint' => route('passport.authorizations.authorize'),
            'token_endpoint' => route('passport.token'),
            'registration_endpoint' => Router::has('mcp.oauth.register') ? route('mcp.oauth.register') : null,
            'client_id_metadata_document_supported' => static::supportsClientMetadataDocuments() ?: null,
            'response_types_supported' => ['code'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => [self::OAUTH_SCOPE],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
        ], fn (mixed $value): bool => $value !== null);
    }

    public static function registerClientMetadataResolver(): void
    {
        if (! config('mcp.client_metadata_documents', false)
            || ! class_exists(Passport::class)
            || ! InstalledVersions::isInstalled('laravel/passport')
            || version_compare((string) InstalledVersions::getVersion('laravel/passport'), '13.15.0', '<')
            || Passport::$clientResolver instanceof Closure) {
            return;
        }

        Passport::resolveClientsUsing(Container::getInstance()->make(ClientMetadataResolver::class)(...));
    }

    protected static function supportsClientMetadataDocuments(): bool
    {
        if (! config('mcp.client_metadata_documents', false)
            || ! class_exists(Passport::class)
            || ! property_exists(Passport::class, 'clientResolver')
            || ! Passport::$clientUuids
            || ! Passport::$clientResolver instanceof Closure) {
            return false;
        }

        $resolver = (new ReflectionFunction(Passport::$clientResolver))->getClosureThis();

        return $resolver instanceof ClientMetadataResolver
            && ! Container::getInstance()->make(AuthServerDiscovery::class)->usesProxy()
            && ! static::customizesClientLookup()
            && $resolver->canStoreClients();
    }

    protected static function customizesClientLookup(): bool
    {
        if (! class_exists(ClientRepository::class)) {
            return true;
        }

        $clients = Container::getInstance()->make(ClientRepository::class);

        return (new ReflectionMethod($clients, 'find'))->class !== ClientRepository::class;
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    protected static function protectedResourceMetadata(string $path): array
    {
        return [
            'resource' => url('/'.$path),
            'authorization_servers' => [config('mcp.authorization_server') ?? url('/')],
            'scopes_supported' => [self::OAUTH_SCOPE],
        ];
    }

    protected function hasGetRoute(string $uri): bool
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if ($route->uri() === $uri && in_array('GET', $route->methods(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function ensureMcpScope(): array
    {
        if (class_exists(Passport::class) === false) {
            return [];
        }

        $current = Passport::$scopes ?? [];

        if (! array_key_exists(self::OAUTH_SCOPE, $current)) {
            $current[self::OAUTH_SCOPE] = 'Use MCP server';
            Passport::tokensCan($current);
        }

        return $current;
    }

    protected function clientManager(): ClientManager
    {
        return Container::getInstance()->make(ClientManager::class);
    }

    /**
     * @param  class-string<Server>  $serverClass
     * @param  callable(): Transport  $transportFactory
     */
    protected static function startServer(string $serverClass, callable $transportFactory): mixed
    {
        $transport = $transportFactory();

        $server = Container::getInstance()->make($serverClass, [
            'transport' => $transport,
        ]);

        $server->start();

        return $transport->run();
    }
}
