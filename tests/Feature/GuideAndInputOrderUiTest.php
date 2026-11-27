<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GuideAndInputOrderUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tutorial_and_faq_page_renders_with_guide_data(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $user = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $this->actingAs($user)
            ->get('/tutorial')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Guide/TutorialFaq')
                ->where('userRole', 'member')
                ->has('sampleBundle')
                ->where('sampleBundle.code', '1-BOX-DVN')
            );
    }

    public function test_all_input_order_modes_render_successfully(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();

        $this->actingAs($owner)->get('/orders/ai-import')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Orders/AiImport'));
        $this->actingAs($owner)->get('/orders/batch-create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Orders/BatchCreate'));
        $this->actingAs($owner)->get('/orders/create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Orders/Create'));
        $this->actingAs($owner)->get('/orders')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Orders/Index'));
    }
}

