<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

class GreetUserPrompt extends Prompt
{
    public function arguments(): array
    {
        return [
            new Argument('name', 'The name of the user to greet.', required: true),
            new Argument('tone', 'The tone of the greeting.'),
        ];
    }

    public function handle(): Response
    {
        return Response::text('Say hello to the user.');
    }
}
