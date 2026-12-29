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

// bricksum: tables added after the first setup, created on every start when missing (idempotent).
$migrate = static function () use ($pdo): void {
    // Carry-over (이월) and next-year-leave-early (차년도 선사용) requests: models/Bxbalance_model.php.
    $pdo->exec("CREATE TABLE IF NOT EXISTS bx_balance_requests (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        employee INT NOT NULL,
        kind VARCHAR(16) NOT NULL,
        days DECIMAL(5,2) NOT NULL,
        startdate DATE NULL,
        enddate DATE NULL,
        reason VARCHAR(500) NOT NULL DEFAULT '',
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL,
        decided_at DATETIME NULL,
        decided_by INT NULL,
        deduct_from DATE NULL,
        notified TINYINT NOT NULL DEFAULT 0,
        decision_notified TINYINT NOT NULL DEFAULT 0,
        KEY bx_balance_status (status),
        KEY bx_balance_employee (employee)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Electronic signatures on those requests (2026-12-28): the document as signed, and each signature as
    // a PNG data URL with its time and address. Added one column at a time so an older table catches up.
    $columns = [
        'document' => "TEXT NULL",
        'employee_signature' => "MEDIUMTEXT NULL",
        'employee_signed_at' => "DATETIME NULL",
        'employee_signed_ip' => "VARCHAR(45) NULL",
        'approver_signature' => "MEDIUMTEXT NULL",
        'approver_signed_at' => "DATETIME NULL",
        'approver_signed_ip' => "VARCHAR(45) NULL",
        // Tamper-evident seals and the settlement consent's fixed amount (2026-12-28, after the legal review).
        'employee_hash' => "CHAR(64) NULL",
        'approver_hash' => "CHAR(64) NULL",
        'daily_wage' => "INT NULL",
        'amount' => "INT NULL",
        'pay_target' => "VARCHAR(100) NULL",
        'resign_date' => "DATE NULL",
        // A form HR or the approver filled in and sent to the employee to sign, and whether the bot told them.
        'drafted_by' => "INT NULL",
        'sign_notified' => "TINYINT NOT NULL DEFAULT 0",
        // Revoking an approved request (2026-12-29): who, when, why, its seal, and whether the bot told the employee.
        'revoked_at' => "DATETIME NULL",
        'revoked_by' => "INT NULL",
        'revoke_reason' => "VARCHAR(500) NULL",
        'revoke_hash' => "CHAR(64) NULL",
        'revoke_notified' => "TINYINT NOT NULL DEFAULT 0",
        'replaces' => "INT NULL",
        // 2026-12-29 (flow review): why a request was rejected; the last reminder to sign; whether the approver was
        // told of a settlement answer or of a withdrawal.
        'reject_reason' => "VARCHAR(500) NULL",
        'sign_reminded_at' => "DATETIME NULL",
        'answer_notified' => "TINYINT NOT NULL DEFAULT 0",
        'withdraw_notified' => "TINYINT NOT NULL DEFAULT 0",
        // Where the approver's Slack DM for the request is ("channel:ts"), so the bot can take its buttons away once
        // the request is no longer pending; and the day the approver was last warned of the approval deadline.
        'approver_dm' => "VARCHAR(64) NULL",
        'deadline_notified_on' => "DATE NULL",
    ];
    // What the Slack bot has already announced from the diagnostic page (one row per kind and record).
    $pdo->exec("CREATE TABLE IF NOT EXISTS bx_notified (
        kind VARCHAR(32) NOT NULL,
        ref INT NOT NULL,
        notified_at DATETIME NOT NULL,
        PRIMARY KEY (kind, ref)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach ($columns as $name => $type) {
        $exists = $pdo->query("SHOW COLUMNS FROM bx_balance_requests LIKE " . $pdo->quote($name))->fetch();
        if (!$exists) {
            $pdo->exec("ALTER TABLE bx_balance_requests ADD COLUMN `$name` $type");
        }
    }
};

if ($has('bricksum_init')) {
    $migrate();
    echo "init: database already set up, migrations checked\n";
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
$migrate();
echo "init: done (administrator `jorani` has the configured password, `jdoe` is deactivated)\n";
