<?php
declare(strict_types=1);
require __DIR__ . '/../src/enquiry.php';
function check(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$example = ['topic'=>'general','email'=>'test@example.org','name'=>'Test User','organisation'=>'Example','message'=>'Quote request','consent'=>'yes'];
foreach (SERVICES as $topic => $_) {
    $p = messagePayload(array_replace($example, ['topic'=>$topic,'to'=>'other@example.org']))['message'];
    check($p['toRecipients'][0]['emailAddress']['address'] === ($topic === 'support' ? 'support@skunkworks.na' : 'info@skunkworks.na'), 'Recipient routing failed');
}
foreach ([['consent'=>''], ['topic'=>'anything'], ['email'=>"x@example.org\r\nBcc: x@y.test"], ['message'=>[]], ['name'=>'']] as $bad) {
    try { messagePayload(array_replace($example, $bad)); }
    catch (InvalidArgumentException $expected) { continue; }
    throw new RuntimeException('Invalid submission accepted');
}
if (extension_loaded('pdo_sqlite')) {
    $file = tempnam(sys_get_temp_dir(), 'swna');
    putenv('RATE_LIMIT_DB=' . $file);
    putenv('RATE_LIMIT_KEY=' . str_repeat('x', 32));
    for ($i=0; $i<5; $i++) { check(withinLimit('192.0.2.5'), 'Rate limit fired early'); }
    check(!withinLimit('192.0.2.5'), 'Rate limit failed');
    unlink($file);
}
echo "Synthetic routing, consent and validation checks passed.\n";
