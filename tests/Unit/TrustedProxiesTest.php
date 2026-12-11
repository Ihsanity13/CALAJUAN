<?php

namespace Tests\Unit;

use App\Support\TrustedProxies;
use PHPUnit\Framework\TestCase;

// UNIT TEST: which machines Laravel trusts to tell it the visitor's real address.
// Log-in limits count tries per address, so the wrong list would break them.
class TrustedProxiesTest extends TestCase
{
    public function test_on_this_computer_only_the_local_machine_is_trusted(): void
    {
        $this->assertSame(['127.0.0.1', '::1'], TrustedProxies::for(null));
        $this->assertSame(['127.0.0.1', '::1'], TrustedProxies::for(''));
    }

    public function test_on_render_cloudflare_and_the_private_network_are_trusted(): void
    {
        $render = TrustedProxies::for('render');

        $this->assertContains('10.0.0.0/8', $render);        // Render's private network
        $this->assertContains('104.16.0.0/13', $render);     // one of Cloudflare's ranges
        $this->assertSame($render, TrustedProxies::for('*')); // the older setting means the same
    }

    public function test_an_unknown_setting_falls_back_to_the_safe_local_list(): void
    {
        $this->assertSame(TrustedProxies::LOCAL, TrustedProxies::for('everyone'));
    }
}
