<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests never call real websites (like the weather API): that would make them
        // slow and break without internet. A test that needs an answer fakes one with
        // Http::fake(). Anything else fails, and the weather card simply hides.
        Http::preventStrayRequests();
    }
}
