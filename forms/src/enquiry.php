<?php
declare(strict_types=1);

const SERVICES = [
    'general' => 'General enquiry',
    'microsoft-365-licensing-assessment' => 'Microsoft 365 licensing assessment',
    'business-email-setup-and-migration' => 'Business email setup and migration',
    'sharepoint-and-planner-workspace-setup' => 'SharePoint and Planner workspace setup',
    'microsoft-365-team-training' => 'Microsoft 365 team training',
    'ai-workflow-discovery-workshop' => 'AI workflow discovery workshop',
    'monthly-microsoft-365-support' => 'Monthly Microsoft 365 support quotation',
    'support' => 'Existing customer support'
];

function textField(array $input, string $key, int $limit, bool $required = true): string {
    $value = $input[$key] ?? '';
    if (!is_string($value) || strlen($value) > $limit || !preg_match('//u', $value)) {
        throw new InvalidArgumentException("Please check the {$key} field.");
    }
    $value = trim($value);
    if (($required && $value === '') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException("Please check the {$key} field.");
    }
    return $value;
}

function messagePayload(array $input): array {
    $topic = textField($input, 'topic', 90);
    if (!isset(SERVICES[$topic]) || ($input['consent'] ?? '') !== 'yes') {
        throw new InvalidArgumentException('Please choose a valid topic and confirm permission to respond.');
    }
    $name = textField($input, 'name', 120);
    $email = textField($input, 'email', 254);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
        throw new InvalidArgumentException('Please enter a valid email address.');
    }
    $company = textField($input, 'organisation', 180, false);
    $message = textField($input, 'message', 5000);
    $address = $topic === 'support' ? 'support@skunkworks.na' : 'info@skunkworks.na';
    return ['message' => [
        'subject' => 'Skunkworks Namibia | ' . SERVICES[$topic],
        'toRecipients' => [['emailAddress' => ['address' => $address]]],
        'replyTo' => [['emailAddress' => ['address' => $email]]],
        'body' => ['contentType' => 'Text', 'content' => implode("\n", [
            'Name: ' . $name, 'Business email: ' . $email, 'Organisation: ' . $company,
            'Topic: ' . SERVICES[$topic], 'Permission to contact: yes', 'Received (UTC): ' . gmdate('c'), '', $message
        ])]
    ], 'saveToSentItems' => true];
}

function responseJson(string $url, array $headers, ?array $payload, int $expected): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10]);
    if ($payload !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    }
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($body === false || $status !== $expected) {
        throw new RuntimeException('Mail service unavailable.');
    }
    return $body === '' ? [] : json_decode($body, true, 16, JSON_THROW_ON_ERROR);
}

function sendEnquiry(array $payload): void {
    $identity = getenv('IDENTITY_ENDPOINT');
    $secret = getenv('IDENTITY_HEADER');
    if (!$identity || !$secret) {
        throw new RuntimeException('Managed identity unavailable.');
    }
    $params = http_build_query(['api-version' => '2019-08-01', 'resource' => 'https://graph.microsoft.com']);
    $token = responseJson($identity . (str_contains($identity, '?') ? '&' : '?') . $params, ['X-IDENTITY-HEADER: ' . $secret], null, 200)['access_token'] ?? '';
    if ($token === '') {
        throw new RuntimeException('Managed identity token unavailable.');
    }
    responseJson('https://graph.microsoft.com/v1.0/users/info%40skunkworks.na/sendMail',
        ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], $payload, 202);
}

function withinLimit(string $ip): bool {
    $key = getenv('RATE_LIMIT_KEY');
    $path = getenv('RATE_LIMIT_DB');
    if (!$key || strlen($key) < 32 || !$path || !str_starts_with($path, '/')) {
        throw new RuntimeException('Rate limiter unavailable.');
    }
    $db = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout = 2000');
    $db->exec('CREATE TABLE IF NOT EXISTS attempts (bucket TEXT PRIMARY KEY, ends INTEGER NOT NULL, n INTEGER NOT NULL)');
    $window = intdiv(time(), 900);
    $bucket = hash_hmac('sha256', $window . '/' . $ip, $key);
    $db->prepare('DELETE FROM attempts WHERE ends <= ?')->execute([time()]);
    $query = $db->prepare('INSERT INTO attempts VALUES (?, ?, 1) ON CONFLICT(bucket) DO UPDATE SET n=n+1 RETURNING n');
    $query->execute([$bucket, ($window + 1) * 900]);
    return ((int) $query->fetchColumn()) <= 5;
}
