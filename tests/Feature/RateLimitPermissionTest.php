<?php

namespace Tests\Feature;

use App\Models\App;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RobertBoes\Patchbay\Filament\Resources\AppResource\Pages\CreateApp;
use RobertBoes\Patchbay\Filament\Resources\AppResource\Pages\EditApp;
use Tests\TestCase;

class RateLimitPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 200)]);
    }

    public function test_a_user_with_the_permission_can_set_their_applications_rate_limit(): void
    {
        $user = User::factory()->create(['can_edit_rate_limits' => true]);
        $app = App::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(EditApp::class, ['record' => $app->id])
            ->assertFormFieldVisible('rate_limit')
            ->fillForm([
                'rate_limit' => 'custom',
                'rate_limiting.max_attempts' => 5,
                'rate_limiting.decay_seconds' => 10,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            ['enabled' => true, 'max_attempts' => 5, 'decay_seconds' => 10, 'terminate_on_limit' => false],
            $app->fresh()->rate_limiting,
        );
    }

    public function test_a_user_without_the_permission_does_not_see_the_rate_limit(): void
    {
        $user = User::factory()->create();
        $app = App::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(EditApp::class, ['record' => $app->id])
            ->assertFormFieldHidden('rate_limit');

        Livewire::actingAs($user)
            ->test(CreateApp::class)
            ->assertFormFieldHidden('rate_limit');
    }

    public function test_a_crafted_save_leaves_the_rate_limit_alone_without_the_permission(): void
    {
        $user = User::factory()->create();
        $app = App::factory()->for($user)->create(['rate_limiting' => ['enabled' => false]]);

        Livewire::actingAs($user)
            ->test(EditApp::class, ['record' => $app->id])
            ->set('data.rate_limit', 'custom')
            ->set('data.rate_limiting', ['max_attempts' => 1000, 'decay_seconds' => 1])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['enabled' => false], $app->fresh()->rate_limiting);
    }

    public function test_an_admin_can_set_the_rate_limit_on_someone_elses_application(): void
    {
        $admin = User::factory()->create();
        config()->set('dashboard.access.admins', [$admin->email]);
        $app = App::factory()->for(User::factory())->create();

        Livewire::actingAs($admin)
            ->test(EditApp::class, ['record' => $app->id])
            ->assertFormFieldVisible('rate_limit')
            ->fillForm(['rate_limit' => 'off'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['enabled' => false], $app->fresh()->rate_limiting);
    }
}
