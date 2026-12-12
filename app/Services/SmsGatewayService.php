<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SmsGatewayService
{
    /**
     * Determine whether the SMS gateway is enabled and has credentials configured.
     */
    public function isConfigured(): bool
    {
        return (bool) config('services.sms_gateway.enabled', true)
            && filled(config('services.sms_gateway.user_id'))
            && filled(config('services.sms_gateway.password'));
    }

    /**
     * Get the configured sender ID.
     */
    public function senderId(): string
    {
        return (string) config('services.sms_gateway.sender_id', 'AOMCLI');
    }

    /**
     * Fetch the current account SMS balance from SMS Gateway Center.
     *
     * @return array{
     *     configured: bool,
     *     available: bool,
     *     balance: string|null,
     *     expiry_date: string|null,
     *     sender_id: string,
     *     error: string|null,
     *     checked_at: string
     * }
     */
    public function fetchBalance(): array
    {
        $checkedAt = now()->toIso8601String();
        $senderId = $this->senderId();

        if (! $this->isConfigured()) {
            return [
                'configured' => false,
                'available' => false,
                'balance' => null,
                'expiry_date' => null,
                'sender_id' => $senderId,
                'error' => 'SMS Gateway credentials are not configured.',
                'checked_at' => $checkedAt,
            ];
        }

        try {
            $response = Http::timeout($this->timeout())
                ->connectTimeout(5)
                ->asForm()
                ->post($this->endpoint('account/readstatus'), [
                    'userid' => (string) config('services.sms_gateway.user_id'),
                    'password' => (string) config('services.sms_gateway.password'),
                    'output' => 'json',
                ]);

            if (! $response->successful()) {
                return [
                    'configured' => true,
                    'available' => false,
                    'balance' => null,
                    'expiry_date' => null,
                    'sender_id' => $senderId,
                    'error' => "SMS Gateway returned HTTP {$response->status()}.",
                    'checked_at' => $checkedAt,
                ];
            }

            $payload = $response->json();

            if (! is_array($payload)) {
                return [
                    'configured' => true,
                    'available' => false,
                    'balance' => null,
                    'expiry_date' => null,
                    'sender_id' => $senderId,
                    'error' => 'SMS Gateway returned an unexpected response.',
                    'checked_at' => $checkedAt,
                ];
            }

            $status = strtolower((string) (data_get($payload, 'response.status') ?? data_get($payload, 'status') ?? ''));

            if ($status === 'error') {
                $reason = (string) (data_get($payload, 'response.msg') ?? data_get($payload, 'reason') ?? 'Unable to fetch SMS balance.');

                return [
                    'configured' => true,
                    'available' => false,
                    'balance' => null,
                    'expiry_date' => null,
                    'sender_id' => $senderId,
                    'error' => $reason,
                    'checked_at' => $checkedAt,
                ];
            }

            $rawBalance = data_get($payload, 'response.account.smsBalance')
                ?? data_get($payload, 'account.smsBalance')
                ?? data_get($payload, 'smsBalance');

            $expiryDate = data_get($payload, 'response.account.expiryDate')
                ?? data_get($payload, 'account.expiryDate');

            if ($rawBalance === null || $rawBalance === '') {
                return [
                    'configured' => true,
                    'available' => false,
                    'balance' => null,
                    'expiry_date' => is_string($expiryDate) && $expiryDate !== '' ? $expiryDate : null,
                    'sender_id' => $senderId,
                    'error' => 'SMS balance was missing from the gateway response.',
                    'checked_at' => $checkedAt,
                ];
            }

            return [
                'configured' => true,
                'available' => true,
                'balance' => (string) $rawBalance,
                'expiry_date' => is_string($expiryDate) && $expiryDate !== '' ? $expiryDate : null,
                'sender_id' => $senderId,
                'error' => null,
                'checked_at' => $checkedAt,
            ];
        } catch (Throwable $exception) {
            Log::warning('Failed to fetch SMS Gateway balance.', [
                'exception' => $exception::class,
                'message' => $this->sanitizeLogMessage($exception->getMessage()),
            ]);

            return [
                'configured' => true,
                'available' => false,
                'balance' => null,
                'expiry_date' => null,
                'sender_id' => $senderId,
                'error' => 'Could not connect to SMS Gateway.',
                'checked_at' => $checkedAt,
            ];
        }
    }

    /**
     * Build the DLT-registered follow-up reminder SMS text.
     */
    public function buildFollowUpMessage(string $patientName, CarbonInterface $followUpDate): string
    {
        $formattedName = ucfirst(trim($patientName));

        return 'Dear '.$formattedName.' follow-up for Aom Clinic is schedule on '.$followUpDate->format('jS F Y').'. Kindly take appointment on aomclinic.in - Regards Dr. Appasaheb Waghmare.';
    }

    /**
     * Send a follow-up reminder SMS to a normalized mobile number.
     *
     * @return array{success: bool, error: string|null, transaction_id: string|null}
     */
    public function sendFollowUpReminder(string $mobile, string $patientName, CarbonInterface $followUpDate): array
    {
        return $this->sendSms(
            mobile: $mobile,
            message: $this->buildFollowUpMessage($patientName, $followUpDate),
            dltTemplateId: (string) config('services.sms_gateway.followup_template_id'),
        );
    }

    /**
     * Build the DLT-registered password reset OTP SMS text.
     */
    public function buildPasswordResetOtpMessage(string $otp): string
    {
        return 'Your Password for AOM CLINIC is '.trim($otp).' Regards Dr. Appasaheb Waghmare.';
    }

    /**
     * Send a password reset OTP SMS to a normalized mobile number.
     *
     * @return array{success: bool, error: string|null, transaction_id: string|null}
     */
    public function sendPasswordResetOtp(string $mobile, string $otp): array
    {
        return $this->sendSms(
            mobile: $mobile,
            message: $this->buildPasswordResetOtpMessage($otp),
            dltTemplateId: (string) config('services.sms_gateway.otp_template_id'),
            duplicateCheck: false,
        );
    }

    /**
     * Send a text SMS via SMS Gateway Center.
     *
     * @return array{success: bool, error: string|null, transaction_id: string|null}
     */
    public function sendSms(string $mobile, string $message, ?string $dltTemplateId = null, bool $duplicateCheck = true): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'SMS Gateway credentials are not configured.',
                'transaction_id' => null,
            ];
        }

        try {
            $formParams = [
                'userid' => (string) config('services.sms_gateway.user_id'),
                'password' => (string) config('services.sms_gateway.password'),
                'sendMethod' => 'quick',
                'mobile' => $mobile,
                'msg' => $message,
                'senderid' => $this->senderId(),
                'msgType' => 'text',
                'dltEntityId' => (string) config('services.sms_gateway.dlt_entity_id'),
                'duplicatecheck' => $duplicateCheck ? 'true' : 'false',
                'output' => 'json',
            ];

            if (filled($dltTemplateId)) {
                $formParams['dltTemplateId'] = $dltTemplateId;
            }

            $response = Http::timeout($this->timeout())
                ->connectTimeout(5)
                ->asForm()
                ->post($this->endpoint('send'), $formParams);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'error' => "SMS Gateway returned HTTP {$response->status()}.",
                    'transaction_id' => null,
                ];
            }

            $payload = $response->json();

            if (! is_array($payload)) {
                return [
                    'success' => false,
                    'error' => 'SMS Gateway returned an unexpected response.',
                    'transaction_id' => null,
                ];
            }

            $status = strtolower((string) (data_get($payload, 'status') ?? data_get($payload, 'response.status') ?? ''));

            if ($status === 'error') {
                $reason = (string) (data_get($payload, 'reason') ?? data_get($payload, 'response.msg') ?? 'SMS Gateway rejected the message.');

                return [
                    'success' => false,
                    'error' => $reason,
                    'transaction_id' => null,
                ];
            }

            $transactionId = data_get($payload, 'transactionId') ?? data_get($payload, 'response.transactionId');

            if (! in_array($status, ['success', 'ok'], true) && ! filled($transactionId)) {
                $reason = (string) (data_get($payload, 'reason') ?? data_get($payload, 'response.msg') ?? 'SMS Gateway did not confirm message delivery.');

                return [
                    'success' => false,
                    'error' => $reason,
                    'transaction_id' => null,
                ];
            }

            return [
                'success' => true,
                'error' => null,
                'transaction_id' => filled($transactionId) ? (string) $transactionId : null,
            ];
        } catch (Throwable $exception) {
            Log::warning('Failed to send SMS via SMS Gateway.', [
                'mobile' => $this->maskMobile($mobile),
                'exception' => $exception::class,
                'message' => $this->sanitizeLogMessage($exception->getMessage()),
            ]);

            return [
                'success' => false,
                'error' => 'Could not connect to SMS Gateway.',
                'transaction_id' => null,
            ];
        }
    }

    /**
     * Normalize a patient phone string into a 10-digit Indian mobile number when applicable.
     */
    public function normalizeMobile(?string $phone): ?string
    {
        if (! filled($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * Strip URLs and sensitive query parameters from exception messages before logging.
     */
    private function sanitizeLogMessage(string $message): string
    {
        $sanitized = preg_replace('/https?:\/\/\S+/i', '[redacted-url]', $message) ?? '';

        return preg_replace('/\b(password|userid|msg)=[^&\s]+/i', '$1=[redacted]', $sanitized) ?? $sanitized;
    }

    /**
     * Mask a mobile number for safe log output.
     */
    private function maskMobile(string $mobile): string
    {
        $length = strlen($mobile);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4).substr($mobile, -4);
    }

    /**
     * Build a full SMS Gateway API URL.
     */
    private function endpoint(string $path): string
    {
        $baseUrl = rtrim((string) config('services.sms_gateway.base_url', 'https://unify.smsgateway.center/SMSApi'), '/');

        return $baseUrl.'/'.ltrim($path, '/');
    }

    /**
     * Get the configured HTTP timeout in seconds.
     */
    private function timeout(): int
    {
        return max(5, (int) config('services.sms_gateway.timeout', 15));
    }
}
