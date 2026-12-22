<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

trait FormatsIssueReferences
{
    use CastsApiData;

    /**
     * Formats a named reference on an issue, such as its tracker or
     * fixed_version, as "Bug (#1)", so the agent gets both the readable name
     * and the ID it can pass back to other tools. Returns $whenMissing when the
     * issue has no such reference.
     *
     * @param  array<string, mixed>  $issue
     */
    private function referenceLabel(array $issue, string $key, string $whenMissing): string
    {
        $id = $this->intOf(data_get($issue, $key.'.id'));

        if ($id <= 0) {
            return $whenMissing;
        }

        return sprintf('%s (#%d)', $this->strOf(data_get($issue, $key.'.name')), $id);
    }
}
