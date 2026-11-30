<?php

declare(strict_types=1);

use Laravel\Mcp\Client\Exceptions\TimeoutException;
use Laravel\Mcp\Client\Transport\StdioTransport;

it('times a response from its request, not from the last output of the server', function (): void {
    $transport = new StdioTransport(PHP_BINARY, [__DIR__.'/../../../Fixtures/Client/echo-server.php']);
    $transport->setTimeoutSeconds(10.0);
    $transport->connect();

    $transport->send('first');

    expect($transport->receive())->toBe("first\n");

    $transport->setTimeoutSeconds(0.5);
    usleep(1_000_000);

    $transport->send('second');
    expect($transport->receive())->toBe("second\n");

    $transport->disconnect();
});

it('times out a server that does not answer', function (array $args): void {
    $transport = new StdioTransport(PHP_BINARY, $args);
    $transport->setTimeoutSeconds(0.5);
    $transport->connect();
    $transport->send('anybody there?');

    $startedAt = microtime(true);

    expect(fn (): string => $transport->receive())->toThrow(TimeoutException::class)
        ->and(microtime(true) - $startedAt)->toBeGreaterThanOrEqual(0.5)->toBeLessThan(2.0);
})->with([
    'silent' => [['-r', 'sleep(5);']],
    'writing to stderr' => [['-r', 'for ($i = 0; $i < 50; $i++) { fwrite(STDERR, PHP_EOL); usleep(100000); }']],
]);

it('waits for as long as it takes when the timeout is zero', function (): void {
    $transport = new StdioTransport(PHP_BINARY, ['-r', 'usleep(300000); echo fgets(STDIN);']);
    $transport->setTimeoutSeconds(0);
    $transport->connect();
    $transport->send('slow');

    expect($transport->receive())->toBe("slow\n");

    $transport->disconnect();
});
