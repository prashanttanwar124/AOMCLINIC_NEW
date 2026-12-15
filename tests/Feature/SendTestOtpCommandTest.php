<?php

use Illuminate\Support\Facades\Http;

test('sms:test-otp sends a random 6-digit OTP to the default number 7028489282', function () {
    config([
        'services.sms_gateway.enabled' => true,
        'services.sms_gateway.base_url' => 'https://unify.smsgateway.center/SMSApi',
        'services.sms_gateway.user_id' => 'test-user',
        'services.sms_gateway.password' => 'test-pass',
        'services.sms_gateway.sender_id' => 'AOMCLI',
        'services.sms_gateway.dlt_entity_id' => '1201159306998467057',
        'services.sms_gateway.otp_template_id' => '1207161962266223542',
    ]);

    Http::fake([
        'https://unify.smsgateway.center/SMSApi/send' => Http::response([
            'status' => 'success',
            'transactionId' => 'TXN-TEST-123',
        ], 200),
    ]);

    $this->artisan('sms:test-otp')
        ->expectsOutputToContain('sent to 7028489282 (Transaction ID: TXN-TEST-123).')
        ->assertSuccessful();

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://unify.smsgateway.center/SMSApi/send'
            && $request['mobile'] === '7028489282'
            && $request['dltTemplateId'] === '1207161962266223542'
            && $request['duplicatecheck'] === 'false'
            && preg_match('/^Your Password for AOM CLINIC is \d{6} Regards Dr\. Appasaheb Waghmare\.$/', (string) $request['msg']) === 1;
    });
});

test('sms:test-otp rejects invalid mobile numbers and unconfigured gateway', function () {
    config([
        'services.sms_gateway.enabled' => false,
        'services.sms_gateway.user_id' => '',
        'services.sms_gateway.password' => '',
    ]);

    $this->artisan('sms:test-otp invalid-phone')
        ->expectsOutputToContain('Invalid mobile number: invalid-phone')
        ->assertFailed();

    $this->artisan('sms:test-otp')
        ->expectsOutputToContain('SMS Gateway credentials are not configured.')
        ->assertFailed();
});
