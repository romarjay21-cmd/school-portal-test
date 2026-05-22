<?php

/**
 * ValidatorTest
 *
 * Unit tests for sanitize(), validate_required(), missing_fields(), and validate_score()
 * in includes/validator.php.
 *
 * Requirements: 11.1, 11.2, 8.3
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/validator.php';

class ValidatorTest extends TestCase
{
    // -------------------------------------------------------------------------
    // sanitize()
    // -------------------------------------------------------------------------

    /**
     * sanitize() strips HTML tags, leaving only the inner text.
     *
     * Requirements: 11.1
     */
    public function testSanitizeStripsHtmlTags(): void
    {
        $this->assertSame('bold', sanitize('<b>bold</b>'));
    }

    /**
     * sanitize() strips <script> tags, leaving only the inner text.
     *
     * Requirements: 11.1
     */
    public function testSanitizeStripsScriptTags(): void
    {
        $this->assertSame('alert(1)', sanitize('<script>alert(1)</script>'));
    }

    /**
     * sanitize() converts a whitespace-only string to an empty string.
     *
     * Requirements: 11.1
     */
    public function testSanitizeWhitespaceOnlyBecomesEmpty(): void
    {
        $this->assertSame('', sanitize('   '));
    }

    // -------------------------------------------------------------------------
    // validate_required()
    // -------------------------------------------------------------------------

    /**
     * validate_required() returns true when all required fields are present and non-empty.
     *
     * Requirements: 11.2
     */
    public function testValidateRequiredReturnsTrueWhenAllFieldsPresent(): void
    {
        $data = [
            'username' => 'alice',
            'password' => 'secret',
            'role'     => 'student',
        ];
        $this->assertTrue(validate_required($data, ['username', 'password', 'role']));
    }

    /**
     * validate_required() returns false when one required field is missing.
     *
     * Requirements: 11.2
     */
    public function testValidateRequiredReturnsFalseWhenOneFieldMissing(): void
    {
        $data = [
            'username' => 'alice',
            'role'     => 'student',
            // 'password' is absent
        ];
        $this->assertFalse(validate_required($data, ['username', 'password', 'role']));
    }

    /**
     * validate_required() returns false when all required fields are missing.
     *
     * Requirements: 11.2
     */
    public function testValidateRequiredReturnsFalseWhenAllFieldsMissing(): void
    {
        $this->assertFalse(validate_required([], ['username', 'password', 'role']));
    }

    // -------------------------------------------------------------------------
    // validate_score()
    // -------------------------------------------------------------------------

    /**
     * validate_score() returns true when score equals max_score (boundary: equal).
     *
     * Requirements: 8.3
     */
    public function testValidateScoreReturnsTrueWhenScoreEqualsMaxScore(): void
    {
        $this->assertTrue(validate_score(100.0, 100.0));
    }

    /**
     * validate_score() returns false when score is max_score + 0.01 (boundary: just over).
     *
     * Requirements: 8.3
     */
    public function testValidateScoreReturnsFalseWhenScoreJustExceedsMaxScore(): void
    {
        $this->assertFalse(validate_score(100.01, 100.0));
    }

    /**
     * validate_score() returns true when score is 0 (boundary: minimum valid score).
     *
     * Requirements: 8.3
     */
    public function testValidateScoreReturnsTrueWhenScoreIsZero(): void
    {
        $this->assertTrue(validate_score(0.0, 100.0));
    }
}
