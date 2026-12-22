<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use Illuminate\Support\Number;

trait FormatsAttachments
{
    use CastsApiData;

    /**
     * Formats an attachment as "#7609  spec.pdf (application/pdf, 12 KB)",
     * followed by its description when it has one.
     *
     * @param  array<string, mixed>  $attachment
     */
    private function attachmentLabel(array $attachment): string
    {
        $contentType = $this->strOf($attachment['content_type'] ?? '');

        $label = sprintf(
            '#%d  %s (%s, %s)',
            $this->intOf($attachment['id'] ?? 0),
            $this->strOf($attachment['filename'] ?? ''),
            $contentType === '' ? 'unknown type' : $contentType,
            Number::fileSize($this->intOf($attachment['filesize'] ?? 0)),
        );

        $description = $this->strOf($attachment['description'] ?? '');

        if ($description === '') {
            return $label;
        }

        return $label.' — '.$description;
    }
}
