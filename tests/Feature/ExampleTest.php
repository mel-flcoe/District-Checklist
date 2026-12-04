<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('District Checklist', false);
    }

    public function test_api_me_tasks_requires_bearer_token(): void
    {
        $response = $this->getJson('/api/me/tasks');

        $response->assertUnauthorized();
    }
}
