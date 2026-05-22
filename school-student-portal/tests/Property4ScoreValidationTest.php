<?php

/**
 * Property 4: Score validation invariant
 *
 * For any grade submission where score > max_score, validate_score()
 * should return false and the grade should not be persisted to the database.
 *
 * Validates: Requirements 8.3
 * Tag: Feature: school-student-portal, Property 4: Score validation invariant
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/validator.php';

class Property4ScoreValidationTest extends TestCase
{
    /**
     * Helper: generate a random (score, max_score) pair where score > max_score.
     *
     * @return array{float, float}
     */
    private function generateInvalidScorePair(): array
    {
        // max_score: a positive float between 1 and 1000
        $maxScore = (float) random_int(1, 1000) + (random_int(0, 99) / 100);

        // score: max_score + a small positive delta (0.01 to 500)
        $delta = (random_int(1, 50000) / 100);
        $score = $maxScore + $delta;

        return [$score, $maxScore];
    }

    /**
     * Helper: generate a random (score, max_score) pair where score <= max_score.
     *
     * @return array{float, float}
     */
    private function generateValidScorePair(): array
    {
        // max_score: a positive float between 1 and 1000
        $maxScore = (float) random_int(1, 1000) + (random_int(0, 99) / 100);

        // score: between 0 and max_score (inclusive)
        $score = (random_int(0, (int) ($maxScore * 100)) / 100);

        return [$score, $maxScore];
    }

    /**
     * Property 4: Score validation invariant — invalid pairs (score > max_score)
     *
     * Runs 100 iterations with randomly generated (score, max_score) pairs
     * where score > max_score. Asserts that validate_score() returns false
     * for all such pairs.
     *
     * Validates: Requirements 8.3
     * Tag: Feature: school-student-portal, Property 4: Score validation invariant
     */
    public function testValidateScoreReturnsFalseWhenScoreExceedsMaxScore(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            [$score, $maxScore] = $this->generateInvalidScorePair();

            $result = validate_score($score, $maxScore);

            $this->assertFalse(
                $result,
                sprintf(
                    'Iteration %d: validate_score() should return false when score (%s) > max_score (%s), but returned true.',
                    $i + 1,
                    $score,
                    $maxScore
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    /**
     * Inverse property: validate_score() returns true when score <= max_score.
     *
     * Runs 100 iterations with randomly generated (score, max_score) pairs
     * where score <= max_score. Asserts that validate_score() returns true
     * for all such pairs.
     *
     * Validates: Requirements 8.3
     * Tag: Feature: school-student-portal, Property 4: Score validation invariant
     */
    public function testValidateScoreReturnsTrueWhenScoreDoesNotExceedMaxScore(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            [$score, $maxScore] = $this->generateValidScorePair();

            $result = validate_score($score, $maxScore);

            $this->assertTrue(
                $result,
                sprintf(
                    'Iteration %d: validate_score() should return true when score (%s) <= max_score (%s), but returned false.',
                    $i + 1,
                    $score,
                    $maxScore
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    /**
     * Boundary: score exactly equal to max_score should return true.
     *
     * Validates: Requirements 8.3
     */
    public function testValidateScoreReturnsTrueWhenScoreEqualsMaxScore(): void
    {
        $values = [0.0, 1.0, 50.0, 100.0, 999.99];
        foreach ($values as $value) {
            $this->assertTrue(
                validate_score($value, $value),
                sprintf('validate_score(%s, %s) should return true when score equals max_score.', $value, $value)
            );
        }
    }

    /**
     * Boundary: score just above max_score (by the smallest meaningful delta) should return false.
     *
     * Validates: Requirements 8.3
     */
    public function testValidateScoreReturnsFalseWhenScoreJustAboveMaxScore(): void
    {
        $pairs = [
            [100.01, 100.0],
            [0.01, 0.0],
            [50.001, 50.0],
        ];
        foreach ($pairs as [$score, $maxScore]) {
            $this->assertFalse(
                validate_score($score, $maxScore),
                sprintf('validate_score(%s, %s) should return false when score just exceeds max_score.', $score, $maxScore)
            );
        }
    }
}
