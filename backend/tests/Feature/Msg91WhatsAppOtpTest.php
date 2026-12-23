<?php

namespace Tests\Feature;

use App\Services\Otp\Msg91WhatsAppSender;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class Msg91WhatsAppOtpTest extends TestCase
{
    public function test_code_goes_in_the_body_and_the_copy_button(): void
    {
        Http::fake(['api.msg91.com/*' => Http::response(['status' => 'success', 'hasError' => false])]);

        (new Msg91WhatsAppSender('key', '+91 90000 00000', 'login_code'))->send('9876543210', '', '123456');

        Http::assertSent(fn ($r) => $r->hasHeader('authkey', 'key')
            && $r['integrated_number'] === '919000000000'
            && $r['payload']['template']['to_and_components'][0]['to'] === ['919876543210']
            && $r['payload']['template']['to_and_components'][0]['components']['body_1']['value'] === '123456'
            && $r['payload']['template']['to_and_components'][0]['components']['button_1']['value'] === '123456');
    }

    public function test_an_error_answer_is_not_reported_as_sent(): void
    {
        Http::fake(['api.msg91.com/*' => Http::response(['status' => 'fail', 'hasError' => true])]);
        $this->expectException(RuntimeException::class);

        (new Msg91WhatsAppSender('key', '919000000000', 'login_code'))->send('9876543210', '', '123456');
    }
}
