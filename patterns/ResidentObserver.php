<?php

declare(strict_types=1);

require_once __DIR__ . '/Observer.php';

/**
 * Concrete Observer representing a subscribed resident.
 * Persists an in-app notification to the notifications table when notified.
 */
class ResidentObserver implements Observer
{
    private int $userId;
    private string $fullName;
    private PDO $conn;

    public function __construct(int $userId, string $fullName, PDO $conn)
    {
        $this->userId = $userId;
        $this->fullName = $fullName;
        $this->conn = $conn;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    /**
     * @param array<string, mixed> $announcement
     */
    public function update(array $announcement): bool
    {
        $category = (string) ($announcement['announcement_type'] ?? 'Scheduled');
        $barangay = (string) ($announcement['barangay_name'] ?? 'your barangay');
        $title = (string) ($announcement['title'] ?? 'Power Interruption Advisory');

        if ($category === 'Emergency') {
            $message = sprintf(
                'EMERGENCY POWER INTERRUPTION ALERT: An emergency power interruption is affecting %s - %s. Please prepare accordingly.',
                $barangay,
                $title
            );
        } else {
            $message = sprintf(
                'POWER INTERRUPTION ALERT: A scheduled power interruption will affect %s - %s. Please prepare accordingly.',
                $barangay,
                $title
            );
        }

        if (mb_strlen($message) > 495) {
            $message = mb_substr($message, 0, 492) . '...';
        }

        $stmt = $this->conn->prepare(
            'INSERT INTO notifications (user_id, announcement_id, message, is_read)
             VALUES (:user_id, :announcement_id, :message, 0)'
        );

        return $stmt->execute([
            ':user_id' => $this->userId,
            ':announcement_id' => (int) $announcement['id'],
            ':message' => $message,
        ]);
    }
}
