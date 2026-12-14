<?php
declare(strict_types=1);

/**
 * Automated end-to-end verification suite for ABISO.
 * Run via CLI: C:\xampp\php\php.exe tests\verify.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../services/NotificationService.php';

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1/Integ-2-Final-Project', '/');
$passed = 0;

function check(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    $passed++;
    echo "PASS: {$label}\n";
}

class HttpClient
{
    private string $baseUrl;
    private array $cookies = [];
    public ?string $csrfToken = null;

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = $baseUrl;
    }

    public function request(string $method, string $path, ?array $jsonBody = null, bool $sendCsrf = true, bool $followRedirects = false): array
    {
        $ch = curl_init($this->baseUrl . '/' . ltrim($path, '/'));
        $headers = ['Accept: application/json'];
        if ($sendCsrf && $this->csrfToken && !in_array($method, ['GET', 'HEAD'], true)) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrfToken;
        }
        if ($jsonBody !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jsonBody));
        }
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) {
                $pairs[] = "{$k}={$v}";
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$respHeaders) {
                $respHeaders[] = trim($headerLine);
                return strlen($headerLine);
            },
        ]);

        $rawBody = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            throw new RuntimeException("HTTP error for {$method} {$path}: {$err}");
        }

        foreach ($respHeaders as $line) {
            if (stripos($line, 'Set-Cookie:') === 0) {
                $cookieStr = trim(substr($line, strlen('Set-Cookie:')));
                $firstPart = explode(';', $cookieStr, 2)[0];
                if (str_contains($firstPart, '=')) {
                    [$k, $v] = explode('=', $firstPart, 2);
                    $this->cookies[trim($k)] = trim($v);
                }
            }
        }

        $decoded = json_decode($rawBody, true);
        if (is_array($decoded) && !empty($decoded['csrf_token'])) {
            $this->csrfToken = (string) $decoded['csrf_token'];
        }

        return ['status' => $status, 'body' => $rawBody, 'json' => is_array($decoded) ? $decoded : null, 'headers' => $respHeaders];
    }
}

// ---------------------------------------------------------------------------
// 1. Singleton Pattern Check
// ---------------------------------------------------------------------------
$db1 = Database::getInstance();
$db2 = Database::getInstance();
check($db1 === $db2, 'Database::getInstance() returns identical singleton instance');
check($db1->getConnection() === $db2->getConnection(), 'Database::getConnection() returns shared PDO instance');

$ref = new ReflectionClass(Database::class);
check($ref->getConstructor()->isPrivate(), 'Database constructor is private');

// ---------------------------------------------------------------------------
// 2. HTTP Clients (Separate Resident & Admin sessions)
// ---------------------------------------------------------------------------
$resident = new HttpClient($baseUrl);
$admin = new HttpClient($baseUrl);

// Public GET endpoints
$r = $resident->request('GET', 'api/announcements/index.php');
check($r['status'] === 200 && ($r['json']['success'] ?? false) === true, 'GET /api/announcements/index.php returns 200 JSON');
$firstPublicAnn = $r['json']['data'][0] ?? null;
check(
    is_array($firstPublicAnn)
    && !array_key_exists('admin_id', $firstPublicAnn)
    && !array_key_exists('admin_name', $firstPublicAnn)
    && !array_key_exists('notified_count', $firstPublicAnn),
    'Public GET /api/announcements/index.php omits internal admin metadata'
);

$r = $resident->request('GET', 'api/barangays/index.php');
check($r['status'] === 200 && count($r['json']['data'] ?? []) === 26, 'GET /api/barangays/index.php returns all 26 Mati City barangays');

// ---------------------------------------------------------------------------
// 3. Registration + Role Escalation Defense
// ---------------------------------------------------------------------------
$testEmail = 'verify_' . time() . '@abiso.local';
$r = $resident->request('POST', 'api/auth/register.php', [
    'full_name' => 'Verification Resident',
    'email' => $testEmail,
    'password' => 'TestPass123!',
    'confirm_password' => 'TestPass123!',
    'role' => 'admin', // Must be ignored!
]);
check($r['status'] === 201 && ($r['json']['user']['role'] ?? '') === 'resident', 'POST /api/auth/register.php ignores client role and creates resident');
$testUserId = (int) $r['json']['user']['id'];

// CSRF enforcement on mutating request
$r = $resident->request('POST', 'api/subscriptions/index.php', ['barangay_id' => 26], false);
check($r['status'] === 403, 'Missing CSRF token is rejected with 403');

// Resident blocked from admin endpoints and role self-escalation
$r = $resident->request('POST', 'api/announcements/index.php', ['title' => 'Hack']);
check($r['status'] === 403, 'Resident blocked from publishing announcements (403)');

$r = $resident->request('GET', 'api/residents/index.php');
check($r['status'] === 403, 'Resident blocked from admin residents API (403)');

$r = $resident->request('PUT', 'api/auth/profile.php', ['full_name' => 'Hacker', 'email' => $testEmail, 'role' => 'admin']);
check($r['status'] === 403, 'Resident blocked from changing own role via profile API (403)');

$r = $resident->request('PUT', 'api/auth/profile.php', [
    'action' => 'password',
    'current_password' => 'TestPass123!',
    'new_password' => 'NewTestPass123!',
    'confirm_password' => '',
]);
check($r['status'] === 400, 'Empty confirm_password is rejected by password update API (400)');

$r = $resident->request('GET', 'logout.php', null, true, false);
$profileAfterGetLogout = $resident->request('GET', 'api/auth/profile.php');
check($r['status'] === 302 && $profileAfterGetLogout['status'] === 200, 'GET logout.php does not log out an authenticated session (CSRF protection)');

$r = $resident->request('GET', 'admin/dashboard.php', null, true, false);
check($r['status'] === 302, 'Resident redirected away from admin/dashboard.php');

// ---------------------------------------------------------------------------
// 4. Subscriptions CRUD + Duplicate Prevention
// ---------------------------------------------------------------------------
$r = $resident->request('POST', 'api/subscriptions/index.php', ['barangay_id' => 26]); // Barangay Tamisan
check($r['status'] === 201, 'Resident subscribes to Barangay Tamisan (201)');

$r = $resident->request('POST', 'api/subscriptions/index.php', ['barangay_id' => 26]);
check($r['status'] === 409, 'Duplicate barangay subscription prevented (409)');

// ---------------------------------------------------------------------------
// 5. DEMO 1: Admin publishes scheduled announcement -> Observer Pattern notifies ONLY subscribed resident
// ---------------------------------------------------------------------------
$r = $admin->request('POST', 'api/auth/login.php', [
    'email' => 'admin@abiso.local',
    'password' => 'Admin123!',
]);
check($r['status'] === 200 && ($r['json']['user']['role'] ?? '') === 'admin', 'Admin login succeeds (200)');

$juanBefore = (int) $db1->getConnection()->query('SELECT COUNT(*) FROM notifications WHERE user_id = 2')->fetchColumn();

$r = $admin->request('POST', 'api/announcements/index.php', [
    'barangay_id' => 26,
    'title' => 'Automated Test Scheduled Power Maintenance',
    'description' => 'Verifying Observer Pattern power alert delivery exclusively to Barangay Tamisan subscribers.',
    'announcement_type' => 'Scheduled',
    'start_datetime' => date('Y-m-d H:i:s', strtotime('+1 day')),
    'end_datetime' => date('Y-m-d H:i:s', strtotime('+1 day +4 hours')),
    'status' => 'Upcoming',
]);
check($r['status'] === 201 && (int) ($r['json']['notified_count'] ?? -1) === 1, 'Admin POST power announcement triggers Observer Pattern (notified_count = 1)');
$testAnnouncementId = (int) $r['json']['data']['id'];

$juanAfter = (int) $db1->getConnection()->query('SELECT COUNT(*) FROM notifications WHERE user_id = 2')->fetchColumn();
check($juanAfter === $juanBefore, 'Unsubscribed barangay resident (Juan in Barangay Central) NOT notified');

$r = $resident->request('GET', 'api/notifications/index.php');
check(
    $r['status'] === 200
    && (int) ($r['json']['unread_count'] ?? 0) === 1
    && str_starts_with((string) ($r['json']['data'][0]['message'] ?? ''), 'POWER INTERRUPTION ALERT:'),
    'Subscribed resident retrieves power alert notification via GET API (unread_count = 1)'
);
$notifId = (int) $r['json']['data'][0]['id'];

$r = $resident->request('PUT', 'api/notifications/index.php', ['id' => $notifId]);
check($r['status'] === 200 && (int) ($r['json']['unread_count'] ?? -1) === 0, 'Resident marks notification as read via PUT API (unread_count = 0)');

// ---------------------------------------------------------------------------
// 6. DEMO 2: Resident reports outage (Pending) -> Admin verifies -> Audit log -> Emergency advisory
// ---------------------------------------------------------------------------
$annCountBefore = (int) $db1->getConnection()->query('SELECT COUNT(*) FROM announcements')->fetchColumn();

$r = $resident->request('POST', 'api/reports/index.php', [
    'barangay_id' => 26,
    'location' => 'Purok 1, Tamisan National Highway',
    'observed_datetime' => date('Y-m-d H:i:s', strtotime('-30 minutes')),
    'description' => 'Sudden blackout across the whole street since 2 PM.',
]);
check($r['status'] === 201 && ($r['json']['data']['status'] ?? '') === 'Pending', 'Resident submits power outage report with Pending status');
$testReportId = (int) $r['json']['data']['id'];

$annCountAfter = (int) $db1->getConnection()->query('SELECT COUNT(*) FROM announcements')->fetchColumn();
check($annCountAfter === $annCountBefore, 'Power outage report does NOT auto-publish an announcement');

// Ownership check: resident cannot read another resident's report (#2 belongs to user 4)
$r = $resident->request('GET', 'api/reports/index.php?id=2');
check($r['status'] === 404, 'Resident cannot access another resident\'s power outage report (404)');

// Admin verifies report
$r = $admin->request('PUT', 'api/reports/index.php', [
    'id' => $testReportId,
    'status' => 'Verified',
    'remarks' => 'Confirmed by electric cooperative line technician.',
]);
check($r['status'] === 200 && ($r['json']['data']['status'] ?? '') === 'Verified', 'Admin verifies outage report via PUT API');

$r = $admin->request('GET', 'api/reports/index.php?id=' . $testReportId);
check(count($r['json']['data']['history'] ?? []) === 1, 'Report status transition recorded in report_status audit table');

// ---------------------------------------------------------------------------
// 7. DEMO 3: PUT/DELETE CRUD on Announcements, Barangays (with FK protection), Subscriptions
// ---------------------------------------------------------------------------
$r = $admin->request('GET', 'api/announcements/index.php');
$firstAdminAnn = $r['json']['data'][0] ?? null;
check(
    $r['status'] === 200
    && is_array($firstAdminAnn)
    && array_key_exists('admin_id', $firstAdminAnn)
    && array_key_exists('admin_name', $firstAdminAnn)
    && array_key_exists('notified_count', $firstAdminAnn),
    'Admin GET /api/announcements/index.php includes admin metadata'
);

$r = $admin->request('PUT', 'api/announcements/index.php', [
    'id' => $testAnnouncementId,
    'title' => 'Hi',
]);
check($r['status'] === 400 && !empty($r['json']['errors']['title']), 'Admin PUT announcement returns structured per-field errors on invalid input');

$r = $admin->request('PUT', 'api/announcements/index.php', [
    'id' => $testAnnouncementId,
    'status' => 'Resolved',
]);
check($r['status'] === 200 && ($r['json']['data']['status'] ?? '') === 'Resolved', 'Admin updates announcement status via PUT API');

$r = $admin->request('DELETE', 'api/announcements/index.php?id=' . $testAnnouncementId);
check($r['status'] === 200, 'Admin deletes announcement via DELETE API');

// Barangay POST -> PUT -> DELETE (allowed on unused) & 409 on referenced barangay #1
$r = $admin->request('POST', 'api/barangays/index.php', ['barangay_name' => 'Barangay Temp Test']);
check($r['status'] === 201, 'Admin creates barangay via POST API');
$tempBrgyId = (int) $r['json']['data']['id'];

$r = $admin->request('PUT', 'api/barangays/index.php', ['id' => $tempBrgyId, 'barangay_name' => 'Barangay Temp Renamed']);
check($r['status'] === 200, 'Admin updates barangay via PUT API');

$r = $admin->request('DELETE', 'api/barangays/index.php?id=' . $tempBrgyId);
check($r['status'] === 200, 'Admin deletes unused barangay via DELETE API');

$r = $admin->request('DELETE', 'api/barangays/index.php?id=5');
check($r['status'] === 409, 'Deleting barangay with linked records is prevented (409)');

// Resident unsubscribes via DELETE API
$r = $resident->request('DELETE', 'api/subscriptions/index.php');
check($r['status'] === 200, 'Resident removes barangay subscription via DELETE API');

// ---------------------------------------------------------------------------
// 8. Page Render Smoke Check (All Public, Admin & Resident Pages = HTTP 200, no PHP errors)
// ---------------------------------------------------------------------------
$guest = new HttpClient($baseUrl);
foreach (['index.php', 'login.php', 'register.php'] as $page) {
    $r = $guest->request('GET', $page);
    check($r['status'] === 200 && !preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']), "Public page renders cleanly: {$page}");
}

foreach ([
    'admin/dashboard.php', 'admin/announcements.php', 'admin/create-announcement.php',
    'admin/edit-announcement.php?id=1', 'admin/barangays.php', 'admin/residents.php',
    'admin/reports.php', 'admin/notifications.php', 'admin/profile.php',
] as $page) {
    $r = $admin->request('GET', $page);
    check($r['status'] === 200 && !preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']), "Admin page renders cleanly: {$page}");
}

foreach ([
    'resident/dashboard.php', 'resident/announcements.php', 'resident/announcement-details.php?id=1',
    'resident/notifications.php', 'resident/subscriptions.php', 'resident/report-outage.php',
    'resident/my-reports.php', 'resident/profile.php',
] as $page) {
    $r = $resident->request('GET', $page);
    check($r['status'] === 200 && !preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']), "Resident page renders cleanly: {$page}");
}

// Cleanup temporary verification resident (cascades its test report)
$r = $admin->request('DELETE', 'api/residents/index.php?id=' . $testUserId);
check($r['status'] === 200, 'Cleanup: Admin deletes temporary verification resident account');

// Stale session after account deletion must invalidate cleanly (no fatal/warning)
$r = $resident->request('GET', 'resident/profile.php', null, true, false);
check(
    $r['status'] === 302 && !preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']),
    'Deleted resident session redirects cleanly on resident/profile.php'
);
$r = $resident->request('GET', 'api/auth/profile.php');
check($r['status'] === 401, 'Deleted resident session is rejected with 401 on protected API');

// ---------------------------------------------------------------------------
// 9. Login Rate Limiter (5 failed tries -> 60s lockout)
// ---------------------------------------------------------------------------
$db1->getConnection()->exec("DELETE FROM login_attempts WHERE ip_address IN ('127.0.0.1', '::1')");

$rateLimitClient = new HttpClient($baseUrl);
for ($attempt = 1; $attempt <= 4; $attempt++) {
    $expectedRemaining = 5 - $attempt;
    $r = $rateLimitClient->request('POST', 'api/auth/login.php', [
        'email' => 'juan@abiso.local',
        'password' => 'WrongPassword!',
    ]);
    check(
        $r['status'] === 401 && (int) ($r['json']['remaining_attempts'] ?? -1) === $expectedRemaining,
        "Rate limiter attempt {$attempt} returns 401 with {$expectedRemaining} remaining"
    );
}

$r = $rateLimitClient->request('POST', 'api/auth/login.php', [
    'email' => 'juan@abiso.local',
    'password' => 'WrongPassword!',
]);
$retryAfter = (int) ($r['json']['retry_after'] ?? 0);
check(
    $r['status'] === 429 && $retryAfter >= 1 && $retryAfter <= 60,
    'Rate limiter 5th failed attempt triggers 429 lockout (60s)'
);

$r = $rateLimitClient->request('POST', 'api/auth/login.php', [
    'email' => 'juan@abiso.local',
    'password' => 'Resident123!',
]);
check($r['status'] === 429, 'Locked-out client blocked with 429 even with valid credentials');

$db1->getConnection()->exec("DELETE FROM login_attempts WHERE ip_address IN ('127.0.0.1', '::1')");

// ---------------------------------------------------------------------------
// 10. PHP Preference Cookie ("Remember my email")
// ---------------------------------------------------------------------------
$cookieClient = new HttpClient($baseUrl);
$r = $cookieClient->request('POST', 'api/auth/login.php', [
    'email' => 'juan@abiso.local',
    'password' => 'Resident123!',
    'remember_email' => true,
]);
$setCookieHeaders = array_values(array_filter(
    $r['headers'],
    static fn(string $h): bool => stripos($h, 'Set-Cookie: abiso_remember_email=') === 0
));
check(
    $r['status'] === 200 && count($setCookieHeaders) > 0 && str_contains($setCookieHeaders[0], 'juan%40abiso.local'),
    'Login with remember_email=true sets abiso_remember_email preference cookie'
);

$r = $cookieClient->request('POST', 'api/auth/logout.php', []);
check($r['status'] === 200, 'Logout succeeds while preserving preference cookie');

$r = $cookieClient->request('GET', 'login.php');
check(
    $r['status'] === 200
    && str_contains($r['body'], 'value="juan@abiso.local"')
    && preg_match('/id="remember_email"[^>]*checked/i', $r['body']) === 1,
    'GET login.php pre-fills remembered email and checks Remember my email from cookie'
);

$r = $cookieClient->request('POST', 'api/auth/login.php', [
    'email' => 'juan@abiso.local',
    'password' => 'Resident123!',
    'remember_email' => false,
]);
$clearCookieHeaders = array_values(array_filter(
    $r['headers'],
    static fn(string $h): bool => stripos($h, 'Set-Cookie: abiso_remember_email=deleted') === 0
));
check(
    $r['status'] === 200 && count($clearCookieHeaders) > 0,
    'Login with remember_email=false clears abiso_remember_email preference cookie'
);

echo "\nALL {$passed} CHECKS PASSED!\n";
