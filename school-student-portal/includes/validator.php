<?php
/**
 * validator.php
 *
 * Input sanitization and validation helpers.
 * Requirements: 11.1, 11.2, 8.3
 */

/**
 * Strip HTML tags and trim leading/trailing whitespace from a string.
 *
 * @param string $input Raw user-supplied input.
 * @return string Sanitized string with no HTML tags and no surrounding whitespace.
 */
function sanitize(string $input): string
{
    return trim(strip_tags($input));
}

/**
 * Check that all required keys are present and non-empty in the given data array.
 *
 * @param array $data          Associative array of submitted data (e.g. $_POST).
 * @param array $required_keys List of keys that must be non-empty.
 * @return bool True if every required key exists and is non-empty; false otherwise.
 */
function validate_required(array $data, array $required_keys): bool
{
    foreach ($required_keys as $key) {
        if (!isset($data[$key]) || $data[$key] === '' || $data[$key] === null) {
            return false;
        }
    }
    return true;
}

/**
 * Return the list of required keys that are missing or empty in the given data array.
 *
 * @param array $data          Associative array of submitted data.
 * @param array $required_keys List of keys that must be non-empty.
 * @return array Field names that are absent or empty.
 */
function missing_fields(array $data, array $required_keys): array
{
    $missing = [];
    foreach ($required_keys as $key) {
        if (!isset($data[$key]) || $data[$key] === '' || $data[$key] === null) {
            $missing[] = $key;
        }
    }
    return $missing;
}

/**
 * Validate that a score does not exceed the maximum allowed score.
 *
 * @param float $score     The score to validate.
 * @param float $max_score The maximum allowable score.
 * @return bool True when score <= max_score; false when score > max_score.
 */
function validate_score(float $score, float $max_score): bool
{
    return $score <= $max_score;
}
