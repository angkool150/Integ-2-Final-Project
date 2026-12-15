<?php // Open PHP script tag

declare(strict_types=1); // Enforce strict type checking

require_once __DIR__ . '/Observer.php'; // Load the Observer interface contract

/**
 * Subject (Publisher) in the Observer Pattern.
 * Maintains subscribed resident observers and notifies them when an announcement is published.
 */
class AnnouncementSubject // Define the Subject class that broadcasts announcements to observers
{
    /** @var array<int, Observer> */
    private array $observers = []; // Store attached Observer objects indexed by user ID (prevents duplicates)

    /** @var array<string, mixed> */
    private array $announcement = []; // Hold the current published announcement payload

    public function attach(Observer $observer): void // Register a new observer (subscriber) to this subject
    {
        $this->observers[$observer->getUserId()] = $observer; // Save observer using its user ID as the unique array key
    }

    public function detach(Observer $observer): void // Unregister an existing observer from this subject
    {
        unset($this->observers[$observer->getUserId()]); // Remove the observer entry matching its user ID
    }

    /**
     * Publish an announcement and notify all attached observers.
     *
     * @param array<string, mixed> $announcement
     * @return int Number of observers successfully notified
     */
    public function publish(array $announcement): int // Trigger a new announcement event on the subject
    {
        $this->announcement = $announcement; // Store the announcement details as the subject's latest state
        return $this->notify(); // Broadcast the update to all attached observers and return the notified count
    }

    public function notify(): int // Loop through every registered observer and push the announcement
    {
        $notifiedCount = 0; // Initialize counter for successfully notified residents
        foreach ($this->observers as $observer) { // Iterate over each attached Observer instance
            if ($observer->update($this->announcement)) { // Call the observer's update() method with the announcement data
                $notifiedCount++; // Increment counter when the observer confirms notification was saved
            }
        }
        return $notifiedCount; // Return total number of observers notified
    }

    public function getObserverCount(): int // Helper to check how many observers are currently attached
    {
        return count($this->observers); // Return total count of registered observers in the list
    }
}
