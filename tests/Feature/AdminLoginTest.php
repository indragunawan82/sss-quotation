<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_with_username(): void
    {
        $admin = User::factory()->create(['email' => 'admin@sss.local', 'password' => '123456']);
        $this->post('/login', ['email' => 'admin', 'password' => '123456'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk();
    }

    public function test_email_login_still_works(): void
    {
        $admin = User::factory()->create(['email' => 'owner@example.com', 'password' => 'test-password']);
        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'test-password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_incorrect_password_cannot_access_admin(): void
    {
        User::factory()->create(['email' => 'admin@sss.local', 'password' => '123456']);
        $this->post('/login', ['email' => 'admin', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/login');
    }
}
