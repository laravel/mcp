<?php

declare(strict_types=1);

namespace Laravel\Mcp\Client\Transport;

use Laravel\Mcp\Client\Contracts\Transport;
use Laravel\Mcp\Client\Exceptions\TimeoutException;
use Laravel\Mcp\Exceptions\ClientException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class StdioTransport implements Transport
{
    protected ?Process $process = null;

    protected ?InputStream $input = null;

    protected string $buffer = '';

    protected float $timeoutSeconds = 30.0;

    /**
     * @param  array<int, string>  $args
     * @param  array<string, string>  $env
     */
    public function __construct(protected string $command, protected array $args = [], protected array $env = [])
    {
        //
    }

    public function connect(): void
    {
        if ($this->process?->isRunning()) {
            return;
        }

        $this->input = new InputStream;
        $this->process = new Process([$this->command, ...$this->args], env: $this->env);
        $this->process->setInput($this->input);
        $this->process->setTimeout(null);

        try {
            $this->process->start();
        } catch (ExceptionInterface) {
            throw new ClientException("Failed to start process [{$this->command}]. Make sure the command exists.");
        }
    }

    public function disconnect(): void
    {
        $this->input?->close();
        $this->input = null;

        if ($this->process?->isRunning()) {
            $this->process->stop(0.1);
        }

        $this->process = null;
        $this->buffer = '';
    }

    public function setTimeoutSeconds(float $seconds): void
    {
        $this->timeoutSeconds = $seconds;
    }

    /**
     * @return array<string, mixed>
     */
    public function recipe(): array
    {
        return [
            'driver' => 'stdio',
            'command' => $this->command,
            'args' => $this->args,
            'env' => $this->env,
            'timeoutSeconds' => $this->timeoutSeconds,
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function send(string $message, array $headers = []): void
    {
        if (! $this->input instanceof InputStream || ! $this->process?->isRunning()) {
            throw new ClientException('Transport is not connected.');
        }

        $this->input->write($message."\n");
    }

    public function receive(): string
    {
        $process = $this->process;

        if (! $process instanceof Process) {
            throw new ClientException('Transport is not connected.');
        }

        $line = $this->popLine() ?? $this->readNextLine($process);

        $process->clearErrorOutput();

        return $line;
    }

    protected function readNextLine(Process $process): string
    {
        $process->setTimeout($this->timeoutSeconds > 0 ? microtime(true) - $process->getStartTime() + $this->timeoutSeconds : null);

        try {
            foreach ($process->getIterator(Process::ITER_SKIP_ERR) as $output) {
                $this->buffer .= $output;

                if (($line = $this->popLine()) !== null) {
                    return $line;
                }
            }
        } catch (ProcessTimedOutException) {
            $this->disconnect();

            throw new TimeoutException('Timed out while waiting for server response.');
        }

        $stderr = trim($process->getErrorOutput());
        $suffix = $stderr === '' ? '' : " stderr: {$stderr}";

        $this->failWith("Subprocess [{$this->command}] closed its output before sending a complete response.{$suffix}");
    }

    protected function popLine(): ?string
    {
        $newlinePos = strpos($this->buffer, "\n");

        if ($newlinePos === false) {
            return null;
        }

        $line = substr($this->buffer, 0, $newlinePos + 1);
        $this->buffer = substr($this->buffer, $newlinePos + 1);

        return $line;
    }

    protected function failWith(string $message): never
    {
        $this->disconnect();

        throw new ClientException($message);
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}
