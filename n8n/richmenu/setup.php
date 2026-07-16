<?php
/**
 * setup.php – สร้าง Rich Menu บน LINE แบบครบขั้นตอน (รันผ่าน CLI)
 *
 *   1) สร้าง rich menu จาก richmenu.json   -> ได้ richMenuId
 *   2) อัปโหลดรูป (rich-menu.png / .jpg)
 *   3) ตั้งเป็น default ให้ผู้ใช้ทุกคน
 *
 * วิธีใช้ (เปิด CMD/PowerShell ในโฟลเดอร์นี้):
 *   php setup.php rich-menu.png
 *
 * ต้องตั้งค่า line.channel_access_token ใน config/config.php ก่อน
 * และดาวน์โหลดรูปจาก richmenu-image.html มาไว้โฟลเดอร์เดียวกัน
 */

if (PHP_SAPI !== 'cli') {
    exit("รันสคริปต์นี้ผ่าน command line เท่านั้น: php setup.php rich-menu.png\n");
}

$cfg   = require __DIR__ . '/../../config/config.php';
$token = $cfg['line']['channel_access_token'] ?? '';

if (!$token || $token === 'YOUR_LINE_CHANNEL_ACCESS_TOKEN') {
    exit("❌ ยังไม่ได้ตั้งค่า line.channel_access_token ใน config/config.php\n");
}

$imgPath = $argv[1] ?? __DIR__ . '/rich-menu.png';
if (!is_file($imgPath)) {
    exit("❌ ไม่พบไฟล์รูป: $imgPath\n   ดาวน์โหลดจาก richmenu-image.html ก่อน แล้วระบุ path ให้ถูก\n");
}

$ext  = strtolower(pathinfo($imgPath, PATHINFO_EXTENSION));
$mime = in_array($ext, ['jpg', 'jpeg']) ? 'image/jpeg' : 'image/png';

$bytes = filesize($imgPath);
if ($bytes > 1024 * 1024) {
    exit("❌ ไฟล์รูปใหญ่เกิน 1 MB (LINE ไม่อนุญาต) — ลองใช้ไฟล์ JPG แทน\n");
}

/** helper เรียก LINE API */
function lineApi(string $method, string $url, string $token, $body = null, ?string $contentType = 'application/json'): array
{
    $ch = curl_init($url);
    $headers = ["Authorization: Bearer $token"];
    if ($contentType) $headers[] = "Content-Type: $contentType";

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => $body,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => $res, 'err' => $err];
}

echo "▶ 1/3 สร้าง Rich Menu จาก richmenu.json ...\n";
$def = file_get_contents(__DIR__ . '/richmenu.json');
$r = lineApi('POST', 'https://api.line.me/v2/bot/richmenu', $token, $def);
if ($r['code'] !== 200) {
    exit("❌ สร้างไม่สำเร็จ (HTTP {$r['code']}): {$r['body']} {$r['err']}\n");
}
$richMenuId = json_decode($r['body'], true)['richMenuId'] ?? null;
echo "   ✅ richMenuId = $richMenuId\n";

echo "▶ 2/3 อัปโหลดรูป ($mime, " . round($bytes/1024) . " KB) ...\n";
$r = lineApi('POST',
    "https://api-data.line.me/v2/bot/richmenu/$richMenuId/content",
    $token, file_get_contents($imgPath), $mime);
if ($r['code'] !== 200) {
    exit("❌ อัปโหลดรูปไม่สำเร็จ (HTTP {$r['code']}): {$r['body']} {$r['err']}\n");
}
echo "   ✅ อัปโหลดรูปแล้ว\n";

echo "▶ 3/3 ตั้งเป็นเมนูเริ่มต้นของผู้ใช้ทุกคน ...\n";
$r = lineApi('POST',
    "https://api.line.me/v2/bot/user/all/richmenu/$richMenuId",
    $token, null, null);
if ($r['code'] !== 200) {
    exit("❌ ตั้ง default ไม่สำเร็จ (HTTP {$r['code']}): {$r['body']} {$r['err']}\n");
}

echo "\n🎉 เสร็จเรียบร้อย! เปิดแชท LINE OA แล้วจะเห็น Rich Menu ด้านล่าง\n";
echo "   (ถ้าไม่ขึ้น ลองปิด-เปิดห้องแชทใหม่)\n";
