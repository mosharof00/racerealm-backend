import { Deferred, Head, router, usePage, Link } from '@inertiajs/react';
import { Ticket, Search, X, Check, PenSquare } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

type EventTicket = {
  id: number;
  event_id: number;
  name: string;
  price: string;
  is_free: boolean;
  points_awarded: number;
};

type EventModel = {
  id: number;
  title: string;
  slug: string;
  status: string;
  visibility: string;
  start_date: string | null;
  created_at: string;
  tickets?: EventTicket[];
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
  events?: PaginatedResponse<EventModel>;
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
  }).format(new Date(dateString));
};

export default function EventsIndex() {
  const { events, flash } = usePage<PageProps>().props;
  const [dismissedSuccess, setDismissedSuccess] = useState<string | null>(null);
  const showSuccess = Boolean(flash?.success) && flash?.success !== dismissedSuccess;

  return (
    <AdminLayout title="Events">
      <Head title="Event Management" />

      <div className="space-y-8">
        {/* Header */}
        <section className="relative overflow-hidden rounded-2xl border bg-white dark:bg-slate-900 p-6 shadow-sm">
          <div className="absolute -right-24 -top-24 h-48 w-48 rounded-full bg-indigo-200/60 blur-3xl" />
          <div className="absolute -left-24 -bottom-24 h-48 w-48 rounded-full bg-blue-200/70 blur-3xl" />
          <div className="relative flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div className="space-y-2">
              <p className="text-xs font-semibold uppercase tracking-[0.3em] text-slate-500 dark:text-slate-400">
                Administration
              </p>
              <h1 className="text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">
                Event Management
              </h1>
              <p className="max-w-2xl text-sm text-slate-600 dark:text-slate-300">
                View all events and manage points awarded per ticket.
              </p>
            </div>
          </div>
        </section>

        {/* Flash Message */}
        {flash?.success && showSuccess ? (
          <div className="flex items-start justify-between gap-3 rounded-md border border-emerald-200 dark:border-emerald-500/20 bg-emerald-50 dark:bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-400">
            <span>{flash.success}</span>
            <button type="button" onClick={() => setDismissedSuccess(flash.success ?? null)} className="rounded p-1 text-emerald-700 dark:text-emerald-400/80 transition hover:text-emerald-900" aria-label="Dismiss">
              <X className="h-4 w-4" />
            </button>
          </div>
        ) : null}

        {/* Table */}
        <Deferred
          data="events"
          fallback={
            <div className="space-y-2">
              <div className="h-16 animate-pulse rounded-md bg-gray-200 dark:bg-zinc-800" />
              <div className="h-16 animate-pulse rounded-md bg-gray-200 dark:bg-zinc-800" />
              <div className="h-16 animate-pulse rounded-md bg-gray-200 dark:bg-zinc-800" />
            </div>
          }
        >
          {() => (
            <div className="overflow-hidden rounded-2xl border bg-white dark:bg-slate-900 shadow-sm">
              <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                  <thead className="border-b bg-slate-50 dark:bg-slate-800/50 text-xs uppercase tracking-[0.2em] text-slate-500 dark:text-slate-400">
                    <tr>
                      <th className="px-4 py-4 text-left">Event</th>
                      <th className="px-4 py-4 text-left">Date</th>
                      <th className="px-4 py-4 text-left">Status</th>
                      <th className="px-4 py-4 text-left">Tickets</th>
                      <th className="px-4 py-4 text-left">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {events?.data.length ? (
                      events.data.map((event) => (
                        <tr key={event.id} className="border-b last:border-b-0 align-top hover:bg-slate-50 dark:hover:bg-slate-800/25 dark:bg-slate-800/50 transition-colors">
                          <td className="px-4 py-4">
                            <div className="font-semibold text-slate-900 dark:text-white">{event.title}</div>
                            <div className="text-xs text-slate-500 dark:text-slate-400">{event.slug}</div>
                          </td>
                          <td className="px-4 py-4 text-slate-600 dark:text-slate-300">
                            {formatDate(event.start_date)}
                          </td>
                          <td className="px-4 py-4">
                            <Badge variant="outline">
                              {event.status || 'unknown'}
                            </Badge>
                          </td>
                          <td className="px-4 py-4">
                            {event.tickets && event.tickets.length > 0 ? (
                              <div className="space-y-1">
                                {event.tickets.map(ticket => (
                                  <div key={ticket.id} className="text-sm">
                                    <span className="font-medium text-slate-700 dark:text-slate-300">{ticket.name}</span>
                                    <span className="ml-2 text-xs text-slate-500 dark:text-slate-400 font-mono inline-flex items-center gap-1">
                                      <Ticket className="w-3 h-3" />
                                      {ticket.points_awarded} pts
                                    </span>
                                  </div>
                                ))}
                              </div>
                            ) : (
                              <span className="text-xs text-slate-400 italic">No tickets</span>
                            )}
                          </td>
                          <td className="px-4 py-4">
                            <Button asChild variant="outline" size="sm">
                              <Link href={`/events/${event.id}`}>View Details</Link>
                            </Button>
                          </td>
                        </tr>
                      ))
                    ) : (
                      <tr>
                        <td className="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400" colSpan={5}>
                          No events found.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </Deferred>
      </div>

    </AdminLayout>
  );
}
