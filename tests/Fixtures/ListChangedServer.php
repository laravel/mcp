<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Subscription;

class ListChangedServer extends Server
{
    public array $tools = [
        SayHiTool::class,
    ];

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => [
            'listChanged' => true,
        ],
        self::CAPABILITY_PROMPTS => [
            'listChanged' => false,
        ],
    ];

    public ?Subscription $subscription = null;

    protected function subscriptions(Subscription $subscription): iterable
    {
        $this->subscription = $subscription;

        yield Response::notification('notifications/tools/list_changed');
        yield Response::notification('notifications/prompts/list_changed');
        yield Response::notification('notifications/resources/updated', ['uri' => 'file://a']);
        yield Response::text('Not a notification.');
        yield Response::notification('notifications/tools/list_changed')->withMeta('reason', 'deploy');
    }
}
