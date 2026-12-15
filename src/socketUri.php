<?php

/**
 * ReactPHP SocketServer rejects bare numeric ports (EINVAL).
 * Normalize "17733" / 17733 to "127.0.0.1:17733"; leave host:port URIs unchanged.
 */
function socketListenUri($uri): string
{
    if ($uri === null || $uri === '') {
        throw new InvalidArgumentException('Empty listen URI');
    }
    $uri = (string) $uri;
    if (preg_match('/^\d+$/', $uri)) {
        return '127.0.0.1:' . $uri;
    }
    return $uri;
}
