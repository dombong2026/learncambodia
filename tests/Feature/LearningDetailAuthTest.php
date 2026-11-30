<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class LearningDetailAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_popup_login_returns_to_allowlisted_learning_page(): void
    {
        $user = User::factory()->create(['password' => Hash::make('LearningPassword123!')]);
        $this->post(route('login.store'), [
            'email' => $user->email, 'password' => 'LearningPassword123!',
            'detail_auth_mode' => 'login', 'detail_auth_return' => '/courses/example?lang=km',
        ])->assertRedirect('/courses/example?lang=km');
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('auth.reading_return'));
    }

    public function test_popup_rejects_external_return_and_clears_stale_target(): void
    {
        $user = User::factory()->create(['password' => Hash::make('LearningPassword123!')]);
        $this->withSession(['auth.reading_return' => '/courses/stale'])->post(route('login.store'), [
            'email' => $user->email, 'password' => 'LearningPassword123!',
            'detail_auth_mode' => 'login', 'detail_auth_return' => 'https://example.org/redirect',
        ])->assertRedirect(route($user->homeRouteName()));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('auth.reading_return'));
    }

    public function test_popup_registration_requires_terms_and_retains_existing_validation(): void
    {
        $this->from('/courses/example')->post(route('register.store'), [
            'name' => 'Test learner', 'email' => 'popup-learner@example.test',
            'password' => 'LearningPassword123!', 'password_confirmation' => 'LearningPassword123!',
            'detail_auth_mode' => 'register', 'detail_auth_return' => '/courses/example',
        ])->assertRedirect('/courses/example')->assertSessionHasErrors('terms');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'popup-learner@example.test']);
    }
}
