<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Services\OAuth\ClassDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finds a class of the signed-in person's for the app's class routes: only a
 * class on their list this semester, on the side they signed in as (student
 * or teacher), answers.
 */
trait FindsAppClass
{
    /**
     * The person's class with this ID this semester, on the side they signed
     * in as, or a 404.
     *
     * @return array{0: array<string, mixed>}
     */
    private function find(Request $request, ClassDirectory $directory, string $classId): array
    {
        $role = $request->attributes->get('app_role') === 'student' ? 'student' : 'teacher';
        $class = collect($directory->classesOf($request->user()) ?? [])
            ->first(fn (array $class) => $class['id'] === $classId && $class['role'] === $role);

        abort_unless($class, 404, "This class isn't on your list this semester.");

        return [$class];
    }

    /**
     * The year_section_subjects id behind a regular class of the person's.
     * NSTP classes have no posts, attendance or classwork in the app (a 404).
     */
    private function regularClassId(Request $request, ClassDirectory $directory, string $classId): int
    {
        [$class] = $this->find($request, $directory, $classId);
        abort_unless($class['kind'] === 'class', 404, 'NSTP classes have no posts or attendance here.');

        return (int) DB::table('year_section_subjects')->where('public_id', $classId)->value('id');
    }
}
