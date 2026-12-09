<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Root view memanggil @vite; tes tidak butuh hasil build frontend.
        $this->withoutVite();
    }
}
