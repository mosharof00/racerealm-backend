import { Head, Link, router, usePage } from '@inertiajs/react';
import {
  Building2,
  CheckCircle2,
  Coins,
  CreditCard,
  Eye,
  Search,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
  status: 'pending' | 'completed' | 'rejected';
  payout_details: PayoutDetails | null;
  admin_notes: string | null;
  processed_at: string | null;
  created_at: string;
  user?: {
    id: number;
    name?: string;
    username?: string;
    email?: string;
    avatar?: string;
  };
  organization?: {
    id: number;
    name: string;
    slug: string;
  };
};

type PaginationLink = {
  url: string | null;
  label: string;
  active: boolean;
};

type PaginatedResponse<T> = {
  data: T[];
  links?: PaginationLink[];
};

type PageProps = {
  withdrawals?: PaginatedResponse<WithdrawalModel>;
  counts?: {
    all: number;
    pending: number;
    completed: number;
    rejected: number;
  };
  filters?: {
    status?: string;
    search?: string;
  };
  flash?: {
    success?: string;
    error?: string;
  };
};

const formatDate = (dateString: string | null): string => {
  if (!dateString) return '—';
  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
  }).format(new Date(dateString));
};

export default function WithdrawalsIndex() {
  const { withdrawals, counts, filters, flash } = usePage<PageProps>().props;

  const [search, setSearch] = useState(filters?.search || '');
  const [selectedStatus, setSelectedStatus] = useState(filters?.status || 'all');

  const isInitialMount = useRef(true);

  // Live debounced search
  useEffect(() => {
    if (isInitialMount.current) {
      isInitialMount.current = false;
      return;
    }

    const timer = setTimeout(() => {
      router.get(
        '/withdrawals',
        {
          status: selectedStatus === 'all' ? undefined : selectedStatus,
          search: search.trim() ? search.trim() : undefined,
        },
        { preserveState: true, replace: true }
      );
    }, 300);

    return () => clearTimeout(timer);
  }, [search]);

  const handleFilterChange = (status: string) => {
    setSelectedStatus(status);
    router.get(
      '/withdrawals',
      {
        status: status === 'all' ? undefined : status,
        search: search.trim() ? search.trim() : undefined,
      },
      { preserveState: true, replace: true }
    );
  };

  return (
    <AdminLayout>
      <Head title="Withdrawal Requests" />

      <div className="space-y-6">
        {/* Header */}
        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">Withdrawal Requests</h1>
            <p className="text-sm text-muted-foreground">
              Manage organizer payouts, review destination accounts, and process transfers.
            </p>
          </div>
        </div>

        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 p-4 text-emerald-400">
            <CheckCircle2 className="h-5 w-5 shrink-0" />
            <div className="text-sm font-medium">{flash.success}</div>
          </div>
        )}

        {/* Filters and Live Search */}
        <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <div className="flex flex-wrap gap-2">
            {[
              { key: 'all', label: 'All', count: counts?.all ?? 0 },
              { key: 'pending', label: 'Pending', count: counts?.pending ?? 0 },
              { key: 'completed', label: 'Completed', count: counts?.completed ?? 0 },
              { key: 'rejected', label: 'Rejected', count: counts?.rejected ?? 0 },
            ].map((tab) => {
              const isActive = selectedStatus === tab.key;
              return (
                <Button
                  key={tab.key}
                  variant={isActive ? 'default' : 'outline'}
                  size="sm"
                  onClick={() => handleFilterChange(tab.key)}
                  className="gap-2 font-medium"
                >
                  {tab.label}
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-bold transition-colors ${
                      isActive
                        ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900'
                        : 'bg-muted text-muted-foreground'
                    }`}
                  >
                    {tab.count}
                  </span>
                </Button>
              );
            })}
          </div>

          {/* Live Search Bar */}
          <div className="relative w-full max-w-sm">
            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              type="text"
              placeholder="Search by amount, name, organizer..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="pl-9 bg-background"
            />
          </div>
        </div>

        {/* Table */}
        <div className="rounded-2xl border border-border bg-card shadow-sm overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="border-b border-border/80 bg-muted/40 text-xs uppercase tracking-wider text-muted-foreground">
                <tr>
                  <th className="px-6 py-4">ID</th>
                  <th className="px-6 py-4">Organizer</th>
                  <th className="px-6 py-4">Amount</th>
                  <th className="px-6 py-4">Method &amp; Details</th>
                  <th className="px-6 py-4">Status</th>
                  <th className="px-6 py-4">Date</th>
                  <th className="px-6 py-4 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {withdrawals?.data && withdrawals.data.length > 0 ? (
                  withdrawals.data.map((item) => (
                    <tr
                      key={item.id}
                      onClick={() => router.get(`/withdrawals/${item.id}`)}
                      className="hover:bg-muted/40 transition-colors cursor-pointer group"
                    >
                      <td className="px-6 py-4 font-mono font-medium text-foreground">
                        #{item.id}
                      </td>
                      <td className="px-6 py-4">
                        <div className="font-semibold text-foreground group-hover:text-primary transition-colors">
                          {item.user?.name || item.user?.username || '—'}
                        </div>
                        <div className="text-xs text-muted-foreground">
                          {item.organization?.name || item.user?.email || '—'}
                        </div>
                      </td>
                      <td className="px-6 py-4 font-bold text-foreground">
                        ${Number(item.amount).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                        <span className="ml-1 text-xs text-muted-foreground font-normal uppercase">
                          {item.currency}
                        </span>
                      </td>
                      <td className="px-6 py-4">
                        <div className="flex items-center gap-1.5 font-medium">
                          {item.payout_method === 'Stripe' || item.payout_method === 'stripe' ? (
                            <>
                              <CreditCard className="h-4 w-4 text-indigo-400" />
                              <span>Stripe</span>
                            </>
                          ) : (
                            <>
                              <Building2 className="h-4 w-4 text-emerald-400" />
                              <span>Bank Transfer</span>
                            </>
                          )}
                        </div>
                        <div className="text-xs text-muted-foreground mt-0.5">
                          {item.payout_method === 'Stripe' || item.payout_method === 'stripe' ? (
                            item.payout_details?.stripe_email || '—'
                          ) : (
                            <>
                              {item.payout_details?.bank_name} •••• {item.payout_details?.account_number?.slice(-4)}
                            </>
                          )}
                        </div>
                      </td>
                      <td className="px-6 py-4">
                        {item.status === 'completed' && (
                          <Badge variant="default" className="bg-emerald-500/10 text-emerald-500 border-emerald-500/20">
                            Completed
                          </Badge>
                        )}
                        {item.status === 'pending' && (
                          <Badge variant="default" className="bg-amber-500/10 text-amber-500 border-amber-500/20">
                            Pending
                          </Badge>
                        )}
                        {item.status === 'rejected' && (
                          <Badge variant="destructive">
                            Rejected
                          </Badge>
                        )}
                      </td>
                      <td className="px-6 py-4 text-xs text-muted-foreground whitespace-nowrap">
                        {formatDate(item.created_at)}
                      </td>
                      <td className="px-6 py-4 text-right" onClick={(e) => e.stopPropagation()}>
                        <div className="flex items-center justify-end">
                          <Link href={`/withdrawals/${item.id}`}>
                            <Button size="sm" variant="outline" className="gap-1.5 h-8 px-3 hover:bg-primary/10 hover:text-primary">
                              <Eye className="h-3.5 w-3.5" />
                              Details
                            </Button>
                          </Link>
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={7} className="px-6 py-12 text-center text-muted-foreground">
                      <Coins className="mx-auto h-8 w-8 text-muted-foreground/50 mb-2" />
                      No withdrawal requests found.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          {/* Pagination */}
          {withdrawals?.links && withdrawals.links.length > 3 && (
            <div className="flex items-center justify-between border-t border-border px-6 py-4">
              <div className="text-xs text-muted-foreground">
                Showing page records
              </div>
              <div className="flex gap-1">
                {withdrawals.links.map((link, i) => (
                  <Button
                    key={i}
                    variant={link.active ? 'default' : 'outline'}
                    size="sm"
                    disabled={!link.url}
                    onClick={() => link.url && router.get(link.url)}
                    dangerouslySetInnerHTML={{ __html: link.label }}
                  />
                ))}
              </div>
            </div>
          )}
        </div>
      </div>
    </AdminLayout>
  );
}
