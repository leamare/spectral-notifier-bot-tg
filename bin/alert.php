<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

require dirname(__DIR__) . '/vendor/autoload.php';

use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\Connector;

$config = json_decode(file_get_contents(dirname(__DIR__) . '/config.json'), true);
// -d body="$fname" -d title="Ranked Fetched"

$argline = implode(' ', array_slice($argv, 1));

if (strpos($argline, '-d ') !== false) {
    $args = explode('-d ', $argline);
    $data = '';

    foreach ($args as $a) {
        if (empty($a)) {
            continue;
        }
        $arg = explode('=', $a, 2);
        $arg[1] = trim($arg[1] ?? '', ' "');
        if ($arg[0] === 'title') {
            $data = "\> _*" . addcslashes($arg[1], "_*[]()~`>#+-=|{}.!\\") . "*_\n" . $data;
        } elseif ($arg[0] === 'silent') {
            $data = $data . '>>!SILENT';
        } else {
            $data = $data . "\n" . addcslashes($arg[1], "_*[]()~`>#+-=|{}.!\\");
        }
    }
} else {
    $data = $argline;
}

$prefix = (string) ($config['message_prefix'] ?? '');
if ($prefix !== '') {
    $data = $prefix . $data;
}

$loop = Loop::get();
$connector = new Connector();

$connector->connect($config['server'])->then(
    function (ConnectionInterface $connection) use ($data) {
        $connection->write($data . "\n");
        $connection->end();
    },
    function (Exception $exception) {
        echo 'Exception ' . get_class($exception) . ' caught, message: ' . $exception->getMessage() . "\n";
    }
);

$loop->run();
