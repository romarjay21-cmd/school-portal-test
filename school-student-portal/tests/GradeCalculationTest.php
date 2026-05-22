<?php

/**
 * GradeCalculationTest
 *
 * Unit tests for the grade average calculation formula used in
 * student/grades.php:
 *
 *   $sum += ($g['score'] / $g['max_score']) * 100;
 *   $average = $sum / count($subject_grades);
 *
 * Requirements: 4.3
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class GradeCalculationTest extends TestCase
{
    /**
     * Compute the grade average using the same formula as student/grades.php.
     *
     * @param array<array{score: float, max_score: float}> $grades
     * @return float|null  null when the list is empty
     */
    private function computeAverage(array $grades): ?float
    {
        if (empty($grades)) {
            return null;
        }

        $sum = 0.0;
        foreach ($grades as $g) {
            if ($g['max_score'] > 0) {
                $sum += ($g['score'] / $g['max_score']) * 100;
            }
        }

        return $sum / count($grades);
    }

    // -------------------------------------------------------------------------
    // Single grade
    // -------------------------------------------------------------------------

    /**
     * A single grade of 80/100 should yield an average of 80.0%.
     *
     * Requirements: 4.3
     */
    public function testAverageWithSingleGrade(): void
    {
        $grades = [
            ['score' => 80.0, 'max_score' => 100.0],
        ];

        $average = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            80.0,
            $average,
            1e-9,
            'Single grade 80/100 should yield an average of 80.0%.'
        );
    }

    // -------------------------------------------------------------------------
    // Multiple grades
    // -------------------------------------------------------------------------

    /**
     * Three grades of 90/100, 70/100, and 80/100 should yield an average of 80.0%.
     *
     * Requirements: 4.3
     */
    public function testAverageWithMultipleGrades(): void
    {
        $grades = [
            ['score' => 90.0, 'max_score' => 100.0],
            ['score' => 70.0, 'max_score' => 100.0],
            ['score' => 80.0, 'max_score' => 100.0],
        ];

        $average = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            80.0,
            $average,
            1e-9,
            'Grades 90/100, 70/100, 80/100 should yield an average of 80.0%.'
        );
    }

    // -------------------------------------------------------------------------
    // All-zero scores
    // -------------------------------------------------------------------------

    /**
     * Grades where every score is 0 should yield an average of 0.0%.
     *
     * Requirements: 4.3
     */
    public function testAverageWithAllZeroScores(): void
    {
        $grades = [
            ['score' => 0.0, 'max_score' => 100.0],
            ['score' => 0.0, 'max_score' => 50.0],
        ];

        $average = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            0.0,
            $average,
            1e-9,
            'All-zero scores should yield an average of 0.0%.'
        );
    }

    // -------------------------------------------------------------------------
    // Perfect scores
    // -------------------------------------------------------------------------

    /**
     * Grades where every score equals max_score should yield an average of 100.0%.
     *
     * Requirements: 4.3
     */
    public function testAverageWithPerfectScores(): void
    {
        $grades = [
            ['score' => 100.0, 'max_score' => 100.0],
            ['score' => 50.0,  'max_score' => 50.0],
        ];

        $average = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            100.0,
            $average,
            1e-9,
            'Perfect scores (score = max_score) should yield an average of 100.0%.'
        );
    }

    // -------------------------------------------------------------------------
    // Mixed max scores
    // -------------------------------------------------------------------------

    /**
     * Grades with different max scores: 75/150 (50%) and 60/80 (75%)
     * should yield an average of 62.5%.
     *
     * Requirements: 4.3
     */
    public function testAverageWithMixedMaxScores(): void
    {
        $grades = [
            ['score' => 75.0, 'max_score' => 150.0],  // 50%
            ['score' => 60.0, 'max_score' => 80.0],   // 75%
        ];

        $average = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            62.5,
            $average,
            1e-9,
            'Grades 75/150 (50%) and 60/80 (75%) should yield an average of 62.5%.'
        );
    }
}
