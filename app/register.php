<?php
require_once __DIR__ . '/auth.php';
app_config();
if (web_user()) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } elseif (($_POST['password'] ?? '') !== ($_POST['confirm'] ?? '')) {
        $error = 'ยืนยันรหัสผ่านไม่ตรงกัน';
    } else {
        [$ok, $error] = web_register($_POST['username'] ?? '', $_POST['display_name'] ?? '', $_POST['password'] ?? '');
        if ($ok) { header('Location: index.php'); exit; }
    }
}
$mode = 'register';
require __DIR__ . '/_auth_form.php';
