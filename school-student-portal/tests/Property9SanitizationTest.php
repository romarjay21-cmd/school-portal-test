<?php

/**
 * Property 9: Input sanitization completeness
 *
 * For any user-supplied string input, after passing through sanitize(),
 * the result should contain no HTML tags and no leading/trailing whitespace.
 *
 * Validates: Requirements 11.1
 * Tag: Feature: school-student-portal, Property 9: Input sanitization completeness
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/validator.php';

class Property9SanitizationTest extends TestCase
{
    /**
     * Helper: generate a random string that may contain HTML tags,
     * script tags, and leading/trailing whitespace.
     */
    private function generateDirtyString(): string
    {
        $htmlTags = [
            '<b>', '</b>',
            '<i>', '</i>',
            '<p>', '</p>',
            '<div>', '</div>',
            '<span>', '</span>',
            '<a href="http://example.com">', '</a>',
            '<img src="x" onerror="alert(1)">',
            '<script>alert("xss")</script>',
            '<script type="text/javascript">document.cookie</script>',
            '<SCRIPT>evil()</SCRIPT>',
            '<br/>',
            '<hr>',
            '<h1>', '</h1>',
            '<ul><li>item</li></ul>',
            '<input type="text" value="test">',
            '<form action="/evil">', '</form>',
            '<iframe src="http://evil.com"></iframe>',
            '<style>body{display:none}</style>',
            '<svg onload="alert(1)">',
        ];

        $whitespaceChars = [' ', "\t", "\n", "\r", "\r\n", "  ", "\t\t"];

        // Random plain text words
        $words = ['hello', 'world', 'test', 'input', 'data', 'value', 'foo', 'bar', '123', 'abc'];

        // Build a random dirty string
        $parts = [];

        // Leading whitespace (randomly chosen)
        $parts[] = $whitespaceChars[array_rand($whitespaceChars)];

        // Mix of tags and plain text
        $numParts = random_int(1, 6);
        for ($i = 0; $i < $numParts; $i++) {
            if (random_int(0, 1) === 1) {
                $parts[] = $htmlTags[array_rand($htmlTags)];
            }
            $parts[] = $words[array_rand($words)];
        }

        // Trailing whitespace (randomly chosen)
        $parts[] = $whitespaceChars[array_rand($whitespaceChars)];

        return implode('', $parts);
    }

    /**
     * Property 9: Input sanitization completeness
     *
     * Runs 100 iterations with randomly generated strings containing HTML tags,
     * script tags, and leading/trailing whitespace. Asserts that sanitize()
     * output contains no HTML tags and no surrounding whitespace.
     *
     * Validates: Requirements 11.1
     * Tag: Feature: school-student-portal, Property 9: Input sanitization completeness
     */
    public function testSanitizeRemovesAllTagsAndWhitespace(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $dirty = $this->generateDirtyString();
            $result = sanitize($dirty);

            // Assert no HTML tags remain (strip_tags on the result should equal the result itself)
            $this->assertSame(
                strip_tags($result),
                $result,
                sprintf(
                    'Iteration %d: sanitize() output still contains HTML tags. Input: %s | Output: %s',
                    $i + 1,
                    json_encode($dirty),
                    json_encode($result)
                )
            );

            // Assert no leading whitespace
            $this->assertMatchesRegularExpression(
                '/^\S|^$/',
                $result,
                sprintf(
                    'Iteration %d: sanitize() output has leading whitespace. Input: %s | Output: %s',
                    $i + 1,
                    json_encode($dirty),
                    json_encode($result)
                )
            );

            // Assert no trailing whitespace
            $this->assertMatchesRegularExpression(
                '/\S$|^$/',
                $result,
                sprintf(
                    'Iteration %d: sanitize() output has trailing whitespace. Input: %s | Output: %s',
                    $i + 1,
                    json_encode($dirty),
                    json_encode($result)
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    /**
     * Additional edge-case: pure whitespace input should produce an empty string.
     *
     * Validates: Requirements 11.1
     */
    public function testSanitizePureWhitespaceBecomesEmpty(): void
    {
        $whitespaceInputs = [' ', "\t", "\n", "\r", "   \t\n  "];
        foreach ($whitespaceInputs as $input) {
            $result = sanitize($input);
            $this->assertSame(
                '',
                $result,
                sprintf('Pure whitespace input %s should sanitize to empty string, got: %s', json_encode($input), json_encode($result))
            );
        }
    }

    /**
     * Additional edge-case: empty string input should remain empty.
     *
     * Validates: Requirements 11.1
     */
    public function testSanitizeEmptyStringRemainsEmpty(): void
    {
        $this->assertSame('', sanitize(''));
    }

    /**
     * Additional edge-case: plain text with no tags or whitespace is unchanged.
     *
     * Validates: Requirements 11.1
     */
    public function testSanitizePlainTextUnchanged(): void
    {
        $plain = 'Hello World 123';
        $this->assertSame($plain, sanitize($plain));
    }
}
