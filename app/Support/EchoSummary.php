<?php

namespace App\Support;

/**
 * Echo report summaries are a sequence of bullet findings written as one
 * flowing line, wrapping only at the edge of the report box.
 */
final class EchoSummary
{
    /**
     * Collapse stored line breaks so every bullet sits on the same line.
     */
    public static function inline(?string $summary): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim((string) $summary));

        return is_string($collapsed) ? $collapsed : trim((string) $summary);
    }
}
