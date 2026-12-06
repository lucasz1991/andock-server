<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }

    public function test_a_user_can_register_and_open_the_dashboard(): void
    {
        $this->post('/register', ['name' => 'Web User', 'email' => 'web@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->get('/')->assertOk();
    }
}
