<?php

declare(strict_types=1);

namespace Laravel\Mcp\Server;

use Laravel\Mcp\Server;

class Subscription
{
    /**
     * The list changed notifications a client may request, keyed by their subscriptions/listen filter field.
     */
    public const NOTIFICATIONS = [
        'toolsListChanged' => 'notifications/tools/list_changed',
        'promptsListChanged' => 'notifications/prompts/list_changed',
        'resourcesListChanged' => 'notifications/resources/list_changed',
    ];

    /**
     * The server capability that must be enabled to honor each filter field.
     */
    protected const CAPABILITIES = [
        'toolsListChanged' => Server::CAPABILITY_TOOLS.'.listChanged',
        'promptsListChanged' => Server::CAPABILITY_PROMPTS.'.listChanged',
        'resourcesListChanged' => Server::CAPABILITY_RESOURCES.'.listChanged',
    ];

    /**
     * @param  array<string, true>  $notifications
     */
    protected function __construct(
        public readonly int|string $id,
        protected array $notifications,
    ) {
        //
    }

    /**
     * Create a subscription that only honors the requested notifications the server declared and can stream.
     */
    public static function from(int|string $id, mixed $requested, ServerContext $context): self
    {
        $requested = is_array($requested) && $context->streamsSubscriptions() ? $requested : [];
        $honored = [];

        foreach (self::CAPABILITIES as $field => $capability) {
            if (($requested[$field] ?? null) === true && $context->hasCapability($capability)) {
                $honored[$field] = true;
            }
        }

        return new self($id, $honored);
    }

    /**
     * The honored notification filter, as acknowledged to the client.
     *
     * @return array<string, true>
     */
    public function notifications(): array
    {
        return $this->notifications;
    }

    /**
     * Determine if the client asked for, and the server agreed to send, the given notification.
     */
    public function wants(string $method): bool
    {
        $field = array_search($method, self::NOTIFICATIONS, true);

        return $field !== false && array_key_exists($field, $this->notifications);
    }

    public function isEmpty(): bool
    {
        return $this->notifications === [];
    }
}
