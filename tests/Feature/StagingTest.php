<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// STAGING: a copy of the site with sample data. Its demo accounts never get the
// password everyone can read in the seeder, and every page says it's staging.
class StagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_outside_this_computer_seeding_needs_a_password(): void
    {
        $this->app['env'] = 'staging';
        config(['app.seed_password' => null]);

        $this->expectExceptionMessage('Set SEED_PASSWORD');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_staging_demo_accounts_use_the_seed_password(): void
    {
        $this->app['env'] = 'staging';
        config(['app.seed_password' => 'a-long-staging-password']);

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@calajuan.test')->first();
        $this->assertTrue(Hash::check('a-long-staging-password', $admin->password));
        $this->assertFalse(Hash::check('password', $admin->password));
        // Demo accounts count as confirmed, so they can save and review
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertSame(0, User::whereNull('email_verified_at')->count());
    }

    public function test_on_this_computer_the_demo_password_stays_simple(): void
    {
        config(['app.seed_password' => null]);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('password', User::where('email', 'user@calajuan.test')->value('password')));
    }

    public function test_staging_pages_say_so_and_stay_out_of_search(): void
    {
        $this->app['env'] = 'staging';

        $this->get('/')->assertOk()
            ->assertSee('test copy with sample data, not the live site')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_the_live_site_has_no_staging_bar(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')->assertOk()
            ->assertDontSee('not the live site')
            ->assertDontSee('noindex', false);
    }
}
