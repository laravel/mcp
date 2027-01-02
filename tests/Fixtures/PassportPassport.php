<?php

declare(strict_types=1);

namespace Laravel\Passport;

use Closure;

class Passport
{
    public static $scopes = [];

    public static $clientModel = Client::class;

    public static $clientUuids = true;

    public static ?Closure $clientResolver = null;

    public static function tokensCan($scopes): void
    {
        self::$scopes = $scopes;
    }

    public static function useClientModel(string $clientModel): void
    {
        static::$clientModel = $clientModel;
    }

    public static function resolveClientsUsing(?Closure $callback): void
    {
        static::$clientResolver = $callback;
    }

    public static function client(): Client
    {
        return new static::$clientModel;
    }
}
