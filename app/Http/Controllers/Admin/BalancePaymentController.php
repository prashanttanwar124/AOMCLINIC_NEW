<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Balances\SettleBalanceRequest;
use App\Models\Patient;
use App\Models\User;
use App\Services\BalancePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class BalancePaymentController extends Controller
{
    public function __construct(
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Return itemized pending balances and recent payment transactions for a patient.
     */
    public function patientBalances(Patient $patient): JsonResponse
    {
        return response()->json(
            $this->balancePaymentService->patientBalanceLedger($patient),
        );
    }

    /**
     * Collect full or partial balance payment against an appointment, medicine booking, or courier parcel.
     */
    public function settle(
        SettleBalanceRequest $request,
        string $source,
        int $recordId,
    ): JsonResponse|RedirectResponse {
        /** @var User $staff */
        $staff = $request->user();
        $validated = $request->validated();

        $result = $this->balancePaymentService->settleBalance(
            source: $source,
            recordId: $recordId,
            amount: (float) $validated['amount'],
            paymentMethod: (string) $validated['payment_method'],
            staff: $staff,
            notes: $validated['notes'] ?? null,
        );

        $formattedCollected = number_format((float) $result['collectedNow'], 0);
        $formattedRemaining = number_format((float) $result['balanceDue'], 0);
        $message = $result['fullySettled']
            ? "Collected ₹{$formattedCollected} ({$result['paymentMethod']}). Balance fully settled."
            : "Collected ₹{$formattedCollected} ({$result['paymentMethod']}). Remaining balance: ₹{$formattedRemaining}.";

        $toast = [
            'type' => 'success',
            'message' => $message,
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'settlement' => $result,
                'toast' => $toast,
            ]);
        }

        Inertia::flash('toast', $toast);

        return back();
    }
}
