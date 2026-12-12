<?php

namespace Tests\Feature;

use Tests\TestCase;

class MarketingTrustContentTest extends TestCase
{
    public function test_homepage_presents_a_focused_founder_led_conversion_path(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Example subscriber');
        $response->assertSee('Free forever');
        $response->assertDontSee('images/product/', false);
        $response->assertSee('A note from the founder');
        $response->assertSee('Abbie Barlowe');
        $response->assertSee('Ultech Solutions');
        $response->assertSee('I paid yesterday. Why am I offline?');
        $response->assertSee('Start my 14-day trial');
        $response->assertSee('href="'.route('auth.register').'"', false);
        $response->assertSee('No credit card required. Free for up to 40 subscribers.');
        $response->assertSee('Book a guided setup');
        $response->assertSee('Book my guided setup');
        $response->assertDontSee('Illustrative workspace');
        $response->assertDontSee('Frequently Asked Questions');
        $response->assertDontSee('Compare Splynx');
        $response->assertDontSee('Start Trial');
        $response->assertDontSee('24/7');
    }

    public function test_changelog_displays_the_latest_release_version(): void
    {
        $response = $this->get(route('changelog'));

        $response->assertOk();
        $response->assertSee('Current version 1.0.0');
        $response->assertDontSee('Current version 0.9.9');
    }
}
