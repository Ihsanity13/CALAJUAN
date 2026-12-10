<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TrustedProxies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// THE VISITOR'S REAL ADDRESS behind Render. A request there arrives from a proxy
// inside the container (::1) with X-Forwarded-For "visitor, cloudflare, render",
// exactly as seen on staging. Log-in limits count tries per address.
class ClientAddressTest extends TestCase
{
    use RefreshDatabase;

    private const VISITOR = '112.201.5.6';

    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_test/ip', fn (Request $request) => $request->ip());
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    private function viaRender(string $forwardedFor): array
    {
        return ['REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => $forwardedFor];
    }

    public function test_behind_render_the_visitor_address_is_found(): void
    {
        TrustProxies::at(TrustedProxies::for('render'));

        // Two requests from one visitor through different Cloudflare and Render machines
        $this->withServerVariables($this->viaRender(self::VISITOR . ', 162.158.1.2, 10.24.3.4'))
            ->get('/_test/ip')->assertSeeText(self::VISITOR);
        $this->withServerVariables($this->viaRender(self::VISITOR . ', 172.68.9.9, 10.28.7.7'))
            ->get('/_test/ip')->assertSeeText(self::VISITOR);
    }

    public function test_a_faked_forwarded_address_is_ignored(): void
    {
        TrustProxies::at(TrustedProxies::for('render'));

        // The visitor sent "X-Forwarded-For: 1.2.3.4" themselves; Cloudflare adds their real address after it
        $this->withServerVariables($this->viaRender('1.2.3.4, ' . self::VISITOR . ', 162.158.1.2, 10.24.3.4'))
            ->get('/_test/ip')->assertSeeText(self::VISITOR);
    }

    public function test_the_old_star_setting_means_render_too(): void
    {
        $this->assertSame(TrustedProxies::RENDER, TrustedProxies::for('*'));
        $this->assertSame(TrustedProxies::LOCAL, TrustedProxies::for(null));
    }

    public function test_locally_forwarded_addresses_from_outside_are_not_believed(): void
    {
        TrustProxies::at(TrustedProxies::for(null));

        // Only the local machine is trusted: the Render hop counts as the visitor
        $this->withServerVariables($this->viaRender(self::VISITOR . ', 162.158.1.2, 10.24.3.4'))
            ->get('/_test/ip')->assertSeeText('10.24.3.4');
    }

    public function test_behind_render_the_eleventh_login_try_is_refused(): void
    {
        TrustProxies::at(TrustedProxies::for('render'));
        $user = User::factory()->create();
        $hops = ['162.158.1.2, 10.24.3.4', '172.68.9.9, 10.28.7.7', '104.23.1.1, 10.24.0.9'];

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables($this->viaRender(self::VISITOR . ', ' . $hops[$i % 3]))
                ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertStatus(422);
        }

        $this->withServerVariables($this->viaRender(self::VISITOR . ', ' . $hops[0]))
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(429);

        // Another visitor is not affected
        $this->withServerVariables($this->viaRender('203.0.113.7, ' . $hops[1]))
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(422);
    }
}
