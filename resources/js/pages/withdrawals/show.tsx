import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Building2, CheckCircle2, CreditCard, Mail, RefreshCw, XCircle } from 'lucide-react';
import { useState } from 'react';

import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

type PayoutDetails = {
  account_holder_name?: string;
  bank_name?: string;
  account_number?: string;
  routing_number?: string;
  swift_code?: string;
  stripe_email?: string;
};

type WithdrawalModel = {
  id: number;
  user_id: number;
  organization_id: number | null;
  amount: string;
  currency: string;
  payout_method: string;
  status: 'pending' | 'completed' | 'rejected' | 'cancelled';
  payout_details: PayoutDetails | null;
  admin_notes: string | null;
  processed_at: string | null;
  created_at: string;
  updated_at: string;
  user?: {
    id: number;
    name?: string;
    first_name?: string;
    last_name?: string;
    username?: string;
    email?: string;
    phone?: string;
    avatar?: string;
  };
  organization?: {
    id: number;
    name: string;
    slug: string;
  };
};

type OrganizerStats = {
  total_earnings: string;
  total_withdrawn: string;
  available_balance: string;
  total_requests: number;
};

type PageProps = {
  withdrawal: WithdrawalModel;
  organizer_stats: OrganizerStats;
  flash?: {
    success?: string;
    error?: string;
  };
};

const formatDate = (dateString: string | null): string => {
  if (!dateString) {
    return '—';
  }

  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
  }).format(new Date(dateString));
};

export default function WithdrawalShow() {
  const { withdrawal, organizer_stats, flash } = usePage<PageProps>().props;

  const [targetStatus, setTargetStatus] = useState<'pending' | 'completed' | 'rejected' | null>(null);
  const [adminNotes, setAdminNotes] = useState(withdrawal.admin_notes || '');
  const [isConfirmOpen, setIsConfirmOpen] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleActionClick = (status: 'pending' | 'completed' | 'rejected') => {
    setTargetStatus(status);
    setIsConfirmOpen(true);
  };

  const handleConfirmSubmit = () => {
    if (!targetStatus) {
      return;
    }

    setIsSubmitting(true);
    setIsConfirmOpen(false);

    router.patch(
      `/withdrawals/${withdrawal.id}/status`,
      {
        status: targetStatus,
        admin_notes: adminNotes,
      },
      {
        onFinish: () => setIsSubmitting(false),
      }
    );
  };

  const isStripe = withdrawal.payout_method.toLowerCase().includes('stripe');

  return (
    <AdminLayout>
      <Head title={`Withdrawal #${withdrawal.id} Details`} />

      <div className="w-full space-y-6">
        {/* Navigation & Header */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-border pb-6">
          <div className="flex items-center gap-4">
            <Link href="/withdrawals">
              <Button variant="outline" size="icon" className="h-10 w-10 rounded-xl">
                <ArrowLeft className="h-4 w-4" />
              </Button>
            </Link>
            <div>
              <div className="flex items-center gap-3">
                <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">
                  Withdrawal #{withdrawal.id}
                </h1>
                {withdrawal.status === 'completed' && (
                  <Badge className="bg-emerald-500/10 text-emerald-500 border-emerald-500/20 px-3 py-1 text-xs">
                    Completed
                  </Badge>
                )}
                {withdrawal.status === 'pending' && (
                  <Badge className="bg-amber-500/10 text-amber-500 border-amber-500/20 px-3 py-1 text-xs">
                    Pending Review
                  </Badge>
                )}
                {withdrawal.status === 'rejected' && (
                  <Badge variant="destructive" className="px-3 py-1 text-xs">
                    Rejected
                  </Badge>
                )}
                {withdrawal.status === 'cancelled' && (
                  <Badge variant="outline" className="px-3 py-1 text-xs text-muted-foreground">
                    Cancelled by organizer
                  </Badge>
                )}
              </div>
              <p className="text-sm text-muted-foreground mt-1">
                Requested on {formatDate(withdrawal.created_at)}
                {withdrawal.processed_at && ` • Processed on ${formatDate(withdrawal.processed_at)}`}
              </p>
            </div>
          </div>
        </div>

        {/* Flash Notification */}
        {flash?.error && (
          <div className="flex items-center gap-3 rounded-xl bg-red-500/10 border border-red-500/20 p-4 text-red-400">
            <XCircle className="h-5 w-5 shrink-0" />
            <div className="text-sm font-medium">{flash.error}</div>
          </div>
        )}

        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 p-4 text-emerald-400">
            <CheckCircle2 className="h-5 w-5 shrink-0" />
            <div className="text-sm font-medium">{flash.success}</div>
          </div>
        )}

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
          {/* Main Column: Payout Details & Admin Actions */}
          <div className="lg:col-span-2 space-y-6">
            {/* Amount & Method Card */}
            <div className="rounded-2xl border border-border bg-card p-6 sm:p-8 shadow-sm space-y-6">
              <div className="flex items-center justify-between border-b border-border/80 pb-4">
                <div>
                  <h2 className="text-lg font-semibold text-foreground">Payout Request Information</h2>
                  <p className="text-xs text-muted-foreground mt-0.5">
                    Destination account information submitted by organizer
                  </p>
                </div>
                <div className="text-right">
                  <div className="text-2xl sm:text-3xl font-extrabold text-foreground">
                    ${Number(withdrawal.amount).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                  </div>
                  <span className="text-xs font-mono font-medium text-muted-foreground uppercase">
                    {withdrawal.currency}
                  </span>
                </div>
              </div>

              {/* Payout Details Breakdown */}
              <div className="rounded-xl bg-muted/40 border border-border/60 p-5 space-y-4">
                <div className="flex items-center gap-2 font-semibold text-foreground">
                  {isStripe ? (
                    <>
                      <CreditCard className="h-5 w-5 text-indigo-400" />
                      <span>Stripe Payout</span>
                    </>
                  ) : (
                    <>
                      <Building2 className="h-5 w-5 text-emerald-400" />
                      <span>Bank Transfer</span>
                    </>
                  )}
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm pt-2">
                  {isStripe ? (
                    <div>
                      <span className="text-xs text-muted-foreground block">Stripe Account Email</span>
                      <span className="font-mono font-medium text-foreground text-sm">
                        {withdrawal.payout_details?.stripe_email || '—'}
                      </span>
                    </div>
                  ) : (
                    <>
                      <div>
                        <span className="text-xs text-muted-foreground block">Account Holder Name</span>
                        <span className="font-medium text-foreground">
                          {withdrawal.payout_details?.account_holder_name || '—'}
                        </span>
                      </div>
                      <div>
                        <span className="text-xs text-muted-foreground block">Bank Name</span>
                        <span className="font-medium text-foreground">
                          {withdrawal.payout_details?.bank_name || '—'}
                        </span>
                      </div>
                      <div>
                        <span className="text-xs text-muted-foreground block">Account Number</span>
                        <span className="font-mono font-medium text-foreground">
                          {withdrawal.payout_details?.account_number || '—'}
                        </span>
                      </div>
                      <div>
                        <span className="text-xs text-muted-foreground block">Routing / Sort Code</span>
                        <span className="font-mono font-medium text-foreground">
                          {withdrawal.payout_details?.routing_number || '—'}
                        </span>
                      </div>
                      {withdrawal.payout_details?.swift_code && (
                        <div>
                          <span className="text-xs text-muted-foreground block">SWIFT / BIC Code</span>
                          <span className="font-mono font-medium text-foreground">
                            {withdrawal.payout_details.swift_code}
                          </span>
                        </div>
                      )}
                    </>
                  )}
                </div>
              </div>

              {/* Admin Remarks / Audit Trail */}
              {withdrawal.admin_notes && (
                <div className="rounded-xl bg-muted/20 border border-border p-4 text-sm">
                  <span className="text-xs font-semibold text-muted-foreground block mb-1">
                    Current Admin Remarks:
                  </span>
                  <p className="text-foreground">{withdrawal.admin_notes}</p>
                </div>
              )}
            </div>

            {/* Admin Management & Status Update Card */}
            <div className="rounded-2xl border border-border bg-card p-6 sm:p-8 shadow-sm space-y-6">
              <div className="border-b border-border/80 pb-4">
                <h2 className="text-lg font-semibold text-foreground">Manage Withdrawal Status</h2>
                <p className="text-xs text-muted-foreground mt-0.5">
                  Update status, attach audit remarks, and trigger real-time notification to the organizer.
                </p>
              </div>

              <div className="space-y-4">
                <div className="space-y-2">
                  <Label htmlFor="admin_notes" className="text-sm font-medium">
                    Admin Notes / Payout Remarks (Optional)
                  </Label>
                  <textarea
                    id="admin_notes"
                    rows={3}
                    value={adminNotes}
                    onChange={(e) => setAdminNotes(e.target.value)}
                    placeholder="Enter transaction reference ID, rejection reason, or notes for admin..."
                    className="w-full rounded-xl border border-border bg-background p-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  />
                  <p className="text-xs text-muted-foreground">
                    The organizer sees this note in the app and in their notification.
                  </p>
                </div>

                {/* Status Action Buttons: a completed payout is final */}
                {withdrawal.status === 'completed' || withdrawal.status === 'cancelled' ? (
                  <p className="pt-2 text-sm text-muted-foreground">
                    {withdrawal.status === 'completed'
                      ? 'This withdrawal has been paid out, so its status can no longer change.'
                      : 'The organizer cancelled this request, so there is nothing to do.'}
                  </p>
                ) : (
                  <div className="pt-2 flex flex-wrap gap-3">
                    <Button
                      type="button"
                      disabled={isSubmitting}
                      onClick={() => handleActionClick('completed')}
                      className="gap-2 bg-emerald-600 hover:bg-emerald-700 text-white font-medium"
                    >
                      <CheckCircle2 className="h-4 w-4" />
                      Approve &amp; Complete Payout
                    </Button>

                    <Button
                      type="button"
                      variant="destructive"
                      disabled={isSubmitting}
                      onClick={() => handleActionClick('rejected')}
                      className="gap-2 font-medium"
                    >
                      <XCircle className="h-4 w-4" />
                      Reject Request
                    </Button>

                    {withdrawal.status !== 'pending' && (
                      <Button
                        type="button"
                        variant="outline"
                        disabled={isSubmitting}
                        onClick={() => handleActionClick('pending')}
                        className="gap-2 text-amber-500 hover:text-amber-600 hover:bg-amber-500/10 border-amber-500/30"
                      >
                        <RefreshCw className="h-4 w-4" />
                        Revert to Pending
                      </Button>
                    )}
                  </div>
                )}
              </div>
            </div>
          </div>

          {/* Sidebar Column: Organizer Profile & Financial Snapshot */}
          <div className="space-y-6">
            {/* Organizer Profile Card */}
            <div className="rounded-2xl border border-border bg-card p-6 shadow-sm space-y-5">
              <h3 className="text-sm font-semibold uppercase tracking-wider text-muted-foreground">
                Organizer Details
              </h3>

              <div className="flex items-center gap-3 pb-3 border-b border-border">
                <img
                  src={withdrawal.user?.avatar || `https://ui-avatars.com/api/?name=${encodeURIComponent(withdrawal.user?.name || 'U')}&background=4ECDC4&color=fff`}
                  alt={withdrawal.user?.name || 'Organizer'}
                  className="h-12 w-12 rounded-full border border-border object-cover"
                />
                <div>
                  <div className="font-semibold text-foreground">
                    {withdrawal.user?.name || withdrawal.user?.username || '—'}
                  </div>
                  <div className="text-xs text-muted-foreground">
                    @{withdrawal.user?.username || 'organizer'}
                  </div>
                </div>
              </div>

              <div className="space-y-2.5 text-sm">
                <div className="flex items-center gap-2 text-muted-foreground">
                  <Mail className="h-4 w-4 shrink-0 text-primary" />
                  <span className="text-foreground truncate">{withdrawal.user?.email || '—'}</span>
                </div>
                {withdrawal.organization && (
                  <div className="flex items-center gap-2 text-muted-foreground">
                    <Building2 className="h-4 w-4 shrink-0 text-primary" />
                    <span className="text-foreground">{withdrawal.organization.name}</span>
                  </div>
                )}
              </div>
            </div>

            {/* Financial Overview Snapshot Card */}
            <div className="rounded-2xl border border-border bg-card p-6 shadow-sm space-y-4">
              <h3 className="text-sm font-semibold uppercase tracking-wider text-muted-foreground">
                Financial Snapshot
              </h3>

              <div className="space-y-3 pt-1">
                <div className="flex justify-between items-center text-sm">
                  <span className="text-muted-foreground">Total Event Earnings:</span>
                  <span className="font-semibold text-foreground">
                    ${Number(organizer_stats.total_earnings).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                  </span>
                </div>

                <div className="flex justify-between items-center text-sm">
                  <span className="text-muted-foreground">Total Paid Out:</span>
                  <span className="font-semibold text-foreground">
                    ${Number(organizer_stats.total_withdrawn).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                  </span>
                </div>

                <div className="flex justify-between items-center text-sm border-t border-border pt-3">
                  <span className="font-medium text-foreground">Available Balance:</span>
                  <span className="font-bold text-emerald-400 text-base">
                    ${Number(organizer_stats.available_balance).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                  </span>
                </div>

                <div className="flex justify-between items-center text-xs text-muted-foreground border-t border-border pt-2">
                  <span>Total Lifetime Requests:</span>
                  <span className="font-mono font-medium">{organizer_stats.total_requests}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Confirmation Dialog */}
      <AlertDialog open={isConfirmOpen} onOpenChange={setIsConfirmOpen}>
        <AlertDialogContent className="max-w-md">
          <AlertDialogHeader>
            <AlertDialogTitle className="text-lg font-bold">
              {targetStatus === 'completed' && 'Approve & Complete Withdrawal?'}
              {targetStatus === 'rejected' && 'Reject Withdrawal Request?'}
              {targetStatus === 'pending' && 'Revert Request to Pending?'}
            </AlertDialogTitle>
            <AlertDialogDescription className="text-sm text-muted-foreground">
              {targetStatus === 'completed' &&
                `Are you sure you want to mark withdrawal #${withdrawal.id} for $${Number(withdrawal.amount).toFixed(2)} as completed? The organizer will be notified immediately.`}
              {targetStatus === 'rejected' &&
                `Are you sure you want to reject withdrawal #${withdrawal.id}? The organizer will receive a notification with your remarks.`}
              {targetStatus === 'pending' &&
                `Revert withdrawal #${withdrawal.id} back to pending state for further review.`}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isSubmitting}>Cancel</AlertDialogCancel>
            <AlertDialogAction
              onClick={handleConfirmSubmit}
              disabled={isSubmitting}
              className={targetStatus === 'rejected' ? 'bg-destructive hover:bg-destructive/90 text-white' : ''}
            >
              {isSubmitting ? 'Updating...' : 'Confirm & Update'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </AdminLayout>
  );
}
