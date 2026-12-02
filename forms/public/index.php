<?php
declare(strict_types=1);
require __DIR__ . '/../src/enquiry.php';
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$enabled = getenv('LEADS_ENABLED') === '1';
$notice = '';
$done = false;
$fields = [];
$topic = is_string($_GET['topic'] ?? null) ? $_GET['topic'] : 'general';
if (!isset(SERVICES[$topic])) { $topic = 'general'; }
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!$enabled) {
    http_response_code(503);
} elseif (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
} else {
    session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start(['use_strict_mode' => 1]);
    $_SESSION['token'] ??= bin2hex(random_bytes(32));
    $done = $method === 'GET' && !empty($_SESSION['sent']);
    unset($_SESSION['sent']);
    if ($method === 'POST') {
        try {
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
                throw new InvalidArgumentException('Please shorten your message.');
            }
            if (!is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['token'], $_POST['token'])) {
                throw new InvalidArgumentException('Reload the form and try again.');
            }
            if (($_POST['website'] ?? '') !== '') {
                http_response_code(422);
                exit;
            }
            $payload = messagePayload($_POST);
            if (!withinLimit($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
                http_response_code(429);
                header('Retry-After: 900');
                $notice = 'Too many requests. Please try again in 15 minutes.';
            } else {
                sendEnquiry($payload);
                $_SESSION['token'] = bin2hex(random_bytes(32));
                $_SESSION['sent'] = true;
                header('Location: /', true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $notice = $e->getMessage();
        } catch (Throwable $e) {
            http_response_code(503);
            $notice = 'We could not confirm that your enquiry was sent. Please use the group contact link below.';
        }
        $fields = array_filter($_POST, 'is_string');
        $topic = $fields['topic'] ?? 'general';
    }
}
?><!doctype html>
<html lang="en-NA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Enquiries | Skunkworks Namibia</title><link rel="stylesheet" href="/form.css"></head><body><main>
<p>Skunkworks Namibia</p><h1>Enquiries and support</h1>
<?php if (!$enabled): ?><p>Our group team is handling enquiries while the Namibia mailbox is being set up.</p>
<?php elseif ($done): ?><p>Your enquiry was accepted for sending. Our team will use the email address you supplied to respond.</p>
<?php else: ?>
<?php if ($notice !== ''): ?><p role="alert"><?= h($notice) ?></p><?php endif; ?>
<form method="post" action="/">
<input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
<div hidden><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<label>What can we help with?<select name="topic"><?php foreach (SERVICES as $value => $label): ?><option value="<?= h($value) ?>"<?= $value === $topic ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<label>Your name<input required maxlength="120" name="name" autocomplete="name" value="<?= h($fields['name'] ?? '') ?>"></label>
<label>Business email<input type="email" required maxlength="254" name="email" autocomplete="email" value="<?= h($fields['email'] ?? '') ?>"></label>
<label>Organisation (optional)<input maxlength="180" name="organisation" autocomplete="organization" value="<?= h($fields['organisation'] ?? '') ?>"></label>
<label>How can we help?<textarea required maxlength="5000" rows="5" name="message"><?= h($fields['message'] ?? '') ?></textarea></label>
<p>We use your details to respond to this enquiry. Please leave passwords, identity documents and customer records out of your message.</p>
<label class="check"><input type="checkbox" required name="consent" value="yes"<?= ($fields['consent'] ?? '') === 'yes' ? ' checked' : '' ?>> I agree to be contacted about this enquiry.</label><button>Send enquiry</button></form>
<?php endif; ?><p><a href="https://skunkworks.africa/#contact">Contact Skunkworks Africa</a></p></main></body></html>
