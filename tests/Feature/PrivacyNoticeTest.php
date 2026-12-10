<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_the_privacy_notice(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Privacy notice')
            ->assertSee('Republic Act 10173')
            ->assertSee('National Privacy Commission');
    }

    public function test_it_shows_the_privacy_contact(): void
    {
        config(['app.privacy_contact' => 'privacy@example.com']);

        $this->get('/privacy')->assertSee('mailto:privacy@example.com', false);
    }

    public function test_sign_up_links_to_the_privacy_notice(): void
    {
        $this->get('/register')->assertSee(route('privacy'), false);
    }

    public function test_every_page_footer_links_to_it(): void
    {
        $this->get('/')->assertSee('class="footer-link" href="' . route('privacy') . '"', false);
    }
}
