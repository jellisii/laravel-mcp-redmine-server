<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

trait DescribesIssueRelations
{
    use CastsApiData;

    /**
     * Formats a relation as one line, e.g. "Relation #7: #10 precedes #12 (delay: 2 days)".
     *
     * @param  array<string, mixed>  $relation
     */
    private function describeRelation(array $relation): string
    {
        $line = sprintf(
            'Relation #%d: #%d %s #%d',
            $this->intOf($relation['id'] ?? 0),
            $this->intOf($relation['issue_id'] ?? 0),
            $this->strOf($relation['relation_type'] ?? '', 'relates'),
            $this->intOf($relation['issue_to_id'] ?? 0),
        );

        $delay = $relation['delay'] ?? null;

        if (! is_int($delay)) {
            return $line;
        }

        return sprintf('%s (delay: %d days)', $line, $delay);
    }
}
