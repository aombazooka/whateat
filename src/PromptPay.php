<?php
/**
 * PromptPay – สร้าง payload สำหรับ Thai QR Payment (มาตรฐาน EMVCo)
 * นำ payload ไป render เป็น QR ฝั่ง browser ได้ (สแกนจ่ายผ่านแอปธนาคารใดก็ได้)
 *
 * รองรับ proxy: เบอร์มือถือ (10 หลัก) · เลขบัตร ปชช./นิติบุคคล (13 หลัก) · e-Wallet (15 หลัก)
 */
class PromptPay
{
    /** สร้าง payload string (ใส่ amount = 0 เพื่อให้ผู้จ่ายกรอกเอง) */
    public static function payload(string $id, float $amount = 0): string
    {
        $id = preg_replace('/[^0-9]/', '', $id);

        // เลือกชนิด proxy + จัดรูปแบบค่า
        if (strlen($id) >= 15) {
            $tag = '03'; $val = $id;                       // e-Wallet
        } elseif (strlen($id) === 13) {
            $tag = '02'; $val = $id;                       // บัตร ปชช./นิติบุคคล
        } else {
            $tag = '01'; $val = '0066' . ltrim($id, '0');  // มือถือ -> 0066 + เบอร์ (ตัด 0 หน้า)
        }

        $merchant = self::tlv('00', 'A000000677010111') . self::tlv($tag, $val);

        $p  = self::tlv('00', '01');                       // Payload Format Indicator
        $p .= self::tlv('01', $amount > 0 ? '12' : '11');  // 12=dynamic(มียอด) 11=static
        $p .= self::tlv('29', $merchant);                  // PromptPay merchant account
        $p .= self::tlv('58', 'TH');                       // ประเทศ
        $p .= self::tlv('53', '764');                      // สกุลเงิน THB
        if ($amount > 0) {
            $p .= self::tlv('54', number_format($amount, 2, '.', ''));
        }
        $p .= '6304';                                      // CRC tag + len
        $p .= self::crc16($p);
        return $p;
    }

    /** TLV: id(2) + length(2) + value */
    private static function tlv(string $id, string $val): string
    {
        return $id . sprintf('%02d', strlen($val)) . $val;
    }

    /** CRC16/CCITT-FALSE (init 0xFFFF, poly 0x1021) — คืน hex 4 ตัวพิมพ์ใหญ่ */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }
        return sprintf('%04X', $crc);
    }

    /** ตั้งค่า id แล้วหรือยัง (ใช้เช็คก่อนโชว์ QR) */
    public static function isConfigured(string $id): bool
    {
        return $id !== '' && $id !== 'YOUR_PROMPTPAY_ID' && preg_match('/^[0-9]{10,15}$/', preg_replace('/[^0-9]/', '', $id));
    }
}
