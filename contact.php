<?php
declare(strict_types=1);

/**
 * Contact form endpoint. Accepts a POST from the site, returns JSON.
 * Secrets come from config.php (ignored by git, blocked by .htaccess).
 */

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

const RATE_LIMIT_MAX = 5;        // messages per window, per IP
const RATE_LIMIT_WINDOW = 3600;  // seconds
const MIN_FILL_SECONDS = 3;      // forms submitted faster than this are bots
const MAX_MESSAGE_LEN = 5000;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, bool $ok, string $message): never
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_SLASHES);
    exit;
}

function clean(string $value): string
{
    // Strip control characters (blocks header injection), then trim.
    return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'Method not allowed.');
}

// Same-origin check: if the browser sent an Origin, it must match our host.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $parts = parse_url($origin);
    $originHost = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if ($originHost !== ($_SERVER['HTTP_HOST'] ?? '')) {
        respond(403, false, 'Request not allowed.');
    }
}

// Honeypot: real visitors never fill the hidden "website" field.
// Pretend success so bots don't retry.
if (clean((string)($_POST['website'] ?? '')) !== '') {
    respond(200, true, 'Thanks, your message was sent.');
}

// Timing check: the page records when it loaded.
$loadedAt = (int)($_POST['ts'] ?? 0);
if ($loadedAt <= 0 || (time() - intdiv($loadedAt, 1000)) < MIN_FILL_SECONDS) {
    respond(400, false, 'Please wait a moment and try again.');
}

// Validate input.
$name = clean((string)($_POST['name'] ?? ''));
$email = clean((string)($_POST['email'] ?? ''));
$message = str_replace("\r\n", "\n", trim((string)($_POST['message'] ?? '')));

if ($name === '' || mb_strlen($name) > 100) {
    respond(422, false, 'Please enter your name.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    respond(422, false, 'Please enter a valid email address.');
}
if ($message === '' || mb_strlen($message) > MAX_MESSAGE_LEN) {
    respond(422, false, 'Please enter a message (up to ' . MAX_MESSAGE_LEN . ' characters).');
}

// Rate limit per IP, stored in the system temp dir.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateFile = sys_get_temp_dir() . '/appligeeks-rl-' . hash('sha256', $ip) . '.json';
$now = time();
$hits = [];
if (is_file($rateFile)) {
    $decoded = json_decode((string)file_get_contents($rateFile), true);
    if (is_array($decoded)) {
        $hits = array_values(array_filter($decoded, static fn($t) => is_int($t) && $t > $now - RATE_LIMIT_WINDOW));
    }
}
if (count($hits) >= RATE_LIMIT_MAX) {
    respond(429, false, 'Too many messages. Please try again later or email us directly.');
}

// Load config and mailer. Log details server-side, show visitors a generic error.
$configFile = __DIR__ . '/config.php';
$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($configFile) || !is_file($autoload)) {
    error_log('contact.php: missing config.php or vendor/autoload.php');
    respond(500, false, 'Sorry, we could not send your message. Please email us directly.');
}
$config = require $configFile;
require $autoload;
$smtp = $config['smtp'];

try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $smtp['host'];
    $mail->Port = (int)$smtp['port'];
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Username = $smtp['user'];
    $mail->Password = $smtp['password'];
    $mail->CharSet = 'UTF-8';

    $mail->setFrom($smtp['from'], $smtp['from_name']);
    $mail->addAddress($smtp['to']);
    $mail->addReplyTo($email, $name);

    $mail->isHTML(true);
    $mail->Subject = 'Website inquiry from ' . $name;
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $safeMsg = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    $mail->Body = "<p><strong>Name:</strong> {$safeName}<br><strong>Email:</strong> {$safeEmail}</p><p>{$safeMsg}</p>";
    $mail->AltBody = "Name: {$name}\nEmail: {$email}\n\n{$message}";

    $mail->send();
} catch (MailException $e) {
    error_log('contact.php mail error: ' . $e->getMessage());
    respond(500, false, 'Sorry, we could not send your message. Please email us directly.');
}

$hits[] = $now;
file_put_contents($rateFile, json_encode($hits), LOCK_EX);

respond(200, true, 'Thanks, your message was sent. We will be in touch soon.');
