<?php

declare(strict_types=1);

namespace nevue\craft\jobs;

use craft\helpers\Queue;
use craft\queue\BaseJob;
use nevue\craft\Plugin;

/**
 * Sends an event that Nevue did not take the first time.
 */
final class SendEvent extends BaseJob
{
    /** Seconds before each new try. Nevue takes events that are up to three days old. */
    public const WAIT = [60, 600, 3600, 6 * 3600, 24 * 3600];

    /** @var array<string, mixed> */
    public array $event = [];

    public int $try = 0;

    public function execute($queue): void
    {
        if (Plugin::getInstance()->sender->post($this->event)) {
            return;
        }

        $next = $this->try + 1;

        if (!isset(self::WAIT[$next])) {
            throw new \RuntimeException('Nevue could not be reached for more than a day.');
        }

        // A new job that waits. A job that fails and stays would hold up the other jobs of the site.
        Queue::push(new self(['event' => $this->event, 'try' => $next]), null, self::WAIT[$next]);
    }

    protected function defaultDescription(): string
    {
        return 'Sending an event to Nevue';
    }
}
