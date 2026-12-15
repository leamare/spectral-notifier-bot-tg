<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/sendMessage.php';
require_once dirname(__DIR__) . '/src/messageLog.php';
require_once dirname(__DIR__) . '/src/socketUri.php';

use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\SocketServer;

$config = json_decode(file_get_contents(dirname(__DIR__) . '/config.json'), true);

$loop = Loop::get();
initMessageLog($config);
$tgLog = new TelegramClient($config['token']);

$socket = new SocketServer(socketListenUri($config['port']), [], $loop);

foreach ($config['users'] as $u => $st) {
    sendNewMessage($tgLog, 'Up and running', $u, true);
}

$socket->on('connection', function (ConnectionInterface $connection) use (&$tgLog, &$config) {
    $ip = trim(parse_url($connection->getRemoteAddress(), PHP_URL_HOST), '[]');
    $addr = $config['sourcealiases'][$ip] ?? $ip;
    $addrEscaped = addcslashes($addr, "_*[]()~`>#+-=|{}.!\\");

    $connection->on('data', function ($chunk) use (&$tgLog, &$config, $ip, $addrEscaped) {
        $prefix = (string) ($config['message_prefix'] ?? '');
        if ($prefix !== '') {
            if (!str_starts_with($chunk, $prefix)) {
                messageLogProbe($ip);
                return;
            }
            $chunk = ltrim(substr($chunk, strlen($prefix)), " \t");
        }

        $silent = true;
        $groups = [];

        foreach ($config['groups'] as $gr => $des) {
            if (stripos($chunk, $des['kv']) !== false) {
                $groups[] = $gr;
                if (!$des['silent'] && $silent) {
                    $silent = false;
                }
            }
        }
        if (empty($groups)) {
            $groups[] = '_else';
        }
        $groups[] = '_all';

        $recipients = [];
        foreach ($config['users'] as $u => $st) {
            $send = false;
            foreach ($st as $gr) {
                if (in_array($gr, $groups, true)) {
                    $send = true;
                    break;
                }
            }
            if ($send) {
                $recipients[] = $u;
            }
        }

        messageLogCallback([
            'direction' => 'in',
            'body' => $chunk,
            'source' => $addrEscaped,
            'groups' => $groups,
            'silent' => $silent,
            'recipients' => $recipients,
        ]);

        if ($config['sourcefooter']) {
            $chunk .= "\n\> _from *" . $addrEscaped . '*_';
        }
        foreach ($recipients as $u) {
            sendNewMessage($tgLog, $chunk, $u, $silent);
        }
    });

    $connection->on('error', function (Exception $e) use (&$tgLog, &$config) {
        $chat = $config['user'] ?? array_key_first($config['users']);
        if ($chat === null) {
            echo 'Exception ' . get_class($e) . ' caught, message: ' . $e->getMessage() . "\n";
            return;
        }
        sendNewMessage($tgLog, '*ERROR*: ' . addcslashes($e->getMessage(), "_*[]()~`>#+-=|{}.!\\"), $chat, false, false);
    });
});

include_once dirname(__DIR__) . '/src/responder.php';

$loop->run();
