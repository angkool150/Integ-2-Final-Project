<?php

declare(strict_types=1);

/**
 * Observer Interface for the Announcement Notification System.
 */
interface Observer
{
    /**
     * Handle an announcement notification update.
     *
     * @param array<string, mixed> $announcement
     */
    public function update(array $announcement): bool;

    public function getUserId(): int;
}
