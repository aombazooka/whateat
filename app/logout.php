<?php
require_once __DIR__ . '/auth.php';
web_logout();
header('Location: login.php');
exit;
