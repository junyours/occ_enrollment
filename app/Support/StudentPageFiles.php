<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * The built files of the pages a student opens. After signing in, a student's phone fetches only
 * these ahead, not the whole website (resources/js/Lib/fetchAhead.js). A page that isn't listed
 * still opens: its files are fetched when it is tapped.
 */
class StudentPageFiles
{
    public const PAGES = [
        'StudentDashboard/Dashboard',
        'StudentClasses/ViewClasses',
        'StudentClasses/OpenClass',
        'StudentClasses/Assignment',
        'StudentClasses/EnrollmentRecord/Index',
        'StudentClasses/NstpEnrollment',
        'StudentEvaluation/StudentEvaluation',
        'StudentEvaluation/StudentQuestionnaire',
        'Settings/Index',
    ];

    /** @return string[] */
    public static function urls(): array
    {
        $manifest = public_path('build/manifest.json');

        // Nothing is built while the Vite dev server runs.
        if (Vite::isRunningHot() || ! is_file($manifest)) {
            return [];
        }

        $built = json_decode(file_get_contents($manifest), true);
        $files = [];

        // A page needs its own file, its styles, and the files it imports.
        $add = function (string $name) use (&$add, &$files, $built) {
            if (isset($files[$name]) || ! isset($built[$name])) {
                return;
            }

            $files[$name] = $built[$name]['file'];
            foreach ($built[$name]['css'] ?? [] as $style) {
                $files[$style] = $style;
            }
            foreach ($built[$name]['imports'] ?? [] as $import) {
                $add($import);
            }
        };

        foreach (self::PAGES as $page) {
            $add("resources/js/Pages/{$page}.jsx");
        }

        return array_map(fn (string $file) => asset("build/{$file}"), array_values(array_unique($files)));
    }
}
