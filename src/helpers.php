<?php
/**
 * helpers.php – ฟังก์ชันกลางที่ทุก endpoint ใช้ร่วมกัน
 * (bootstrap, auth, อ่าน JSON body, ตอบ JSON)
 */

require_once __DIR__ . '/Database.php';

/** โหลด config + ตั้ง timezone + header ครั้งเดียว */
function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/config.php';
        date_default_timezone_set($cfg['timezone'] ?? 'Asia/Bangkok');
    }
    return $cfg;
}

/** ตอบกลับเป็น JSON แล้วจบ request */
function json_response($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** ตอบ error มาตรฐาน (พร้อมเขียน log ฝั่งเซิร์ฟเวอร์เมื่อเป็น error 5xx) */
function json_error(string $message, int $status = 400, $extra = null): void
{
    if ($status >= 500) {
        app_log('ERROR', $message . ($extra ? ' | ' . (is_string($extra) ? $extra : json_encode($extra, JSON_UNESCAPED_UNICODE)) : ''));
    }
    $out = ['ok' => false, 'error' => $message];
    if ($extra !== null) {
        $out['detail'] = $extra;
    }
    json_response($out, $status);
}

/**
 * เขียน log ลงไฟล์ logs/app-YYYY-MM-DD.log (สร้างโฟลเดอร์ให้อัตโนมัติ)
 * ใช้ดู error/เหตุการณ์สำคัญย้อนหลังได้ — ไม่ทำให้ระบบหลักพังถ้าเขียนไม่ได้
 */
function app_log(string $level, string $message): void
{
    try {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $line = sprintf("[%s] %s %s | ip=%s | %s\n",
            date('Y-m-d H:i:s'), $level,
            $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            $_SERVER['REMOTE_ADDR'] ?? '-',
            $message
        );
        @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        // เงียบไว้ — การ log ต้องไม่ทำให้ระบบหลักพัง
    }
}

/* ---------------------------------------------------------------------
 *  CSRF protection (กันการถูกหลอกส่งฟอร์มข้ามเว็บ)
 *  ใช้ session เดียวกับระบบ login — เรียก csrf_field() ในฟอร์ม
 *  และ csrf_ok() ตอนรับ POST
 * ------------------------------------------------------------------- */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** คืน HTML hidden input สำหรับฝังในฟอร์ม */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

/** ตรวจ token จาก POST body หรือ header X-CSRF-Token (สำหรับ fetch) */
function csrf_ok(): bool
{
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $sent);
}

/* ---------------------------------------------------------------------
 *  Session hardening — ตั้งค่า cookie ให้ปลอดภัยก่อน session_start()
 * ------------------------------------------------------------------- */
function harden_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) { return; }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    @ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,          // JS อ่าน cookie ไม่ได้ (กัน XSS ขโมย session)
        'samesite' => 'Lax',         // กัน CSRF ข้ามเว็บระดับ cookie
        'secure'   => $https,        // ส่ง cookie เฉพาะ HTTPS (เมื่อใช้งานจริง)
    ]);
}

/* ---------------------------------------------------------------------
 *  Brute-force protection สำหรับหน้า login (เก็บความพยายามใน DB ราย IP)
 * ------------------------------------------------------------------- */
function login_blocked(string $scope, int $max = 8, int $minutes = 1): bool
{
    try {
        $pdo = Database::pdo();
        $s = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE scope = ? AND ip = ? AND success = 0
               AND created_at >= (NOW() - INTERVAL ? MINUTE)'
        );
        $s->execute([$scope, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', $minutes]);
        return (int) $s->fetchColumn() >= $max;
    } catch (Throwable $e) {
        return false; // ถ้าตารางไม่มี/DB ล่ม อย่าบล็อกผู้ใช้
    }
}

/**
 * เหลือเวลาอีกกี่วินาทีถึงจะลอง login ได้อีกครั้ง (0 = ไม่ถูกล็อก)
 * ใช้ทำ countdown บนหน้า login
 */
function login_retry_after(string $scope, int $max = 8, int $minutes = 1): int
{
    try {
        $pdo = Database::pdo();
        $s = $pdo->prepare(
            'SELECT UNIX_TIMESTAMP(created_at) FROM login_attempts
             WHERE scope = ? AND ip = ? AND success = 0
               AND created_at >= (NOW() - INTERVAL ? MINUTE)
             ORDER BY created_at ASC'
        );
        $s->execute([$scope, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', $minutes]);
        $times = $s->fetchAll(PDO::FETCH_COLUMN);
        if (count($times) < $max) {
            return 0; // ยังไม่ถูกล็อก
        }
        // จะปลดล็อกเมื่อ attempt ตัวที่ทำให้ count ต่ำกว่า max พ้นหน้าต่างเวลา
        $idx = count($times) - $max;              // index ตัวที่ต้องหมดอายุ
        $unblockAt = (int) $times[$idx] + $minutes * 60;
        return max(0, $unblockAt - time());
    } catch (Throwable $e) {
        return 0;
    }
}

function login_record(string $scope, bool $success, ?string $username = null): void
{
    try {
        $pdo = Database::pdo();
        $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $pdo->prepare('INSERT INTO login_attempts (scope, ip, username, success) VALUES (?, ?, ?, ?)')
            ->execute([$scope, $ip, $username, $success ? 1 : 0]);
        if ($success) {
            // ล้างประวัติพยายามที่ล้มเหลวของ IP นี้เมื่อเข้าสำเร็จ
            $pdo->prepare('DELETE FROM login_attempts WHERE scope = ? AND ip = ? AND success = 0')
                ->execute([$scope, $ip]);
        } else {
            app_log('WARN', "login fail scope=$scope user=" . ($username ?? '-'));
        }
    } catch (Throwable $e) {
        // เงียบไว้
    }
}

/** อ่าน JSON body -> array (รองรับ form-data เผื่อ n8n ส่งแบบ urlencoded) */
function read_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    // fallback: query string / form post
    return array_merge($_GET, $_POST);
}

/** ตรวจ API key จาก header X-API-Key (กัน endpoint ถูกเรียกจากภายนอก) */
function require_api_key(): void
{
    $cfg      = app_config();
    $expected = $cfg['api_key'] ?? '';
    $provided = $_SERVER['HTTP_X_API_KEY']
        ?? ($_GET['api_key'] ?? '');

    if ($expected === '' || !hash_equals($expected, (string) $provided)) {
        json_error('Unauthorized – invalid API key', 401);
    }
}

/**
 * สวิตช์ฟีเจอร์ — ถ้าถูกปิดจากหลังบ้าน (config['features'][$key] = false)
 * จะตอบข้อความสุภาพกลับไปให้ n8n ส่งต่อผู้ใช้ แล้วจบ request ทันที
 * (ค่า default = เปิด ถ้าไม่ได้ตั้งค่า → เข้ากันได้กับ config เดิม)
 */
function feature_on(string $key): bool
{
    $cfg = app_config();
    return (bool) ($cfg['features'][$key] ?? true);
}

function guard_feature(string $key, string $disabledReply,
                       ?string $platform = null, ?string $platformUserId = null,
                       string $intent = 'system'): void
{
    if (feature_on($key)) {
        return; // เปิดอยู่ → ทำงานต่อได้
    }
    log_message(null, $platform, $platformUserId, $intent, "[feature:$key ปิดอยู่]", $disabledReply);
    json_response(['ok' => true, 'data' => null, 'reply' => $disabledReply, 'feature_disabled' => true]);
}

/** บังคับ HTTP method */
function require_method(string $method): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== strtoupper($method)) {
        json_error("Method not allowed – ต้องใช้ $method", 405);
    }
}

/**
 * หา user จาก platform + platform_user_id ถ้าไม่มีให้สร้างใหม่
 * คืนค่า user id (BIGINT)
 */
function get_or_create_user(string $platform, string $platformUserId, ?string $displayName = null): int
{
    $platform = strtolower($platform);
    if (!in_array($platform, ['line', 'telegram', 'web'], true)) {
        json_error("platform ต้องเป็น line, telegram หรือ web", 422);
    }

    $pdo = Database::pdo();
    $stmt = $pdo->prepare(
        'SELECT id FROM users WHERE platform = ? AND platform_user_id = ? LIMIT 1'
    );
    $stmt->execute([$platform, $platformUserId]);
    $id = $stmt->fetchColumn();

    if ($id) {
        return (int) $id;
    }

    $ins = $pdo->prepare(
        'INSERT INTO users (platform, platform_user_id, display_name) VALUES (?, ?, ?)'
    );
    $ins->execute([$platform, $platformUserId, $displayName]);
    return (int) $pdo->lastInsertId();
}

/**
 * บันทึกบทสนทนาลง message_logs (ใช้ดูว่าผู้ใช้คุยอะไรกับบอท)
 * ออกแบบให้ "ไม่ล้ม" เด็ดขาด — ถ้า log ไม่ได้ก็เงียบไป ไม่กระทบ API หลัก
 */
function log_message(?int $userId, ?string $platform, ?string $platformUserId,
                     string $intent, ?string $textIn, ?string $textOut): void
{
    try {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO message_logs (user_id, platform, platform_user_id, intent, text_in, text_out)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId ?: null,
            $platform ? strtolower($platform) : null,
            $platformUserId,
            $intent,
            $textIn,
            $textOut,
        ]);
    } catch (Throwable $e) {
        // เงียบไว้ — การ log ต้องไม่ทำให้ระบบหลักพัง
    }
}

/** เดามื้ออาหารจากเวลาปัจจุบัน ถ้า client ไม่ได้ส่งมา */
function guess_meal_type(?string $given = null): string
{
    $valid = ['breakfast', 'lunch', 'dinner', 'snack'];
    if ($given && in_array($given, $valid, true)) {
        return $given;
    }
    $h = (int) date('G');
    if ($h >= 4 && $h < 11)  return 'breakfast';
    if ($h >= 11 && $h < 15) return 'lunch';
    if ($h >= 15 && $h < 21) return 'dinner';
    return 'snack';
}

/** แปลง meal_type เป็นภาษาไทยสำหรับแสดงผล */
function meal_type_th(string $type): string
{
    return [
        'breakfast' => 'มื้อเช้า',
        'lunch'     => 'มื้อกลางวัน',
        'dinner'    => 'มื้อเย็น',
        'snack'     => 'มื้อว่าง',
    ][$type] ?? $type;
}

/**
 * ประเภทอาหาร (food_type) ของเมนู — Smart Random จะสุ่มเฉพาะ 'main'
 * คืน map [key => ชื่อไทย]
 */
function food_types(): array
{
    return [
        'main'    => 'อาหารหลัก',
        'drink'   => 'น้ำ/เครื่องดื่ม',
        'dessert' => 'ของหวาน',
        'snack'   => 'ของว่าง',
        'other'   => 'อื่นๆ',
    ];
}

/** แปลง food_type เป็นภาษาไทย + ปรับค่าให้อยู่ในชุดที่ถูกต้อง (เผื่อค่าแปลก ๆ) */
function food_type_th(string $key): string
{
    return food_types()[$key] ?? 'อาหารหลัก';
}

/** ตรวจ/normalize ค่า food_type ให้เป็นค่าที่อนุญาตเท่านั้น (default main) */
function normalize_food_type(?string $key): string
{
    $key = (string) $key;
    return array_key_exists($key, food_types()) ? $key : 'main';
}

/**
 * หมวดอาหารมาตรฐาน (จัดกลุ่ม) — ใช้เป็น dropdown ตอนเพิ่ม/แก้เมนู
 * เพื่อให้หมวดสะอาด ไม่ซ้ำ/สะกดต่างกัน · เพิ่มหมวดใหม่แก้ที่นี่ที่เดียว
 */
function menu_categories(): array
{
    return [
        '🇹🇭 อาหารไทย'         => ['ตามสั่ง', 'ข้าว', 'เส้น', 'ยำ', 'ทะเล', 'จานเดียวยอดฮิต'],
        '📍 อาหารประจำถิ่น'     => ['อีสาน', 'เหนือ', 'ใต้', 'กลาง'],
        '🌏 อาหารนานาชาติ'      => ['ญี่ปุ่น', 'เกาหลี', 'จีน', 'ฝรั่ง/อิตาเลียน', 'เวียดนาม', 'อินเดีย'],
        '🍔 อื่นๆ'             => ['ฟาสต์ฟู้ด', 'อาหารเช้า', 'มังสวิรัติ/เจ', 'อาหารคลีน'],
        '🍰 ของหวาน/เครื่องดื่ม' => ['ของหวาน', 'เครื่องดื่ม', 'ของทานเล่น'],
    ];
}

/** รายชื่อหมวดทั้งหมดแบบแบน (ไม่มีกลุ่ม) */
function menu_categories_flat(): array
{
    return array_merge(...array_values(menu_categories()));
}

/* ---------------------------------------------------------------------
 *  Location helpers — สำหรับฟีเจอร์แนะนำร้านอาหารใกล้เคียง
 * ------------------------------------------------------------------- */

/** ตรวจว่าพิกัดสมเหตุสมผล (และไม่ใช่ 0,0) */
function valid_latlng($lat, $lng): bool
{
    return is_numeric($lat) && is_numeric($lng)
        && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180
        && !((float) $lat === 0.0 && (float) $lng === 0.0);
}

/**
 * เก็บกวาดข้อมูลชั่วคราวที่หมดอายุ (places_cache, login_attempts) แบบสุ่มเบา ๆ
 * เรียกในจุดที่ traffic สูง — รันจริงแค่ ~2% ของครั้ง เพื่อไม่ให้ตารางบวม
 */
function maybe_prune(): void
{
    if (mt_rand(1, 50) !== 1) {
        return;
    }
    try {
        $pdo = Database::pdo();
        $pdo->exec('DELETE FROM places_cache   WHERE created_at < (NOW() - INTERVAL 1 DAY)');
        $pdo->exec('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
    } catch (Throwable $e) {
        // เงียบไว้
    }
}

/** ระยะทางระหว่าง 2 พิกัด (กิโลเมตร) — สูตร Haversine */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0; // รัศมีโลก (กม.)
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * asin(min(1.0, sqrt($a)));
}

/** บันทึก/อัปเดตพิกัดล่าสุดของผู้ใช้ (แคชไว้แนะนำร้าน) */
function save_user_location(int $userId, float $lat, float $lng): void
{
    Database::pdo()
        ->prepare('UPDATE users SET last_lat = ?, last_lng = ?, location_updated_at = NOW() WHERE id = ?')
        ->execute([$lat, $lng, $userId]);
}

/**
 * คืนพิกัดที่ "ยังใช้ได้" ของผู้ใช้ (อัปเดตภายใน maxHours ชั่วโมง)
 * @return array|null ['lat'=>..,'lng'=>..,'updated_at'=>..] หรือ null ถ้าไม่มี/หมดอายุ
 */
function get_user_location(int $userId, int $maxHours = 3): ?array
{
    $stmt = Database::pdo()->prepare(
        'SELECT last_lat, last_lng, location_updated_at
         FROM users
         WHERE id = ? AND last_lat IS NOT NULL
           AND location_updated_at >= (NOW() - INTERVAL ? HOUR)'
    );
    $stmt->execute([$userId, $maxHours]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return [
        'lat'        => (float) $row['last_lat'],
        'lng'        => (float) $row['last_lng'],
        'updated_at' => $row['location_updated_at'],
    ];
}
