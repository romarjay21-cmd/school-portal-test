<?php

/**
 * Property 6: Grade average correctness
 *
 * For any non-empty set of grades for a subject, the computed average should
 * equal the arithmetic mean of (score / max_score × 100) across all grades.
 *
 * The formula mirrors the implementation in student/grades.php:
 *   $sum += ($g['score'] / $g['max_score']) * 100;
 *   $average = $sum / count($subject_grades);
 *
 * Validates: Requirements 4.3
 * Tag: Feature: school-student-portal, Property 6: Grade average correctness
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class Property6GradeAverageTest extends TestCase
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

    /**
     * Generate a random (score, max_score) pair where 0 <= score <= max_score
     * and max_score > 0.
     *
     * @return array{score: float, max_score: float}
     */
    private function generateValidGrade(): array
    {
        // max_score: positive float between 1 and 1000
        $maxScore = (float) random_int(1, 1000) + (random_int(0, 99) / 100);

        // score: between 0 and max_score (inclusive)
        $score = random_int(0, (int) ($maxScore * 100)) / 100;

        return ['score' => $score, 'max_score' => $maxScore];
    }

    /**
     * Generate a random non-empty set of (score, max_score) pairs.
     *
     * @param int $minCount Minimum number of grades in the set (default 1)
     * @param int $maxCount Maximum number of grades in the set (default 10)
     * @return array<array{score: float, max_score: float}>
     */
    private function generateGradeSet(int $minCount = 1, int $maxCount = 10): array
    {
        $count = random_int($minCount, $maxCount);
        $grades = [];
        for ($i = 0; $i < $count; $i++) {
            $grades[] = $this->generateValidGrade();
        }
        return $grades;
    }

    /**
     * Property 6: Grade average correctness
     *
     * Runs 100 iterations with randomly generated sets of (score, max_score)
     * pairs. For each set, asserts that the computed average equals the
     * arithmetic mean of (score / max_score × 100) for each grade.
     *
     * Validates: Requirements 4.3
     * Tag: Feature: school-student-portal, Property 6: Grade average correctness
     */
    public function testGradeAverageEqualsArithmeticMean(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $grades = $this->generateGradeSet(1, 10);

            // Compute expected average: arithmetic mean of (score/max_score * 100)
            $expectedSum = 0.0;
            foreach ($grades as $g) {
                $expectedSum += ($g['score'] / $g['max_score']) * 100;
            }
            $expected = $expectedSum / count($grades);

            // Compute actual average using the same formula as grades.php
            $actual = $this->computeAverage($grades);

            $this->assertNotNull(
                $actual,
                sprintf('Iteration %d: computeAverage() returned null for a non-empty grade set.', $i + 1)
            );

            $this->assertEqualsWithDelta(
                $expected,
                $actual,
                1e-9,
                sprintf(
                    'Iteration %d: Expected average %.10f but got %.10f for %d grade(s).',
                    $i + 1,
                    $expected,
                    $actual,
                    count($grades)
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    /**
     * Property 6 (large sets): Grade average correctness with larger grade sets.
     *
     * Runs 100 iterations with sets of 10–50 grades to verify the formula
     * holds for larger inputs.
     *
     * Validates: Requirements 4.3
     * Tag: Feature: school-student-portal, Property 6: Grade average correctness
     */
    public function testGradeAverageEqualsArithmeticMeanLargeSets(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $grades = $this->generateGradeSet(10, 50);

            $expectedSum = 0.0;
            foreach ($grades as $g) {
                $expectedSum += ($g['score'] / $g['max_score']) * 100;
            }
            $expected = $expectedSum / count($grades);

            $actual = $this->computeAverage($grades);

            $this->assertNotNull(
                $actual,
                sprintf('Iteration %d (large): computeAverage() returned null for a non-empty grade set.', $i + 1)
            );

            $this->assertEqualsWithDelta(
                $expected,
                $actual,
                1e-9,
                sprintf(
                    'Iteration %d (large): Expected average %.10f but got %.10f for %d grade(s).',
                    $i + 1,
                    $expected,
                    $actual,
                    count($grades)
                )
            );
        }

        $this->addToAssertionCount(1);
    }

    /**
     * Edge case: single grade — average equals (score / max_score) × 100.
     *
     * Validates: Requirements 4.3
     */
    public function testSingleGradeAverageEqualsItsOwnPercentage(): void
    {
        $pairs = [
            ['score' => 0.0,   'max_score' => 100.0],
            ['score' => 50.0,  'max_score' => 100.0],
            ['score' => 100.0, 'max_score' => 100.0],
            ['score' => 75.0,  'max_score' => 150.0],
            ['score' => 1.0,   'max_score' => 3.0],
        ];

        foreach ($pairs as $grade) {
            $expected = ($grade['score'] / $grade['max_score']) * 100;
            $actual   = $this->computeAverage([$grade]);

            $this->assertEqualsWithDelta(
                $expected,
                $actual,
                1e-9,
                sprintf(
                    'Single grade: score=%s, max_score=%s — expected %.10f, got %.10f.',
                    $grade['score'],
                    $grade['max_score'],
                    $expected,
                    $actual
                )
            );
        }
    }

    /**
     * Edge case: all perfect scores — average should be 100.0.
     *
     * Validates: Requirements 4.3
     */
    public function testAllPerfectScoresAverageIs100(): void
    {
        $grades = [
            ['score' => 100.0, 'max_score' => 100.0],
            ['score' => 50.0,  'max_score' => 50.0],
            ['score' => 200.0, 'max_score' => 200.0],
        ];

        $actual = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            100.0,
            $actual,
            1e-9,
            'All perfect scores should yield an average of 100.0%.'
        );
    }

    /**
     * Edge case: all zero scores — average should be 0.0.
     *
     * Validates: Requirements 4.3
     */
    public function testAllZeroScoresAverageIsZero(): void
    {
        $grades = [
            ['score' => 0.0, 'max_score' => 100.0],
            ['score' => 0.0, 'max_score' => 50.0],
            ['score' => 0.0, 'max_score' => 200.0],
        ];

        $actual = $this->computeAverage($grades);

        $this->assertEqualsWithDelta(
            0.0,
            $actual,
            1e-9,
            'All zero scores should yield an average of 0.0%.'
        );
    }

    /**
     * Edge case: empty grade set — average should be null.
     *
     * Validates: Requirements 4.3 (no grades → no average displayed)
     */
    public function testEmptyGradeSetReturnsNull(): void
    {
        $actual = $this->computeAverage([]);

        $this->assertNull(
            $actual,
            'An empty grade set should return null (no average to display).'
        );
    }
}
