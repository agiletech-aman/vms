<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class CctvSsoRedirectTest extends TestCase
{
    public function test_new_cctv_sso_redirect_uses_configured_host_and_signed_user_token(): void
    {
        config([
            'services.sso.secret' => 'test-shared-secret',
            'external-apis.cctv_primary_url' => 'https://cwcnewiot.in/newcctv',
        ]);

        $response = $this->withoutMiddleware()
            ->actingAs(new User(['email' => 'operator@example.com']))
            ->get('/sso-redirect/newiot');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://cwcnewiot.in/newcctv/sso-login?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        [$encodedPayload, $signature] = explode('.', $query['token'], 2);
        $payload = json_decode(base64_decode($encodedPayload), true);

        $this->assertSame('operator@example.com', $payload['email']);
        $this->assertGreaterThan(time(), $payload['exp']);
        $this->assertSame(
            hash_hmac('sha256', $encodedPayload, 'test-shared-secret'),
            $signature
        );
    }

    public function test_sso_redirect_fails_clearly_when_shared_secret_is_missing(): void
    {
        config(['services.sso.secret' => null]);

        $this->withoutMiddleware()
            ->actingAs(new User(['email' => 'operator@example.com']))
            ->get('/sso-redirect/newiot')
            ->assertServiceUnavailable();
    }
}
