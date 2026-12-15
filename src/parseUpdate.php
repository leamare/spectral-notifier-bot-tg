<?php

/**
 * @param array $u Telegram Update as associative array
 */
function parseUpdate(array $u, TelegramClient $tgLog, array &$config)
{
    if (!isset($u['message']['text'], $u['message']['from']['id'])) {
        return;
    }

    $br = $config['argsbr'] ?? '  ';
    $msg = explode($br, trim((string) $u['message']['text']));

    $from = $u['message']['from']['id'];
    if (!isset($config['users'][$from])) {
        return;
    }

    $c = strtolower($msg[0]);

    if ($c == '/h') {
        $res = "Commands:\n```" . implode(', ', array_keys($config['commands'])) . "\n\n/h /re /time\n\nBreaker: [$br]```";
        sendNewMessage($tgLog, $res, $from, false, false);
    } elseif ($c == '/re') {
        setReminder(array_slice($msg, 1), $config, $tgLog, $from);
    } elseif ($c == '/time') {
        sendNewMessage($tgLog, addcslashes(date(DATE_RFC850, time()), "_*[]()~`>#+-=|{}.!\\"), $from, false, false);
    } elseif (isset($config['commands'][$c])) {
        $cmd = explode('::', $config['commands'][$c]);
        $html = false;
        $res = '';
        if ($cmd[0] === 'shell') {
            if (isset($cmd[2])) {
                for ($i = (int) $cmd[2]; $i > 0; $i--) {
                    if (isset($msg[$i])) {
                        $cmd[1] = str_replace('%' . $i, addcslashes($msg[$i], '&|'), $cmd[1]);
                    }
                }
            }
            $res = shell_exec($cmd[1]);
            $res = "```\n" . addcslashes((string) $res, "_*[]()~`>#+-=|{}.!\\") . "\n```";
            $html = false;
        } elseif ($cmd[0] === 'uri') {
            if (isset($cmd[2])) {
                for ($i = (int) $cmd[2]; $i > 0; $i--) {
                    if (isset($msg[$i])) {
                        $cmd[1] = str_replace('%' . $i, $msg[$i], $cmd[1]);
                    }
                }
            }
            $html = true;
            $res = file_get_contents($cmd[1]);
            $res = str_replace('<br />', "\n", (string) $res);
        }
        sendNewMessage($tgLog, $res, $from, false, $html);
    }
}
