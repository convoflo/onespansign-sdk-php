<?php

/**
 * Self-check for Client::shouldRetry: which failures are retried, and how many times.
 *
 * Run: php tests/retry-check.php [path/to/vendor/autoload.php]
 * The autoloader only needs Guzzle; the Client under test is always this checkout's.
 * Takes a few seconds: retries wait 1 s, then 2 s.
 */

use alexdemers\OneSpanSign\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

require $argv[1] ?? __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Client.php';

/**
 * Sends one call through a Client whose network answers with $queue, in order.
 * Returns how many attempts were made and whether the call ended in success.
 */
function attempts(string $method, array $queue): array
{
	$mock = new MockHandler($queue);
	$client = new Client('key', 'https://onespan.test', $mock);

	try {
		$client->sendRequest($method, 'packages');
		$ok = true;
	} catch (Throwable $e) {
		$ok = false;
	}

	return [count($queue) - $mock->count(), $ok];
}

function networkError(int $errno): ConnectException
{
	return new ConnectException('cURL error ' . $errno, new Request('GET', 'https://onespan.test'), null, ['errno' => $errno]);
}

$cases = [
	'GET 503 then 200 is retried' => [attempts('GET', [new Response(503), new Response(200)]), [2, true]],
	'GET 500 is retried twice, then fails' => [attempts('GET', [new Response(500), new Response(500), new Response(500), new Response(200)]), [3, false]],
	'GET connection refused is retried' => [attempts('GET', [networkError(CURLE_COULDNT_CONNECT), new Response(200)]), [2, true]],
	'GET timeout is not retried' => [attempts('GET', [networkError(CURLE_OPERATION_TIMEOUTED), new Response(200)]), [1, false]],
	'GET 404 is not retried' => [attempts('GET', [new Response(404), new Response(200)]), [1, false]],
	'PUT 524 is retried' => [attempts('PUT', [new Response(524), new Response(200)]), [2, true]],
	'POST 409 is retried' => [attempts('POST', [new Response(409), new Response(200)]), [2, true]],
	'POST 524 is not retried, it may have been processed' => [attempts('POST', [new Response(524), new Response(200)]), [1, false]],
	'POST 500 is not retried' => [attempts('POST', [new Response(500), new Response(200)]), [1, false]],
	'POST broken connection is not retried' => [attempts('POST', [networkError(CURLE_COULDNT_CONNECT), new Response(200)]), [1, false]],
];

$failed = 0;

foreach ($cases as $name => [$actual, $expected]) {
	$pass = $actual === $expected;
	$failed += $pass ? 0 : 1;
	printf("%s %s%s\n", $pass ? 'ok  ' : 'FAIL', $name, $pass ? '' : sprintf(' (attempts %d, success %s)', $actual[0], var_export($actual[1], true)));
}

exit($failed > 0 ? 1 : 0);
