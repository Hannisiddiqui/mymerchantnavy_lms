<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneOtpLiveGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_never_hands_a_phone_code_to_the_caller(): void
    {
        $this->app['env'] = 'production';

        foreach (['/api/v1/auth/otp/send', '/api/v1/free-catalog/checkout/otp-send'] as $url) {
            $this->postJson($url, ['phone' => '9876543210', 'beta_otp' => true])
                ->assertStatus(422)->assertJsonMissingPath('data.free_code');
        }
        // WhatsApp picked but no key entered: a beta request must not fall back to showing the code.
        \App\Models\Setting::set('otp_sms_provider', 'whatsapp', 'test');
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9876543210', 'beta_otp' => true])
            ->assertStatus(422)->assertJsonMissingPath('data.free_code');
        $this->assertDatabaseCount('otp_codes', 0);
    }
}
