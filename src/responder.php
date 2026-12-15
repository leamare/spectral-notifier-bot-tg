<?php

use Psr\Http\Message\ServerRequestInterface;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;

include_once __DIR__ . '/parseUpdate.php';
require_once __DIR__ . '/socketUri.php';

if (!empty($config['commands'])) {
    $tgLog->deleteWebhook()->then(
        null,
        function (\Throwable $exception) {
            echo 'Exception ' . get_class($exception) . ' caught, message: ' . $exception->getMessage() . "\n";
        }
    );

    if (!empty($config['polling'])) {
        $firstRun = true;
        $lastPoll = 0;

        $loop->addPeriodicTimer($config['polling_timer'] ?? 5, function () use (&$tgLog, &$config, &$firstRun, &$lastPoll) {
            $limit = $config['polling_limit'] ?? 100;
            $tgLog->getUpdates([
                'allowed_updates' => ['message'],
                'limit' => $limit,
                'offset' => -$limit,
            ])->then(
                function ($upd) use ($tgLog, &$config, &$firstRun, &$lastPoll) {
                    if (!is_array($upd)) {
                        return;
                    }
                    foreach ($upd as $u) {
                        if (!is_array($u) || !isset($u['update_id'])) {
                            continue;
                        }
                        if ($firstRun) {
                            $lastPoll = $u['update_id'];
                            continue;
                        }
                        if ($lastPoll >= $u['update_id']) {
                            continue;
                        }

                        parseUpdate($u, $tgLog, $config);
                        $lastPoll = $u['update_id'];
                    }
                    if ($firstRun) {
                        $firstRun = false;
                    }
                },
                function (\Throwable $exception) {
                    echo 'Exception ' . get_class($exception) . ' caught, message: ' . $exception->getMessage() . "\n";
                }
            );
        });
    } elseif (!empty($config['webhook_port']) && !empty($config['webhook_url'])) {
        $http = new HttpServer(function (ServerRequestInterface $request) use (&$tgLog, &$config) {
            $queryParams = $request->getQueryParams();
            if (($queryParams['token'] ?? null) != $config['token']) {
                return new Response(403, ['Content-Type' => 'application/json'], json_encode(['message' => 'bruh']));
            }

            $data = (string) $request->getBody();
            $updateData = json_decode($data, true);
            if (is_array($updateData)) {
                parseUpdate($updateData, $tgLog, $config);
            }

            return new Response(200, ['Content-Type' => 'application/json'], json_encode(['message' => 'ok']));
        });
        $webhookSocket = new SocketServer(socketListenUri($config['webhook_port']), [], $loop);
        $http->listen($webhookSocket);

        $url = str_replace('%token%', $config['token'], $config['webhook_url']);
        $tgLog->setWebhook($url)->then(
            null,
            function (\Throwable $exception) {
                echo 'Exception ' . get_class($exception) . ' caught, message: ' . $exception->getMessage() . "\n";
            }
        );
    } else {
        echo "Commands configured but neither polling nor webhook_port/webhook_url — skipping Telegram update listener\n";
    }
}
