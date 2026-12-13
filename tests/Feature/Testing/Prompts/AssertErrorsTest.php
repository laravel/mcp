<?php

declare(strict_types=1);

use Laravel\Mcp\Request;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Prompt;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Fixtures\GreetUserPrompt;

class ShopP extends Server
{
    protected array $prompts = [
        BuyPrompt::class,
        GreetUserPrompt::class,
    ];
}

class BuyPrompt extends Prompt
{
    public function handle(Request $request): string
    {
        $request->validate([
            'id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:5',
        ]);

        return 'Purchase successful!';
    }
}

it('may assert validation passes', function (): void {
    $response = ShopP::prompt(BuyPrompt::class, ['id' => 1, 'quantity' => 3]);

    $response->assertHasNoErrors();
});

it('may assert that things are ok', function (): void {
    $response = ShopP::prompt(BuyPrompt::class, ['id' => 1, 'quantity' => 3]);

    $response->assertOk();
});

it('may fail to assert that things are ok', function (): void {
    $response = ShopP::prompt(BuyPrompt::class);

    $response->assertOk();
})->throws(AssertionFailedError::class);

it('may assert validation fails', function (): void {
    $response = ShopP::prompt(BuyPrompt::class);

    $response->assertHasErrors();
});

it('may fail to assert validation fails', function (): void {
    $response = ShopP::prompt(BuyPrompt::class, ['id' => 1]);

    $response->assertHasErrors([
        'The id field is required.',
    ]);
})->throws(AssertionFailedError::class);

it('may assert specific validation errors', function (): void {
    $response = ShopP::prompt(BuyPrompt::class, ['id' => 1]);

    $response->assertHasErrors([
        'The quantity field is required.',
    ]);
});

it('rejects a prompt called without its required arguments', function (): void {
    ShopP::prompt(GreetUserPrompt::class)
        ->assertHasErrors(['Missing required arguments [name] for prompt [greet-user-prompt].'])
        ->assertErrorCode(-32602);
});
