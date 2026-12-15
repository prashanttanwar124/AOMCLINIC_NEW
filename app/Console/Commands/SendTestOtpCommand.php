<?php

namespace App\Console\Commands;

use App\Services\SmsGatewayService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sms:test-otp {phone=7028489282 : Mobile number to send the random test OTP to}')]
#[Description('Send a random 6-digit test OTP SMS to verify the SMS gateway on the server')]
class SendTestOtpCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SmsGatewayService $smsGateway): int
    {
        $rawPhone = (string) $this->argument('phone');
        $mobile = $smsGateway->normalizeMobile($rawPhone);

        if ($mobile === null) {
            $this->error("Invalid mobile number: {$rawPhone}");

            return self::FAILURE;
        }

        if (! $smsGateway->isConfigured()) {
            $this->error('SMS Gateway credentials are not configured.');

            return self::FAILURE;
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $result = $smsGateway->sendPasswordResetOtp($mobile, $otp);

        if (! $result['success']) {
            $this->error('Failed to send test OTP: '.($result['error'] ?? 'Unknown SMS gateway error.'));

            return self::FAILURE;
        }

        $txnSuffix = $result['transaction_id'] !== null
            ? " (Transaction ID: {$result['transaction_id']})"
            : '';

        $this->info("Test OTP {$otp} sent to {$mobile}{$txnSuffix}.");

        return self::SUCCESS;
    }
}
