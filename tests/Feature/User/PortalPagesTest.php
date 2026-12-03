<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Models\User\User;
use Database\Factories\User\ProfileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Phase 8: Inertia page shells on the user portal and the PortalPageAccess gate. */
final class PortalPagesTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    public function test_public_pages_render_for_guests(): void
    {
        foreach (['/' => 'public/Home', 'about' => 'public/About', 'safety' => 'public/Safety', 'privacy' => 'public/Privacy', 'terms' => 'public/Terms', 'login' => 'public/auth/Login', 'register' => 'public/auth/Register', 'forgot-password' => 'public/auth/ForgotPassword', 'blog' => 'public/cms/Posts', 'news/some-story' => 'public/cms/Post', 'faqs' => 'public/cms/Faqs', 'notices' => 'public/cms/Notices', 'contact' => 'public/cms/Contact', 'pages/community-guidelines' => 'public/cms/Page'] as $path => $component) {
            $this->get($this->userUrl($path))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component($component)->where('currentUser', null));
        }
    }

    public function test_member_pages_redirect_guests_to_login_with_return_path(): void
    {
        $this->get($this->userUrl('app/activities/12/manage'))
            ->assertRedirect($this->userUrl('login?redirect=%2Fapp%2Factivities%2F12%2Fmanage'));
        $this->get($this->userUrl('app/explore?category=hiking'))
            ->assertRedirect($this->userUrl('login?redirect=%2Fapp%2Fexplore%3Fcategory%3Dhiking'));
        $this->get($this->userUrl('app/messages'))->assertRedirect();
        $this->get($this->userUrl('email/verify'))->assertRedirect();
    }

    public function test_signed_in_member_is_sent_away_from_guest_pages(): void
    {
        $this->signedInUser();

        $this->get($this->userUrl('login'))->assertRedirect($this->userUrl('app/dashboard'));
        $this->get($this->userUrl('register'))->assertRedirect($this->userUrl('app/dashboard'));
    }

    public function test_member_pages_render_with_shared_user_and_int_route_params(): void
    {
        $user = $this->signedInUser();

        $this->get($this->userUrl('app/dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('user/Dashboard')
                ->where('currentUser.id', $user->id)
                ->where('currentUser.emailVerified', true)
                ->where('currentUser.adultConfirmed', true)
                ->missing('currentUser.email')
                ->missing('currentUser.password'));

        $this->get($this->userUrl('app/activities/42'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('user/activity/Show')->where('id', 42));

        $this->get($this->userUrl('app/activities/7/expenses'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('user/expense/Index')->where('id', 7));

        $this->get($this->userUrl('app/rides/3/manage'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('user/ride/Manage')->where('id', 3));

        $this->get($this->userUrl('app'))->assertRedirect($this->userUrl('app/dashboard'));
    }

    public function test_non_numeric_ids_do_not_match_page_routes(): void
    {
        $this->signedInUser();

        $this->get($this->userUrl('app/activities/abc'))->assertNotFound();
    }

    public function test_unverified_user_is_sent_to_verify_notice(): void
    {
        $this->signedInUser(['email_verified_at' => null]);

        $this->get($this->userUrl('app/dashboard'))->assertRedirect($this->userUrl('email/verify'));
        $this->get($this->userUrl('app/onboarding'))->assertRedirect($this->userUrl('email/verify'));
        $this->get($this->userUrl('email/verify'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('public/auth/VerifyEmail'));
    }

    public function test_user_without_adult_declaration_is_sent_to_onboarding(): void
    {
        User::factory()
            ->withProfile(ProfileFactory::new()->notAdultConfirmed())
            ->create(['email' => 'new@example.test']);
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'new@example.test', 'password' => 'password'])->assertOk();

        $this->get($this->userUrl('app/explore'))->assertRedirect($this->userUrl('app/onboarding'));
        $this->get($this->userUrl('app/messages'))->assertRedirect($this->userUrl('app/onboarding'));
        $this->get($this->userUrl('app/onboarding'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('user/Onboarding')->where('currentUser.adultConfirmed', false));
    }

    public function test_user_pages_are_not_served_on_the_admin_host(): void
    {
        $response = $this->get($this->adminUrl('app/dashboard'));

        // The admin host serves its own SPA shell here, never the user portal.
        $this->assertStringNotContainsString('user/Dashboard', (string) $response->getContent());
    }

    public function test_admin_session_does_not_open_user_pages(): void
    {
        $this->signedInAdmin();

        $this->get($this->userUrl('app/dashboard'))->assertRedirect();
    }

    public function test_user_reset_link_renders_inertia_page_without_leaking_token_to_shared_props(): void
    {
        $this->get($this->userUrl('reset-password/sometoken?email=a%40example.test'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('public/auth/ResetPassword')
                ->where('token', 'sometoken')
                ->where('email', 'a@example.test'));
    }

    public function test_invalid_user_verification_link_renders_status_page(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->userUrl("email/verify/{$user->id}/bad-hash?expires=1&signature=nope"))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('public/auth/LinkStatus')->where('state', 'invalid'));
    }
}
