<?php

namespace App\Http\Controllers;

use App\Models\Season;
use Illuminate\Support\Facades\Storage;

/**
 * A season's own picture (uploaded on the Seasons page), for anyone signed in:
 * seasons show on their pages. The names are random and change when a picture
 * is replaced, so browsers can keep them.
 */
class SeasonImageController extends Controller
{
    public function __invoke(string $file)
    {
        $path = Season::IMAGE_FOLDER.'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
