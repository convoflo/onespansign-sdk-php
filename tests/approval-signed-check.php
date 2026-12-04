<?php

/**
 * Self-check for Approval::getSigned(): read from the package JSON, never sent back while null.
 *
 * Run: php tests/approval-signed-check.php [path/to/vendor/autoload.php]
 * The autoloader must load this checkout's src/ (the package itself, or a copy of it).
 */

use alexdemers\OneSpanSign\Client;
use alexdemers\OneSpanSign\Models\Package;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;

require $argv[1] ?? __DIR__ . '/../vendor/autoload.php';

$json = json_encode([
	'id' => 'package-1',
	'status' => 'SENT',
	'roles' => [],
	'documents' => [[
		'id' => 'document-1',
		'name' => 'Contract',
		'approvals' => [
			['id' => 'a1', 'role' => 'role-1', 'signed' => '2026-12-01T10:00:00Z', 'fields' => []],
			['id' => 'a2', 'role' => 'role-2', 'signed' => null, 'fields' => []],
		],
	]],
]);

$client = new Client('key', 'https://onespan.test', new MockHandler([new Response(200, [], $json)]));
$approvals = $client->getPackage(Package::createFromId('package-1'))->getDocuments()[0]->getApprovals();

$checks = [
	'a signed approval has its date' => $approvals[0]->getSigned() === '2026-12-01T10:00:00Z',
	'an unsigned approval has none' => $approvals[1]->getSigned() === null,
	'an unsigned approval is sent without it' => !array_key_exists('signed', $approvals[1]->jsonSerialize()),
];

foreach ($checks as $name => $pass) {
	printf("%s %s\n", $pass ? 'ok  ' : 'FAIL', $name);
}

exit(in_array(false, $checks, true) ? 1 : 0);
