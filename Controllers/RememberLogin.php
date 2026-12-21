<?php

const NRO_REMEMBER_COOKIE = 'nro2_remember';
const NRO_REMEMBER_SECONDS = 30 * 24 * 60 * 60;

function rememberCookieOptions(int $expires): array
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $local = preg_match('/^(?:localhost|127\.0\.0\.1)(?::\d+)?$/i', $host) === 1;
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => !$local,
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function rememberLoginIssue(PDO $conn, int $accountId): void
{
    $conn->prepare('DELETE FROM web_remember_sessions WHERE expires_at <= ?')->execute([time()]);
    $selector = bin2hex(random_bytes(8));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + NRO_REMEMBER_SECONDS;
    $stmt = $conn->prepare('INSERT INTO web_remember_sessions (selector, token_hash, account_id, expires_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([$selector, hash('sha256', $validator), $accountId, $expires]);
    setcookie(NRO_REMEMBER_COOKIE, $selector . ':' . $validator, rememberCookieOptions($expires));
}

function rememberLoginClearCookie(): void
{
    setcookie(NRO_REMEMBER_COOKIE, '', rememberCookieOptions(time() - 3600));
}

function rememberLoginRestore(PDO $conn): void
{
    $cookie = $_COOKIE[NRO_REMEMBER_COOKIE] ?? '';
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{16}):([a-f0-9]{64})$/D', $cookie, $parts)) {
        if ($cookie !== '') {
            rememberLoginClearCookie();
        }
        return;
    }

    $stmt = $conn->prepare('SELECT a.id, a.username, r.token_hash, r.expires_at FROM web_remember_sessions r JOIN account a ON a.id = r.account_id WHERE r.selector = ?');
    $stmt->execute([$parts[1]]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$record || (int)$record['expires_at'] <= time() || !hash_equals($record['token_hash'], hash('sha256', $parts[2]))) {
        rememberLoginClearCookie();
        return;
    }

    session_regenerate_id(true);
    $_SESSION['account'] = $record['username'];
    $_SESSION['id'] = (int)$record['id'];
}

function rememberLoginRevoke(PDO $conn): void
{
    $cookie = $_COOKIE[NRO_REMEMBER_COOKIE] ?? '';
    if (is_string($cookie) && preg_match('/^([a-f0-9]{16}):([a-f0-9]{64})$/D', $cookie, $parts)) {
        $stmt = $conn->prepare('DELETE FROM web_remember_sessions WHERE selector = ? AND token_hash = ?');
        $stmt->execute([$parts[1], hash('sha256', $parts[2])]);
    }
    rememberLoginClearCookie();
}
