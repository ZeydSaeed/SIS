<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PD-019 (owner decision 2026-12-11): public sign-up is closed; accounts are created from «المستخدمون» only.
 */
class RegistrationClosedTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_visitor_cannot_open_the_sign_up_page_or_create_an_account(): void
    {
        $this->assertFalse(Features::enabled(Features::registration()));

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Visitor',
            'email' => 'visitor@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertSame(0, User::query()->where('email', 'visitor@example.com')->count());
    }
}
