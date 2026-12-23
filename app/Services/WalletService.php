<?php

namespace App\Services;

use App\Concerns\CalculatesOrganizerRevenue;
use App\Exceptions\ApiException;
use App\Models\Cms;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;

class WalletService
{
    use CalculatesOrganizerRevenue;

    /**
     * Get organizer wallet overview (balance, guidelines, and recent transactions).
     *
     * @return array<string, mixed>
     */
    public function getWalletOverview(User $user): array
    {
        $org = Organization::query()->where('owner_id', $user->id)->first();
        $availableBalance = $this->calculateAvailableBalance($user, $org);

        // Get withdraw guidelines text from CMS or defaults
        $guidelines = $this->getWithdrawGuidelines();

        // Get 5 most recent transactions
        $recentTransactions = Withdrawal::query()
            ->where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (Withdrawal $w) => $this->formatTransaction($w))
            ->values()
            ->all();

        return [
            'available_balance' => $availableBalance,
            'withdraw_guidelines' => $guidelines,
            // 'recent_transactions' => $recentTransactions,
        ];
    }

    /**
     * Get paginated transactions with status counts.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getTransactions(User $user, array $filters = []): array
    {
        $baseQuery = Withdrawal::query()->where('user_id', $user->id);

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'completed' => (clone $baseQuery)->where('status', 'completed')->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
        ];

        $query = (clone $baseQuery);

        $status = $filters['status'] ?? 'all';
        if (! empty($status) && $status !== 'all' && in_array($status, ['pending', 'completed', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $paginated = $query->latest()->paginate($perPage);

        $transactions = collect($paginated->items())
            ->map(fn (Withdrawal $w) => $this->formatTransaction($w))
            ->values()
            ->all();

        return [
            'counts' => $counts,
            'transactions' => $transactions,
            'pagination' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ];
    }

    /**
     * Submit a new withdrawal request.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function requestWithdrawal(User $user, array $data): array
    {
        $org = Organization::query()->where('owner_id', $user->id)->first();

        $amount = (float) ($data['amount'] ?? 0);
        $minAmountStr = $this->getMinWithdrawAmount();
        $minAmount = (float) $minAmountStr;

        if ($amount < $minAmount) {
            throw new ApiException("Minimum withdrawal amount is \${$minAmountStr}.", 422);
        }

        $rawMethod = $data['payout_method'] ?? 'Bank_Transfer';
        $normalizedMethod = strtolower($rawMethod) === 'stripe' ? 'Stripe' : 'Bank_Transfer';

        $payoutDetails = [];

        if ($normalizedMethod === 'Stripe') {
            if (empty($data['stripe_email'])) {
                throw new ApiException('Stripe email is required for Stripe payouts.', 422);
            }
            $payoutDetails = [
                'stripe_email' => (string) $data['stripe_email'],
            ];
        } else {
            if (empty($data['account_holder_name']) || empty($data['bank_name']) || empty($data['account_number']) || empty($data['routing_number'])) {
                throw new ApiException('Account holder name, bank name, account number, and routing number are required for bank transfers.', 422);
            }
            $payoutDetails = [
                'account_holder_name' => (string) $data['account_holder_name'],
                'bank_name' => (string) $data['bank_name'],
                'account_number' => (string) $data['account_number'],
                'routing_number' => (string) $data['routing_number'],
                'swift_code' => $data['swift_code'] ?? null,
            ];
        }

        $formattedAmount = number_format($amount, 2, '.', '');

        // Lock the organizer while checking the balance and saving, so two
        // requests sent together cannot both spend the same balance.
        $withdrawal = DB::transaction(function () use ($user, $org, $amount, $formattedAmount, $normalizedMethod, $payoutDetails): Withdrawal {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $availableBalanceStr = $this->calculateAvailableBalance($user, $org);
            if ((int) round($amount * 100) > (int) round(((float) $availableBalanceStr) * 100)) {
                throw new ApiException('Withdrawal amount exceeds your available balance of $'.$availableBalanceStr.'.', 422);
            }

            return Withdrawal::create([
                'user_id' => $user->id,
                'organization_id' => $org?->id,
                'amount' => $formattedAmount,
                'currency' => $this->getCurrency(),
                'payout_method' => $normalizedMethod,
                'status' => 'pending',
                'payout_details' => $payoutDetails,
            ]);
        });

        return $this->formatTransaction($withdrawal);
    }

    /**
     * Get minimum withdrawal amount from config / env.
     */
    public function getMinWithdrawAmount(): string
    {
        $min = config('withdraw.min_amount', env('MINIMUM_WITHDRAWAL_AMOUNT', '50.00'));

        return number_format((float) $min, 2, '.', '');
    }

    /**
     * Get default currency.
     */
    public function getCurrency(): string
    {
        return (string) config('withdraw.currency', env('WITHDRAWAL_CURRENCY', 'USD'));
    }

    /**
     * Calculate organizer's available balance (Total earnings minus pending/completed withdrawals).
     */
    public function calculateAvailableBalance(User $user, ?Organization $org = null): string
    {
        $eventIds = [];
        if ($org) {
            $eventIds = Event::query()->where('organization_id', $org->id)->pluck('id')->all();
        }

        $totalEarnings = (float) $this->calculateTotalRevenue($eventIds);

        $withdrawnTotal = (float) Withdrawal::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'completed'])
            ->sum('amount');

        $available = max(0.0, $totalEarnings - $withdrawnTotal);

        return number_format($available, 2, '.', '');
    }

    /**
     * Get withdraw guidelines array from CMS or default.
     *
     * @return array<int, string>
     */
    public function getWithdrawGuidelines(): array
    {
        $cms = Cms::query()
            ->where('page', 'withdraw')
            ->where('section', 'guidelines')
            ->first();

        if ($cms && ! empty($cms->content) && is_array($cms->content)) {
            return array_values(array_filter(array_map('strval', $cms->content)));
        }

        return [];
    }

    /**
     * Format a withdrawal transaction for API responses.
     *
     * @return array<string, mixed>
     */
    public function formatTransaction(Withdrawal $withdrawal): array
    {
        $methodLabel = match (strtolower($withdrawal->payout_method)) {
            'stripe' => 'Stripe',
            'bank_transfer', 'bank' => 'Bank Transfer',
            default => str_replace('_', ' ', $withdrawal->payout_method),
        };

        $statusBadge = match (strtolower($withdrawal->status)) {
            'completed' => 'Completed',
            'rejected' => 'Rejected',
            default => 'Pending',
        };

        return [
            'id' => (int) $withdrawal->id,
            'amount' => number_format((float) $withdrawal->amount, 2, '.', ''),
            'currency' => (string) ($withdrawal->currency ?? 'USD'),
            'payout_method' => (string) $withdrawal->payout_method,
            'method_label' => $methodLabel,
            'status' => (string) $withdrawal->status,
            'status_badge' => $statusBadge,
            'payout_details' => $withdrawal->payout_details,
            'created_at' => $withdrawal->created_at?->toIso8601String(),
            'formatted_date' => $withdrawal->created_at ? $withdrawal->created_at->format('M d, Y \a\t h:i A') : '',
        ];
    }
}
