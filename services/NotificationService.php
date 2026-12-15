<?php // Open PHP script tag
declare(strict_types=1); // Enforce strict type checking

require_once __DIR__ . '/../config/Database.php'; // Load Database Singleton class
require_once __DIR__ . '/../patterns/AnnouncementSubject.php'; // Load Observer Pattern Subject (publisher)
require_once __DIR__ . '/../patterns/ResidentObserver.php'; // Load Observer Pattern Concrete Observer (subscriber)

/**
 * Orchestrates the Observer Pattern when an announcement is published.
 * Only residents subscribed to the affected barangay receive notifications.
 */
class NotificationService // Service class connecting MySQL subscriptions with the Observer Pattern
{
    private PDO $conn; // Hold shared PDO database connection

    public function __construct() // Construct the notification service
    {
        $this->conn = Database::getInstance()->getConnection(); // Retrieve shared PDO instance via Singleton Pattern
    }

    /**
     * Look up residents subscribed to the affected barangay, attach them as observers,
     * and trigger the AnnouncementSubject to store their power interruption notifications.
     *
     * @param array<string, mixed> $announcement Must include id, barangay_id, barangay_name, title, announcement_type
     * @return int Total residents notified
     */
    public function notifySubscribedResidents(array $announcement): int // Notify all residents subscribed to the announcement's barangay
    {
        $stmt = $this->conn->prepare( // Prepare query to find residents subscribed ONLY to the affected barangay
            "SELECT u.id, u.full_name
             FROM subscriptions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.barangay_id = :barangay_id AND u.role = 'resident'" // Filter by barangay_id and resident role
        );
        $stmt->execute([':barangay_id' => (int) $announcement['barangay_id']]); // Bind affected barangay ID and run query
        $residents = $stmt->fetchAll(); // Fetch all matching subscribed resident rows

        if (!$residents) { // Check if zero residents are subscribed to this barangay
            return 0; // Exit early with 0 notifications sent
        }

        $subject = new AnnouncementSubject(); // Instantiate the Observer Pattern Subject (publisher)
        foreach ($residents as $resident) { // Loop through each subscribed resident
            $subject->attach(new ResidentObserver( // Create a Concrete Observer for this resident and attach it to Subject
                (int) $resident['id'], // Pass resident's user ID
                (string) $resident['full_name'], // Pass resident's full name
                $this->conn // Pass shared PDO connection (participates in the active transaction)
            ));
        }

        return $subject->publish($announcement); // Publish announcement to trigger notify() -> update() on all attached observers
    }
}
