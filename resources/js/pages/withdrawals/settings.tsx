import { Head, router, usePage } from '@inertiajs/react';
import {
  Coins,
  Plus,
  Trash2,
  Save,
  CheckCircle2,
  Sparkles,
  Sliders,
  FileText,
  DollarSign,
  Info,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import AdminLayout from '@/layouts/AdminLayout';

type PageProps = {
  guidelines?: string[];
  min_amount?: string;
  currency?: string;
  flash?: {
    success?: string;
    error?: string;
  };
};

export default function WithdrawSettings() {
  const {
    guidelines: initialGuidelines,
    min_amount: initialMinAmount,
    currency = 'USD',
    flash,
  } = usePage<PageProps>().props;

  const [activeTab, setActiveTab] = useState<'general' | 'guidelines'>('general');

  // General Settings state
  const [minAmount, setMinAmount] = useState<string>(initialMinAmount || '50.00');

  // Guidelines CMS state
  const [guidelines, setGuidelines] = useState<string[]>(
    initialGuidelines && initialGuidelines.length > 0
      ? initialGuidelines
      : []
  );

  const [isConfirmOpen, setIsConfirmOpen] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleAddGuideline = () => {
    setGuidelines([...guidelines, '']);
  };

  const handleRemoveGuideline = (index: number) => {
    if (guidelines.length <= 1) return;
    setGuidelines(guidelines.filter((_, i) => i !== index));
  };

  const handleGuidelineChange = (index: number, value: string) => {
    const next = [...guidelines];
    next[index] = value;
    setGuidelines(next);
  };

  const handleOpenConfirm = (e: FormEvent) => {
    e.preventDefault();
    if (activeTab === 'guidelines') {
      const valid = guidelines.some((g) => g.trim() !== '');
      if (!valid) return;
    }
    setIsConfirmOpen(true);
  };

  const handleConfirmSave = () => {
    setIsSubmitting(true);
    setIsConfirmOpen(false);

    if (activeTab === 'general') {
      router.post(
        '/withdrawals/settings',
        {
          tab: 'general',
          min_amount: minAmount,
        },
        {
          onFinish: () => setIsSubmitting(false),
        }
      );
    } else {
      router.post(
        '/withdrawals/settings',
        {
          tab: 'guidelines',
          guidelines: guidelines.filter((g) => g.trim() !== ''),
        },
        {
          onFinish: () => setIsSubmitting(false),
        }
      );
    }
  };

  return (
    <AdminLayout>
      <Head title="Withdraw Settings & Configuration" />

      <div className="w-full max-w-5xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-8">
        {/* Header Banner */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-border pb-6">
          <div className="flex items-center gap-4">
            <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary border border-primary/20 shadow-sm">
              <Coins className="h-7 w-7" />
            </div>
            <div>
              <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">
                Withdrawal Settings
              </h1>
              <p className="text-sm text-muted-foreground mt-1">
                Manage transaction minimums, and guidelines for organizers.
              </p>
            </div>
          </div>
        </div>

        {/* Flash Success Notification */}
        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 p-4 text-emerald-400">
            <CheckCircle2 className="h-5 w-5 shrink-0" />
            <div className="text-sm font-medium">{flash.success}</div>
          </div>
        )}

        {/* Navigation Tabs */}
        <div className="flex border-b border-border">
          <button
            type="button"
            onClick={() => setActiveTab('general')}
            className={`flex items-center gap-2 px-5 py-3 text-sm font-medium border-b-2 transition-all ${activeTab === 'general'
              ? 'border-primary text-primary font-semibold'
              : 'border-transparent text-muted-foreground hover:text-foreground hover:border-border'
              }`}
          >
            <Sliders className="h-4 w-4" />
            General Configuration
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('guidelines')}
            className={`flex items-center gap-2 px-5 py-3 text-sm font-medium border-b-2 transition-all ${activeTab === 'guidelines'
              ? 'border-primary text-primary font-semibold'
              : 'border-transparent text-muted-foreground hover:text-foreground hover:border-border'
              }`}
          >
            <FileText className="h-4 w-4" />
            Guidelines & Notice Text (CMS)
          </button>
        </div>

        {/* Tab 1: General Configuration */}
        {activeTab === 'general' && (
          <form onSubmit={handleOpenConfirm} className="space-y-6">
            <div className="rounded-2xl border border-border bg-card p-6 sm:p-8 shadow-sm space-y-6">
              <div className="border-b border-border/80 pb-4">
                <h2 className="text-lg font-semibold text-foreground">
                  Minimum Withdrawal Amount
                </h2>

                <p className="text-xs sm:text-sm text-muted-foreground mt-0.5">
                  Set the minimum amount organizers can request for a payout.
                </p>
              </div>

              <div className="grid grid-cols-1 gap-6 items-start">
                <div className="space-y-2">
                  <Label htmlFor="min_amount" className="text-sm font-medium">
                    Minimum Withdrawal Amount (${currency})
                  </Label>
                  <div className="relative">
                    <DollarSign className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                      id="min_amount"
                      type="number"
                      step="0.01"
                      min="1"
                      value={minAmount}
                      onChange={(e) => setMinAmount(e.target.value)}
                      className="h-11 pl-9 text-base font-semibold"
                      required
                    />
                  </div>
                  <p className="text-xs text-muted-foreground">
                    Organizers cannot request an amount lower than this threshold.
                  </p>
                </div>
              </div>
            </div>

            <div className="flex items-center justify-end gap-3 pt-2">
              <Button
                type="submit"
                size="lg"
                disabled={isSubmitting}
                className="gap-2 px-6 h-11 font-medium shadow-md"
              >
                <Save className="h-4 w-4" />
                {isSubmitting ? 'Saving...' : 'Save Configuration'}
              </Button>
            </div>
          </form>
        )}

        {/* Tab 2: Withdrawal Guidelines */}
        {activeTab === 'guidelines' && (
          <form onSubmit={handleOpenConfirm} className="space-y-6">
            <div className="rounded-2xl border border-border bg-card p-6 sm:p-8 shadow-sm space-y-6">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-border/80 pb-5">
                <div>
                  <h2 className="text-lg font-semibold text-foreground">
                    Withdrawal Guidelines
                  </h2>

                  <p className="text-xs sm:text-sm text-muted-foreground mt-0.5">
                    Manage the information and guidelines shown to organizers when requesting a withdrawal.
                  </p>
                </div>

                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={handleAddGuideline}
                  className="gap-2 shrink-0 self-start sm:self-auto border-dashed hover:border-solid"
                >
                  <Plus className="h-4 w-4" />
                  Add Guideline
                </Button>
              </div>

              <div className="space-y-3.5">
                {guidelines.map((text, idx) => (
                  <div
                    key={idx}
                    className="flex items-center gap-3 p-1 rounded-xl transition-all"
                  >
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-muted text-sm font-semibold text-muted-foreground border border-border">
                      {idx + 1}
                    </div>

                    <Input
                      value={text}
                      onChange={(e) => handleGuidelineChange(idx, e.target.value)}
                      placeholder={`Enter guideline ${idx + 1}`}
                      className="h-11 flex-1 bg-background text-sm text-foreground focus-visible:ring-primary"
                      required
                    />

                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      onClick={() => handleRemoveGuideline(idx)}
                      disabled={guidelines.length <= 1}
                      className="h-10 w-10 text-muted-foreground hover:text-destructive hover:bg-destructive/10 shrink-0"
                      title="Remove guideline"
                    >
                      <Trash2 className="h-4 w-4" />
                    </Button>
                  </div>
                ))}
              </div>
            </div>

            <div className="flex items-center justify-end gap-3 pt-2">
              <Button
                type="submit"
                size="lg"
                disabled={isSubmitting}
                className="gap-2 px-6 h-11 font-medium shadow-md"
              >
                <Save className="h-4 w-4" />
                {isSubmitting ? 'Saving...' : 'Save Guidelines'}
              </Button>
            </div>
          </form>
        )}
      </div>

      {/* Confirmation Dialog */}
      <AlertDialog open={isConfirmOpen} onOpenChange={setIsConfirmOpen}>
        <AlertDialogContent className="max-w-md">
          <AlertDialogHeader>
            <AlertDialogTitle className="text-lg font-bold">
              {activeTab === 'general' ? 'Save Withdrawal Configuration?' : 'Save Withdraw Guidelines?'}
            </AlertDialogTitle>
            <AlertDialogDescription className="text-sm text-muted-foreground">
              {activeTab === 'general'
                ? `This will update the minimum withdrawal transaction limit to $${Number(minAmount || 0).toFixed(2)} in the system environment.`
                : 'This will update the active withdrawal guidelines text displayed on the mobile app for all organizers.'}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isSubmitting}>Cancel</AlertDialogCancel>
            <AlertDialogAction
              onClick={handleConfirmSave}
              disabled={isSubmitting}
              className="gap-2"
            >
              {isSubmitting ? 'Saving...' : 'Confirm & Save'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </AdminLayout>
  );
}
