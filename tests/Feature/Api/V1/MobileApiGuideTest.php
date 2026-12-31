<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * docs/mobile-api tells other schools' developers what the SIS mobile app
 * asks for, so it has to cover every /api/v1 request. Each one has a heading
 * with its method and address, such as ## `GET /api/v1/classes/{classId}`,
 * and a row in the README's table.
 *
 * The app doesn't use /api/v1/public. That is for the school website, with its
 * own guide: docs/public-api.md.
 */
class MobileApiGuideTest extends TestCase
{
    public function test_every_request_has_its_place_in_the_guide(): void
    {
        $missing = array_diff($this->requests(), $this->headings());

        $this->assertSame([], array_values($missing),
            "Describe these requests in docs/mobile-api:\n".implode("\n", $missing));
    }

    public function test_the_guide_has_no_requests_that_are_gone(): void
    {
        $gone = array_diff($this->headings(), $this->requests());

        $this->assertSame([], array_values($gone),
            "Not in routes/api.php (anymore). Take them out of docs/mobile-api, or fix their address:\n".implode("\n", $gone));
    }

    public function test_the_readme_lists_every_request(): void
    {
        preg_match_all('/^\| \[`([A-Z]+ \/[^`]+)`\]/m', File::get(base_path('docs/mobile-api/README.md')), $rows);

        $this->assertEqualsCanonicalizing($this->requests(), $rows[1]);
    }

    public function test_every_example_is_valid_json(): void
    {
        foreach (File::files(base_path('docs/mobile-api')) as $page) {
            preg_match_all('/^```json\R(.*?)^```/ms', $page->getContents(), $examples);

            foreach ($examples[1] as $example) {
                $this->assertJson($example, "{$page->getFilename()} has an example that isn't valid JSON:\n{$example}");
            }
        }
    }

    /** @return list<string> such as "GET /api/v1/classes/{classId}" */
    private function requests(): array
    {
        $requests = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/') || str_starts_with($route->uri(), 'api/v1/public/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $requests[] = "{$method} /{$route->uri()}";
            }
        }

        $this->assertNotEmpty($requests);

        return $requests;
    }

    /** @return list<string> the requests with a heading of their own, on any page */
    private function headings(): array
    {
        $headings = [];

        foreach (File::files(base_path('docs/mobile-api')) as $page) {
            preg_match_all('/^#{2,3} (?:\d+\. )?`([A-Z]+ \/[^`]+)`\s*$/m', $page->getContents(), $found);
            $headings = [...$headings, ...$found[1]];
        }

        return $headings;
    }
}
