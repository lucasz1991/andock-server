<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Every page renders the steps for the desktop app. Never offer the installer a developer happens to have built.
        config(['andock.desktop_dir' => storage_path('framework/testing/no-desktop')]);
    }
}
