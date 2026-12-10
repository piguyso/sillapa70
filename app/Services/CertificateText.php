<?php

namespace App\Services;

use App\Configs;
use App\Jows_areas;
use App\jows;

/**
 * กติกากลางของเกียรติบัตรนักเรียน/ครู (ระดับเครือข่ายและระดับเขตพื้นที่)
 */
class CertificateText
{
    public const NO_CONTEST_STATUSES = [98, 99];

    public const JUDGE_BG_SHARED = 'shared';

    public const JUDGE_BG_SEPARATE = 'separate';

    /** พิมพ์ได้เฉพาะทีมที่ประกาศผลแล้วและมีคะแนน หรือรายการ 99 (มอบเกียรติบัตร); 98 = งดมอบเกียรติบัตร */
    public static function assertPrintable($team): void
    {
        abort_if($team === null, 404, 'ไม่พบข้อมูลทีม');
        $status = (int) $team->activity_status;
        abort_if($status === 98, 403, 'รายการนี้ประกาศผลแบบงดมอบเกียรติบัตร');
        abort_unless($status === 1 || $status === 99, 403,
            'ยังไม่ประกาศผลการแข่งขัน ไม่สามารถพิมพ์เกียรติบัตรได้');
        abort_if($status === 1 && (float) $team->student_score <= 0, 403,
            'ไม่สามารถพิมพ์เกียรติบัตรสำหรับผู้ไม่เข้าร่วมการแข่งขัน');
    }

    /** @return array{0:string,1:string} [ระดับเหรียญ, ลำดับรางวัล] */
    public static function award($team): array
    {
        if (in_array((int) $team->activity_status, self::NO_CONTEST_STATUSES, true)) {
            return ['เข้าร่วม', ''];
        }

        $score = (float) $team->student_score;
        $medal = match (true) {
            $score >= 80 => 'เหรียญทอง',
            $score >= 70 => 'เหรียญเงิน',
            $score >= 60 => 'เหรียญทองแดง',
            default => 'เข้าร่วม',
        };
        $rank = match ((int) $team->activity_rank) {
            1 => 'ชนะเลิศ',
            2 => 'รองชนะเลิศอันดับ ๑',
            3 => 'รองชนะเลิศอันดับ ๒',
            default => '',
        };

        return [$medal, $rank];
    }

    /**
     * เลขที่เกียรติบัตร: {ระดับ}-{รหัสกิจกรรม}-{รหัสทีม}/{ปี}
     * ระดับเขตพื้นที่ = ๐๑, ระดับเครือข่าย = ๐๔ (๐๒/๐๓ ใช้กับเกียรติบัตรกรรมการแล้ว)
     */
    public static function number(string $levelCode, $team, $year = null): string
    {
        $year = $year ?: active_year();

        return 'เลขที่ '.thainumDigit($levelCode.'-'.$team->school_activity.'-'.$team->id.'/'.$year);
    }

    /**
     * พิมพ์เลขที่เกียรติบัตรให้อยู่กึ่งกลางกรอบมุมขวาบน (X=232..291.2mm, Y=3.1..14.3mm)
     * และคืนเคอร์เซอร์ที่ (0, 13.23) เท่าเดิม เพื่อไม่ให้ตำแหน่งข้อความบรรทัดถัดไปเลื่อน
     */
    public static function renderNumber($pdf, string $text, bool $convertDigits = true): void
    {
        $clean = trim($convertDigits ? certificate_text($text) : network_label_text($text));
        $pdf::SetFont('fonts/THSarabun.ttf', '', 18);
        $pdf::SetXY(232.0, 3.1);
        $pdf::Cell(59.2, 11.2, $clean, 0, 0, 'C', 0, '', 1, false, 'T', 'M');
        $pdf::SetXY(0, 13.23);
    }

    /**
     * สร้างแผนที่ลำดับรัน 0-based ของกรรมการตัดสินทุกคนในระดับนั้น (เรียงตามกิจกรรมแล้วตาม ID ไม่ซ้ำกัน)
     *
     * @return array<int, int>
     */
    public static function judgeOffsetMap(int $schoolgroup = 0): array
    {
        if ($schoolgroup > 0) {
            $ids = Jows_areas::where('jow_area', $schoolgroup)
                ->where('jow_activity', '>', 0)
                ->orderBy('jow_activity')
                ->orderBy('id')
                ->pluck('id')
                ->all();
        } else {
            $ids = jows::where('jow_activity', '>', 0)
                ->orderBy('jow_activity')
                ->orderBy('id')
                ->pluck('id')
                ->all();
        }

        return array_flip(array_map('intval', $ids));
    }

    /**
     * สร้างเลขที่เกียรติบัตรกรรมการตัดสิน:
     * - หากตั้งค่า judge_cert_prefix + judge_cert_start ครบทั้ง 2 ช่อง:
     *   คงคำนำหน้าตามจริง + รันเลขและปี พ.ศ. เป็นเลขไทย เช่น "เลขที่ cpn1xslwos-๐๐๐๑/๒๕๖๙"
     * - หากไม่ได้ตั้งค่า: ใช้รูปแบบมาตรฐานเดิม "เลขที่ ๐๒-{รหัสกิจกรรม}/{ปี}"
     */
    public static function formatJudgeNumber(
        int $schoolgroup,
        $activity = null,
        ?int $jowId = null,
        $year = null,
        ?array $offsetMap = null,
    ): string {
        $year = $year ?: active_year();
        $config = self::resolveConfig($schoolgroup);

        $prefix = trim((string) ($config?->judge_cert_prefix ?? ''));
        $startRaw = trim((string) ($config?->judge_cert_start ?? ''));

        if ($prefix !== '' && $startRaw !== '' && ctype_digit($startRaw)) {
            $offset = 0;
            if ($jowId !== null) {
                $map = $offsetMap ?? self::judgeOffsetMap($schoolgroup);
                $offset = $map[$jowId] ?? 0;
            }
            $running = str_pad((string) ((int) $startRaw + $offset), strlen($startRaw), '0', STR_PAD_LEFT);

            return 'เลขที่ '.$prefix.'-'.thainumDigit($running).'/'.thainumDigit($year);
        }

        if ($activity !== null) {
            return 'เลขที่ ๐๒-'.thainumDigit($activity->id.$activity->activity_class.$activity->activity_subject).'/'.thainumDigit($year);
        }

        return 'เลขที่ ๐๒-๑๗๐๕๔๑๒๓/'.thainumDigit($year);
    }

    /** ตรวจสอบว่า config นี้ตั้งค่าใช้พื้นหลังแยกสำหรับเกียรติบัตรกรรมการตัดสินและมีไฟล์อยู่หรือไม่ */
    public static function usesSeparateJudgeBackground(?Configs $config): bool
    {
        return $config !== null
            && ($config->judge_certificate_mode ?: self::JUDGE_BG_SHARED) === self::JUDGE_BG_SEPARATE
            && ! empty($config->judge_certificate);
    }

    /** ค้นหาแถว Configs ของระดับเขตพื้นที่ (schoolgroup=0) หรือระดับเครือข่าย (schoolgroup>0) ตามครั้ง/ปีปัจจุบัน */
    public static function resolveConfig(int $schoolgroup = 0): ?Configs
    {
        $eventId = active_event_id();
        if ($eventId) {
            $config = Configs::where('schoolgroup', $schoolgroup)
                ->where('event_id', $eventId)
                ->first();
            if ($config) {
                return $config;
            }
        }

        $config = Configs::where('schoolgroup', $schoolgroup)
            ->where('app_year', active_year())
            ->first();

        return $config ?: Configs::where('schoolgroup', $schoolgroup)
            ->orderBy('app_year', 'desc')
            ->first();
    }

    /** คืนชื่อไฟล์พื้นหลังเกียรติบัตร ('general' = หลัก, 'judge' = กรรมการตัดสิน) พร้อม fallback อัตโนมัติ */
    public static function resolveBackgroundFile(?Configs $config, string $type = 'general'): ?string
    {
        if (! $config) {
            return null;
        }

        $year = $config->app_year ?? active_year();

        if ($type === 'judge' && self::usesSeparateJudgeBackground($config)) {
            $judgePath = storage_file_path('upload', $config->judge_certificate, $year);
            if (file_exists($judgePath)) {
                return $config->judge_certificate;
            }
        }

        return ! empty($config->app_certificate) ? $config->app_certificate : null;
    }

    /** คืนพาธเต็มของไฟล์พื้นหลังเกียรติบัตรสำหรับ TCPDF */
    public static function resolveBackgroundPath(int $schoolgroup = 0, string $type = 'general'): ?string
    {
        $config = self::resolveConfig($schoolgroup);
        $file = self::resolveBackgroundFile($config, $type);
        if (! $config || ! $file) {
            return null;
        }

        return storage_file_path('upload', $file, $config->app_year ?? active_year());
    }
}
