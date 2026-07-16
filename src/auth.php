<?php
/**
 * auth.php – ระบบ login แบบ session สำหรับหน้า Dashboard
 *   require_login()  ใช้บนทุกหน้าที่ต้องการป้องกัน
 *   attempt_login()  ตรวจ user/pass
 *   logout()
 */

require_once __DIR__ . '/helpers.php';

function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        harden_session();
        session_start();
    }
}

function is_logged_in(): bool
{
    start_session();
    return !empty($_SESSION['whateat_admin']);
}

/** ถ้ายังไม่ login ให้เด้งไปหน้า login (relative จากโฟลเดอร์ dashboard) */
function require_login(string $loginPath = 'login.php'): void
{
    if (!is_logged_in()) {
        header('Location: ' . $loginPath);
        exit;
    }
}

/** ตรวจ user/pass กับ config คืน true ถ้าผ่าน */
function attempt_login(string $user, string $pass): bool
{
    $cfg   = app_config();
    $admin = $cfg['admin'] ?? null;
    if (!$admin) {
        return false;
    }

    $userOk = hash_equals($admin['user'], $user);
    $passOk = password_verify($pass, $admin['pass_hash']);

    if ($userOk && $passOk) {
        start_session();
        session_regenerate_id(true);
        $_SESSION['whateat_admin'] = $user;
        return true;
    }
    return false;
}

function logout(): void
{
    start_session();
    $_SESSION = [];
    session_destroy();
}
