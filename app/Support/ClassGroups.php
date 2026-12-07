<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saved student groups of a class. Only students still in the class (not
 * dropped) can be in a group; a dropped student's membership stays stored
 * but is left out of every list, so it comes back if the drop is undone.
 */
class ClassGroups
{
    public const MAX_GROUPS = 100;

    /** Students in the class, A–Z: who can be put in a group. */
    public static function roster(int $classId): Collection
    {
        // Latest profile row, so old duplicate profiles don't repeat a student.
        $profileIds = DB::table('user_information')->select('user_id')
            ->selectRaw('MAX(id) AS id')->groupBy('user_id');

        return DB::table('student_subjects as ss')
            ->join('enrolled_students as e', 'e.id', '=', 'ss.enrolled_students_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.student_id')
            ->leftJoinSub($profileIds, 'profile', 'profile.user_id', '=', 'u.id')
            ->leftJoin('user_information as ui', 'ui.id', '=', 'profile.id')
            ->where('ss.year_section_subjects_id', $classId)
            ->where(fn($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
            ->select(
                'ss.id as student_subject_id',
                'u.user_id_no',
                'ui.first_name',
                'ui.middle_name',
                'ui.last_name'
            )
            ->orderBy('ui.last_name')->orderBy('ui.first_name')->orderBy('ss.id')
            ->get()
            ->map(function ($row) {
                $row->student_subject_id = (int) $row->student_subject_id;

                return $row;
            });
    }

    /** The class's sets, newest first, each with its groups and members. */
    public static function sets(int $classId): Collection
    {
        $sets = DB::table('class_group_sets')
            ->where('year_section_subject_id', $classId)
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'name', 'visible_to_students', 'created_at', 'updated_at']);

        return self::withGroups($sets, $classId);
    }

    /** One set of the class, or null if it isn't there (or was deleted). */
    public static function find(int $classId, int $setId, bool $withDeleted = false): ?object
    {
        return DB::table('class_group_sets')
            ->where('id', $setId)
            ->where('year_section_subject_id', $classId)
            ->when(! $withDeleted, fn($query) => $query->whereNull('deleted_at'))
            ->first();
    }

    /**
     * Create a set (no $setId) or replace an existing one's name, visibility
     * and groups. Returns the saved set as sets() lists it.
     *
     * @param  array{name: string, visible_to_students?: bool, groups: array<int, array{name: string, members?: array<int, int>}>}  $data
     */
    public static function save(int $classId, ?int $setId, array $data, ?int $userId): object
    {
        return DB::transaction(function () use ($classId, $setId, $data, $userId) {
            $groups = self::checkedGroups($classId, $data['groups'] ?? []);
            $now = now();

            $values = [
                'name' => trim((string) $data['name']),
                'visible_to_students' => (bool) ($data['visible_to_students'] ?? false),
                'updated_at' => $now,
            ];

            if ($setId === null) {
                $setId = DB::table('class_group_sets')->insertGetId($values + [
                    'year_section_subject_id' => $classId,
                    'created_by' => $userId,
                    'created_at' => $now,
                ]);
            } else {
                $set = DB::table('class_group_sets')->where('id', $setId)
                    ->where('year_section_subject_id', $classId)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                abort_unless($set, 404, 'This group set was deleted.');

                DB::table('class_group_sets')->where('id', $setId)->update($values);

                // Dropped students' places are kept, unless the save puts them
                // somewhere (it can't: they aren't on the roster).
                $kept = DB::table('class_group_members as m')
                    ->join('class_groups as g', 'g.id', '=', 'm.class_group_id')
                    ->join('student_subjects as ss', 'ss.id', '=', 'm.student_subject_id')
                    ->where('m.class_group_set_id', $setId)
                    ->where('ss.dropped', '!=', 0)->whereNotNull('ss.dropped')
                    ->get(['m.student_subject_id', 'g.sort_order']);

                DB::table('class_group_members')->where('class_group_set_id', $setId)->delete();
                DB::table('class_groups')->where('class_group_set_id', $setId)->delete();
            }

            $groupIds = [];
            foreach ($groups as $index => $group) {
                $groupId = DB::table('class_groups')->insertGetId([
                    'class_group_set_id' => $setId,
                    'name' => $group['name'],
                    'sort_order' => $index,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $groupIds[$index] = $groupId;

                foreach (array_chunk($group['members'], 500) as $chunk) {
                    DB::table('class_group_members')->insert(array_map(fn($id) => [
                        'class_group_set_id' => $setId,
                        'class_group_id' => $groupId,
                        'student_subject_id' => $id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $chunk));
                }
            }

            foreach ($kept ?? [] as $member) {
                $groupId = $groupIds[(int) $member->sort_order] ?? null;
                if ($groupId !== null) {
                    DB::table('class_group_members')->insert([
                        'class_group_set_id' => $setId,
                        'class_group_id' => $groupId,
                        'student_subject_id' => $member->student_subject_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            return self::withGroups(
                DB::table('class_group_sets')->where('id', $setId)
                    ->get(['id', 'name', 'visible_to_students', 'created_at', 'updated_at']),
                $classId
            )->first();
        }, 3);
    }

    /** Soft-delete a set; restore() brings it back. */
    public static function delete(int $classId, int $setId): void
    {
        $set = self::find($classId, $setId);
        abort_unless($set, 404, 'This group set was already deleted.');

        DB::table('class_group_sets')->where('id', $setId)
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    public static function restore(int $classId, int $setId): object
    {
        $set = self::find($classId, $setId, true);
        abort_unless($set, 404, 'Group set not found.');

        DB::table('class_group_sets')->where('id', $setId)
            ->update(['deleted_at' => null, 'updated_at' => now()]);

        return self::withGroups(
            DB::table('class_group_sets')->where('id', $setId)
                ->get(['id', 'name', 'visible_to_students', 'created_at', 'updated_at']),
            $classId
        )->first();
    }

    /**
     * What a student sees: each set shown to students, with the student's
     * own group and its members' names (other groups stay private).
     */
    public static function forStudent(int $classId, int $studentSubjectId): Collection
    {
        $sets = DB::table('class_group_sets')
            ->where('year_section_subject_id', $classId)
            ->where('visible_to_students', true)
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'name']);

        if ($sets->isEmpty()) {
            return collect();
        }

        $mine = DB::table('class_group_members as m')
            ->join('class_groups as g', 'g.id', '=', 'm.class_group_id')
            ->whereIn('m.class_group_set_id', $sets->pluck('id'))
            ->where('m.student_subject_id', $studentSubjectId)
            ->get(['m.class_group_set_id', 'g.id', 'g.name'])
            ->keyBy('class_group_set_id');

        $roster = self::roster($classId)->keyBy('student_subject_id');

        $members = DB::table('class_group_members')
            ->whereIn('class_group_id', $mine->pluck('id'))
            ->get(['class_group_id', 'student_subject_id'])
            ->groupBy('class_group_id');

        return $sets->map(function ($set) use ($mine, $members, $roster, $studentSubjectId) {
            $group = $mine->get($set->id);

            return [
                'id' => (int) $set->id,
                'name' => $set->name,
                'group' => $group ? [
                    'name' => $group->name,
                    'members' => collect($members->get($group->id, []))
                        ->map(fn($member) => $roster->get((int) $member->student_subject_id))
                        ->filter()
                        ->sortBy(fn($student) => mb_strtolower(($student->last_name ?? '') . ' ' . ($student->first_name ?? '')))
                        ->map(fn($student) => [
                            'first_name' => $student->first_name,
                            'middle_name' => $student->middle_name,
                            'last_name' => $student->last_name,
                            'is_me' => $student->student_subject_id === $studentSubjectId,
                        ])
                        ->values()
                        ->all(),
                ] : null,
            ];
        })->values();
    }

    /** Clean group names and members, or a validation error. */
    private static function checkedGroups(int $classId, array $groups): array
    {
        if (count($groups) > self::MAX_GROUPS) {
            throw ValidationException::withMessages([
                'groups' => 'A set can have at most ' . self::MAX_GROUPS . ' groups.',
            ]);
        }

        $onRoster = self::roster($classId)->pluck('student_subject_id')->flip();
        $seen = [];
        $clean = [];

        foreach (array_values($groups) as $index => $group) {
            $name = trim((string) ($group['name'] ?? ''));
            if ($name === '') {
                $name = 'Group ' . ($index + 1);
            }

            $members = [];
            foreach ($group['members'] ?? [] as $id) {
                $id = (int) $id;

                if (! $onRoster->has($id)) {
                    throw ValidationException::withMessages([
                        'groups' => 'A student in ' . $name . ' isn’t in this class anymore. Reload and try again.',
                    ]);
                }
                if (isset($seen[$id])) {
                    throw ValidationException::withMessages([
                        'groups' => 'A student is in more than one group. Each student can be in one group per set.',
                    ]);
                }

                $seen[$id] = true;
                $members[] = $id;
            }

            $clean[] = ['name' => mb_substr($name, 0, 100), 'members' => $members];
        }

        return $clean;
    }

    /** A stored now() time (app time zone) as ISO 8601 with its offset. */
    private static function iso(?string $value): ?string
    {
        return $value === null
            ? null
            : Carbon::parse($value, config('app.timezone'))->toIso8601String();
    }

    /** Attach groups (and members still in the class) to set rows. */
    private static function withGroups(Collection $sets, int $classId): Collection
    {
        if ($sets->isEmpty()) {
            return $sets;
        }

        $groups = DB::table('class_groups')
            ->whereIn('class_group_set_id', $sets->pluck('id'))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'class_group_set_id', 'name'])
            ->groupBy('class_group_set_id');

        $onRoster = self::roster($classId)->pluck('student_subject_id')->flip();

        $members = DB::table('class_group_members')
            ->whereIn('class_group_set_id', $sets->pluck('id'))
            ->orderBy('id')
            ->get(['class_group_id', 'student_subject_id'])
            ->filter(fn($member) => $onRoster->has((int) $member->student_subject_id))
            ->groupBy('class_group_id');

        return $sets->map(fn($set) => [
            'id' => (int) $set->id,
            'name' => $set->name,
            'visible_to_students' => (bool) $set->visible_to_students,
            'created_at' => self::iso($set->created_at),
            'updated_at' => self::iso($set->updated_at),
            'groups' => collect($groups->get($set->id, []))->map(fn($group) => [
                'id' => (int) $group->id,
                'name' => $group->name,
                'members' => collect($members->get($group->id, []))
                    ->map(fn($member) => (int) $member->student_subject_id)
                    ->values()->all(),
            ])->values()->all(),
        ])->map(fn($set) => (object) $set)->values();
    }
}
