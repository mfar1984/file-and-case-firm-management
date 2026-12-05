<?php

namespace Tests;

use App\Models\Firm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The app falls back to firm 1 (activity log, firm-scoped models) and
        // roles are team-scoped by firm, so database tests need a default firm.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            Firm::query()->firstOrCreate(['id' => 1], ['name' => 'Default Test Firm', 'status' => 'active']);
            setPermissionsTeamId(1);
        }
    }
}
