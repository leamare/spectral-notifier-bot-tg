<?php

require_once __DIR__ . '/messageLog.php';
require_once __DIR__ . '/TelegramClient.php';

function sendNewMessage(TelegramClient $tl, string $body, $recepient, $silent = false, $html = false)
{
    messageLogCallback([
        'direction' => 'out',
        'body' => $body,
        'recipient' => $recepient,
        'silent' => (bool) $silent,
        'html' => (bool) $html,
    ]);

    $tl->sendMessage($recepient, $body, (bool) $silent, (bool) $html)
        ->then(
            null,
            function (\Throwable $exception) {
                echo 'Exception ' . get_class($exception) . ' caught, message: ' . $exception->getMessage() . "\n";
            }
        );
}

function setReminder(array $msg, &$config, TelegramClient $tl, $from)
{
    global $loop;

    $br = $config['argsbr'] ?? '  ';
    $msg = implode($br, $msg);
    $remind = explode('@@', $msg);

    if (isset($remind[1])) {
        $timer = strtotime($remind[1]) - time();
        if ($timer <= 0) {
            $timer = 3600;
        }
    } else {
        $timer = 3600;
    }

    sendNewMessage($tl, addcslashes('Set reminder to ' . date(DATE_RFC850, time() + $timer), "_*[]()~`>#+-=|{}.!\\"), $from, true, false);
    $loop->addTimer($timer, function () use ($remind, $tl, $from) {
        sendNewMessage($tl, addcslashes($remind[0], "_*[]()~`>#+-=|{}.!\\"), $from, false, false);
    });
}
