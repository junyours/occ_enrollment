<?php

namespace Tests\Unit;

use App\Support\StudentPageFiles;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The files a student's phone fetches ahead. Uses a made-up build in a temporary folder, no database. */
class StudentPageFilesTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = sys_get_temp_dir().'/sis-student-pages-'.uniqid();
        File::makeDirectory("{$this->public}/build", 0755, true);
        $this->app->usePublicPath($this->public);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->public);

        parent::tearDown();
    }

    public function test_it_lists_what_the_student_pages_need_and_nothing_else(): void
    {
        $this->build();

        $this->assertSame(
            ['Dashboard.js', 'dashboard.css', 'layout.js', 'button.js', 'ViewClasses.js'],
            array_map(basename(...), StudentPageFiles::urls()),
        );
        $this->assertSame(url('build/assets/Dashboard.js'), StudentPageFiles::urls()[0]);
    }

    public function test_it_is_empty_without_a_build_or_while_the_dev_server_runs(): void
    {
        $this->assertSame([], StudentPageFiles::urls());

        $this->build();
        File::put("{$this->public}/hot", 'http://localhost:5173');
        $this->assertSame([], StudentPageFiles::urls());
    }

    public function test_every_listed_page_exists(): void
    {
        foreach (StudentPageFiles::PAGES as $page) {
            $this->assertFileExists(resource_path("js/Pages/{$page}.jsx"));
        }
    }

    private function build(): void
    {
        File::put("{$this->public}/build/manifest.json", json_encode([
            'resources/js/Pages/StudentDashboard/Dashboard.jsx' => ['file' => 'assets/Dashboard.js', 'imports' => ['_layout.js'], 'css' => ['assets/dashboard.css']],
            // Two files that import each other.
            '_layout.js' => ['file' => 'assets/layout.js', 'imports' => ['_button.js']],
            '_button.js' => ['file' => 'assets/button.js', 'imports' => ['_layout.js']],
            // What a page loads later by itself, such as a PDF maker, waits until it is needed.
            'resources/js/Pages/StudentClasses/ViewClasses.jsx' => ['file' => 'assets/ViewClasses.js', 'imports' => ['_button.js'], 'dynamicImports' => ['_pdf.js']],
            '_pdf.js' => ['file' => 'assets/pdf.js'],
            'resources/js/Pages/Guidance/Index.jsx' => ['file' => 'assets/Guidance.js'],
        ]));
    }
}
