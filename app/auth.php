<?php
/**
 * app/auth.php – ระบบสมาชิกสำหรับผู้ใช้เว็บ (platform = 'web')
 * แยกจาก login แอดมิน (dashboard) คนละ session key
 */
require_once __DIR__ . '/../src/helpers.php';

function web_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        harden_session();
        session_start();
    }
}

function web_user(): ?array
{
    web_session();
    return $_SESSION['web_user'] ?? null;
}

function web_user_id(): ?int
{
    $u = web_user();
    return $u ? (int) $u['id'] : null;
}

/** บังคับให้ login ก่อน ไม่งั้นเด้งไปหน้า login */
function require_web_login(string $to = 'login.php'): void
{
    if (!web_user()) { header('Location: ' . $to); exit; }
}

/**
 * สมัครสมาชิกใหม่
 * @return array [ok(bool), error(string)]
 */
function web_register(string $username, string $displayName, string $password): array
{
    $username = trim($username);
    $displayName = trim($displayName) ?: $username;

    if (!preg_match('/^[a-zA-Z0-9_.]{3,32}$/', $username)) {
        return [false, 'ชื่อผู้ใช้ต้องเป็น a-z, 0-9, _ หรือ . ความยาว 3–32 ตัว'];
    }
    if (strlen($password) < 6) {
        return [false, 'รหัสผ่านต้องยาวอย่างน้อย 6 ตัวอักษร'];
    }

    $pdo = Database::pdo();
    $chk = $pdo->prepare("SELECT id FROM users WHERE platform='web' AND platform_user_id=?");
    $chk->execute([$username]);
    if ($chk->fetchColumn()) {
        return [false, 'ชื่อผู้ใช้นี้ถูกใช้ไปแล้ว'];
    }

    $ins = $pdo->prepare(
        "INSERT INTO users (platform, platform_user_id, display_name, password_hash)
         VALUES ('web', ?, ?, ?)"
    );
    $ins->execute([$username, $displayName, password_hash($password, PASSWORD_DEFAULT)]);

    web_login_session((int) $pdo->lastInsertId(), $username, $displayName);
    return [true, ''];
}

/**
 * เข้าสู่ระบบ
 * @return array [ok(bool), error(string)]
 */
function web_login(string $username, string $password): array
{
    $pdo = Database::pdo();
    $st = $pdo->prepare("SELECT id, display_name, password_hash FROM users WHERE platform='web' AND platform_user_id=?");
    $st->execute([trim($username)]);
    $row = $st->fetch();

    if (!$row || !$row['password_hash'] || !password_verify($password, $row['password_hash'])) {
        return [false, 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'];
    }
    web_login_session((int) $row['id'], trim($username), $row['display_name']);
    return [true, ''];
}

function web_login_session(int $id, string $username, ?string $displayName): void
{
    web_session();
    session_regenerate_id(true);
    $_SESSION['web_user'] = ['id' => $id, 'username' => $username, 'name' => $displayName ?: $username];
}

function web_logout(): void
{
    web_session();
    unset($_SESSION['web_user']);
}
