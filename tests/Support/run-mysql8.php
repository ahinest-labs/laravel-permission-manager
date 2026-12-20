<?php

use Symfony\Component\Process\Process;

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('LPM_TEST_DATABASE') !== false) {
    throw new LogicException('MySQL 8 requires a disposable GitHub Actions service without a supplied database.');
}
$port = filter_var(getenv('LPM_TEST_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
$password = getenv('LPM_TEST_PASSWORD');
if ($port === false || $password === false || $password === '') {
    throw new LogicException('The MySQL service port and password are required.');
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$pdo = new PDO('mysql:host=127.0.0.1;port='.$port, 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server = $pdo->query('SELECT VERSION() AS version, @@version_comment AS edition, @@lower_case_table_names AS name_mode')->fetchObject();
echo $server->edition.' '.$server->version.' lower_case_table_names='.$server->name_mode.PHP_EOL;
if (! str_starts_with($server->edition, 'MySQL Community Server')
    || ! str_starts_with($server->version, '8.0.')
    || (string) $server->name_mode !== '0') {
    throw new LogicException('Expected MySQL Community Server 8.0 with lower_case_table_names=0.');
}
$serverUuid = $pdo->query('SELECT @@server_uuid')->fetchColumn();
$database = 'lpm_test_'.bin2hex(random_bytes(8));
$assertAbsent = static function (string $message) use ($pdo, $database): void {
    $lookup = $pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $lookup->execute([$database]);
    if ((string) $lookup->fetchColumn() !== '0') {
        throw new RuntimeException($message);
    }
};
$assertAbsent('The generated test database already exists.');

// Solo se entra en el bloque de limpieza si CREATE ha tenido éxito.
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $process = new Process([
        PHP_BINARY, 'vendor/bin/pest', '-c', 'phpunit.mariadb.xml', 'tests/Integration/MariaDbAuditAndMigrationTest.php',
        '--filter', 'test_inspector_|test_audit_and_authority_roll_back_together',
        '--fail-on-empty-test-suite', '--fail-on-skipped', '--fail-on-incomplete',
    ], dirname(__DIR__, 2), [
        'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        'LPM_TEST_HOST' => '127.0.0.1', 'LPM_TEST_PORT' => (string) $port,
        'LPM_TEST_USERNAME' => 'root', 'LPM_TEST_PASSWORD' => $password,
        'LPM_DISPOSABLE_DATABASE' => '1', 'LPM_TEST_DATABASE' => $database,
        'LPM_MYSQL8_SERVER_UUID' => $serverUuid,
    ], timeout: 300);
    $exit = $process->run(static function (string $type, string $buffer): void {
        echo $buffer;
    });
} finally {
    $pdo->exec('DROP DATABASE `'.$database.'`');
    $assertAbsent('The disposable MySQL database was not removed.');
    echo 'Disposable MySQL database removed.'.PHP_EOL;
}
exit($exit);
