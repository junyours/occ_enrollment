<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;

/**
 * What happens to a period's grades after the teacher submits them: the
 * program head (or the NSTP director) verifies or rejects them, and the
 * registrar deploys them. Midterm grades also deploy themselves, some days
 * after they're verified (GradeDeployment). Each can be undone. The teacher's own steps are in GradeUploadGate.
 */
class GradeReview
{
    /** The status each step starts from and ends at. */
    private const STEPS = [
        'verify' => ['submitted', 'verified'],
        'verify and deploy' => ['submitted', 'deployed'],
        'unverify' => ['verified', 'submitted'],
        'reject' => ['submitted', 'rejected'],
        'unreject' => ['rejected', 'submitted'],
        'deploy' => ['verified', 'deployed'],
        'undeploy' => ['deployed', 'verified'],
        // NSTP grades have no registrar step to go back to.
        'take back' => ['deployed', 'submitted'],
    ];

    /**
     * Takes a step for one class's submission (`$submission` finds its row),
     * saving `$details` too. Null when it's done. Otherwise nothing changed,
     * and this says why: a page opened earlier still shows the old buttons.
     */
    public function take(string $step, Builder $submission, string $period, array $details): ?string
    {
        [$from, $to] = self::STEPS[$step];

        // Checked and changed in one query, so nobody can get in between.
        $done = (clone $submission)->where("{$period}_status", $from)->update(["{$period}_status" => $to, ...$details]);

        return $done > 0 ? null : $this->refusal($step, ucfirst($period), $submission->value("{$period}_status"));
    }

    private function refusal(string $step, string $label, ?string $status): string
    {
        return match ($status) {
            'draft' => 'The instructor took the '.lcfirst($label).' grades back, so they’re a draft again.',
            'submitted' => $step === 'take back' ? "{$label} grades aren’t deployed." : "{$label} grades are waiting to be verified.",
            'verified' => $step === 'undeploy' ? "{$label} grades aren’t deployed." : "{$label} grades are already verified.",
            'rejected' => "{$label} grades are already rejected.",
            'deployed' => "{$label} grades are already deployed.",
            default => "{$label} grades haven’t been submitted yet.",
        };
    }
}
