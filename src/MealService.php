<?php
/**
 * MealService – ตรรกะหลักด้านข้อมูลการกิน
 *   - logMeal()       บันทึกมื้ออาหาร (+ เติม menu_master อัตโนมัติ)
 *   - smartRandom()   สุ่มเมนูแบบฉลาด (ตัดของที่เพิ่งกิน + ถ่วงน้ำหนักเมนูโปรด)
 *   - stats()         สรุปสถิติการกิน
 */

require_once __DIR__ . '/helpers.php';

class MealService
{
    private PDO $pdo;
    private array $cfg;

    public function __construct()
    {
        $this->pdo = Database::pdo();
        $this->cfg = app_config();
    }

    /**
     * บันทึกมื้ออาหาร
     * @return array ข้อมูลที่บันทึก (พร้อมส่งกลับให้ n8n ไปตอบผู้ใช้)
     */
    public function logMeal(int $userId, string $menuName, array $opt = []): array
    {
        $menuName = trim($menuName);
        if ($menuName === '') {
            json_error('menu_name ว่างไม่ได้', 422);
        }

        $mealType = guess_meal_type($opt['meal_type'] ?? null);
        $source   = ($opt['source'] ?? 'text') === 'image' ? 'image' : 'text';
        $imageUrl = $opt['image_url'] ?? null;
        $note     = $opt['note'] ?? null;
        $restaurant = isset($opt['restaurant_name']) ? (trim($opt['restaurant_name']) ?: null) : null;
        $loggedAt = !empty($opt['logged_at'])
            ? date('Y-m-d H:i:s', strtotime($opt['logged_at']))
            : date('Y-m-d H:i:s');

        // เติม/หา menu_master เพื่อให้ระบบสุ่มมีคลังเมนูโตขึ้นเรื่อย ๆ
        // ถ้าผู้ใช้เลือกประเภทมาด้วย จะตั้ง/อัปเดต food_type ของเมนูให้ตรง
        $foodType = isset($opt['food_type']) ? normalize_food_type($opt['food_type']) : null;
        $menuId   = $this->ensureMenu($menuName, $foodType);

        $stmt = $this->pdo->prepare(
            'INSERT INTO meal_logs (user_id, menu_id, menu_name, restaurant_name, meal_type, source, image_url, note, logged_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $menuId, $menuName, $restaurant, $mealType, $source, $imageUrl, $note, $loggedAt]);

        return [
            'id'              => (int) $this->pdo->lastInsertId(),
            'menu_name'       => $menuName,
            'restaurant_name' => $restaurant,
            'meal_type'       => $mealType,
            'meal_type_th'    => meal_type_th($mealType),
            'logged_at'       => $loggedAt,
        ];
    }

    /**
     * หา menu_master ตามชื่อ ถ้าไม่มีให้สร้าง คืน id
     * @param string|null $foodType ถ้าระบุมา จะตั้งตอนสร้าง / อัปเดตให้เมนูที่มีอยู่
     */
    private function ensureMenu(string $name, ?string $foodType = null): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM menu_master WHERE name = ? LIMIT 1');
        $stmt->execute([$name]);
        $id = $stmt->fetchColumn();

        if ($id) {
            // เมนูมีอยู่แล้ว — ถ้าผู้ใช้ระบุประเภทมา ให้อัปเดตตามที่เลือก
            if ($foodType !== null) {
                $upd = $this->pdo->prepare('UPDATE menu_master SET food_type = ? WHERE id = ?');
                $upd->execute([$foodType, (int) $id]);
            }
            return (int) $id;
        }

        // สร้างใหม่ พร้อมประเภท (ถ้าไม่ระบุ ใช้ default 'main' จาก schema)
        if ($foodType !== null) {
            $ins = $this->pdo->prepare('INSERT INTO menu_master (name, food_type) VALUES (?, ?)');
            $ins->execute([$name, $foodType]);
        } else {
            $ins = $this->pdo->prepare('INSERT INTO menu_master (name) VALUES (?)');
            $ins->execute([$name]);
        }
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * สุ่มเมนูแบบฉลาด
     *  1) ตัดเมนูที่ user กินไปแล้วใน N วันล่าสุด
     *  2) ถ่วงน้ำหนักด้วยความถี่ที่กิน (เมนูโปรด = ออกบ่อยขึ้น)
     * @param array $categories ถ้าระบุ = สุ่มเฉพาะหมวดเหล่านี้ (ว่าง = ทุกหมวด)
     */
    public function smartRandom(int $userId, int $count = 1, array $categories = [], string $foodType = 'main'): array
    {
        $foodType = normalize_food_type($foodType);   // main/drink/dessert/snack/other
        $days  = (int) ($this->cfg['recommender']['exclude_recent_days'] ?? 3);
        $boost = (float) ($this->cfg['recommender']['favorite_boost'] ?? 2.0);

        // เมนูที่เพิ่งกิน (จะถูกตัดออก)
        $recent = $this->pdo->prepare(
            'SELECT DISTINCT menu_name FROM meal_logs
             WHERE user_id = ? AND logged_at >= (NOW() - INTERVAL ? DAY)'
        );
        $recent->execute([$userId, $days]);
        $recentNames = $recent->fetchAll(PDO::FETCH_COLUMN);

        // กรองเฉพาะหมวดที่เลือก (ถ้ามี) — ใช้ placeholder กัน SQL injection
        $catSql = ''; $catParams = [];
        $categories = array_values(array_filter(array_map('strval', $categories), fn($c) => trim($c) !== ''));
        if ($categories) {
            $catSql = ' AND m.category IN (' . implode(',', array_fill(0, count($categories), '?')) . ')';
            $catParams = $categories;
        }

        // คลังเมนูตามประเภทที่เลือก (default 'main') — แต่ละประเภทสุ่มแยกกัน ไม่ปนกัน
        $sql = "SELECT m.id, m.name, m.category, m.food_type,
                       COUNT(l.id) AS freq
                FROM menu_master m
                LEFT JOIN meal_logs l
                       ON l.menu_id = m.id AND l.user_id = ?
                WHERE m.is_active = 1 AND m.food_type = ?{$catSql}
                GROUP BY m.id, m.name, m.category, m.food_type";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$userId, $foodType], $catParams));
        $menus = $stmt->fetchAll();

        // กรองของที่เพิ่งกินออก
        $recentSet = array_flip($recentNames);
        $pool = array_values(array_filter($menus, fn($m) => !isset($recentSet[$m['name']])));

        // เผื่อกรณีทุกเมนูโดนตัดหมด -> ใช้คลังเต็ม
        if (empty($pool)) {
            $pool = $menus;
        }
        if (empty($pool)) {
            return [];
        }

        // สร้างน้ำหนัก: ฐาน 1 + freq * boost
        $weighted = [];
        foreach ($pool as $m) {
            $weight = 1.0 + ((int) $m['freq']) * $boost;
            $weighted[] = ['menu' => $m, 'w' => $weight];
        }

        $picked = $this->weightedSample($weighted, $count);
        return array_map(fn($m) => [
            'id'        => (int) $m['id'],
            'name'      => $m['name'],
            'category'  => $m['category'],
            'food_type' => $m['food_type'],
            'eaten'     => (int) $m['freq'],
        ], $picked);
    }

    /** สุ่มแบบถ่วงน้ำหนัก ไม่ซ้ำ (weighted sampling without replacement) */
    private function weightedSample(array $weighted, int $count): array
    {
        $result = [];
        $count  = max(1, min($count, count($weighted)));

        for ($i = 0; $i < $count; $i++) {
            $total = array_sum(array_column($weighted, 'w'));
            if ($total <= 0) break;

            $r = mt_rand() / mt_getrandmax() * $total;
            $acc = 0.0;
            foreach ($weighted as $idx => $item) {
                $acc += $item['w'];
                if ($r <= $acc) {
                    $result[] = $item['menu'];
                    unset($weighted[$idx]);
                    $weighted = array_values($weighted);
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * สรุปสถิติการกิน
     * @param int $userId
     * @param int $days ช่วงเวลาย้อนหลัง (วัน)
     */
    public function stats(int $userId, int $days = 30): array
    {
        // Top 5 เมนูโปรด
        $top = $this->pdo->prepare(
            'SELECT menu_name, COUNT(*) AS cnt
             FROM meal_logs
             WHERE user_id = ? AND logged_at >= (NOW() - INTERVAL ? DAY)
             GROUP BY menu_name
             ORDER BY cnt DESC, MAX(logged_at) DESC
             LIMIT 5'
        );
        $top->execute([$userId, $days]);
        $topMenus = $top->fetchAll();

        // สัดส่วนตามมื้อ
        $byMeal = $this->pdo->prepare(
            'SELECT meal_type, COUNT(*) AS cnt
             FROM meal_logs
             WHERE user_id = ? AND logged_at >= (NOW() - INTERVAL ? DAY)
             GROUP BY meal_type'
        );
        $byMeal->execute([$userId, $days]);

        // จำนวนมื้อรายวัน (7 วันล่าสุด) – ใช้ทำกราฟเส้น
        $daily = $this->pdo->prepare(
            "SELECT DATE(logged_at) AS d, COUNT(*) AS cnt
             FROM meal_logs
             WHERE user_id = ? AND logged_at >= (NOW() - INTERVAL 7 DAY)
             GROUP BY DATE(logged_at)
             ORDER BY d ASC"
        );
        $daily->execute([$userId]);

        // รวมทั้งหมด
        $total = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, COUNT(DISTINCT menu_name) AS unique_menus
             FROM meal_logs
             WHERE user_id = ? AND logged_at >= (NOW() - INTERVAL ? DAY)'
        );
        $total->execute([$userId, $days]);
        $totals = $total->fetch();

        return [
            'range_days'   => $days,
            'total_meals'  => (int) ($totals['total'] ?? 0),
            'unique_menus' => (int) ($totals['unique_menus'] ?? 0),
            'top_menus'    => $topMenus,
            'by_meal_type' => $byMeal->fetchAll(),
            'daily'        => $daily->fetchAll(),
        ];
    }

    /** ประวัติการกินของผู้ใช้ (ใหม่ -> เก่า) สำหรับหน้าประวัติบนเว็บ */
    public function history(int $userId, int $limit = 50, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.menu_name, l.restaurant_name, l.meal_type, l.source, l.logged_at,
                    COALESCE(m.food_type, \'main\') AS food_type
             FROM meal_logs l
             LEFT JOIN menu_master m ON m.id = l.menu_id
             WHERE l.user_id = :uid
             ORDER BY l.logged_at DESC, l.id DESC
             LIMIT :lim OFFSET :off'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['meal_type_th'] = meal_type_th($r['meal_type']);
            $r['food_type_th'] = food_type_th($r['food_type']);
        }
        return $rows;
    }

    /** จำนวนรายการกินทั้งหมดของผู้ใช้ */
    public function countHistory(int $userId): int
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM meal_logs WHERE user_id = ?');
        $s->execute([$userId]);
        return (int) $s->fetchColumn();
    }

    /**
     * แก้ไขรายการกิน — อนุญาตเฉพาะรายการที่เป็นของผู้ใช้คนนี้เท่านั้น
     * @return bool true ถ้าแก้สำเร็จ, false ถ้าไม่พบ/ไม่ใช่ของเรา
     */
    public function updateMeal(int $userId, int $mealId, array $f): bool
    {
        // ตรวจความเป็นเจ้าของก่อน (กันแก้ของคนอื่น)
        $own = $this->pdo->prepare('SELECT id FROM meal_logs WHERE id = ? AND user_id = ?');
        $own->execute([$mealId, $userId]);
        if (!$own->fetchColumn()) {
            return false;
        }

        $name = trim($f['menu_name'] ?? '');
        if ($name === '') {
            json_error('ชื่อเมนูว่างไม่ได้', 422);
        }
        $mealType = guess_meal_type($f['meal_type'] ?? null);
        $loggedAt = !empty($f['logged_at']) ? date('Y-m-d H:i:s', strtotime($f['logged_at'])) : null;
        $menuId   = $this->ensureMenu($name);

        $sql    = 'UPDATE meal_logs SET menu_name = ?, menu_id = ?, meal_type = ?';
        $params = [$name, $menuId, $mealType];
        if ($loggedAt) { $sql .= ', logged_at = ?'; $params[] = $loggedAt; }
        $sql   .= ' WHERE id = ? AND user_id = ?';
        $params[] = $mealId;
        $params[] = $userId;

        $this->pdo->prepare($sql)->execute($params);
        return true;
    }

    /** ลบรายการกิน — เฉพาะของผู้ใช้คนนี้ */
    public function deleteMeal(int $userId, int $mealId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM meal_logs WHERE id = ? AND user_id = ?');
        $stmt->execute([$mealId, $userId]);
        return $stmt->rowCount() > 0;
    }
}
