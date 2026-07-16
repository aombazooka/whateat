<?php
require_once __DIR__ . '/auth.php';
app_config();
if (web_user()) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } elseif (login_blocked('web')) {
        $error = 'พยายามเข้าสู่ระบบบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่';
    } else {
        [$ok, $error] = web_login($_POST['username'] ?? '', $_POST['password'] ?? '');
        login_record('web', $ok, $_POST['username'] ?? null);
        if ($ok) { header('Location: index.php'); exit; }
    }
}
$mode = 'login';
$retryAfter = login_retry_after('web');   // สำหรับนับถอยหลังเมื่อถูกล็อก
require __DIR__ . '/_auth_form.php';
