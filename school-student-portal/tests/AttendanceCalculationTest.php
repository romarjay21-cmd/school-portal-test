<?php

/**
 * AttendanceCalculationTest
 *
 * Unit tests for the attendance percentage calculation formula and the
 * low-attendance warning condition used in student/attendance.php:
 *
 *   $attendance_pct = ($total_records > 0)
 *       ? ($present_count / $total_records) * 100
 *       : null;
 *
 *   $show_warning = ($attendance_pct !== null && $attendance_pct < 75.0);
 *
 * Only 'present' status counts; 'late' and 'absent' do NOT count as present.
 *
 * Requirements: 5.3, 5.4
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class AttendanceCalculationTest extends TestCase
{
    /**
     * Compute the attendance percentage using the same formula as
     * student/attendance.php.
     *
     * @param array<array{status: string}> $records
     * @return float|null  null when the record set is empty
     */
    private function computeAttendancePct(array $records): ?float
    {
        $total_records = count($records);

        if ($total_records === 0) {
            return null;
        }

        $present_count = 0;
        foreach ($records as $record) {
            if ($record['status'] === 'present') {
                $present_count++;
            }
        }

        return ($present_count / $total_records) * 100;
    }

    /**
     * Determine whether the low-attendance warning should be shown, using the
     * same condition as student/attendance.php.
     *
     * @param float|null $attendance_pct
     * @return bool
     */
    private function shouldShowWarning(?float $attendance_pct): bool
    {
        return ($attendance_pct !== null && $attendance_pct < 75.0);
    }

    // ── All present ───────────────────────────────────────────────────────────

    /**
     * All 10 records 'present' → 100%, no warning.
     *
     * Requirements: 5.3, 5.4
     */
    public function testAllPresentGives100PercentNoWarning(): void
    {
        $records = array_fill(0, 10, ['status' => 'present']);

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            100.0,
            $pct,
            1e-9,
            'All-present records (10) should yield 100%.'
        );

        $this->assertFalse(
            $this->shouldShowWarning($pct),
            'No warning should be shown at 100% attendance.'
        );
    }

    // ── All absent ────────────────────────────────────────────────────────────

    /**
     * All 10 records 'absent' → 0%, warning shown.
     *
     * Requirements: 5.3, 5.4
     */
    public function testAllAbsentGivesZeroPercentWithWarning(): void
    {
        $records = array_fill(0, 10, ['status' => 'absent']);

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            0.0,
            $pct,
            1e-9,
            'All-absent records (10) should yield 0%.'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown at 0% attendance.'
        );
    }

    // ── Mixed statuses ────────────────────────────────────────────────────────

    /**
     * 7 present, 3 absent → 70%, warning shown.
     *
     * Requirements: 5.3, 5.4
     */
    public function testMixedStatusesGives70PercentWithWarning(): void
    {
        $records = array_merge(
            array_fill(0, 7, ['status' => 'present']),
            array_fill(0, 3, ['status' => 'absent'])
        );

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            70.0,
            $pct,
            1e-9,
            '7 present / 10 total should yield 70%.'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown at 70% attendance.'
        );
    }

    // ── Exactly 75% boundary ─────────────────────────────────────────────────

    /**
     * Exactly 75%: 3 present, 1 absent → 75%, NO warning.
     * The threshold is strictly < 75%, so 75% itself must not trigger a warning.
     *
     * Requirements: 5.3, 5.4
     */
    public function testExactly75PercentNoWarning(): void
    {
        $records = [
            ['status' => 'present'],
            ['status' => 'present'],
            ['status' => 'present'],
            ['status' => 'absent'],
        ];

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            75.0,
            $pct,
            1e-9,
            '3 present / 4 total should yield exactly 75%.'
        );

        $this->assertFalse(
            $this->shouldShowWarning($pct),
            'No warning should be shown at exactly 75% (threshold is strictly < 75%).'
        );
    }

    // ── Just below 75% ───────────────────────────────────────────────────────

    /**
     * Just below 75%: 2 present, 1 absent → 66.67%, warning shown.
     *
     * Requirements: 5.3, 5.4
     */
    public function testJustBelow75PercentShowsWarning(): void
    {
        $records = [
            ['status' => 'present'],
            ['status' => 'present'],
            ['status' => 'absent'],
        ];

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            200.0 / 3.0,
            $pct,
            1e-9,
            '2 present / 3 total should yield ~66.67%.'
        );

        $this->assertLessThan(
            75.0,
            $pct,
            'Percentage should be below 75%.'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown when attendance is below 75%.'
        );
    }

    // ── All late ─────────────────────────────────────────────────────────────

    /**
     * All 5 records 'late' → 0%, warning shown.
     * 'late' does NOT count as present.
     *
     * Requirements: 5.3, 5.4
     */
    public function testAllLateGivesZeroPercentWithWarning(): void
    {
        $records = array_fill(0, 5, ['status' => 'late']);

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            0.0,
            $pct,
            1e-9,
            'All-late records (5) should yield 0% (late does not count as present).'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown at 0% attendance (all late).'
        );
    }

    // ── Empty records ─────────────────────────────────────────────────────────

    /**
     * Empty record set → null, no warning.
     *
     * Requirements: 5.3, 5.4
     */
    public function testEmptyRecordsReturnsNullAndNoWarning(): void
    {
        $pct = $this->computeAttendancePct([]);

        $this->assertNull(
            $pct,
            'An empty record set should return null (no percentage to display).'
        );

        $this->assertFalse(
            $this->shouldShowWarning($pct),
            'No warning should be shown when there are no records.'
        );
    }
}
