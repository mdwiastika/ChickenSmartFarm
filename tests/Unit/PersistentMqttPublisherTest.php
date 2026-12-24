<?php

use App\Services\PersistentMqttPublisher;

test('the same persistent process confirms multiple publishes separately', function () {
    $program = <<<'PHP'
echo "Client test received CONNACK (0)\n";
fflush(STDOUT);
$id = 0;
while (($line = fgets(STDIN)) !== false) {
    if (json_decode($line, true)['command_id'] !== ++$id) {
        exit(1);
    }
    echo "Client test received PUBACK (Mid: $id, RC:0)\n";
    fflush(STDOUT);
}
PHP;

    $publisher = new PersistentMqttPublisher([PHP_BINARY, '-r', $program]);
    try {
        $sent = false;
        $deadline = hrtime(true) + 3_000_000_000;
        while (! $sent && hrtime(true) < $deadline) {
            $sent = $publisher->publish('{"command_id":1}');
            usleep(10000);
        }
        expect($sent)->toBeTrue()
            ->and($publisher->publish('{"command_id":2}'))->toBeTrue();
    } finally {
        $publisher->stop();
    }
});

test('a persistent publish with no broker confirmation fails', function () {
    $program = <<<'PHP'
echo "Client test received CONNACK (0)\n";
fflush(STDOUT);
fgets(STDIN);
exit(0);
PHP;

    $publisher = new PersistentMqttPublisher([PHP_BINARY, '-r', $program]);
    try {
        $deadline = hrtime(true) + 3_000_000_000;
        expect(function () use ($publisher, $deadline) {
            while (hrtime(true) < $deadline) {
                $publisher->publish('{"command_id":1}');
                usleep(10000);
            }
        })->toThrow(RuntimeException::class, 'PUBACK');
    } finally {
        $publisher->stop();
    }
});
