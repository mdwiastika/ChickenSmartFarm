<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class PersistentMqttPublisher
{
    private InputStream $input;

    private Process $process;

    private bool $connected = false;

    private int $acknowledgements = 0;

    private array $buffers = ['', ''];

    /** @param list<string> $command */
    public function __construct(array $command)
    {
        $this->input = new InputStream;
        $this->process = new Process($command, input: $this->input, timeout: null);
        $this->process->start();
    }

    public function running(): bool
    {
        $running = $this->process->isRunning();
        $chunks = [$this->process->getIncrementalOutput(), $this->process->getIncrementalErrorOutput()];
        $this->process->clearOutput();
        $this->process->clearErrorOutput();

        foreach ($chunks as $stream => $chunk) {
            $lines = explode("\n", $this->buffers[$stream].$chunk);
            $this->buffers[$stream] = array_pop($lines);
            foreach ($lines as $line) {
                if (str_contains($line, 'sending CONNECT') || str_contains($line, 'sending DISCONNECT') || str_contains($line, 'connection was lost')) {
                    $this->connected = false;
                } elseif (preg_match('/received CONNACK \(0(?:\)|,)/i', $line)) {
                    $this->connected = true;
                } elseif (preg_match('/received PUBACK \(Mid: \d+(?:, RC:\s*0)?\)/i', $line)) {
                    $this->acknowledgements++;
                }
            }
        }

        return $running;
    }

    public function publish(string $payload): bool
    {
        if (! $this->running() || ! $this->connected) {
            return false;
        }

        $before = $this->acknowledgements;
        $this->input->write($payload."\n");
        $deadline = hrtime(true) + 3_000_000_000;
        do {
            $running = $this->running();
            if ($this->acknowledgements > $before) {
                return true;
            }
            usleep(5000);
        } while ($running && hrtime(true) < $deadline);

        $this->stop();
        throw new RuntimeException('Publisher MQTT tidak menerima konfirmasi PUBACK. Perintah mungkin sudah terkirim.');
    }

    public function stop(): void
    {
        $this->connected = false;
        $this->input->close();
        $this->process->stop(0.1);
    }
}
