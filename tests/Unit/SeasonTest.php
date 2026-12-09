<?php

namespace Tests\Unit;

use App\Models\Season;
use PHPUnit\Framework\TestCase;

/**
 * The season rules that need no database: when a season shows, who it's
 * for, and when two seasons' dates clash.
 */
class SeasonTest extends TestCase
{
    public function test_status_follows_the_dates_once_published(): void
    {
        $this->assertSame('draft', Season::statusFor(false, '2026-12-01', '2027-01-06', '2026-12-15'));
        $this->assertSame('scheduled', Season::statusFor(true, '2026-12-01', '2027-01-06', '2026-11-30'));
        $this->assertSame('live', Season::statusFor(true, '2026-12-01', '2027-01-06', '2026-12-01'));
        $this->assertSame('live', Season::statusFor(true, '2026-12-01', '2027-01-06', '2027-01-06'));
        $this->assertSame('ended', Season::statusFor(true, '2026-12-01', '2027-01-06', '2027-01-07'));
    }

    public function test_ranges_sharing_a_day_overlap(): void
    {
        // The same last and first day counts.
        $this->assertTrue(Season::rangesOverlap('2026-12-01', '2027-01-06', '2027-01-06', '2027-01-10'));
        $this->assertTrue(Season::rangesOverlap('2026-12-10', '2026-12-12', '2026-12-01', '2027-01-06'));
        $this->assertFalse(Season::rangesOverlap('2026-12-01', '2027-01-06', '2027-01-07', '2027-01-10'));
        $this->assertFalse(Season::rangesOverlap('2026-10-05', '2026-10-05', '2026-12-01', '2027-01-06'));
    }

    public function test_roles_map_to_audiences(): void
    {
        $this->assertSame('students', Season::audienceOf('student'));
        $this->assertSame('instructors', Season::audienceOf('faculty'));
        $this->assertSame('instructors', Season::audienceOf('evaluator'));
        $this->assertSame('instructors', Season::audienceOf('nstp_faculty'));
        $this->assertSame('staff', Season::audienceOf('registrar'));
        $this->assertSame('staff', Season::audienceOf('super_admin'));
        $this->assertSame('staff', Season::audienceOf(null));
    }
}
