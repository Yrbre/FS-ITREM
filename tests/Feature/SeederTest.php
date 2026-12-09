<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_runs_and_is_rerunnable(): void
    {
        $this->seed();
        $this->seed(); // aman dijalankan ulang
        $this->assertEqualsCanonicalizing(['LIC', 'DOM', 'SSL', 'WEB', 'PWEB', 'WAR', 'MNT'], Category::pluck('code')->all());
        $this->assertSame(0, User::count()); // user dibuat dari login Bausec, bukan seeder
        $this->assertSame(3, Setting::count());
    }
}
