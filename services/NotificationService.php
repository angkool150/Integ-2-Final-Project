<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../patterns/AnnouncementSubject.php';
require_once __DIR__ . '/../patterns/ResidentObserver.php';

/**
 * Orchestrates the Observer Pattern when an announcement is published.
 * Only residents subscribed to the affected barangay receive notifications.
 */
class NotificationService
{
    private PDO $conn;

    public function __construct()
    {
        $this->conn = Database::getInstance()->getConnection();
    }

    /**
     * Look up residents subscribed to the affected barangay, attach them as observers,
     * and trigger the AnnouncementSubject to store their power interruption notifications.
     *
     * @param array<string, mixed> $announcement Must include id, barangay_id, barangay_name, title, announcement_type
     * @return int Total residents notified
     */
    public function notifySubscribedResidents(array $announcement): int
    {
        $stmt = $this->conn->prepare(
            "SELECT u.id, u.full_name
             FROM subscriptions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.barangay_id = :barangay_id AND u.role = 'resident'"
        );
        $stmt->execute([':barangay_id' => (int) $announcement['barangay_id']]);
        $residents = $stmt->fetchAll();

        if (!$residents) {
            return 0;
        }

        $subject = new AnnouncementSubject();
        foreach ($residents as $resident) {
            $subject->attach(new ResidentObserver(
                (int) $resident['id'],
                (string) $resident['full_name'],
                $this->conn
            ));
        }

        return $subject->publish($announcement);
    }
}
