<?php
/**
 * Bricksum: one-time database setup, run as an init container before the web pod starts.
 *
 * On an empty database it loads Jorani's schema (legacy/sql/init/jorani.sql, shipped in this
 * image), then closes the two default logins the schema creates: the administrator `jorani`
 * gets the password from ADMIN_PASSWORD (and ADMIN_EMAIL when set), and the sample user `jdoe`
 * is deactivated. On a database that is already set up it does nothing.
 *
 * Environment: MYSQL_HOST, MYSQL_USER, MYSQL_PASSWORD, MYSQL_DATABASE, ADMIN_PASSWORD, ADMIN_EMAIL (optional).
 */
$env = static function (string $name, bool $required = true): string {
    $v = getenv($name);
    if ($v === false || $v === '') {
        if ($required) {
            fwrite(STDERR, "init: $name is not set\n");
            exit(1);
        }
        return '';
    }
    return $v;
};
$db = $env('MYSQL_DATABASE');
$dsn = 'mysql:host=' . $env('MYSQL_HOST') . ';dbname=' . $db . ';charset=utf8mb4';
$adminPassword = $env('ADMIN_PASSWORD');
$adminEmail = $env('ADMIN_EMAIL', false);

$pdo = null;
for ($i = 1; $i <= 60; $i++) {
    try {
        $pdo = new PDO($dsn, $env('MYSQL_USER'), $env('MYSQL_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $e) {
        echo "init: database not reachable yet ($i/60): " . $e->getMessage() . "\n";
        sleep(3);
    }
}
if ($pdo === null) {
    fwrite(STDERR, "init: gave up waiting for the database\n");
    exit(1);
}

$has = static fn(string $table): bool => (bool) $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetch();
if ($has('bricksum_init')) {
    echo "init: database already set up, nothing to do\n";
    exit(0);
}
if ($has('users')) {
    // The schema is there but our marker is not: an earlier run stopped half way.
    fwrite(STDERR, "init: partial setup found (users exists, bricksum_init does not). Drop database `$db`, create it again and restart.\n");
    exit(1);
}

echo "init: loading schema\n";
$stmt = $pdo->query(file_get_contents(__DIR__ . '/../../legacy/sql/init/jorani.sql'));
do {
    // Walk every statement's result so an error in any of them is raised.
} while ($stmt->nextRowset());
$stmt->closeCursor();
$pdo->exec('USE `' . str_replace('`', '', $db) . '`');

$hash = password_hash($adminPassword, PASSWORD_BCRYPT);
$pdo->prepare("UPDATE users SET password = ? WHERE login = 'jorani'")->execute([$hash]);
if ($adminEmail !== '') {
    $pdo->prepare("UPDATE users SET email = ? WHERE login = 'jorani'")->execute([$adminEmail]);
}
$pdo->exec("UPDATE users SET active = 0 WHERE login = 'jdoe'");
$pdo->exec('CREATE TABLE bricksum_init (done_at DATETIME NOT NULL)');
$pdo->exec('INSERT INTO bricksum_init VALUES (NOW())');
echo "init: done (administrator `jorani` has the configured password, `jdoe` is deactivated)\n";
