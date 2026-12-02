<?php
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if (str_starts_with(DB_DSN, 'sqlite:')) {
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    migrate($pdo);
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st;
}
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    q("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($data));
    return (int)db()->lastInsertId();
}
function update(string $table, int $id, array $data): void
{
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
    q("UPDATE $table SET $set WHERE id = ?", [...array_values($data), $id]);
}

function migrate(PDO $pdo): void
{
    $mysql = str_starts_with(DB_DSN, 'mysql:');
    $pk = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = $mysql ? 'VARCHAR(255)' : 'TEXT';
    $long = 'TEXT';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

    $tables = [
        'areas' => "id $pk, name $txt NOT NULL, description $long, responsible_id INTEGER, t_min REAL, t_max REAL, h_min REAL, h_max REAL, active INTEGER NOT NULL DEFAULT 1",
        'workers' => "id $pk, full_name $txt NOT NULL, position $txt, area_id INTEGER, phone $txt, active INTEGER NOT NULL DEFAULT 1",
        'users' => "id $pk, username $txt NOT NULL UNIQUE, password_hash $txt NOT NULL, full_name $txt NOT NULL, role $txt NOT NULL, worker_id INTEGER, active INTEGER NOT NULL DEFAULT 1, last_login $txt, created_at $txt",
        'chemicals' => "id $pk, name $txt NOT NULL, type $txt, concentration $txt, unit $txt, stock REAL DEFAULT 0, min_stock REAL DEFAULT 0, expiry_date $txt, notes $long, active INTEGER NOT NULL DEFAULT 1",
        'tasks' => "id $pk, title $txt NOT NULL, area_id INTEGER, equipment $txt, cleaning_type $txt, frequency $txt, planned_at $txt NOT NULL, worker_id INTEGER, priority $txt NOT NULL DEFAULT 'normal', chemical_id INTEGER, procedure_text $long, status $txt NOT NULL DEFAULT 'pending', started_at $txt, actual_start $txt, actual_end $txt, method $txt, used_chemical_id INTEGER, exec_note $long, executed_by INTEGER, reviewed_by INTEGER, reviewed_at $txt, review_note $long, parent_id INTEGER, created_by INTEGER, created_at $txt",
        'hygiene_checks' => "id $pk, worker_id INTEGER NOT NULL, inspector_id INTEGER, checked_at $txt NOT NULL, failed_items $long, note $long, status $txt NOT NULL",
        'area_checks' => "id $pk, area_id INTEGER NOT NULL, inspector_id INTEGER, checked_at $txt NOT NULL, failed_items $long, note $long, status $txt NOT NULL",
        'env_readings' => "id $pk, area_id INTEGER NOT NULL, temperature REAL, humidity REAL, measured_at $txt NOT NULL, user_id INTEGER, out_of_range INTEGER NOT NULL DEFAULT 0, note $long",
        'nonconformities' => "id $pk, source $txt NOT NULL, source_id INTEGER, title $txt NOT NULL, description $long, area_id INTEGER, severity $txt NOT NULL DEFAULT 'normal', status $txt NOT NULL DEFAULT 'open', corrective_action $long, responsible $txt, due_date $txt, created_by INTEGER, created_at $txt, closed_by INTEGER, closed_at $txt",
        'login_attempts' => "id $pk, ip $txt NOT NULL, attempted_at INTEGER NOT NULL",
        'audit_log' => "id $pk, user_id INTEGER, action $txt NOT NULL, details $long, created_at $txt",
    ];
    foreach ($tables as $name => $cols) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS $name ($cols)$engine");
    }
}

function audit(string $action, string $details = ''): void
{
    insert('audit_log', ['user_id' => $_SESSION['uid'] ?? null, 'action' => $action, 'details' => $details, 'created_at' => now()]);
}
