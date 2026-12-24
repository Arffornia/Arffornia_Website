<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A base64 JPEG within the size limit. The production image has no GD, so the picture is checked, not re-encoded. */
class JpegScreenshot implements ValidationRule
{
    private const MAX_WIDTH = 2560;

    private const MAX_HEIGHT = 1600;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $maxBytes = (int) config('problem_reports.max_screenshot_bytes');
        if (! is_string($value) || strlen($value) > 4 * (int) ceil($maxBytes / 3)) {
            $fail(__('api.problem_report.screenshot'));

            return;
        }

        $bytes = base64_decode($value, true);
        // getimagesizefromstring() raises a notice on truncated data; the answer false is enough here.
        $size = $bytes === false || $bytes === '' ? false : @getimagesizefromstring($bytes);
        if ($size === false || $size[2] !== IMAGETYPE_JPEG
            || $size[0] < 1 || $size[1] < 1 || $size[0] > self::MAX_WIDTH || $size[1] > self::MAX_HEIGHT) {
            $fail(__('api.problem_report.screenshot'));
        }
    }
}
