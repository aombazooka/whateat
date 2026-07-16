<?php
/**
 * db/migrate.php – ตัวรัน migration แบบเวอร์ชัน
 * รัน:  php db/migrate.php
 *
 * อ่านไฟล์ db/migrations/*.sql ตามลำดับชื่อ แล้วรันเฉพาะอันที่ยังไม่เคยรัน
 * (บันทึกไว้ในตาราง schema_migrations) — รันซ้ำได้ปลอดภัย
 */

require __DIR__ . '/../src/Database.php';

$pdo = Database::pdo();
$pdo->exec("SET NAMES utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$applied = array_flip($pdo->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN));

$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);

$ran = 0;
foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (isset($applied[$version])) {
        continue;
    }
    echo "Applying {$version} ... ";
    $sql = file_get_contents($file);
    try {
        // แยกทีละคำสั่งด้วย ';' ท้ายบรรทัด (เหมาะกับ DDL ธรรมดา)
        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || str_starts_with($stmt, '--')) {
                continue;
            }
            $pdo->exec($stmt);
        }
        $pdo->prepare("INSERT INTO schema_migrations (version) VALUES (?)")->execute([$version]);
        echo "OK\n";
        $ran++;
    } catch (Throwable $e) {
        echo "FAILED: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo $ran === 0 ? "✓ ฐานข้อมูลเป็นปัจจุบันแล้ว (ไม่มี migration ค้าง)\n" : "✓ รัน migration ใหม่ {$ran} รายการ\n";
