<?php

declare(strict_types=1);

require_once __DIR__ . '/Observer.php';

/**
 * Subject in the Observer Pattern.
 * Maintains subscribed resident observers and notifies them when an announcement is published.
 */
class AnnouncementSubject
{
    /** @var array<int, Observer> */
    private array $observers = [];

    /** @var array<string, mixed> */
    private array $announcement = [];

    public function attach(Observer $observer): void
    {
        $this->observers[$observer->getUserId()] = $observer;
    }

    public function detach(Observer $observer): void
    {
        unset($this->observers[$observer->getUserId()]);
    }

    /**
     * Publish an announcement and notify all attached observers.
     *
     * @param array<string, mixed> $announcement
     * @return int Number of observers successfully notified
     */
    public function publish(array $announcement): int
    {
        $this->announcement = $announcement;
        return $this->notify();
    }

    public function notify(): int
    {
        $notifiedCount = 0;
        foreach ($this->observers as $observer) {
            if ($observer->update($this->announcement)) {
                $notifiedCount++;
            }
        }
        return $notifiedCount;
    }

    public function getObserverCount(): int
    {
        return count($this->observers);
    }
}
