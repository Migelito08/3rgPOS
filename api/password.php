<?php
// Self-service Change Password API
define('IS_API', true);
require_once __DIR__ . '/../inc/auth.php';
require_login();

$in = input();
$cur = (string)($in['current_password'] ?? '');
$new = (string)($in['new_password'] ?? '');
$con = (string)($in['confirm_password'] ?? '');

if ($cur === '' || $new === '') fail('Kumpletuhin ang current at bagong password.');
if (strlen($new) < 4) fail('Ang bagong password ay dapat kahit 4 characters.');
if ($new !== $con) fail('Hindi magkatugma ang bagong password at confirm password.');

$u = one("SELECT id, username, password_hash FROM users WHERE id = ?", [uid()]);
if (!$u || !password_verify($cur, $u['password_hash'])) fail('Mali ang kasalukuyang password.');

q("UPDATE users SET password_hash = ? WHERE id = ?", [password_hash($new, PASSWORD_DEFAULT), uid()]);
log_activity('password_change', 'Changed own password');
json_out(['ok' => true]);
