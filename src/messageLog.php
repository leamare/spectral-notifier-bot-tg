<?php

require_once __DIR__ . '/MessageLogger.php';

/** @var MessageLogger|null */
$GLOBALS['notifierMessageLogger'] = $GLOBALS['notifierMessageLogger'] ?? null;

/**
 * @param array<string, mixed> $config
 */
function initMessageLog(array $config): void
{
    $GLOBALS['notifierMessageLogger'] = MessageLogger::fromConfig($config);
}

function messageLogger(): ?MessageLogger
{
    $logger = $GLOBALS['notifierMessageLogger'] ?? null;
    return $logger instanceof MessageLogger ? $logger : null;
}

/**
 * Log a successful inbound notify (one row, multiple recipients).
 *
 * Expected $entry keys:
 * - body: string
 * - recipients: list of chat ids
 * - source: string|null
 * - groups: string[]|null
 * - silent: bool
 */
function messageLogCallback(array $entry): void
{
    $logger = messageLogger();
    if ($logger === null || !$logger->isReady()) {
        return;
    }
    $logger->logMessage($entry);
}

function messageLogProbe(string $sourceIp): void
{
    $logger = messageLogger();
    if ($logger === null || !$logger->isReady()) {
        return;
    }
    $logger->logProbe($sourceIp);
}
