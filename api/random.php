<?php
/**
 * GET/POST /api/random.php
 * สุ่มเมนูแบบฉลาด + แนะนำร้านใกล้เคียง (ฟีเจอร์ 2 + ร้านอาหาร)
 *
 * Params: platform, user_id, count (optional, default 1)
 *         lat, lng (optional) — ถ้าผู้ใช้เพิ่งส่ง location มา
 *
 * ตรรกะ location:
 *   - ส่ง lat/lng มา      -> บันทึกเป็นพิกัดล่าสุด แล้วใช้เลย
 *   - ไม่ส่งมา            -> ใช้พิกัดที่แคชไว้ (ภายใน location_cache_hours ชม.)
 *   - ไม่มีพิกัดที่ใช้ได้ -> คืนแค่ชื่อเมนู (ไม่มีร้าน)
 */

require_once __DIR__ . '/../src/MealService.php';
require_once __DIR__ . '/../src/PlacesService.php';
require_once __DIR__ . '/../src/PlanService.php';

$cfg = app_config();
require_api_key();

$in = read_input();

foreach (['platform', 'user_id'] as $f) {
    if (empty($in[$f])) {
        json_error("ต้องส่งฟิลด์ '$f'", 422);
    }
}

$count = max(1, min(5, (int) ($in['count'] ?? 1)));

try {
    maybe_prune(); // เก็บกวาด cache/attempts เก่าแบบสุ่มเบา ๆ
    $userId  = get_or_create_user($in['platform'], (string) $in['user_id'], $in['display_name'] ?? null);
    $service = new MealService();
    $picks   = $service->smartRandom($userId, $count);

    if (empty($picks)) {
        $reply = '🤔 ยังไม่มีเมนูในคลังให้สุ่มเลย ลองบันทึกเมนูที่กินสักสองสามอย่างก่อนนะ';
        log_message($userId, $in['platform'], (string) $in['user_id'], 'random', '[สุ่มเมนู]', $reply);
        json_response(['ok' => true, 'data' => [], 'reply' => $reply]);
    }

    // ---------- หาพิกัดที่ใช้ได้ (ส่งใหม่ หรือแคช) ----------
    $lat = $in['lat'] ?? ($in['latitude'] ?? null);
    $lng = $in['lng'] ?? ($in['longitude'] ?? null);
    $loc = null;
    if (valid_latlng($lat, $lng)) {
        save_user_location($userId, (float) $lat, (float) $lng);
        $loc = ['lat' => (float) $lat, 'lng' => (float) $lng, 'fresh' => true];
    } else {
        $loc = get_user_location($userId, (int) ($cfg['google']['location_cache_hours'] ?? 3));
    }

    // ---------- แนะนำร้าน (เฉพาะสุ่มเมนูเดียว + มีพิกัด) ----------
    $restaurants = [];
    $grabUrl = null;
    $flex = null;
    if ($count === 1 && $loc) {
        try {
            $places = new PlacesService();
            $menuName = $picks[0]['name'];
            $grabUrl  = $places->grabLink($menuName);
            $planChk  = new PlanService();
            if ($places->isConfigured() && $planChk->check($userId, 'places')['ok']) {
                $restaurants = $places->searchRestaurants($menuName, $loc['lat'], $loc['lng']);
                $planChk->consume($userId, 'places');
                if ($restaurants) {
                    $flex = $places->lineFlexCarousel($menuName, $restaurants, $grabUrl);
                }
            }
        } catch (Throwable $e) {
            // ถ้า Places ล้ม -> degrade เป็นเมนูอย่างเดียว (ไม่ทำให้ทั้ง request พัง)
            app_log('WARN', 'places recommend fail: ' . $e->getMessage());
        }
    }

    // ---------- ข้อความตอบกลับ ----------
    if ($count === 1) {
        $m = $picks[0];
        $reply = sprintf("🎲 มื้อนี้ลองเมนูนี้ดูไหม?\n\n🍽️ %s%s",
            $m['name'],
            $m['category'] ? "\nหมวด: {$m['category']}" : ''
        );
        if ($restaurants) {
            $medals = ['🥇', '🥈', '🥉'];
            $reply .= "\n\n🏆 ร้านแนะนำใกล้คุณ:";
            foreach ($restaurants as $i => $r) {
                $reply .= sprintf("\n%s %s ⭐%.1f (%s) · %s กม.",
                    $medals[$i] ?? '•', $r['name'], $r['rating'],
                    number_format($r['reviews']), $r['distance_km']);
            }
            if ($grabUrl) {
                $reply .= "\n\n🛵 สั่งผ่าน GrabFood: " . $grabUrl;
            }
        } elseif ($count === 1 && !$loc) {
            $reply .= "\n\n📍 ส่งตำแหน่งที่อยู่มา เดี๋ยวแนะนำร้านใกล้ๆ ให้!";
        }
    } else {
        $lines = array_map(fn($m) => '• ' . $m['name'], $picks);
        $reply = "🎲 สุ่มมาให้เลือก {$count} เมนู:\n\n" . implode("\n", $lines);
    }

    log_message($userId, $in['platform'], (string) $in['user_id'], 'random', '[สุ่มเมนู]', $reply);

    json_response([
        'ok'           => true,
        'data'         => $picks,
        'restaurants'  => $restaurants,   // Top N (ว่างถ้าไม่มีพิกัด/ไม่พบ)
        'grab_url'     => $grabUrl,
        'flex'         => $flex,          // LINE Flex Carousel พร้อมส่ง (null ถ้าไม่มีร้าน)
        'location_used' => $loc ? ['lat' => $loc['lat'], 'lng' => $loc['lng']] : null,
        'reply'        => $reply,
    ]);
} catch (Throwable $e) {
    json_error('สุ่มเมนูไม่สำเร็จ', 500, $e->getMessage());
}
