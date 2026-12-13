<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Laravel\Passport\Client;

class PassportClientWithDefaultScopes extends Client
{
    protected $attributes = ['scopes' => '[]'];
}
