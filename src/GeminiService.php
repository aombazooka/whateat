<?php
/**
 * GeminiService – เชื่อมต่อ Google Gemini
 *   - chef()        โหมดเชฟส่วนตัว (ขอสูตรอาหาร)
 *   - extractMenu() แกะชื่อเมนูจากรูปภาพ (vision)
 */

require_once __DIR__ . '/helpers.php';

class GeminiService
{
    private array $g;

    /** System prompt โหมดเชฟส่วนตัว (ตามข้อเสนอโครงการ) */
    public const CHEF_SYSTEM_PROMPT = <<<'PROMPT'
คุณคือ Executive Chef ระดับมืออาชีพที่มีประสบการณ์ในวงการอาหารมา 20 ปี
ผู้ใช้งานจะส่งชื่อเมนูอาหารมาให้ หน้าที่ของคุณคือบอกวิธีทำและวัตถุดิบโดยละเอียด

รูปแบบการตอบบังคับ:
1. แนะนำเมนูสั้น ๆ แบบเชฟผู้หลงใหลในอาหาร (1-2 ประโยค)
2. ลิสต์ 'วัตถุดิบที่ต้องเตรียม' (บอกปริมาณกะทัดรัด พร้อมทริคการเลือกวัตถุดิบสดใหม่)
3. ลิสต์ 'วิธีทำ' แบบเป็นขั้นเป็นตอน เข้าใจง่าย ทำตามได้จริงบนเตาที่บ้าน
4. ปิดท้ายด้วย 'เคล็ดลับก้นครัว' เล็ก ๆ น้อย ๆ เพื่อยกระดับจานนี้ให้พิเศษขึ้น

ตอบเป็นภาษาไทย ใช้ emoji ประกอบพอเหมาะให้ดูน่าอ่าน ความยาวกระชับเหมาะกับการอ่านบนมือถือ
PROMPT;

    public function __construct()
    {
        $cfg = app_config();
        $this->g = $cfg['gemini'];
        if (empty($this->g['api_key']) || $this->g['api_key'] === 'YOUR_GEMINI_API_KEY_HERE') {
            json_error('ยังไม่ได้ตั้งค่า Gemini API key ในไฟล์ config/config.php', 500);
        }
    }

    /** โหมดเชฟส่วนตัว – รับชื่อเมนู คืนสูตรอาหารแบบ step-by-step */
    public function chef(string $menuName): string
    {
        $payload = [
            'system_instruction' => [
                'parts' => [['text' => self::CHEF_SYSTEM_PROMPT]],
            ],
            'contents' => [[
                'role'  => 'user',
                'parts' => [['text' => "เมนูที่ขอสูตร: {$menuName}"]],
            ]],
            'generationConfig' => [
                'temperature'     => 0.7,
                'maxOutputTokens' => 1200,
            ],
        ];

        return $this->callGenerate($payload);
    }

    /** ประเมินแคลอรี่โดยประมาณของเมนู (สั้น กระชับ) */
    public function calorie(string $menuName): string
    {
        $payload = [
            'system_instruction' => ['parts' => [['text' =>
                'คุณเป็นนักโภชนาการ ประเมิน "แคลอรี่โดยประมาณต่อ 1 จาน" ของเมนูอาหารไทย ' .
                'ตอบสั้นกระชับเป็นภาษาไทย: ช่วงแคลอรี่ (kcal) + สารอาหารหลักคร่าว ๆ + ทิปสุขภาพ 1 ข้อ ' .
                'ย้ำว่าเป็นค่าประมาณ ไม่ต้องยาว']]],
            'contents' => [[
                'role'  => 'user',
                'parts' => [['text' => "เมนู: {$menuName}"]],
            ]],
            'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 350],
        ];
        return $this->callGenerate($payload);
    }

    /**
     * แกะชื่อเมนูจากรูป (Gemini Vision)
     * @param string $imageBase64 ข้อมูลรูป base64 (ไม่มี prefix data:)
     * @param string $mime เช่น image/jpeg
     * @return string ชื่อเมนูที่เดาได้ (บรรทัดเดียว)
     */
    public function extractMenu(string $imageBase64, string $mime = 'image/jpeg'): string
    {
        $payload = [
            'contents' => [[
                'role'  => 'user',
                'parts' => [
                    ['text' => 'นี่คือรูปอาหาร 1 จาน ให้ตอบ "ชื่อเมนูภาษาไทย" ที่เป็นไปได้มากที่สุดเพียงชื่อเดียว ' .
                               'ตอบสั้น ๆ แค่ชื่อเมนู ห้ามมีคำอธิบายหรือเครื่องหมายอื่น ' .
                               'ถ้าไม่แน่ใจว่าเป็นอาหารให้ตอบว่า "ไม่ทราบเมนู"'],
                    ['inline_data' => ['mime_type' => $mime, 'data' => $imageBase64]],
                ],
            ]],
            'generationConfig' => [
                'temperature'     => 0.2,
                'maxOutputTokens' => 40,
            ],
        ];

        $text = $this->callGenerate($payload);
        // เก็บแค่บรรทัดแรก ตัดช่องว่าง/จุด
        $line = trim(strtok($text, "\n"));
        return trim($line, " \t.\"'");
    }

    /** ยิง request ไป Gemini generateContent แล้วดึงข้อความออกมา */
    private function callGenerate(array $payload): string
    {
        // ปิดโหมด "thinking" ของ gemini-2.5+ — งานเรา (สูตร/แคลอรี่/แกะเมนู) ไม่ต้องใช้
        // ช่วยลด token ~30-40% + คำตอบไม่โดนตัด + ตอบเร็วขึ้น
        // (โมเดลที่ไม่รองรับ thinkingConfig จะไม่ถูกใส่ค่านี้)
        if (str_contains($this->g['model'], '2.5') || str_contains($this->g['model'], 'gemini-3') || str_contains($this->g['model'], 'flash-latest')) {
            $payload['generationConfig']['thinkingConfig']['thinkingBudget'] = 0;
        }

        $url = sprintf(
            '%s/models/%s:generateContent?key=%s',
            rtrim($this->g['base'], '/'),
            $this->g['model'],
            urlencode($this->g['api_key'])
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => (int) ($this->g['timeout'] ?? 30),
        ]);

        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($res === false) {
            json_error('เรียก Gemini ไม่สำเร็จ: ' . $err, 502);
        }
        if ($code < 200 || $code >= 300) {
            json_error('Gemini ตอบกลับ error', 502, json_decode($res, true));
        }

        $data = json_decode($res, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if ($text === null) {
            json_error('Gemini ไม่ได้ส่งข้อความกลับมา', 502, $data);
        }
        return trim($text);
    }
}
