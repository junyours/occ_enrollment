<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Tells when two subjects are the same one, also under the code or title of another curriculum
 * or of an old grade. For lists of many students, where the same subjects come back hundreds of
 * times: each subject and each pair is only worked out once.
 */
class SubjectMatcher
{
    /** How alike two titles are (0 to 1) when they only differ by a typo. */
    private const TYPO = 0.9;

    private array $subjects = [];

    private array $comparisons = [];

    public function __construct(private CurriculumAudit $audit) {}

    public function reset(): void
    {
        $this->audit->reset();
        $this->subjects = $this->comparisons = [];
    }

    /** The code and title of a subject. */
    public function named(int $id): array
    {
        return $this->audit->subject($id);
    }

    /**
     * A subject to compare. An old grade only has a code and a title.
     *
     * @return array{subject_id: ?int, key: ?string, code: string, title: string, plain: string}
     */
    public function subject(?int $id, ?string $code, ?string $title): array
    {
        if ($id) {
            $this->audit->remember($id, (string) $code, (string) $title); // Saves a query for each subject.
        }

        return $this->subjects["{$id}|{$code}|{$title}"] ??= [
            'subject_id' => $id,
            'key' => $id ? $this->audit->key($id) : null,
            'code' => CurriculumAudit::looseCode((string) $code),
            'title' => trim((string) $title),
            'plain' => CurriculumComparison::canonicalTitle((string) $title),
        ];
    }

    public function isIn(Collection $subjects, array $subject): bool
    {
        return $subjects->contains(fn (array $other) => $this->isSame($other, $subject));
    }

    public function isSame(array $one, array $other): bool
    {
        if ($one['key'] !== null && $one['key'] === $other['key']) {
            return true;
        }

        $sameCode = $one['code'] !== '' && $one['code'] === $other['code'];

        // NSTP 1 and NSTP 2 have the same title, so only the code tells them apart.
        if (! $sameCode && str_starts_with($one['code'], 'NSTP') && str_starts_with($other['code'], 'NSTP')) {
            return false;
        }

        // A code can be reused for another subject, and another code needs the same title, but for a typo.
        return $this->comparisons["{$sameCode}|{$one['plain']}|{$other['plain']}"] ??= CurriculumAudit::similarTitles($one['plain'], $other['plain'], $sameCode ? CurriculumComparison::SIMILAR_TITLE_THRESHOLD : self::TYPO);
    }
}
