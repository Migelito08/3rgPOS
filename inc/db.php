<?php
require_once __DIR__ . '/../config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT !== '' ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
            ]);
            try { $pdo->exec("SET time_zone = '+08:00'"); } catch (Throwable $e) {}
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('<div style="font-family:sans-serif;padding:30px;max-width:600px;margin:40px auto;border:1px solid #fecaca;background:#fef2f2;border-radius:10px;color:#991b1b"><h2>Database connection failed</h2><p>'
                . htmlspecialchars($ex->getMessage()) . '</p><p>I-check ang <b>config.php</b> (DB_HOST, DB_NAME, DB_USER, DB_PASS) at siguraduhing na-import na ang <b>sql/3rg_pos.sql</b>.</p></div>');
        }
    }
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}
function one(string $sql, array $p = []): ?array
{
    $r = q($sql, $p)->fetch();
    return $r ?: null;
}
function all(string $sql, array $p = []): array
{
    return q($sql, $p)->fetchAll();
}
function val(string $sql, array $p = [])
{
    $v = q($sql, $p)->fetchColumn();
    return $v === false ? null : $v;
}
function setting(string $k, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (all("SELECT k, v FROM settings") as $r) $cache[$r['k']] = (string)$r['v'];
        } catch (Throwable $e) {
            return $default;
        }
    }
    return $cache[$k] ?? $default;
}
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function money($n): string
{
    $n = (float)$n;
    return ($n < 0 ? '-' : '') . '₱' . number_format(abs($n), 2);
}
function num($n): string
{
    $s = number_format((float)$n, 3, '.', ',');
    return rtrim(rtrim($s, '0'), '.');
}
