<?php
/**
 * app/actions.php – ตัวกลางฝั่งเซิร์ฟเวอร์ของเว็บแอป
 * เรียกใช้ MealService / GeminiService โดยตรง (ปลอดภัย ไม่เปิด API key ให้ browser)
 * ผู้ใช้ต้อง login เว็บก่อน · ตอบกลับเป็น JSON เสมอ
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../src/MealService.php';
require_once __DIR__ . '/../src/GeminiService.php';
require_once __DIR__ . '/../src/PlacesService.php';
require_once __DIR__ . '/../src/PlanService.php';
require_once __DIR__ . '/../src/PromptPay.php';

app_config();

$uid = web_user_id();
if (!$uid) {
    json_error('กรุณาเข้าสู่ระบบก่อน', 401);
}
// กัน CSRF — fetch ต้องแนบ header X-CSRF-Token ที่ตรงกับ session
if (!csrf_ok()) {
    json_error('คำขอไม่ถูกต้อง (CSRF) กรุณารีโหลดหน้า', 419);
}
$u    = web_user();
$plan = new PlanService();
$do   = $_GET['do'] ?? $_POST['do'] ?? '';
$in   = read_input();

try {
    switch ($do) {

        // ---------- บันทึกการกิน ----------
        case 'log':
            if (!feature_on('meal_log')) json_error('ตอนนี้ปิดการบันทึกมื้ออาหารไว้ชั่วคราว', 403);
            $name = trim($in['menu_name'] ?? '');
            if ($name === '') json_error('กรุณากรอกชื่อเมนู', 422);
            $svc = new MealService();
            $saved = $svc->logMeal($uid, $name, [
                'meal_type'       => $in['meal_type'] ?? null,
                'food_type'       => $in['food_type'] ?? null,
                'restaurant_name' => $in['restaurant_name'] ?? null,
            ]);
            $reply = "บันทึกแล้ว: {$saved['menu_name']} ({$saved['meal_type_th']})";
            log_message($uid, 'web', $u['username'], 'log', $name, $reply);
            json_response(['ok' => true, 'data' => $saved, 'reply' => $reply]);

        // ---------- รายชื่อหมวดอาหารหลัก (สำหรับติ๊กเลือกก่อนสุ่ม) ----------
        case 'categories':
            $rows = Database::pdo()->query(
                "SELECT category, COUNT(*) c FROM menu_master
                 WHERE food_type='main' AND category IS NOT NULL AND category<>''
                 GROUP BY category ORDER BY c DESC"
            )->fetchAll();
            json_response(['ok' => true, 'data' => $rows]);

        // ---------- สุ่มเมนู (+ แนะนำร้านถ้ามีพิกัด) ----------
        case 'random':
            $count = max(1, min(3, (int) ($in['count'] ?? 1)));
            $cats  = is_array($in['categories'] ?? null) ? $in['categories'] : [];
            $ftype = $in['food_type'] ?? 'main';
            $svc = new MealService();
            $picks = $svc->smartRandom($uid, $count, $cats, $ftype);

            // พิกัดจากเบราว์เซอร์ (navigator.geolocation) หรือแคชเดิม
            $gcfg = app_config()['google'] ?? [];
            $lat = $in['lat'] ?? null;
            $lng = $in['lng'] ?? null;
            $loc = null;
            if (valid_latlng($lat, $lng)) {
                save_user_location($uid, (float) $lat, (float) $lng);
                $loc = ['lat' => (float) $lat, 'lng' => (float) $lng];
            } else {
                $loc = get_user_location($uid, (int) ($gcfg['location_cache_hours'] ?? 3));
            }

            $restaurants = [];
            $grabUrl = null;
            $placesQuota = null;
            if ($count === 1 && $picks && $loc) {
                try {
                    $places  = new PlacesService();
                    $grabUrl = $places->grabLink($picks[0]['name']);
                    // โควต้าแนะนำร้าน — ถ้าเกินไม่บล็อกเมนู แค่ข้ามการค้นร้าน (degrade)
                    $pq = $plan->check($uid, 'places');
                    $placesQuota = ['ok' => $pq['ok'], 'remaining' => $pq['remaining'], 'limit' => $pq['limit']];
                    if ($places->isConfigured() && $pq['ok']) {
                        $restaurants = $places->searchRestaurants($picks[0]['name'], $loc['lat'], $loc['lng']);
                        $plan->consume($uid, 'places');
                    }
                } catch (Throwable $e) {
                    app_log('WARN', 'places web fail: ' . $e->getMessage());
                }
            }

            log_message($uid, 'web', $u['username'], 'random', '[สุ่มเมนู]',
                $picks ? implode(', ', array_column($picks, 'name')) : '(ไม่มีเมนู)');
            json_response([
                'ok'            => true,
                'data'          => $picks,
                'restaurants'   => $restaurants,
                'grab_url'      => $grabUrl,
                'places_quota'  => $placesQuota,
                'location_used' => $loc ? ['lat' => $loc['lat'], 'lng' => $loc['lng']] : null,
            ]);

        // ---------- สถิติ (จำกัดวันตามแผน) ----------
        case 'stats':
            $days = max(1, min(365, (int) ($in['days'] ?? 30)));
            $cap  = $plan->limit($uid, 'stats_days');
            if ($cap !== null) $days = min($days, $cap);
            $svc = new MealService();
            json_response(['ok' => true, 'data' => $svc->stats($uid, $days), 'capped_days' => $cap]);

        // ---------- ประวัติการกิน (จำกัดจำนวนตามแผน) ----------
        case 'history':
            $limit  = max(1, min(100, (int) ($in['limit'] ?? 50)));
            $offset = max(0, (int) ($in['offset'] ?? 0));
            $cap    = $plan->limit($uid, 'history');   // null = ไม่จำกัด
            $svc = new MealService();
            $total = $svc->countHistory($uid);
            if ($cap !== null) {
                $total = min($total, $cap);
                if ($offset >= $cap) {
                    json_response(['ok' => true, 'data' => [], 'total' => $total, 'capped' => $cap]);
                }
                if ($offset + $limit > $cap) $limit = $cap - $offset;
            }
            json_response([
                'ok'     => true,
                'data'   => $svc->history($uid, $limit, $offset),
                'total'  => $total,
                'capped' => $cap,
            ]);

        // ---------- แก้ไขรายการกิน ----------
        case 'meal_update':
            $id = (int) ($in['id'] ?? 0);
            $svc = new MealService();
            if (!$svc->updateMeal($uid, $id, $in)) {
                json_error('ไม่พบรายการ หรือไม่ใช่ของคุณ', 404);
            }
            json_response(['ok' => true]);

        // ---------- ลบรายการกิน ----------
        case 'meal_delete':
            $id = (int) ($in['id'] ?? 0);
            $svc = new MealService();
            if (!$svc->deleteMeal($uid, $id)) {
                json_error('ไม่พบรายการ หรือไม่ใช่ของคุณ', 404);
            }
            json_response(['ok' => true]);

        // ---------- ขอสูตร AI (โควต้าตามแผน) ----------
        case 'chef':
            if (!feature_on('chef')) json_error('ตอนนี้ปิดโหมดเชฟส่วนตัวไว้ชั่วคราว', 403);
            $name = trim($in['menu_name'] ?? '');
            if ($name === '') json_error('กรุณากรอกชื่อเมนู', 422);
            $plan->gate($uid, 'chef', 'ขอสูตร AI');     // เกินโควต้า -> 402
            $chef = new GeminiService();
            $recipe = $chef->chef($name);
            $plan->consume($uid, 'chef');
            log_message($uid, 'web', $u['username'], 'chef', "#ขอสูตร $name", $recipe);
            json_response(['ok' => true, 'data' => ['menu_name' => $name, 'recipe' => $recipe]]);

        // ---------- ประเมินแคลอรี่ (AI, ใช้โควต้าร่วมกับเชฟ) ----------
        case 'calorie':
            $name = trim($in['menu_name'] ?? '');
            if ($name === '') json_error('กรุณาระบุเมนู', 422);
            $plan->gate($uid, 'chef', 'ประเมินแคลอรี่ (AI)');
            $g   = new GeminiService();
            $est = $g->calorie($name);
            $plan->consume($uid, 'chef');
            log_message($uid, 'web', $u['username'], 'chef', "แคลอรี่ $name", $est);
            json_response(['ok' => true, 'data' => ['menu_name' => $name, 'calorie' => $est]]);

        // ---------- ส่งรูป -> แกะชื่อเมนู ----------
        case 'image':
            if (!feature_on('image')) json_error('ตอนนี้ปิดการแกะเมนูจากรูปไว้ชั่วคราว', 403);
            if (empty($_FILES['photo']['tmp_name']) || !is_uploaded_file($_FILES['photo']['tmp_name'])) {
                json_error('ไม่พบไฟล์รูป', 422);
            }
            $bytes = file_get_contents($_FILES['photo']['tmp_name']);
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->buffer($bytes) ?: 'image/jpeg';
            if (!str_starts_with($mime, 'image/')) json_error('ไฟล์ที่อัปโหลดไม่ใช่รูปภาพ', 422);

            $plan->gate($uid, 'image', 'แกะเมนูจากรูป');   // เกินโควต้า -> 402
            $chef = new GeminiService();
            $menuName = $chef->extractMenu(base64_encode($bytes), $mime);
            $plan->consume($uid, 'image');

            $logged = null;
            $autoLog = !empty($in['auto_log']) && $menuName !== 'ไม่ทราบเมนู';
            if ($autoLog) {
                $svc = new MealService();
                $logged = $svc->logMeal($uid, $menuName, ['source' => 'image', 'meal_type' => $in['meal_type'] ?? null]);
            }
            log_message($uid, 'web', $u['username'], 'image', '📸 [ส่งรูปอาหาร]',
                $menuName . ($autoLog ? ' (บันทึกแล้ว)' : ''));
            json_response(['ok' => true, 'data' => ['menu_name' => $menuName, 'logged' => $logged]]);

        // ---------- บัญชี & แพ็กเกจ ----------
        case 'account':
            $code = $plan->planOf($uid);
            $p    = $plan->plan($code);
            $exp  = Database::pdo()->prepare('SELECT plan_expires_at FROM users WHERE id = ?');
            $exp->execute([$uid]);
            json_response(['ok' => true, 'data' => [
                'plan'       => ['code' => $code, 'name' => $p['name'], 'price_month' => (int) $p['price_month']],
                'expires_at' => $exp->fetchColumn() ?: null,
                'usage'      => $plan->usageSummary($uid),
                'plans'      => $plan->allPlans(),
                'user'       => ['username' => $u['username'], 'name' => $u['name']],
            ]]);

        // ---------- ขออัปเกรดแพ็กเกจ -> คืนข้อมูลชำระเงิน (PromptPay + ติดต่อแอดมิน) ----------
        case 'upgrade':
            $target = $in['plan'] ?? 'pro';
            if ($target === 'free' || !in_array($target, array_column($plan->allPlans(), 'code'), true)) {
                json_error('แพ็กเกจไม่ถูกต้อง', 422);
            }
            $subId  = $plan->requestUpgrade($uid, $target);
            $amount = (int) $plan->plan($target)['price_month'];
            $pay    = app_config()['payment'] ?? [];
            $ppId   = $pay['promptpay_id'] ?? '';
            log_message($uid, 'web', $u['username'], 'upgrade', "ขออัปเกรด $target", "คำขอ #$subId");
            json_response(['ok' => true, 'data' => [
                'subscription_id' => $subId,
                'payment' => [
                    'amount'        => $amount,
                    'ref'           => 'WE' . $subId,
                    'payee_name'    => $pay['payee_name'] ?? 'WhatEat',
                    'promptpay'     => PromptPay::isConfigured($ppId) ? PromptPay::payload($ppId, $amount) : null,
                    'admin_contact' => $pay['admin_contact'] ?? null,
                ],
            ], 'reply' => 'สแกน QR เพื่อชำระ แล้วกด "แจ้งชำระแล้ว"']);

        // ---------- แจ้งว่าชำระเงินแล้ว (รอแอดมินตรวจสอบ) ----------
        case 'payment_notify':
            $sid = (int) ($in['subscription_id'] ?? 0);
            $st  = Database::pdo()->prepare(
                "UPDATE subscriptions SET status='awaiting' WHERE id=? AND user_id=? AND status='pending'"
            );
            $st->execute([$sid, $uid]);
            if ($st->rowCount() === 0) {
                json_error('ไม่พบคำขอ หรือสถานะไม่ถูกต้อง', 404);
            }
            log_message($uid, 'web', $u['username'], 'upgrade', "แจ้งชำระ #$sid", 'รอแอดมินตรวจสอบ');
            json_response(['ok' => true, 'reply' => 'รับแจ้งชำระแล้ว ✅ แอดมินจะตรวจสอบและเปิด Pro ให้เร็วที่สุด']);

        default:
            json_error('ไม่รู้จักคำสั่ง', 400);
    }
} catch (Throwable $e) {
    json_error('เกิดข้อผิดพลาด', 500, $e->getMessage());
}
