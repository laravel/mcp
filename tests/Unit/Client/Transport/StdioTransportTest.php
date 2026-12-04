<?php

declare(strict_types=1);

use Laravel\Mcp\Client\Exceptions\TimeoutException;
use Laravel\Mcp\Client\Transport\StdioTransport;
use Laravel\Mcp\Exceptions\ClientException;
use Symfony\Component\Process\Process;

it('times a response from its request, not from the last output of the server', function (): void {
    $transport = new StdioTransport(PHP_BINARY, ['-r', 'while (($line = fgets(STDIN)) !== false) { echo $line; }']);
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

it('keeps output the server writes between requests', function (): void {
    $transport = new StdioTransport(PHP_BINARY, ['-r', 'while (($line = fgets(STDIN)) !== false) { echo $line; usleep(100000); echo "late\n"; }']);
    $transport->setTimeoutSeconds(10.0);
    $transport->connect();

    $transport->send('first');

    expect($transport->receive())->toBe("first\n");

    usleep(500_000);

    $transport->send('second');

    expect($transport->receive())->toBe("late\n")
        ->and($transport->receive())->toBe("second\n");

    $transport->disconnect();
});

it('does not keep the output it has already returned', function (): void {
    $transport = new class(PHP_BINARY, ['-r', 'while (($line = fgets(STDIN)) !== false) { fwrite(STDERR, "log\n"); echo $line; }']) extends StdioTransport
    {
        public function process(): ?Process
        {
            return $this->process;
        }
    };
    $transport->setTimeoutSeconds(10.0);
    $transport->connect();

    foreach (['first', 'second'] as $message) {
        $transport->send($message);

        expect($transport->receive())->toBe("{$message}\n")
            ->and($transport->process()?->getOutput())->toBe('')
            ->and($transport->process()?->getErrorOutput())->toBe('');
    }

    $transport->disconnect();
});

it('reports the stderr of a server that exits before answering', function (): void {
    $transport = new StdioTransport(PHP_BINARY, ['-r', 'fwrite(STDERR, "boom"); echo "partial";']);
    $transport->setTimeoutSeconds(10.0);
    $transport->connect();
    $transport->send('hello');

    expect(fn (): string => $transport->receive())
        ->toThrow(ClientException::class, 'closed its output before sending a complete response. stderr: boom');
});
