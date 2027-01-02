<?php

namespace Tests\Unit;

use App\Support\PersonName;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Names as the mobile app shows them ("Juan D. Dela Cruz"). In-memory SQLite
 * only, never the real database.
 */
class PersonNameTest extends TestCase
{
    public function test_each_word_is_capitalized_and_the_middle_name_is_an_initial(): void
    {
        $this->assertSame('Juan D. Dela Cruz', PersonName::display('JUAN', 'DIAZ', 'DELA CRUZ'));
        $this->assertSame('John T. Doe', PersonName::display('john', 't', 'doe'));
        $this->assertSame('Ivy Mae E. Baculio', PersonName::display('IVY MAE', 'EDRALIN', 'BACULIO'));
        $this->assertSame('Maria E. Santos', PersonName::display('Maria', 'E', 'Santos'));
        $this->assertSame('Pedro Cruz', PersonName::display('Pedro', null, 'Cruz'));
        $this->assertSame('Pedro Cruz', PersonName::display('  pedro ', '', '  cruz  '));
    }

    public function test_hyphens_apostrophes_accents_and_suffixes(): void
    {
        $this->assertSame('Anne-Marie O\'Neil', PersonName::display('anne-marie', null, "O'NEIL"));
        $this->assertSame('Ma. Clara Peña', PersonName::display('MA. CLARA', null, 'PEÑA'));
        $this->assertSame('Jose Rizal Jr.', PersonName::display('JOSE', null, 'RIZAL JR'));
        $this->assertSame('Henry Ford III', PersonName::display('henry', null, 'ford iii'));
        $this->assertSame('Lito D. Santos Sr.', PersonName::display('LITO', 'de guzman', 'SANTOS SR.'));
    }

    public function test_capitals_typed_on_purpose_are_kept(): void
    {
        $this->assertSame('Ronald McDonald', PersonName::display('Ronald', null, 'McDonald'));
        $this->assertSame('Dela Cruz', PersonName::part('dela cruz'));
    }

    public function test_a_suffix_of_none_is_no_suffix(): void
    {
        $this->assertSame('Jr.', PersonName::suffix('jr'));
        $this->assertSame('III', PersonName::suffix('iii'));
        foreach (['None', 'NONE', ' none ', '', null] as $empty) {
            $this->assertNull(PersonName::suffix($empty));
        }
    }

    public function test_the_letters_after_a_name_are_kept_as_typed(): void
    {
        $this->assertSame('LPT, MIT', PersonName::postNominals(' LPT,MIT, '));
        $this->assertSame('PhD', PersonName::postNominals(', PhD'));
        $this->assertSame('DM-HRM, CPA', PersonName::postNominals('DM-HRM,  CPA'));
        foreach ([null, '', ' , '] as $empty) {
            $this->assertNull(PersonName::postNominals($empty));
        }
    }

    public function test_no_first_or_last_name_is_null(): void
    {
        $this->assertNull(PersonName::display(null, 'Santos', null));
        $this->assertNull(PersonName::display('', '', ''));
        $this->assertNull(PersonName::part('   '));
        $this->assertNull(PersonName::initial(null));
    }

    public function test_names_for_several_users_in_one_go(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        DB::getSchemaBuilder()->create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
        });
        DB::table('user_information')->insert([
            ['user_id' => 7, 'first_name' => 'MARIA', 'middle_name' => 'ELENA', 'last_name' => 'SANTOS'],
            ['user_id' => 8, 'first_name' => null, 'middle_name' => null, 'last_name' => null],
        ]);

        // Someone without a name, or without a row, is left out.
        $this->assertSame([7 => 'Maria E. Santos'], PersonName::forUsers([7, '8', 9, null, 7]));
        $this->assertSame([], PersonName::forUsers([]));
    }
}
