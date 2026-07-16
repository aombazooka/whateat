<?php
/**
 * tests/run.php – ชุดทดสอบอัตโนมัติ (service layer)
 * รัน:  php tests/run.php
 * คืน exit code 0 ถ้าผ่านทั้งหมด, 1 ถ้ามี fail (ใช้ใน CI ได้)
 *
 * ทดสอบโดยตรงผ่าน service (ไม่ผ่าน HTTP) — เร็ว, ภาษาไทยเชื่อถือได้
 * สร้าง user ทดสอบ prefix '_t_' แล้วลบทิ้งเสมอ
 */

require __DIR__ . '/../src/MealService.php';
require __DIR__ . '/../src/PlanService.php';
require __DIR__ . '/../src/PlacesService.php';
require __DIR__ . '/../src/PromptPay.php';

$pass = 0; $fail = 0; $fails = [];
function ok(string $name, bool $cond): void {
    global $pass, $fail, $fails;
    if ($cond) { $pass++; echo "  [PASS] $name\n"; }
    else { $fail++; $fails[] = $name; echo "  [FAIL] $name\n"; }
}
function section(string $s): void { echo "\n== $s ==\n"; }

$pdo = Database::pdo();
// ล้าง user ทดสอบเก่า (เผื่อรอบก่อนค้าง)
$pdo->exec("DELETE FROM users WHERE platform='web' AND platform_user_id LIKE '_t_%'");

$uid  = get_or_create_user('web', '_t_main', 'TestMain');
$uid2 = get_or_create_user('web', '_t_other', 'TestOther');
$meal = new MealService();
$plan = new PlanService();
$places = new PlacesService();

// ---------------- helpers ----------------
section('helpers');
ok('valid_latlng rejects 0,0', valid_latlng(0, 0) === false);
ok('valid_latlng accepts BKK', valid_latlng(13.75, 100.5) === true);
ok('haversine ~1.5km', (function(){ $d = haversine_km(9.1382,99.3215,9.1500,99.3300); return $d > 0.5 && $d < 3; })());
ok('normalize_food_type guards junk', normalize_food_type('xyz') === 'main' && normalize_food_type('drink') === 'drink');
ok('food_type_th', food_type_th('dessert') === 'ของหวาน');
ok('meal_type_th', meal_type_th('dinner') === 'มื้อเย็น');
ok('guess_meal_type valid', in_array(guess_meal_type(null), ['breakfast','lunch','dinner','snack'], true));

// ---------------- MealService ----------------
section('MealService');
$r = $meal->logMeal($uid, 'ข้าวกะเพราหมูกรอบ', ['food_type'=>'main','meal_type'=>'lunch']);
ok('logMeal returns thai name', $r['menu_name'] === 'ข้าวกะเพราหมูกรอบ');
ok('logMeal restaurant null', $r['restaurant_name'] === null);
$r2 = $meal->logMeal($uid, 'น้ำมะพร้าว', ['food_type'=>'drink','meal_type'=>'snack','restaurant_name'=>'ร้านลุงมี']);
ok('logMeal saves restaurant', $r2['restaurant_name'] === 'ร้านลุงมี');
$onlyMain = true;
for ($i=0;$i<20;$i++) foreach ($meal->smartRandom($uid,3) as $p) if (($p['food_type']??'main') !== 'main') $onlyMain = false;
ok('smartRandom main-only', $onlyMain);
$h = $meal->history($uid, 10, 0);
ok('history returns 2', count($h) === 2);
ok('history has food_type+restaurant', isset($h[0]['food_type'], $h[0]['restaurant_name']));
ok('countHistory = 2', $meal->countHistory($uid) === 2);
$st = $meal->stats($uid, 30);
ok('stats total = 2', $st['total_meals'] === 2);

// ownership
$mid = $h[0]['id'];
ok('updateMeal blocks non-owner', $meal->updateMeal($uid2, $mid, ['menu_name'=>'HACK']) === false);
ok('deleteMeal blocks non-owner', $meal->deleteMeal($uid2, $mid) === false);
ok('updateMeal owner ok', $meal->updateMeal($uid, $mid, ['menu_name'=>'ผัดไทย','meal_type'=>'dinner']) === true);
ok('deleteMeal owner ok', $meal->deleteMeal($uid, $mid) === true);

// ---------------- PlanService ----------------
section('PlanService');
ok('new user is free', $plan->planOf($uid) === 'free');
ok('free chef limit 3', $plan->limit($uid,'chef') === 3);
ok('free places limit 5', $plan->limit($uid,'places') === 5);
for ($i=0;$i<3;$i++) { if ($plan->check($uid,'chef')['ok']) $plan->consume($uid,'chef'); }
ok('chef exhausted blocks', $plan->check($uid,'chef')['ok'] === false);
ok('usageToday chef = 3', $plan->usageToday($uid,'chef') === 3);
$plan->setPlan($uid,'pro',1,'manual');
ok('upgrade -> pro', $plan->planOf($uid) === 'pro');
ok('pro chef unlimited', $plan->limit($uid,'chef') === null);
ok('pro chef ok despite usage', $plan->check($uid,'chef')['ok'] === true);
ok('setPlan records revenue 99', (int)$pdo->query("SELECT amount FROM subscriptions WHERE user_id=$uid ORDER BY id DESC LIMIT 1")->fetchColumn() === 99);
// expiry downgrade
$pdo->prepare("UPDATE users SET plan_expires_at=(NOW()-INTERVAL 1 DAY) WHERE id=?")->execute([$uid]);
ok('expired -> auto free', $plan->planOf($uid) === 'free');
// requestUpgrade dedupe
$a = $plan->requestUpgrade($uid,'pro'); $b = $plan->requestUpgrade($uid,'pro');
ok('requestUpgrade dedupes', $a === $b && (int)$pdo->query("SELECT COUNT(*) FROM subscriptions WHERE user_id=$uid AND status='pending'")->fetchColumn() === 1);
// setPlan validates code
$plan->setPlan($uid,'garbage_xyz',1);
ok('setPlan rejects bad code', $pdo->query("SELECT plan_code FROM users WHERE id=$uid")->fetchColumn() === 'free');
ok('usageSummary 3 features', count($plan->usageSummary($uid)) === 3);
ok('allPlans = 2', count($plan->allPlans()) === 2);

// ---------------- PlacesService ----------------
section('PlacesService');
$mock = [
  ['displayName'=>['text'=>'ใกล้รีวิวน้อย'],'rating'=>4.2,'userRatingCount'=>15,'location'=>['latitude'=>9.1390,'longitude'=>99.3220]],
  ['displayName'=>['text'=>'ดังไกล'],'rating'=>4.6,'userRatingCount'=>820,'location'=>['latitude'=>9.1500,'longitude'=>99.3300]],
  ['displayName'=>['text'=>'คะแนนต่ำ'],'rating'=>3.5,'userRatingCount'=>500,'location'=>['latitude'=>9.1385,'longitude'=>99.3218]],
];
$top = $places->rankAndFormat($mock, 9.1382, 99.3215);
ok('places filters rating<4.0', !in_array('คะแนนต่ำ', array_column($top,'name')));
ok('places returns 2', count($top) === 2);
ok('places sorted by score', $top[0]['score'] >= $top[1]['score']);
$flex = $places->lineFlexCarousel('ก๋วยเตี๋ยว', $top, $places->grabLink('ก๋วยเตี๋ยว'));
ok('flex carousel valid', $flex['type'] === 'flex' && count($flex['contents']['contents']) === 2);
ok('grabLink encodes', strpos($places->grabLink('ข้าวผัด'), 'search=') !== false);

// ---------------- PromptPay ----------------
section('PromptPay');
ok('crc16 test vector 29B1', PromptPay::crc16('123456789') === '29B1');
$pl = PromptPay::payload('0812345678', 99);
ok('payload starts 000201', strpos($pl,'000201') === 0);
ok('payload has PromptPay AID', strpos($pl,'0016A000000677010111') !== false);
ok('payload has amount 99.00', strpos($pl,'540599.00') !== false);
ok('payload CRC self-consistent', PromptPay::crc16(substr($pl,0,-4)) === substr($pl,-4));
ok('isConfigured rejects placeholder', PromptPay::isConfigured('YOUR_PROMPTPAY_ID') === false);

// ---------------- cleanup ----------------
$pdo->exec("DELETE FROM users WHERE platform='web' AND platform_user_id LIKE '_t_%'");
$pdo->exec("DELETE FROM menu_master WHERE name IN ('ข้าวกะเพราหมูกรอบ','น้ำมะพร้าว','ผัดไทย') AND id>10");

echo "\n========================================\n";
echo "RESULT: $pass passed, $fail failed\n";
if ($fail) { echo "FAILED: " . implode(', ', $fails) . "\n"; }
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
