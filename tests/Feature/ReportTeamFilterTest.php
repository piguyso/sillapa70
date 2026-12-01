<?php

namespace Tests\Feature;

use App\Services\ParticipantReportService as Report;
use App\Services\TransferReadinessService;
use Tests\TestCase;

class ReportTeamFilterTest extends TestCase
{
    public function test_network_filter_labels_follow_representative_count(): void
    {
        $n = TransferReadinessService::representativeCount();
        $filters = Report::teamFilters(Report::LEVEL_NETWORK);

        $this->assertSame('ลงทะเบียน '.$n.' ทีม', $filters['eq']);
        $this->assertSame('ลงทะเบียนมากกว่า '.$n.' ทีม', $filters['gt']);
        $this->assertSame($n > 1, isset($filters['lt']));
        $this->assertStringNotContainsString('ราย', implode('', $filters));
    }

    public function test_district_filter_keeps_three(): void
    {
        $filters = Report::teamFilters(Report::LEVEL_DISTRICT);

        $this->assertSame('ลงทะเบียน 3 ทีม', $filters['eq']);
        $this->assertArrayHasKey('lt', $filters);
    }

    public function test_old_filter_keys_are_mapped(): void
    {
        $this->assertSame('gt', Report::normalizeTeamFilter('gt3'));
        $this->assertSame('', Report::normalizeTeamFilter(null));
    }
}
