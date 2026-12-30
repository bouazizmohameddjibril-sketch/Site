<?php
declare(strict_types=1);
date_default_timezone_set('Africa/Algiers');
session_start();
require __DIR__ . '/config.php';
require __DIR__ . '/snapshot.php';

function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function token(): string {
    if (empty($_SESSION['token'])) $_SESSION['token'] = bin2hex(random_bytes(24));
    return $_SESSION['token'];
}
function check_token(): void {
    if (!isset($_POST['token']) || !hash_equals(token(), (string)$_POST['token'])) {
        http_response_code(400); exit('Invalid request. Please reload the page.');
    }
}
function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        http_response_code(503); exit('SQLite PDO is unavailable on this server.');
    }
    $pdo = snapshot_connect();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = DELETE');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS menu (
        id INTEGER PRIMARY KEY AUTOINCREMENT, cat TEXT NOT NULL, name TEXT NOT NULL,
        price INTEGER NOT NULL, active INTEGER NOT NULL DEFAULT 1
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT, created TEXT NOT NULL, customer TEXT NOT NULL,
        phone TEXT NOT NULL, address TEXT NOT NULL, notes TEXT NOT NULL, type TEXT NOT NULL,
        items TEXT NOT NULL, fee INTEGER NOT NULL, total INTEGER NOT NULL, status TEXT NOT NULL
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)');
    if (!$pdo->query("SELECT value FROM settings WHERE key='seeded'")->fetchColumn()) {
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT OR IGNORE INTO menu(id,cat,name,price,active) VALUES(?,?,?,?,?)');
            foreach (json_decode(file_get_contents(__DIR__.'/seed.json'), true) as $m)
                $insert->execute([$m['id'],$m['cat'],$m['name'],$m['price'],(int)$m['active']]);
            $pdo->exec("INSERT OR IGNORE INTO settings(key,value) VALUES('seeded','1')");
            $pdo->commit();
            snapshot_save($pdo);
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    return $pdo;
}
function categories(): array { return ['semi','creme','mega','pizza','panuozzo','tacos','salads','poutine','burgers']; }
function translations(): array {
    static $data;
    if (!$data) $data = json_decode(file_get_contents(__DIR__.'/translations.json'), true);
    return $data;
}
function language(): string {
    $l = $_GET['lang'] ?? $_SESSION['lang'] ?? 'ar';
    if (!in_array($l, ['ar','fr','en','tr'], true)) $l = 'ar';
    $_SESSION['lang'] = $l;
    return $l;
}
function admin(): bool { return !empty($_SESSION['admin']); }
function password_record(string $password): string {
    $salt = bin2hex(random_bytes(16));
    return $salt . ':' . hash_pbkdf2('sha256', $password, $salt, 210000, 64);
}
function verify_admin(string $password): bool {
    $record = db()->query("SELECT value FROM settings WHERE key='password'")->fetchColumn() ?: INITIAL_PASSWORD_RECORD;
    [$salt,$hash] = explode(':', $record, 2);
    return hash_equals($hash, hash_pbkdf2('sha256', $password, $salt, 210000, 64));
}
function redirect_to(string $path): void { header('Location: '.$path, true, 303); exit; }
function order_number(int $id): string { return 'DH-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT); }
