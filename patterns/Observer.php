<?php // Open PHP script tag

declare(strict_types=1); // Enforce strict parameter and return type checking

/**
 * Observer Interface for the Announcement Notification System.
 * Defines the contract that every concrete observer (e.g., ResidentObserver) must follow.
 */
interface Observer // Declare the Observer interface (contract for all subscribers)
{
    /**
     * Handle an announcement notification update pushed by AnnouncementSubject.
     *
     * @param array<string, mixed> $announcement
     */
    public function update(array $announcement): bool; // Receive published announcement data and return true if notification succeeded

    public function getUserId(): int; // Return the unique user ID of this observer to prevent duplicate attachments
}
