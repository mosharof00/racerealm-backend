<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private readonly WalletService $walletService) {}

    /**
     * Get organizer wallet overview.
     */
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->walletService->getWalletOverview($user);

        return $this->success($data, 'Wallet overview retrieved successfully.');
    }

    /**
     * Get organizer transactions list with status filter.
     */
    public function transactions(Request $request): JsonResponse
    {
        $user = $request->user();
        $filters = $request->validate([
            'status' => 'nullable|string|in:all,pending,completed,rejected,cancelled',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $data = $this->walletService->getTransactions($user, $filters);

        return $this->success($data, 'Transactions retrieved successfully.');
    }

    /**
     * Submit a new withdrawal request.
     */
    public function withdraw(Request $request): JsonResponse
    {
        $user = $request->user();
        $minAmount = $this->walletService->getMinWithdrawAmount();

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.$minAmount],
            'payout_method' => ['required', 'string', 'in:bank_transfer,stripe'],
            // Bank transfer fields
            'account_holder_name' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'routing_number' => ['nullable', 'string', 'max:255'],
            'swift_code' => ['nullable', 'string', 'max:100'],
            // Stripe fields
            'stripe_email' => ['nullable', 'email', 'max:255'],
        ]);

        $data = $this->walletService->requestWithdrawal($user, $validated);

        return $this->success($data, 'Withdrawal request submitted successfully.');
    }

    /**
     * Cancel a pending withdrawal request.
     */
    public function cancel(Request $request, int $withdrawal): JsonResponse
    {
        $data = $this->walletService->cancelWithdrawal($request->user(), $withdrawal);

        return $this->success($data, 'Withdrawal request cancelled.');
    }
}
