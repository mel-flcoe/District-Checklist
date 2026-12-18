<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolNameOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_schools_are_ordered_by_name_and_ignore_sort_order(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Zulu High', 'sort_order' => 1]);
        School::factory()->create(['name' => 'Alpha High', 'sort_order' => 9]);

        $schools = $this->actingAs($admin)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertDontSee('Sort order')
            ->assertDontSee('>Sort<', false)
            ->assertDontSee('>Active</th>', false)
            ->assertDontSee('<strong>Alpha High</strong>', false)
            ->assertDontSee('<strong>Zulu High</strong>', false);

        $this->assertSame(
            ['Alpha High', 'Zulu High'],
            $this->namesInOrder($schools->getContent(), ['Alpha High', 'Zulu High']),
        );

        $dashboard = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->assertSame(
            ['Alpha High', 'Zulu High'],
            $this->namesInOrder($dashboard->getContent(), ['Alpha High', 'Zulu High']),
        );
    }

    public function test_school_form_has_no_sort_order_control(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.schools.create'))
            ->assertOk()
            ->assertDontSee('Sort order')
            ->assertSee('Manager');
    }

    /**
     * @param  list<string>  $needles
     * @return list<string>
     */
    private function namesInOrder(string $html, array $needles): array
    {
        $positions = [];
        foreach ($needles as $needle) {
            $positions[$needle] = strpos($html, $needle);
            $this->assertNotFalse($positions[$needle], "Missing {$needle} in school list.");
        }

        asort($positions);

        return array_keys($positions);
    }
}
