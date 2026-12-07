<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class RouteSkeletonTest extends TestCase
{
    public function test_admin_login_uses_path_scoped_session_cookie(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk()
            ->assertSee('Admin login');

        $cookie = $this->responseCookie($response, 'psapi_admin_session');

        $this->assertNotNull($cookie);
        $this->assertSame('/admin', $cookie->getPath());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertNull($this->responseCookie($response, 'psapi_developer_session'));
    }

    public function test_developer_login_uses_path_scoped_session_cookie(): void
    {
        $response = $this->get('/developer/login');

        $response->assertOk()
            ->assertSee('Developer login');

        $cookie = $this->responseCookie($response, 'psapi_developer_session');

        $this->assertNotNull($cookie);
        $this->assertSame('/developer', $cookie->getPath());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertNull($this->responseCookie($response, 'psapi_admin_session'));
    }

    public function test_admin_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_developer_guest_is_redirected_to_developer_login(): void
    {
        $this->get('/developer')->assertRedirect('/developer/login');
    }

    public function test_api_health_is_stateless_and_does_not_issue_session_cookie(): void
    {
        $response = $this->get('/api/v1/health');

        $response->assertOk()
            ->assertExactJson(['status' => 'ok'])
            ->assertCookieMissing('psapi_admin_session')
            ->assertCookieMissing('psapi_developer_session');
    }

    private function responseCookie(TestResponse $response, string $name): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }
}
