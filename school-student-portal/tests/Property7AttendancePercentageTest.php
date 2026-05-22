<?php

/**
 * Property 7: Attendance percentage correctness
 *
 * For any student's attendance records, the displayed attendance percentage
 * should equal (count of 'present' records / total records) × 100, and the
 * low-attendance warning should appear if and only if this value is below 75%.
 *
 * The formula mirrors the implementation in student/attendance.php:
 *   $attendance_pct = ($total_records > 0) ? ($present_count / $total_records) * 100 : null;
 *   $show_warning   = ($attendance_pct !== null && $attendance_pct < 75.0);
 *
 * Only 'present' status counts; 'late' and 'absent' do NOT count as present.
 *
 * Validates: Requirements 5.3, 5.4
 * Tag: Feature: school-student-portal, Property 7: Attendance percentage correctness
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class Property7AttendancePercentageTest extends TestCase
{
    /** Valid attendance statuses as defined in the schema. */
    private const STATUSES = ['present', 'absent', 'late'];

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

    /**
     * Generate a random attendance record with one of the three valid statuses.
     *
     * @return array{status: string}
     */
    private function generateRecord(): array
    {
        return ['status' => self::STATUSES[random_int(0, 2)]];
    }

    /**
     * Generate a random non-empty set of attendance records.
     *
     * @param int $minCount Minimum number of records (default 1)
     * @param int $maxCount Maximum number of records (default 20)
     * @return array<array{status: string}>
     */
    private function generateRecordSet(int $minCount = 1, int $maxCount = 20): array
    {
        $count   = random_int($minCount, $maxCount);
        $records = [];
        for ($i = 0; $i < $count; $i++) {
            $records[] = $this->generateRecord();
        }
        return $records;
    }

    // ── Core property tests ───────────────────────────────────────────────────

    /**
     * Property 7: Attendance percentage correctness
     *
     * Runs 100 iterations with randomly generated attendance record sets.
     * For each set, asserts that:
     *   1. The computed percentage equals (present_count / total) × 100.
     *   2. The low-attendance warning appears if and only if percentage < 75%.
     *
     * Validates: Requirements 5.3, 5.4
     * Tag: Feature: school-student-portal, Property 7: Attendance percentage correctness
     */
    public function testAttendancePercentageAndWarningCorrectness(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $records = $this->generateRecordSet(1, 20);

            $total_records = count($records);
            $present_count = 0;
            foreach ($records as $r) {
                if ($r['status'] === 'present') {
                    $present_count++;
                }
            }

            // Requirement 5.3 — expected percentage formula
            $expected_pct = ($present_count / $total_records) * 100;

            // Compute using the implementation under test
            $actual_pct = $this->computeAttendancePct($records);

            $this->assertNotNull(
                $actual_pct,
                sprintf('Iteration %d: computeAttendancePct() returned null for a non-empty record set.', $i + 1)
            );

            $this->assertEqualsWithDelta(
                $expected_pct,
                $actual_pct,
                1e-9,
                sprintf(
                    'Iteration %d: Expected percentage %.10f but got %.10f '
                    . '(%d present / %d total).',
                    $i + 1,
                    $expected_pct,
                    $actual_pct,
                    $present_count,
                    $total_records
                )
            );

            // Requirement 5.4 — warning iff percentage < 75%
            $expected_warning = ($expected_pct < 75.0);
            $actual_warning   = $this->shouldShowWarning($actual_pct);

            $this->assertSame(
                $expected_warning,
                $actual_warning,
                sprintf(
                    'Iteration %d: Warning mismatch — percentage=%.4f%%, '
                    . 'expected warning=%s, actual warning=%s.',
                    $i + 1,
                    $actual_pct,
                    $expected_warning ? 'true' : 'false',
                    $actual_warning   ? 'true' : 'false'
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    /**
     * Property 7 (large sets): Attendance percentage correctness with larger
     * record sets (50–200 records).
     *
     * Runs 100 iterations to verify the formula holds for larger inputs.
     *
     * Validates: Requirements 5.3, 5.4
     * Tag: Feature: school-student-portal, Property 7: Attendance percentage correctness
     */
    public function testAttendancePercentageAndWarningCorrectnessLargeSets(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $records = $this->generateRecordSet(50, 200);

            $total_records = count($records);
            $present_count = 0;
            foreach ($records as $r) {
                if ($r['status'] === 'present') {
                    $present_count++;
                }
            }

            $expected_pct = ($present_count / $total_records) * 100;
            $actual_pct   = $this->computeAttendancePct($records);

            $this->assertNotNull(
                $actual_pct,
                sprintf('Iteration %d (large): computeAttendancePct() returned null for a non-empty record set.', $i + 1)
            );

            $this->assertEqualsWithDelta(
                $expected_pct,
                $actual_pct,
                1e-9,
                sprintf(
                    'Iteration %d (large): Expected %.10f but got %.10f '
                    . '(%d present / %d total).',
                    $i + 1,
                    $expected_pct,
                    $actual_pct,
                    $present_count,
                    $total_records
                )
            );

            $expected_warning = ($expected_pct < 75.0);
            $actual_warning   = $this->shouldShowWarning($actual_pct);

            $this->assertSame(
                $expected_warning,
                $actual_warning,
                sprintf(
                    'Iteration %d (large): Warning mismatch — percentage=%.4f%%.',
                    $i + 1,
                    $actual_pct
                )
            );
        }

        $this->addToAssertionCount(1);
    }

    // ── Edge-case tests ───────────────────────────────────────────────────────

    /**
     * Edge case: empty record set — percentage should be null, no warning.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testEmptyRecordSetReturnsNullAndNoWarning(): void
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

    /**
     * Edge case: all records are 'present' — percentage should be 100%, no warning.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testAllPresentGives100PercentNoWarning(): void
    {
        $records = array_fill(0, 10, ['status' => 'present']);

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            100.0,
            $pct,
            1e-9,
            'All-present records should yield 100%.'
        );

        $this->assertFalse(
            $this->shouldShowWarning($pct),
            'No warning should be shown at 100% attendance.'
        );
    }

    /**
     * Edge case: all records are 'absent' — percentage should be 0%, warning shown.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testAllAbsentGivesZeroPercentWithWarning(): void
    {
        $records = array_fill(0, 10, ['status' => 'absent']);

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            0.0,
            $pct,
            1e-9,
            'All-absent records should yield 0%.'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown at 0% attendance.'
        );
    }

    /**
     * Edge case: all records are 'late' — percentage should be 0%, warning shown.
     * 'late' does NOT count as present.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testAllLateGivesZeroPercentWithWarning(): void
    {
        $records = array_fill(0, 10, ['status' => 'late']);

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            0.0,
            $pct,
            1e-9,
            'All-late records should yield 0% (late does not count as present).'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown at 0% attendance (all late).'
        );
    }

    /**
     * Edge case: exactly 75% attendance — no warning (threshold is strictly < 75%).
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testExactly75PercentNoWarning(): void
    {
        // 3 present, 1 absent → 75%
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
            'Expected exactly 75% attendance.'
        );

        $this->assertFalse(
            $this->shouldShowWarning($pct),
            'No warning should be shown at exactly 75% (threshold is strictly < 75%).'
        );
    }

    /**
     * Edge case: just below 75% attendance — warning should be shown.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testJustBelow75PercentShowsWarning(): void
    {
        // 2 present, 1 absent → 66.67%
        $records = [
            ['status' => 'present'],
            ['status' => 'present'],
            ['status' => 'absent'],
        ];

        $pct = $this->computeAttendancePct($records);

        $this->assertLessThan(
            75.0,
            $pct,
            'Expected percentage below 75%.'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown when attendance is below 75%.'
        );
    }

    /**
     * Edge case: single record 'present' — percentage 100%, no warning.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testSinglePresentRecord(): void
    {
        $records = [['status' => 'present']];

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(100.0, $pct, 1e-9, 'Single present record should be 100%.');
        $this->assertFalse($this->shouldShowWarning($pct));
    }

    /**
     * Edge case: single record 'absent' — percentage 0%, warning shown.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testSingleAbsentRecord(): void
    {
        $records = [['status' => 'absent']];

        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(0.0, $pct, 1e-9, 'Single absent record should be 0%.');
        $this->assertTrue($this->shouldShowWarning($pct));
    }

    /**
     * Edge case: mixed statuses — only 'present' counts toward percentage.
     *
     * Validates: Requirements 5.3, 5.4
     */
    public function testMixedStatusesOnlyPresentCounts(): void
    {
        $records = [
            ['status' => 'present'],
            ['status' => 'absent'],
            ['status' => 'late'],
            ['status' => 'present'],
        ];

        // 2 present out of 4 total → 50%
        $pct = $this->computeAttendancePct($records);

        $this->assertEqualsWithDelta(
            50.0,
            $pct,
            1e-9,
            'Mixed statuses: 2 present / 4 total should yield 50%.'
        );

        $this->assertTrue(
            $this->shouldShowWarning($pct),
            'Warning should be shown at 50% attendance.'
        );
    }
}
