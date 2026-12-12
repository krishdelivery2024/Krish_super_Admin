<?php
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../includes/crud.php';
require_once __DIR__ . '/../includes/variables.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../library/phpmailer/PHPMailer.php';
require_once __DIR__ . '/../library/phpmailer/SMTP.php';
require_once __DIR__ . '/../library/phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;

const CRASH_REPORT_RECIPIENT = 'krishdelivery2024@gmail.com';

/**
 * Reads POST payload from either application/json or form-encoded/multipart POST.
 */
function readCrashInput(): array
{
    $rawBody = file_get_contents('php://input');
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower($_SERVER['CONTENT_TYPE']) : '';
    if ($rawBody !== false && $rawBody !== '' && strpos($contentType, 'application/json') !== false) {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    if (!empty($_POST)) {
        return $_POST;
    }
    if ($rawBody !== false && $rawBody !== '') {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return [];
}

function cleanField(array $input, string $key, int $maxLen = 500, string $default = ''): string
{
    if (!isset($input[$key]) || $input[$key] === null) {
        return $default;
    }
    $val = trim((string) $input[$key]);
    if ($val === '') {
        return $default;
    }
    if (strlen($val) > $maxLen) {
        return substr($val, 0, $maxLen);
    }
    return $val;
}

function ensureCrashReportsTable(Database $db): bool
{
    $sql = "CREATE TABLE IF NOT EXISTS `app_crash_reports` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `crash_id` VARCHAR(100) NOT NULL,
        `app_name` VARCHAR(120) NOT NULL,
        `package_name` VARCHAR(160) DEFAULT NULL,
        `app_version` VARCHAR(64) DEFAULT NULL,
        `version_code` VARCHAR(32) DEFAULT NULL,
        `build_type` VARCHAR(32) DEFAULT NULL,
        `screen_name` VARCHAR(180) DEFAULT NULL,
        `breadcrumbs` TEXT DEFAULT NULL,
        `exception_type` VARCHAR(255) DEFAULT NULL,
        `exception_message` TEXT DEFAULT NULL,
        `stack_trace` MEDIUMTEXT NOT NULL,
        `thread_name` VARCHAR(120) DEFAULT NULL,
        `device_model` VARCHAR(160) DEFAULT NULL,
        `os_version` VARCHAR(80) DEFAULT NULL,
        `sdk_int` VARCHAR(16) DEFAULT NULL,
        `user_id` VARCHAR(64) DEFAULT NULL,
        `user_name` VARCHAR(160) DEFAULT NULL,
        `user_mobile` VARCHAR(32) DEFAULT NULL,
        `crashed_at` VARCHAR(64) DEFAULT NULL,
        `is_test` TINYINT(1) NOT NULL DEFAULT 0,
        `email_sent` TINYINT(1) NOT NULL DEFAULT 0,
        `email_error` TEXT DEFAULT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_crash_id` (`crash_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    return (bool) $db->sql($sql);
}

function buildCrashEmailHtml(array $data): string
{
    $h = static function (string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    $badgeBg = $data['is_test'] ? '#0277bd' : '#c62828';
    $badgeText = $data['is_test'] ? 'MANUAL TEST CRASH' : 'UNCAUGHT APP CRASH';
    $userSummary = trim($data['user_name'] . ' (ID: ' . ($data['user_id'] !== '' ? $data['user_id'] : 'Guest') . ($data['user_mobile'] !== '' ? ', ' . $data['user_mobile'] : '') . ')');

    $html = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:760px;margin:0 auto;color:#222;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;">';
    $html .= '<div style="background:' . $badgeBg . ';color:#fff;padding:16px 20px;">';
    $html .= '<div style="font-size:11px;letter-spacing:1px;text-transform:uppercase;opacity:0.9;">' . $badgeText . '</div>';
    $html .= '<h2 style="margin:4px 0 0;font-size:20px;">' . $h($data['app_name']) . ' &mdash; ' . $h($data['screen_name']) . '</h2>';
    $html .= '</div>';

    $html .= '<div style="padding:18px 20px;">';
    $html .= '<table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">';
    $rows = [
        'App Name' => $data['app_name'] . ' (' . $data['package_name'] . ')',
        'App Version' => $data['app_version'] . ($data['version_code'] !== '' ? ' (' . $data['version_code'] . ')' : '') . ($data['build_type'] !== '' ? ' [' . $data['build_type'] . ']' : ''),
        'Crashed Screen' => $data['screen_name'],
        'Exception' => $data['exception_type'] . ($data['exception_message'] !== '' ? ': ' . $data['exception_message'] : ''),
        'User' => $userSummary,
        'Device / OS' => $data['device_model'] . ' | ' . $data['os_version'] . ($data['sdk_int'] !== '' ? ' (API ' . $data['sdk_int'] . ')' : ''),
        'Thread' => $data['thread_name'],
        'Crashed At' => $data['crashed_at'],
        'Crash ID' => $data['crash_id'],
    ];
    foreach ($rows as $label => $value) {
        $html .= '<tr>'
            . '<td style="padding:7px 10px;border:1px solid #ececec;background:#fafafa;font-weight:bold;width:160px;vertical-align:top;">' . $h($label) . '</td>'
            . '<td style="padding:7px 10px;border:1px solid #ececec;word-break:break-word;">' . $h($value !== '' ? $value : '-') . '</td>'
            . '</tr>';
    }
    $html .= '</table>';

    if ($data['breadcrumbs'] !== '') {
        $html .= '<h3 style="margin:14px 0 6px;font-size:14px;color:#333;">Recent Screen Flow</h3>';
        $html .= '<pre style="background:#f7f7f9;border:1px solid #e1e1e8;border-radius:4px;padding:10px;font-size:12px;white-space:pre-wrap;word-break:break-word;">' . $h($data['breadcrumbs']) . '</pre>';
    }

    $html .= '<h3 style="margin:14px 0 6px;font-size:14px;color:#b71c1c;">Stack Trace</h3>';
    $html .= '<pre style="background:#1e1e1e;color:#f1f1f1;border-radius:4px;padding:12px;font-size:12px;line-height:1.45;overflow-x:auto;white-space:pre-wrap;word-break:break-word;">' . $h($data['stack_trace']) . '</pre>';
    $html .= '</div></div>';
    return $html;
}

function sendCrashEmail(array $systemConfigs, string $recipient, string $subject, string $htmlBody, string $plainBody, ?string &$errorOut = null): bool
{
    $smtpHost = isset($systemConfigs['smtp_host']) ? trim((string) $systemConfigs['smtp_host']) : '';
    $password = isset($systemConfigs['mail_password']) ? (string) $systemConfigs['mail_password'] : '';
    $smtpUser = isset($systemConfigs['smtp_username']) ? trim((string) $systemConfigs['smtp_username']) : '';
    $fromMail = isset($systemConfigs['from_mail']) ? trim((string) $systemConfigs['from_mail']) : '';
    $replyTo = isset($systemConfigs['reply_to']) ? trim((string) $systemConfigs['reply_to']) : '';
    $appName = !empty($systemConfigs['app_name']) ? (string) $systemConfigs['app_name'] : 'Krish Delivery';
    $smtpSecure = isset($systemConfigs['smtp_secure']) ? strtolower(trim((string) $systemConfigs['smtp_secure'])) : 'tls';
    $smtpPort = !empty($systemConfigs['smtp_port']) ? (int) $systemConfigs['smtp_port'] : 587;

    if ($smtpHost === '' || $password === '') {
        $errorOut = 'SMTP host or password is not configured in settings';
        return false;
    }

    $candidates = [];
    if ($smtpUser !== '') {
        $candidates[] = $smtpUser;
    }
    if ($fromMail !== '' && !in_array($fromMail, $candidates, true)) {
        $candidates[] = $fromMail;
    }
    if (empty($candidates)) {
        $errorOut = 'No SMTP username or from_mail configured in settings';
        return false;
    }

    $lastError = '';
    $prevSocketTimeout = ini_get('default_socket_timeout');
    @ini_set('default_socket_timeout', '10');
    try {
        foreach ($candidates as $authUser) {
            $mail = new PHPMailer(true);
            try {
                $mail->CharSet = 'UTF-8';
                $mail->Timeout = 10;
                $mail->isSMTP();
                $mail->Host = $smtpHost;
                $mail->SMTPAuth = true;
                $mail->Username = $authUser;
                $mail->Password = $password;
                if ($smtpSecure === 'ssl') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($smtpSecure === 'tls') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                }
                $mail->Port = $smtpPort;

                $senderEmail = $fromMail !== '' ? $fromMail : $authUser;
                $mail->setFrom($authUser, $appName . ' Crash Reporter');
                if ($replyTo !== '') {
                    $mail->addReplyTo($replyTo, $appName);
                } elseif ($senderEmail !== $authUser) {
                    $mail->addReplyTo($senderEmail, $appName);
                }
                $mail->addAddress($recipient);

                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = $htmlBody;
                $mail->AltBody = $plainBody;

                $mail->send();
                $errorOut = null;
                return true;
            } catch (\Throwable $e) {
                $lastError = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
            }
        }
    } finally {
        if ($prevSocketTimeout !== false) {
            @ini_set('default_socket_timeout', (string) $prevSocketTimeout);
        }
    }

    if (PHP_OS_FAMILY !== 'Windows' && function_exists('mail')) {
        $fromHeader = $fromMail !== '' ? $fromMail : ($smtpUser !== '' ? $smtpUser : 'noreply@krishdelivery.com');
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-type: text/html; charset=UTF-8\r\n"
            . "From: " . $appName . " Crash Reporter <" . $fromHeader . ">\r\n";
        if (@mail($recipient, $subject, $htmlBody, $headers)) {
            $errorOut = null;
            return true;
        }
    }

    $errorOut = $lastError;
    return false;
}

$input = readCrashInput();
$accessKeyInput = cleanField($input, 'accesskey', 64);

if ($accessKeyInput !== $access_key) {
    http_response_code(403);
    echo json_encode(['error' => true, 'message' => 'Invalid accesskey']);
    exit;
}

$crashId = cleanField($input, 'crash_id', 100);
if ($crashId === '') {
    $crashId = 'crash_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(4));
}

$data = [
    'crash_id'          => $crashId,
    'app_name'          => cleanField($input, 'app_name', 120, 'Krish App'),
    'package_name'      => cleanField($input, 'package_name', 160),
    'app_version'       => cleanField($input, 'app_version', 64),
    'version_code'      => cleanField($input, 'version_code', 32),
    'build_type'        => cleanField($input, 'build_type', 32),
    'screen_name'       => cleanField($input, 'screen_name', 180, 'UnknownScreen'),
    'breadcrumbs'       => cleanField($input, 'breadcrumbs', 4000),
    'exception_type'    => cleanField($input, 'exception_type', 255, 'Throwable'),
    'exception_message' => cleanField($input, 'exception_message', 2000),
    'stack_trace'       => cleanField($input, 'stack_trace', 65535),
    'thread_name'       => cleanField($input, 'thread_name', 120, 'main'),
    'device_model'      => cleanField($input, 'device_model', 160, 'Unknown'),
    'os_version'        => cleanField($input, 'os_version', 80, 'Unknown'),
    'sdk_int'           => cleanField($input, 'sdk_int', 16),
    'user_id'           => cleanField($input, 'user_id', 64),
    'user_name'         => cleanField($input, 'user_name', 160),
    'user_mobile'       => cleanField($input, 'user_mobile', 32),
    'crashed_at'        => cleanField($input, 'crashed_at', 64, gmdate('Y-m-d H:i:s \U\T\C')),
    'is_test'           => !empty($input['is_test']) && $input['is_test'] !== '0' && $input['is_test'] !== 'false',
];

if ($data['stack_trace'] === '' && $data['exception_message'] === '') {
    http_response_code(400);
    echo json_encode(['error' => true, 'message' => 'stack_trace or exception_message is required']);
    exit;
}

$db = new Database();
$dbConnected = $db->connect();
$systemConfigs = [];

if ($dbConnected) {
    ensureCrashReportsTable($db);

    $escCrashId = $db->escapeString($data['crash_id']);
    $db->sql("SELECT id, email_sent FROM `app_crash_reports` WHERE `crash_id` = '$escCrashId' LIMIT 1");
    $existing = $db->getResult();
    if (!empty($existing) && (int) $existing[0]['email_sent'] === 1) {
        echo json_encode([
            'error'      => false,
            'duplicate'  => true,
            'email_sent' => true,
            'crash_id'   => $data['crash_id'],
            'message'    => 'Crash report already recorded',
        ]);
        exit;
    }

    $fn = new functions();
    $cfg = $fn->get_system_configs();
    if (is_array($cfg)) {
        $systemConfigs = $cfg;
    }
}

$prefix = $data['is_test'] ? '[TEST CRASH]' : '[CRASH]';
$shortException = $data['exception_type'];
if (($pos = strrpos($shortException, '.')) !== false) {
    $shortException = substr($shortException, $pos + 1);
}
$subject = sprintf(
    '%s %s%s - %s (%s)',
    $prefix,
    $data['app_name'],
    $data['app_version'] !== '' ? ' v' . $data['app_version'] : '',
    $data['screen_name'],
    $shortException
);

$htmlBody = buildCrashEmailHtml($data);
$plainBody = implode("\n", [
    $subject,
    'App: ' . $data['app_name'] . ' (' . $data['package_name'] . ') ' . $data['app_version'],
    'Screen: ' . $data['screen_name'],
    'User: ' . $data['user_name'] . ' | ID: ' . $data['user_id'] . ' | Mobile: ' . $data['user_mobile'],
    'Device: ' . $data['device_model'] . ' | ' . $data['os_version'],
    'Thread: ' . $data['thread_name'],
    'Time: ' . $data['crashed_at'],
    'Crash ID: ' . $data['crash_id'],
    'Exception: ' . $data['exception_type'] . ': ' . $data['exception_message'],
    $data['breadcrumbs'] !== '' ? "\nRecent Screens:\n" . $data['breadcrumbs'] : '',
    "\nStack Trace:\n" . $data['stack_trace'],
]);

$emailError = null;
$emailSent = sendCrashEmail($systemConfigs, CRASH_REPORT_RECIPIENT, $subject, $htmlBody, $plainBody, $emailError);

if ($dbConnected) {
    $vals = [
        'crash_id'          => $db->escapeString($data['crash_id']),
        'app_name'          => $db->escapeString($data['app_name']),
        'package_name'      => $db->escapeString($data['package_name']),
        'app_version'       => $db->escapeString($data['app_version']),
        'version_code'      => $db->escapeString($data['version_code']),
        'build_type'        => $db->escapeString($data['build_type']),
        'screen_name'       => $db->escapeString($data['screen_name']),
        'breadcrumbs'       => $db->escapeString($data['breadcrumbs']),
        'exception_type'    => $db->escapeString($data['exception_type']),
        'exception_message' => $db->escapeString($data['exception_message']),
        'stack_trace'       => $db->escapeString($data['stack_trace']),
        'thread_name'       => $db->escapeString($data['thread_name']),
        'device_model'      => $db->escapeString($data['device_model']),
        'os_version'        => $db->escapeString($data['os_version']),
        'sdk_int'           => $db->escapeString($data['sdk_int']),
        'user_id'           => $db->escapeString($data['user_id']),
        'user_name'         => $db->escapeString($data['user_name']),
        'user_mobile'       => $db->escapeString($data['user_mobile']),
        'crashed_at'        => $db->escapeString($data['crashed_at']),
        'is_test'           => $data['is_test'] ? 1 : 0,
        'email_sent'        => $emailSent ? 1 : 0,
        'email_error'       => $emailError !== null ? $db->escapeString($emailError) : '',
    ];
    $upsertSql = "INSERT INTO `app_crash_reports` ("
        . implode(', ', array_map(static fn ($k) => "`$k`", array_keys($vals)))
        . ") VALUES ("
        . implode(', ', array_map(static fn ($v) => is_int($v) ? (string) $v : "'$v'", array_values($vals)))
        . ") ON DUPLICATE KEY UPDATE "
        . "`email_sent` = VALUES(`email_sent`), `email_error` = VALUES(`email_error`)";
    $db->sql($upsertSql);
}

$logEntry = json_encode([
    'logged_at'  => date('c'),
    'crash_id'   => $data['crash_id'],
    'app_name'   => $data['app_name'],
    'screen'     => $data['screen_name'],
    'exception'  => $data['exception_type'] . ': ' . $data['exception_message'],
    'recipient'  => CRASH_REPORT_RECIPIENT,
    'email_sent' => $emailSent,
    'email_error'=> $emailError,
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
@file_put_contents(__DIR__ . '/crash_reports.log', $logEntry, FILE_APPEND | LOCK_EX);

echo json_encode([
    'error'       => !$emailSent,
    'email_sent'  => $emailSent,
    'crash_id'    => $data['crash_id'],
    'recipient'   => CRASH_REPORT_RECIPIENT,
    'message'     => $emailSent ? 'Crash report emailed successfully' : ('Crash report saved; email failed: ' . $emailError),
]);
