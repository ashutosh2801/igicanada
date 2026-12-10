<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // assertInertia() checks the page component exists; retail pages live
        // in their own folder next to the wholesale pages.
        config()->set('inertia.pages.paths', [
            resource_path('js/pages'),
            resource_path('js/retail/pages'),
        ]);
    }
}
