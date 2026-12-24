<?php

namespace App\Http\Controllers\Web;

use App\Concerns\CalculatesOrganizerRevenue;
use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Cms;
use App\Models\Event;
use App\Models\Withdrawal;
use App\Notifications\SendNotification;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Settings\Services\EnvironmentSettingsService;

class WithdrawalController extends Controller
{
    use CalculatesOrganizerRevenue;

    public function __construct(private readonly WalletService $walletService) {}

    /**
     * Display a listing of withdrawal requests.
     */
    public function index(Request $request): Response
    {
        $query = Withdrawal::query()
            ->with(['user', 'organization'])
            ->latest();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search): void {
                $q->where('amount', 'like', '%'.$search.'%')
                    ->orWhere('payout_method', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($uq) use ($search): void {
                        $uq->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhere('username', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('organization', function ($oq) use ($search): void {
                        $oq->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        $withdrawals = $query->paginate(15)->withQueryString();

        $counts = [
            'all' => Withdrawal::count(),
            'pending' => Withdrawal::where('status', 'pending')->count(),
            'completed' => Withdrawal::where('status', 'completed')->count(),
            'rejected' => Withdrawal::where('status', 'rejected')->count(),
        ];

        return Inertia::render('withdrawals/index', [
            'withdrawals' => $withdrawals,
            'counts' => $counts,
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    /**
     * Display a single withdrawal request details.
     */
    public function show(Withdrawal $withdrawal): Response
    {
        $withdrawal->load(['user', 'organization']);

        $user = $withdrawal->user;
        $org = $withdrawal->organization;

        $eventIds = [];
        if ($org) {
            $eventIds = Event::query()->where('organization_id', $org->id)->pluck('id')->all();
        }

        $totalEarnings = (float) $this->calculateTotalRevenue($eventIds);
        $totalWithdrawn = (float) Withdrawal::query()
            ->where('user_id', $user?->id)
            ->where('status', 'completed')
            ->sum('amount');

        $availableBalance = $user ? $this->walletService->calculateAvailableBalance($user, $org) : '0.00';

        $organizerStats = [
            'total_earnings' => number_format($totalEarnings, 2, '.', ''),
            'total_withdrawn' => number_format($totalWithdrawn, 2, '.', ''),
            'available_balance' => $availableBalance,
            'total_requests' => Withdrawal::query()->where('user_id', $user?->id)->count(),
        ];

        return Inertia::render('withdrawals/show', [
            'withdrawal' => $withdrawal,
            'organizer_stats' => $organizerStats,
        ]);
    }

    /**
     * Update the status of a withdrawal request (approve/complete, reject, or mark as pending) and notify user.
     */
    public function updateStatus(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:completed,rejected,pending',
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        $newStatus = $validated['status'];
        $adminNotes = $validated['admin_notes'] ?? $withdrawal->admin_notes;

        try {
            $withdrawal = $this->walletService->changeStatus($withdrawal, $newStatus, $adminNotes);
        } catch (ApiException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Send notification to the organizer
        if ($withdrawal->user) {
            $title = match ($newStatus) {
                'completed' => 'Withdrawal Request Approved',
                'rejected' => 'Withdrawal Request Rejected',
                default => 'Withdrawal Status Updated',
            };

            $body = match ($newStatus) {
                'completed' => "Your withdrawal request of \${$withdrawal->amount} has been approved and processed.",
                'rejected' => "Your withdrawal request of \${$withdrawal->amount} was rejected.",
                default => "Your withdrawal request of \${$withdrawal->amount} status has been updated to {$newStatus}.",
            };

            try {
                $withdrawal->user->notify(new SendNotification(
                    type: NotificationType::PaymentNotification,
                    title: $title,
                    body: $body,
                    pushTitle: $title,
                    pushBody: $body,
                    data: [
                        'type' => 'withdrawal_update',
                        'withdrawal_id' => $withdrawal->id,
                        'status' => $newStatus,
                        'amount' => $withdrawal->amount,
                        'admin_notes' => $adminNotes,
                    ],
                    customChannels: ['database', 'push'],
                    bypassPrefs: true,
                ));
            } catch (\Throwable) {
                // Ignore notification delivery failure so update completes cleanly
            }
        }

        $label = ucfirst($newStatus);

        return back()->with('success', "Withdrawal request #{$withdrawal->id} has been marked as {$label}.");
    }

    /**
     * Display withdraw settings and guidelines page from CMS.
     */
    public function settings(): Response
    {
        $cms = Cms::query()
            ->where('page', 'withdraw')
            ->where('section', 'guidelines')
            ->first();

        $guidelines = [];
        if ($cms && ! empty($cms->content) && is_array($cms->content)) {
            $guidelines = array_values(array_filter(array_map('strval', $cms->content)));
        } elseif ($cms && ! empty($cms->description)) {
            $guidelines = array_values(array_filter(array_map('trim', explode("\n", $cms->description))));
        }

        $minAmount = (string) config('withdraw.min_amount', env('MINIMUM_WITHDRAWAL_AMOUNT', '50.00'));
        $currency = (string) config('withdraw.currency', env('WITHDRAWAL_CURRENCY', 'USD'));

        if (empty($guidelines)) {
            $guidelines = [];
        }

        return Inertia::render('withdrawals/settings', [
            'cms' => $cms,
            'guidelines' => $guidelines,
            'min_amount' => $minAmount,
            'currency' => $currency,
        ]);
    }

    /**
     * Update withdraw settings (general/min_amount or guidelines in CMS).
     */
    public function updateSettings(Request $request, EnvironmentSettingsService $environmentSettingsService): RedirectResponse
    {
        $tab = $request->input('tab', 'general');

        if ($tab === 'general' || $request->has('min_amount')) {
            $validated = $request->validate([
                'min_amount' => 'required|numeric|min:1',
            ]);

            $formatted = number_format((float) $validated['min_amount'], 2, '.', '');
            $environmentSettingsService->set('MINIMUM_WITHDRAWAL_AMOUNT', $formatted, clearConfig: true, quoteAllStrings: false);
            config(['withdraw.min_amount' => $formatted]);

            return back()->with('success', 'General withdrawal configuration updated successfully.');
        }

        $validated = $request->validate([
            'guidelines' => 'required|array|min:1',
            'guidelines.*' => 'required|string|max:500',
        ]);

        $filteredGuidelines = array_values(array_filter(array_map('trim', $validated['guidelines'])));

        Cms::updateOrCreate(
            ['page' => 'withdraw', 'section' => 'guidelines'],
            [
                'title' => 'Withdraw Guidelines',
                'content' => $filteredGuidelines,
                'description' => implode("\n", $filteredGuidelines),
            ]
        );

        return back()->with('success', 'Withdraw guidelines notice text updated successfully.');
    }
}
