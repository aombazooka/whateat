<?php
/**
 * PlanService – ระบบแพ็กเกจ/สิทธิ์/โควต้า (SaaS)
 *   planOf()      คืนแผนที่ใช้ได้จริง (เช็คหมดอายุ -> downgrade free)
 *   check()       ฟีเจอร์นี้ยังใช้ได้ไหม (เทียบโควต้ารายวัน)
 *   gate()        เกินโควต้า -> json_error(402) ชวนอัปเกรด
 *   consume()     +1 หลังใช้สำเร็จ
 *   setPlan()     กำหนด/ต่อแผน (แอดมิน/หลังชำระเงิน)
 *
 * โควต้าเก็บใน usage_counters รายวัน · นิยามแผนอยู่ในตาราง plans (limits JSON)
 */

require_once __DIR__ . '/helpers.php';

class PlanService
{
    private PDO $pdo;
    private static array $planCache = [];

    public function __construct()
    {
        $this->pdo = Database::pdo();
    }

    /** คืน plan_code ที่ใช้ได้จริง — ถ้าหมดอายุจะลดเป็น free อัตโนมัติ */
    public function planOf(int $userId): string
    {
        $s = $this->pdo->prepare('SELECT plan_code, plan_expires_at FROM users WHERE id = ?');
        $s->execute([$userId]);
        $row = $s->fetch();
        if (!$row) {
            return 'free';
        }
        $code = $row['plan_code'] ?: 'free';
        if ($code !== 'free' && $row['plan_expires_at'] !== null && strtotime($row['plan_expires_at']) < time()) {
            // หมดอายุ -> downgrade
            $this->pdo->prepare("UPDATE users SET plan_code = 'free', plan_expires_at = NULL WHERE id = ?")->execute([$userId]);
            $this->pdo->prepare("UPDATE subscriptions SET status = 'expired' WHERE user_id = ? AND status = 'active'")->execute([$userId]);
            app_log('INFO', "plan expired -> free (user $userId)");
            return 'free';
        }
        return $code;
    }

    /** ข้อมูลแผน + limits (decode แล้ว) */
    public function plan(string $code): array
    {
        if (isset(self::$planCache[$code])) {
            return self::$planCache[$code];
        }
        $s = $this->pdo->prepare('SELECT code, name, price_month, limits FROM plans WHERE code = ?');
        $s->execute([$code]);
        $row = $s->fetch() ?: ['code' => 'free', 'name' => 'ฟรี', 'price_month' => 0, 'limits' => '{}'];
        $row['limits'] = json_decode($row['limits'] ?: '{}', true) ?: [];
        return self::$planCache[$code] = $row;
    }

    /** แผนทั้งหมดที่เปิดขาย */
    public function allPlans(): array
    {
        $rows = $this->pdo->query('SELECT code, name, price_month, limits FROM plans WHERE is_active = 1 ORDER BY sort_order')->fetchAll();
        foreach ($rows as &$r) {
            $r['limits'] = json_decode($r['limits'] ?: '{}', true) ?: [];
        }
        return $rows;
    }

    /** ลิมิตของ feature (null = ไม่จำกัด) */
    public function limit(int $userId, string $feature): ?int
    {
        $limits = $this->plan($this->planOf($userId))['limits'];
        return array_key_exists($feature, $limits) ? (int) $limits[$feature] : null;
    }

    public function usageToday(int $userId, string $feature): int
    {
        $s = $this->pdo->prepare('SELECT cnt FROM usage_counters WHERE user_id = ? AND feature = ? AND yday = CURDATE()');
        $s->execute([$userId, $feature]);
        return (int) $s->fetchColumn();
    }

    /** สถานะการใช้ feature: ['ok','limit','used','remaining'] */
    public function check(int $userId, string $feature): array
    {
        $limit = $this->limit($userId, $feature);
        $used  = $this->usageToday($userId, $feature);
        if ($limit === null) {
            return ['ok' => true, 'limit' => null, 'used' => $used, 'remaining' => null];
        }
        return ['ok' => $used < $limit, 'limit' => $limit, 'used' => $used, 'remaining' => max(0, $limit - $used)];
    }

    /** +1 การใช้งาน (เรียกหลังทำสำเร็จ) */
    public function consume(int $userId, string $feature): void
    {
        $this->pdo->prepare(
            'INSERT INTO usage_counters (user_id, feature, yday, cnt) VALUES (?, ?, CURDATE(), 1)
             ON DUPLICATE KEY UPDATE cnt = cnt + 1'
        )->execute([$userId, $feature]);
    }

    /** ปิดประตู: ถ้าเกินโควต้าวันนี้ -> json_error 402 (Payment Required) */
    public function gate(int $userId, string $feature, string $label = 'ฟีเจอร์นี้'): void
    {
        $c = $this->check($userId, $feature);
        if (!$c['ok']) {
            json_error(
                "$label ใช้ครบโควต้าวันนี้แล้ว ({$c['limit']}/วัน) — อัปเกรดเป็น Pro เพื่อใช้แบบไม่จำกัด",
                402,
                ['feature' => $feature, 'limit' => $c['limit'], 'upgrade' => true]
            );
        }
    }

    /** สรุปการใช้งานฟีเจอร์ที่มีโควต้า (สำหรับหน้าบัญชี) */
    public function usageSummary(int $userId): array
    {
        $limits = $this->plan($this->planOf($userId))['limits'];
        $out = [];
        foreach (['chef' => 'ขอสูตร AI', 'image' => 'แกะเมนูจากรูป', 'places' => 'แนะนำร้าน'] as $f => $lbl) {
            $out[] = [
                'feature' => $f,
                'label'   => $lbl,
                'used'    => $this->usageToday($userId, $f),
                'limit'   => array_key_exists($f, $limits) ? (int) $limits[$f] : null,
            ];
        }
        return $out;
    }

    /**
     * กำหนด/ต่อแผนให้ผู้ใช้ (แอดมิน หรือหลังยืนยันการชำระเงิน)
     * @param int|null $months จำนวนเดือน (null/0 = ไม่ตั้งวันหมด เช่น free)
     */
    public function setPlan(int $userId, string $planCode, ?int $months = 1, string $method = 'manual', int $amount = 0): void
    {
        // ตรวจว่าแผนมีจริง — กันค่าแปลกปลอมถูกยัดเข้า users.plan_code
        $valid = $this->pdo->prepare('SELECT 1 FROM plans WHERE code = ?');
        $valid->execute([$planCode]);
        if (!$valid->fetchColumn()) {
            $planCode = 'free';
        }
        // บันทึกรายได้อัตโนมัติ: ถ้าไม่ระบุยอด ใช้ราคาแผน × จำนวนเดือน
        if ($amount <= 0 && $planCode !== 'free') {
            $amount = (int) $this->plan($planCode)['price_month'] * max(1, (int) ($months ?: 1));
        }
        $expires = null;
        if ($planCode !== 'free' && $months) {
            // ต่อจากวันหมดอายุเดิม (ถ้ายังไม่หมด) ไม่งั้นเริ่มจากวันนี้
            $cur = $this->pdo->prepare('SELECT plan_expires_at FROM users WHERE id = ?');
            $cur->execute([$userId]);
            $exist = $cur->fetchColumn();
            $base = ($exist && strtotime($exist) > time()) ? strtotime($exist) : time();
            $expires = date('Y-m-d H:i:s', strtotime("+$months month", $base));
        }
        $this->pdo->prepare('UPDATE users SET plan_code = ?, plan_expires_at = ? WHERE id = ?')
            ->execute([$planCode, $expires, $userId]);
        $this->pdo->prepare(
            'INSERT INTO subscriptions (user_id, plan_code, status, started_at, expires_at, amount, method)
             VALUES (?, ?, ?, NOW(), ?, ?, ?)'
        )->execute([$userId, $planCode, $planCode === 'free' ? 'cancelled' : 'active', $expires, $amount, $method]);
    }

    /** สร้างคำขออัปเกรด (pending) — รอแอดมินอนุมัติ/ยืนยันการชำระ */
    public function requestUpgrade(int $userId, string $planCode): int
    {
        // กันสร้างคำขอซ้ำ — ถ้ามี pending ของแผนนี้ค้างอยู่แล้ว คืนอันเดิม
        $ex = $this->pdo->prepare(
            "SELECT id FROM subscriptions WHERE user_id = ? AND plan_code = ? AND status = 'pending' ORDER BY id DESC LIMIT 1"
        );
        $ex->execute([$userId, $planCode]);
        $existing = $ex->fetchColumn();
        if ($existing) {
            return (int) $existing;
        }
        $plan = $this->plan($planCode);
        $this->pdo->prepare(
            'INSERT INTO subscriptions (user_id, plan_code, status, amount, method)
             VALUES (?, ?, \'pending\', ?, \'manual\')'
        )->execute([$userId, $planCode, (int) $plan['price_month']]);
        return (int) $this->pdo->lastInsertId();
    }
}
