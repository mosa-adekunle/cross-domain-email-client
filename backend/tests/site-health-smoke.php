<?php
require __DIR__.'/../vendor/autoload.php';
use App\Support\SiteHealth\SiteHealthRules as R;

$assert = static function (bool $ok, string $name): void { if (! $ok) throw new RuntimeException($name); };
$assert(R::classify(200, 500, 3000) === 'up', 'fast 200 is up');
$assert(R::classify(301, 500, 3000) === 'up', 'redirect is up');
$assert(R::classify(200, 3500, 3000) === 'slow', 'slow 200 is slow');
$assert(R::classify(503, 100, 3000) === 'down', '5xx is down');
$assert(R::classify(404, 100, 3000) === 'down', '4xx is down');
$assert(R::classify(null, 15000, 3000) === 'down', 'unreachable is down');

// One blip does not email; the second bad check does, once.
$s = ['bad_streak' => 0, 'alerted_status' => null];
$n = R::next($s, 'down', 2); $assert($n['email'] === null && $n['bad_streak'] === 1, 'first failure is quiet');
$n = R::next(['bad_streak' => 1, 'alerted_status' => null], 'down', 2); $assert($n['email'] === 'down', 'second failure alerts');
$n = R::next(['bad_streak' => 2, 'alerted_status' => 'down'], 'down', 2); $assert($n['email'] === null, 'still down is quiet');
$n = R::next(['bad_streak' => 3, 'alerted_status' => 'down'], 'slow', 2); $assert($n['email'] === null, 'down easing to slow is quiet');
$n = R::next(['bad_streak' => 3, 'alerted_status' => 'slow'], 'down', 2); $assert($n['email'] === 'down', 'slow getting worse alerts');
$n = R::next(['bad_streak' => 3, 'alerted_status' => 'down'], 'up', 2); $assert($n['email'] === 'recovered' && $n['bad_streak'] === 0, 'recovery emails');
$n = R::next(['bad_streak' => 1, 'alerted_status' => null], 'up', 2); $assert($n['email'] === null, 'unalerted blip recovers quietly');
$n = R::next($s, 'slow', 1); $assert($n['email'] === 'slow', 'alert_after=1 alerts immediately');
$assert(R::overall(['up', 'slow', 'up']) === 'slow' && R::overall(['up', 'down', 'slow']) === 'down' && R::overall([]) === null, 'overall is the worst');
$assert(R::shortError('cURL error 28: Operation timed out after 15001 milliseconds (see https://curl.haxx.se)') === 'cURL 28: Operation timed out after 15001 milliseconds', 'curl error shortened');
$assert(App\Mail\SiteHealthAlertMail::localTime("2026-12-08T20:10:42Z", "America/Edmonton") === "Dec 8, 2026 2:10:42 PM ABT (UTC-06:00)", "email time is Edmonton ABT");
echo "site health smoke tests passed\n";
