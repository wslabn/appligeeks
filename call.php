<?php
declare(strict_types=1);

/**
 * "Call me" endpoint. The visitor enters their own number and Twilio calls them back.
 * Your phone number is never shown. Credentials come from config.php.
 *
 * Abuse protection (each call costs money):
 *  - same-origin check, honeypot field, minimum form-fill time
 *  - strict US number validation (10 digits, no premium or special area codes)
 *  - rate limits per visitor number, per IP, and a global daily cap
 */

use Twilio\Rest\Client;

const DEFAULT_LIMITS = [
    'per_number' => ['max' => 1,  'window' => 3600],    // one callback per number per hour
    'per_ip'     => ['max' => 3,  'window' => 3600],    // three per IP per hour
    'per_day'    => ['max' => 50, 'window' => 86400],   // all visitors combined
];
const MIN_FILL_SECONDS = 3;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, bool $ok, string $message): never
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_SLASHES);
    exit;
}

/** Normalize to +1XXXXXXXXXX or return null if it is not an acceptable US number. */
function normalize_us_number(string $input): ?string
{
    $digits = preg_replace('/\D+/', '', $input) ?? '';
    if (strlen($digits) === 11 && $digits[0] === '1') {
        $digits = substr($digits, 1);
    }
    if (!preg_match('/^[2-9]\d{2}[2-9]\d{6}$/', $digits)) {
        return null;                                   // wrong length or invalid NANP format
    }
    $area = substr($digits, 0, 3);
    $exchange = substr($digits, 3, 3);
    // Reject N11 codes (911, 411...) and premium or special-service area codes.
    if (substr($area, 1) === '11' || substr($exchange, 1) === '11') {
        return null;
    }
    if (in_array($area, ['900', '976', '700', '500', '600'], true)) {
        return null;
    }
    return '+1' . $digits;
}

/**
 * Atomically count a hit for $key. Returns false if the limit was already reached.
 * State lives in the system temp dir, one small JSON file per key.
 */
function rate_limit_hit(string $key, int $max, int $window): bool
{
    $file = sys_get_temp_dir() . '/appligeeks-call-' . hash('sha256', $key) . '.json';
    $fh = fopen($file, 'c+');
    if ($fh === false || !flock($fh, LOCK_EX)) {
        return false;                                  // fail closed
    }
    $now = time();
    $raw = stream_get_contents($fh);
    $hits = $raw !== '' && is_array($d = json_decode($raw, true)) ? $d : [];
    $hits = array_values(array_filter($hits, static fn($t) => is_int($t) && $t > $now - $window));
    $allowed = count($hits) < $max;
    if ($allowed) {
        $hits[] = $now;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($hits));
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $allowed;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'Method not allowed.');
}

// Same-origin check.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $parts = parse_url($origin);
    $originHost = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if ($originHost !== ($_SERVER['HTTP_HOST'] ?? '')) {
        respond(403, false, 'Request not allowed.');
    }
}

// Honeypot: bots fill hidden fields. Pretend success so they don't retry.
if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(200, true, 'Calling you now. Please answer your phone.');
}

// Timing check.
$loadedAt = (int)($_POST['ts'] ?? 0);
if ($loadedAt <= 0 || (time() - intdiv($loadedAt, 1000)) < MIN_FILL_SECONDS) {
    respond(400, false, 'Please wait a moment and try again.');
}

// Validate the number.
$number = normalize_us_number((string)($_POST['phone'] ?? ''));
if ($number === null) {
    respond(422, false, 'Please enter a valid 10-digit US phone number.');
}

// Load config and SDK.
$configFile = __DIR__ . '/config.php';
$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($configFile) || !is_file($autoload)) {
    error_log('call.php: missing config.php or vendor/autoload.php');
    respond(500, false, 'Sorry, we could not place the call right now. Please try again later.');
}
$config = require $configFile;
require $autoload;
$tw = $config['twilio'] ?? [];
$limits = array_replace_recursive(DEFAULT_LIMITS, $config['call_limits'] ?? []);

$haveKey = ($tw['api_key_sid'] ?? '') !== '' && ($tw['api_key_secret'] ?? '') !== '';
$haveToken = ($tw['auth_token'] ?? '') !== '';
if (($tw['account_sid'] ?? '') === '' || ($tw['from_number'] ?? '') === '' ||
    ($tw['call_twiml_url'] ?? '') === '' || (!$haveKey && !$haveToken)) {
    error_log('call.php: incomplete twilio settings in config.php');
    respond(500, false, 'Sorry, we could not place the call right now. Please try again later.');
}

// Rate limits. Counted before dialing so concurrent requests cannot slip past.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (!rate_limit_hit('num:' . $number, $limits['per_number']['max'], $limits['per_number']['window'])) {
    respond(429, false, 'We already called that number recently. Please try again in a while.');
}
if (!rate_limit_hit('ip:' . $ip, $limits['per_ip']['max'], $limits['per_ip']['window'])) {
    respond(429, false, 'Too many requests. Please try again later.');
}
if (!rate_limit_hit('day:' . date('Y-m-d'), $limits['per_day']['max'], $limits['per_day']['window'])) {
    error_log('call.php: daily call cap reached');
    respond(429, false, 'We are unable to take callback requests right now. Please try again later.');
}

try {
    $client = $haveKey
        ? new Client($tw['api_key_sid'], $tw['api_key_secret'], $tw['account_sid'])
        : new Client($tw['account_sid'], $tw['auth_token']);
    $client->calls->create($number, $tw['from_number'], ['url' => $tw['call_twiml_url']]);
} catch (\Throwable $e) {
    error_log('call.php twilio error: ' . $e->getMessage());
    respond(500, false, 'Sorry, we could not place the call right now. Please try again later.');
}

respond(200, true, 'Calling you now. Please answer your phone.');
