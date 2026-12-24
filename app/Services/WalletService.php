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
        $eventIds = $org ? Event::query()->where('organization_id', $org->id)->pluck('id')->all() : [];

        $withdrawals = Withdrawal::query()->where('user_id', $user->id);
        $pending = (float) (clone $withdrawals)->where('status', 'pending')->sum('amount');
        $completed = (float) (clone $withdrawals)->where('status', 'completed')->sum('amount');

        return [
            'available_balance' => $this->calculateAvailableBalance($user, $org),
            'total_earned' => $this->calculateTotalRevenue($eventIds),
            'pending_withdrawals' => number_format($pending, 2, '.', ''),
            'withdrawn_total' => number_format($completed, 2, '.', ''),
            'currency' => $this->getCurrency(),
            'min_withdraw_amount' => $this->getMinWithdrawAmount(),
            'withdraw_guidelines' => $this->getWithdrawGuidelines(),
            'saved_payout_details' => $this->lastPayoutDetails($user),
        ];
    }

    /**
     * The organizer's most recent bank and Stripe details, so the app can fill
     * them in for the next request instead of asking for them again.
     *
     * @return array<string, array<string, mixed>|null>
     */
    private function lastPayoutDetails(User $user): array
    {
        $last = fn (string $method): ?array => Withdrawal::query()
            ->where('user_id', $user->id)
            ->where('payout_method', $method)
            ->latest('id')
            ->value('payout_details');

        $bank = $last('Bank_Transfer');
        $stripe = $last('Stripe');

        return [
            'bank_transfer' => is_array($bank) ? $bank : null,
            'stripe' => is_array($stripe) ? $stripe : null,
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
            'cancelled' => (clone $baseQuery)->where('status', 'cancelled')->count(),
        ];

        $query = (clone $baseQuery);

        $status = $filters['status'] ?? 'all';
        if (! empty($status) && $status !== 'all' && in_array($status, ['pending', 'completed', 'rejected', 'cancelled'], true)) {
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
     * The organizer takes back a request the admin has not handled yet; the
     * amount returns to their available balance.
     *
     * @return array<string, mixed>
     */
    public function cancelWithdrawal(User $user, int $withdrawalId): array
    {
        $withdrawal = DB::transaction(function () use ($user, $withdrawalId): Withdrawal {
            $withdrawal = Withdrawal::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->find($withdrawalId);

            if (! $withdrawal) {
                throw new ApiException('Withdrawal request not found.', 404);
            }

            if ($withdrawal->status !== 'pending') {
                throw new ApiException('Only pending requests can be cancelled.', 422);
            }

            $withdrawal->update(['status' => 'cancelled', 'processed_at' => now()]);

            return $withdrawal;
        });

        return $this->formatTransaction($withdrawal);
    }

    /**
     * Admin decision on a withdrawal. A completed payout is final, because the
     * money has left. Reopening a rejected request spends the balance again,
     * so it is only allowed while the organizer still has that much available.
     */
    public function changeStatus(Withdrawal $withdrawal, string $status, ?string $notes): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $status, $notes): Withdrawal {
            User::query()->whereKey($withdrawal->user_id)->lockForUpdate()->first();
            $withdrawal = Withdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if ($withdrawal->status === 'cancelled') {
                throw new ApiException('The organizer cancelled this request.', 422);
            }

            if ($withdrawal->status === 'completed' && $status !== 'completed') {
                throw new ApiException('This withdrawal was already paid out, so its status can no longer change.', 422);
            }

            if ($withdrawal->status === 'rejected' && $status !== 'rejected' && $withdrawal->user) {
                $org = Organization::query()->where('owner_id', $withdrawal->user_id)->first();
                $available = $this->calculateAvailableBalance($withdrawal->user, $org);
                if ((int) round(((float) $withdrawal->amount) * 100) > (int) round(((float) $available) * 100)) {
                    throw new ApiException('The organizer only has $'.$available.' available now, so this request cannot be reopened.', 422);
                }
            }

            $withdrawal->update([
                'status' => $status,
                'admin_notes' => $notes,
                'processed_at' => in_array($status, ['completed', 'rejected'], true) ? now() : null,
            ]);

            return $withdrawal;
        });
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
            $guidelines = array_values(array_filter(array_map('strval', $cms->content)));
            if ($guidelines !== []) {
                return $guidelines;
            }
        }

        return [
            'Minimum withdraw amount is $'.$this->getMinWithdrawAmount().'.',
            'Withdraw requests are usually processed within 1-3 business days.',
            'If a request is rejected, the amount goes back to your available balance.',
        ];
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
            'cancelled' => 'Cancelled',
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
            'destination' => $this->payoutDestination($withdrawal),
            'note' => $withdrawal->admin_notes,
            'processed_at' => $withdrawal->processed_at?->toIso8601String(),
            'created_at' => $withdrawal->created_at?->toIso8601String(),
            'formatted_date' => $withdrawal->created_at ? $withdrawal->created_at->format('M d, Y \a\t h:i A') : '',
        ];
    }

    /**
     * A short label for where the money goes, e.g. "Chase Bank ••••9012".
     */
    private function payoutDestination(Withdrawal $withdrawal): string
    {
        $details = is_array($withdrawal->payout_details) ? $withdrawal->payout_details : [];

        if (strtolower($withdrawal->payout_method) === 'stripe') {
            return (string) ($details['stripe_email'] ?? '');
        }

        $digits = preg_replace('/\D/', '', (string) ($details['account_number'] ?? '')) ?? '';
        $suffix = $digits !== '' ? ' ••••'.substr($digits, -4) : '';

        return trim(($details['bank_name'] ?? '').$suffix);
    }
}
