<?php

/**
 * Optional message log callback.
 *
 * Placeholder for future MySQL logging of notifier traffic.
 * Keep this a no-op until DB config is wired up.
 *
 * Expected $entry keys (convention for later):
 * - direction: 'in' | 'out'
 * - body: string
 * - recipient: mixed (outbound telegram chat id / username)
 * - silent: bool
 * - html: bool
 * - source: string|null (inbound socket peer alias/ip)
 * - groups: string[]|null (inbound tag list)
 */
function messageLogCallback(array $entry): void
{
    // no-op for now
}
