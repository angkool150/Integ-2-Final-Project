<?php // Open PHP script tag

declare(strict_types=1); // Enforce strict type checking

require_once __DIR__ . '/Observer.php'; // Load the Observer interface so this class can implement it

/**
 * Concrete Observer representing a single subscribed resident.
 * Persists an in-app notification to the MySQL notifications table when notified by AnnouncementSubject.
 */
class ResidentObserver implements Observer // Define Concrete Observer implementing the Observer contract
{
    private int $userId; // Store the subscribed resident's user ID
    private string $fullName; // Store the subscribed resident's full name
    private PDO $conn; // Store the shared PDO connection from the Database Singleton

    public function __construct(int $userId, string $fullName, PDO $conn) // Initialize observer with resident data and DB connection
    {
        $this->userId = $userId; // Assign resident user ID
        $this->fullName = $fullName; // Assign resident full name
        $this->conn = $conn; // Assign shared PDO database connection
    }

    public function getUserId(): int // Implement Observer::getUserId()
    {
        return $this->userId; // Return this resident's unique user ID
    }

    public function getFullName(): string // Getter for the resident's full name
    {
        return $this->fullName; // Return stored full name
    }

    /**
     * Called automatically by AnnouncementSubject::notify() when an announcement is published.
     *
     * @param array<string, mixed> $announcement
     */
    public function update(array $announcement): bool // Implement Observer::update() to handle incoming announcement
    {
        $category = (string) ($announcement['announcement_type'] ?? 'Scheduled'); // Read category ('Scheduled' or 'Emergency')
        $barangay = (string) ($announcement['barangay_name'] ?? 'your barangay'); // Read affected barangay name
        $title = (string) ($announcement['title'] ?? 'Power Interruption Advisory'); // Read announcement title

        if ($category === 'Emergency') { // Check if the published advisory is an emergency outage
            $message = sprintf( // Format high-priority emergency alert text
                'EMERGENCY POWER INTERRUPTION ALERT: An emergency power interruption is affecting %s - %s. Please prepare accordingly.',
                $barangay, // Inject affected barangay name
                $title // Inject announcement title
            );
        } else { // Otherwise treat it as a scheduled maintenance interruption
            $message = sprintf( // Format standard scheduled power interruption alert text
                'POWER INTERRUPTION ALERT: A scheduled power interruption will affect %s - %s. Please prepare accordingly.',
                $barangay, // Inject affected barangay name
                $title // Inject announcement title
            );
        }

        if (mb_strlen($message) > 495) { // Guard against exceeding the VARCHAR(500) column limit
            $message = mb_substr($message, 0, 492) . '...'; // Safely truncate long messages with an ellipsis
        }

        $stmt = $this->conn->prepare( // Prepare parameterized SQL insert to prevent SQL injection
            'INSERT INTO notifications (user_id, announcement_id, message, is_read)
             VALUES (:user_id, :announcement_id, :message, 0)' // Insert unread (is_read = 0) notification record
        );

        return $stmt->execute([ // Execute prepared insert and return true on success
            ':user_id' => $this->userId, // Bind this subscribed resident's user ID
            ':announcement_id' => (int) $announcement['id'], // Bind the newly created announcement ID
            ':message' => $message, // Bind the formatted power alert message
        ]);
    }
}
