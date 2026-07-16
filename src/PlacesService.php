<?php
/**
 * PlacesService – แนะนำร้านอาหารใกล้เคียงจาก Google Places API (New)
 *   - searchRestaurants()  ค้นหา + กรอง + จัดอันดับผสม + แคช -> Top N
 *   - rankAndFormat()      ตรรกะจัดอันดับ (แยกออกมาเพื่อทดสอบง่าย)
 *   - grabLink()           ลิงก์ค้นหา GrabFood ตามชื่อเมนู
 *   - lineFlexCarousel()   แปลงผลเป็น LINE Flex Message (Carousel) พร้อมส่ง
 *
 * หมายเหตุ: เรียกแบบ server-side (X-Goog-Api-Key header) — ไม่เปิด key ให้ browser
 *           ไม่ดึงรูปจริง (Place Photos) เพื่อเลี่ยงค่าใช้จ่าย + ไม่โชว์ key
 */

require_once __DIR__ . '/helpers.php';

class PlacesService
{
    private array $cfg;
    private array $g;
    private PDO $pdo;

    public function __construct()
    {
        $this->cfg = app_config();
        $this->g   = $this->cfg['google'] ?? [];
        $this->pdo = Database::pdo();
    }

    /** ตั้งค่า API key ครบหรือยัง (ใช้เช็คก่อนเรียก เพื่อ degrade ได้ถ้ายังไม่ตั้ง) */
    public function isConfigured(): bool
    {
        $k = $this->g['places_api_key'] ?? '';
        return $k !== '' && $k !== 'YOUR_GOOGLE_PLACES_KEY';
    }

    /**
     * ค้นหาร้านแนะนำสำหรับเมนู (มีแคชในตัว)
     * @return array รายการร้าน Top N (ว่าง = ไม่พบ/ไม่มีร้านคะแนนถึงเกณฑ์)
     */
    public function searchRestaurants(string $menuName, float $lat, float $lng): array
    {
        $key = $this->cacheKey($menuName, $lat, $lng);

        $cached = $this->getCache($key);
        if ($cached !== null) {
            return $cached;
        }

        $raw    = $this->fetchFromGoogle($menuName, $lat, $lng);
        $ranked = $this->rankAndFormat($raw, $lat, $lng);
        $this->putCache($key, $menuName, $lat, $lng, $ranked);

        return $ranked;
    }

    /**
     * กรอง (rating >= min) + จัดอันดับแบบผสม + จัดรูปแบบ -> Top N
     * คะแนนผสม = rating*wR + reviews(log)*wV + ความใกล้*wD
     * เปิด public เพื่อให้ unit-test ได้โดยไม่ต้องเรียก API จริง
     */
    public function rankAndFormat(array $places, float $lat, float $lng): array
    {
        $minRating = (float) ($this->g['min_rating'] ?? 4.0);
        $w         = $this->g['rank_weights'] ?? ['rating' => 0.4, 'reviews' => 0.3, 'distance' => 0.3];
        $radiusKm  = ((float) ($this->g['search_radius_m'] ?? 3000)) / 1000.0;

        $items = [];
        foreach ($places as $p) {
            $rating = (float) ($p['rating'] ?? 0);
            if ($rating < $minRating) {
                continue; // กรองร้านรีวิวต่ำกว่าเกณฑ์
            }
            $plat = $p['location']['latitude']  ?? null;
            $plng = $p['location']['longitude'] ?? null;
            if ($plat === null || $plng === null) {
                continue;
            }
            $dist = haversine_km($lat, $lng, (float) $plat, (float) $plng);
            $items[] = [
                'name'        => $p['displayName']['text'] ?? ($p['displayName'] ?? '(ไม่ทราบชื่อร้าน)'),
                'rating'      => round($rating, 1),
                'reviews'     => (int) ($p['userRatingCount'] ?? 0),
                'distance_km' => round($dist, 2),
                'address'     => $p['formattedAddress'] ?? '',
                'maps_url'    => $p['googleMapsUri']
                    ?? ('https://www.google.com/maps/search/?api=1&query=' . $plat . ',' . $plng),
                '_dist'       => $dist,
            ];
        }
        if (!$items) {
            return [];
        }

        // normalize แล้วให้คะแนนผสม
        $maxReviews = max(array_map(fn($i) => $i['reviews'], $items)) ?: 1;
        foreach ($items as &$it) {
            $nRating  = $it['rating'] / 5.0;
            $nReviews = log10(1 + $it['reviews']) / log10(1 + $maxReviews); // log scale กัน outlier
            $nProx    = 1 - min(1.0, $it['_dist'] / max(0.001, $radiusKm));
            $it['score'] = round(
                $w['rating'] * $nRating + $w['reviews'] * $nReviews + $w['distance'] * $nProx,
                4
            );
        }
        unset($it);

        usort($items, fn($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($items, 0, (int) ($this->g['top_n'] ?? 3));

        // เอา field ภายในออก
        return array_values(array_map(function ($i) {
            unset($i['_dist']);
            return $i;
        }, $top));
    }

    /** ลิงก์ค้นหา GrabFood ตามชื่อเมนู */
    public function grabLink(string $menuName): string
    {
        $base = $this->cfg['grab_search_url'] ?? 'https://food.grab.com/th/th/restaurants?search=';
        return $base . rawurlencode($menuName);
    }

    /**
     * สร้าง LINE Flex Message (Carousel) จากรายการร้าน — พร้อมให้ n8n ส่งตรง
     * คืน object รูปแบบ { type:'flex', altText, contents:{ type:'carousel', contents:[bubbles] } }
     */
    public function lineFlexCarousel(string $menuName, array $restaurants, string $grabUrl): array
    {
        $bubbles = [];
        foreach ($restaurants as $idx => $r) {
            $bubbles[] = [
                'type' => 'bubble',
                'size' => 'kilo',
                'header' => [
                    'type' => 'box', 'layout' => 'vertical', 'paddingAll' => 'lg',
                    'backgroundColor' => '#1F1810',
                    'contents' => [
                        ['type' => 'text', 'text' => '🍽️ ' . $menuName, 'color' => '#D9B15A', 'size' => 'sm', 'weight' => 'bold'],
                        ['type' => 'text', 'text' => $r['name'], 'color' => '#FFFFFF', 'size' => 'lg', 'weight' => 'bold', 'wrap' => true],
                    ],
                ],
                'body' => [
                    'type' => 'box', 'layout' => 'vertical', 'spacing' => 'sm',
                    'contents' => [
                        ['type' => 'box', 'layout' => 'baseline', 'contents' => [
                            ['type' => 'text', 'text' => '⭐ ' . number_format($r['rating'], 1), 'size' => 'sm', 'color' => '#E8CD8F', 'flex' => 0],
                            ['type' => 'text', 'text' => '(' . number_format($r['reviews']) . ' รีวิว)', 'size' => 'sm', 'color' => '#999999', 'margin' => 'sm'],
                        ]],
                        ['type' => 'box', 'layout' => 'baseline', 'contents' => [
                            ['type' => 'text', 'text' => '📍 ' . $r['distance_km'] . ' กม.', 'size' => 'sm', 'color' => '#AAAAAA', 'flex' => 0],
                        ]],
                        ['type' => 'text', 'text' => $r['address'] ?: ' ', 'size' => 'xxs', 'color' => '#888888', 'wrap' => true, 'maxLines' => 2],
                    ],
                ],
                'footer' => [
                    'type' => 'box', 'layout' => 'vertical', 'spacing' => 'sm',
                    'contents' => [
                        ['type' => 'button', 'style' => 'primary', 'color' => '#D9B15A', 'height' => 'sm',
                         'action' => ['type' => 'uri', 'label' => '🗺️ ดูแผนที่', 'uri' => $r['maps_url']]],
                        ['type' => 'button', 'style' => 'secondary', 'height' => 'sm',
                         'action' => ['type' => 'uri', 'label' => '🛵 สั่ง GrabFood', 'uri' => $grabUrl]],
                    ],
                ],
            ];
        }

        return [
            'type'    => 'flex',
            'altText' => "ร้าน{$menuName}แนะนำใกล้คุณ 🍽️",
            'contents' => ['type' => 'carousel', 'contents' => $bubbles],
        ];
    }

    // ----------------- ภายใน -----------------

    private function cacheKey(string $menu, float $lat, float $lng): string
    {
        // ปัดพิกัด ~100m เพื่อให้คนอยู่ใกล้กันใช้แคชร่วมกันได้
        return hash('sha256', mb_strtolower(trim($menu)) . '|' . round($lat, 3) . '|' . round($lng, 3));
    }

    private function getCache(string $key): ?array
    {
        $ttl = (int) ($this->g['cache_minutes'] ?? 45);
        $s = $this->pdo->prepare(
            'SELECT payload FROM places_cache WHERE cache_key = ? AND created_at >= (NOW() - INTERVAL ? MINUTE)'
        );
        $s->execute([$key, $ttl]);
        $p = $s->fetchColumn();
        if ($p === false) {
            return null;
        }
        $d = json_decode($p, true);
        return is_array($d) ? $d : null;
    }

    private function putCache(string $key, string $menu, float $lat, float $lng, array $data): void
    {
        $this->pdo->prepare(
            'INSERT INTO places_cache (cache_key, menu_name, lat, lng, payload)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), created_at = NOW(),
                                     menu_name = VALUES(menu_name), lat = VALUES(lat), lng = VALUES(lng)'
        )->execute([$key, $menu, $lat, $lng, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    }

    /** ยิง Google Places API (New) Text Search */
    private function fetchFromGoogle(string $menuName, float $lat, float $lng): array
    {
        $apiKey = $this->g['places_api_key'] ?? '';
        if (!$apiKey || $apiKey === 'YOUR_GOOGLE_PLACES_KEY') {
            throw new RuntimeException('ยังไม่ได้ตั้งค่า Google Places API key');
        }

        $body = [
            'textQuery'      => $menuName,
            'languageCode'   => $this->g['language'] ?? 'th',
            'regionCode'     => strtoupper($this->g['region'] ?? 'TH'),
            'maxResultCount' => 15,
            'includedType'   => 'restaurant',
            'locationBias'   => [
                'circle' => [
                    'center' => ['latitude' => $lat, 'longitude' => $lng],
                    'radius' => (float) ($this->g['search_radius_m'] ?? 3000),
                ],
            ],
        ];

        // FieldMask: ขอเฉพาะ field ที่ใช้ (ไม่ขอรูป = ประหยัด + ไม่โชว์ key)
        $fieldMask = 'places.id,places.displayName,places.rating,places.userRatingCount,'
                   . 'places.location,places.formattedAddress,places.googleMapsUri';

        $ch = curl_init($this->g['places_endpoint'] ?? 'https://places.googleapis.com/v1/places:searchText');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Goog-Api-Key: ' . $apiKey,
                'X-Goog-FieldMask: ' . $fieldMask,
            ],
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 15,
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($res === false) {
            throw new RuntimeException('เรียก Google Places ไม่สำเร็จ: ' . $err);
        }
        if ($code < 200 || $code >= 300) {
            app_log('ERROR', 'Places API HTTP ' . $code . ': ' . substr((string) $res, 0, 300));
            throw new RuntimeException('Google Places ตอบกลับ error (HTTP ' . $code . ')');
        }

        $data = json_decode($res, true);
        return $data['places'] ?? [];
    }
}
