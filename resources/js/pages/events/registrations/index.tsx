import { Head, Link, router } from '@inertiajs/react';
import { Eye, Search } from 'lucide-react';
import React, { useState, useEffect, useRef } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';

interface User {
    id: number;
    username?: string;
    first_name: string | null;
    last_name: string | null;
    email: string;
    avatar_url?: string | null;
}

interface EventTicket {
    id: number;
    event_id: number;
    name: string;
    price: string;
    is_free: boolean;
}

interface EventItem {
    id: number;
    title: string;
    slug: string;
    type?: string;
    start_date?: string | null;
    end_date?: string | null;
    location_name?: string | null;
}

interface Registration {
    id: number;
    event_id: number;
    user_id: number;
    event_ticket_id: number | null;
    bib_number: string | null;
    race_status: 'pending_payment' | 'registered' | 'in_progress' | 'completed' | 'finished' | 'dns' | 'dnf' | 'dsq';
    recorded_time: string | null;
    attendee_data: Record<string, any> | null;
    registered_at: string | null;
    created_at: string;
    user?: User;
    event?: EventItem;
    ticket?: EventTicket;
}

interface PaginatedData<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    registrations: PaginatedData<Registration>;
    events: { id: number; title: string; slug: string }[];
    filters: {
        search?: string;
        event_id?: string | number;
        status?: string;
    };
}

export default function EventRegistrationsIndex({ registrations, events, filters }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [eventId, setEventId] = useState(filters.event_id ? String(filters.event_id) : '');
    const [status, setStatus] = useState(filters.status || '');

    const isFirstRender = useRef(true);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;

            return;
        }

        const timer = setTimeout(() => {
            router.get(
                '/events/registrations',
                { search, event_id: eventId, status },
                { preserveState: true, replace: true, preserveScroll: true }
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [search, eventId, status]);

    // const handleDelete = (id: number) => {
    //     if (!confirm('Are you sure you want to remove this registration?')) return;

    //     router.delete(`/events/registrations/${id}`, {
    //         preserveScroll: true,
    //     });
    // };

    const getStatusBadge = (st: Registration['race_status'] | string) => {
        switch (st) {
            case 'registered':
                return (
                    <Badge className="bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-950/50 dark:text-emerald-400">
                        Registered
                    </Badge>
                );
            case 'pending_payment':
                return (
                    <Badge className="bg-amber-50 text-amber-700 border-amber-300 dark:bg-amber-950/50 dark:text-amber-400">
                        Pending Payment
                    </Badge>
                );
            case 'completed':
            case 'finished':
                return (
                    <Badge className="bg-blue-50 text-blue-700 border-blue-300 dark:bg-blue-950/50 dark:text-blue-400">
                        Finished
                    </Badge>
                );
            case 'in_progress':
                return (
                    <Badge className="bg-indigo-50 text-indigo-700 border-indigo-300 dark:bg-indigo-950/50 dark:text-indigo-400">
                        In Progress
                    </Badge>
                );
            case 'dns':
                return (
                    <Badge variant="destructive" className="bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-950/50 dark:text-rose-400">
                        Did Not Start
                    </Badge>
                );
            case 'dnf':
                return (
                    <Badge variant="destructive" className="bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-950/50 dark:text-rose-400">
                        Did Not Finish
                    </Badge>
                );
            case 'dsq':
                return (
                    <Badge variant="destructive" className="bg-red-50 text-red-700 border-red-300 dark:bg-red-950/50 dark:text-red-400">
                        Disqualified
                    </Badge>
                );
            default:
                return (
                    <Badge variant="outline" className="capitalize">
                        {st ? String(st).replace(/_/g, ' ') : '—'}
                    </Badge>
                );
        }
    };

    return (
        <AdminLayout>
            <Head title="Event Registrations" />

            <div className="space-y-6 p-4 sm:p-6 lg:p-8">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                                Event Registrations
                            </h1>
                            <Badge variant="secondary" className="font-mono">
                                {registrations.total} Total
                            </Badge>
                        </div>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Track participant registrations, ticket purchases, payment statuses, and attendee answers.
                        </p>
                    </div>
                </div>

                {/* Filters */}
                <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col flex-wrap items-center gap-3 sm:flex-row">
                        <div className="relative w-full min-w-[240px] flex-1 sm:w-auto">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                placeholder="Search by name, email, bib, or event..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="w-full pl-9"
                            />
                        </div>
                        <select
                            value={eventId}
                            onChange={(e) => setEventId(e.target.value)}
                            aria-label="Filter by Event"
                            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                        >
                            <option value="">All Events</option>
                            {events.map((ev) => (
                                <option key={ev.id} value={ev.id}>
                                    {ev.title}
                                </option>
                            ))}
                        </select>
                        <select
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                            aria-label="Filter by Status"
                            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                        >
                            <option value="">All Statuses</option>
                            <option value="registered">Registered</option>
                            <option value="pending_payment">Pending Payment</option>
                            <option value="in_progress">In Progress</option>
                            <option value="finished">Finished</option>
                            <option value="completed">Completed</option>
                            <option value="dns">Did Not Start (DNS)</option>
                            <option value="dnf">Did Not Finish (DNF)</option>
                            <option value="dsq">Disqualified (DSQ)</option>
                        </select>
                    </div>
                </div>

                {/* Table */}
                <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full min-w-max text-left text-sm whitespace-nowrap">
                        <thead className="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                            <tr>
                                <th className="px-6 py-4 font-semibold">Participant</th>
                                <th className="px-6 py-4 font-semibold">Event</th>
                                <th className="px-6 py-4 font-semibold">Ticket</th>
                                <th className="px-6 py-4 font-semibold">Bib Number</th>
                                <th className="px-6 py-4 font-semibold">Status</th>
                                <th className="px-6 py-4 font-semibold">Registered At</th>
                                <th className="px-6 py-4 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                            {registrations.data.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-6 py-12 text-center text-slate-500">
                                        No event registrations found.
                                    </td>
                                </tr>
                            ) : (
                                registrations.data.map((reg) => {
                                    const fullName = reg.user
                                        ? `${reg.user.first_name || ''} ${reg.user.last_name || ''}`.trim() || reg.user.username || 'User'
                                        : 'Guest';

                                    return (
                                        <tr key={reg.id} className="transition-colors hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                                            <td className="px-6 py-4">
                                                <div className="flex items-center gap-3">
                                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-400 font-semibold text-sm">
                                                        {fullName.charAt(0).toUpperCase()}
                                                    </div>
                                                    <div className="flex flex-col">
                                                        <span className="font-medium text-slate-900 dark:text-slate-100">
                                                            {fullName}
                                                        </span>
                                                        <span className="text-xs text-slate-500">
                                                            {reg.user?.email || '—'}
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-6 py-4">
                                                {reg.event ? (
                                                    <div className="flex flex-col">
                                                        <Link
                                                            href={`/events/${reg.event.id}`}
                                                            className="font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                                        >
                                                            {reg.event.title}
                                                        </Link>
                                                        <span className="text-xs capitalize text-slate-500">
                                                            {reg.event.type || 'physical'} event
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <span className="text-slate-400 italic">Unknown Event</span>
                                                )}
                                            </td>
                                            <td className="px-6 py-4">
                                                {reg.ticket ? (
                                                    <div className="flex items-center gap-2">
                                                        <Badge variant="outline" className="font-medium">
                                                            {reg.ticket.name}
                                                        </Badge>
                                                        <span className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                                            {reg.ticket.is_free || Number(reg.ticket.price) === 0
                                                                ? 'Free'
                                                                : `$${reg.ticket.price}`}
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <Badge variant="secondary">General Admission</Badge>
                                                )}
                                            </td>
                                            <td className="px-6 py-4">
                                                {reg.bib_number ? (
                                                    <span className="font-mono text-xs font-bold px-2.5 py-1 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700">
                                                        {reg.bib_number}
                                                    </span>
                                                ) : (
                                                    <span className="text-xs text-slate-400 italic">Unassigned</span>
                                                )}
                                            </td>
                                            <td className="px-6 py-4">
                                                {getStatusBadge(reg.race_status)}
                                            </td>
                                            <td className="px-6 py-4 text-xs text-slate-500 dark:text-slate-400">
                                                {reg.registered_at
                                                    ? new Date(reg.registered_at).toLocaleString()
                                                    : new Date(reg.created_at).toLocaleString()}
                                            </td>
                                            <td className="px-6 py-4 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        asChild
                                                        className="hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-400"
                                                        title="View Registration Show Page"
                                                    >
                                                        <Link href={`/events/registrations/${reg.id}`}>
                                                            <Eye className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    {/* <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() => handleDelete(reg.id)}
                                                        className="text-rose-500 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950/50"
                                                        title="Delete Registration"
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </Button> */}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>

                    {/* Pagination */}
                    {registrations.links && registrations.links.length > 3 && (
                        <div className="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-800/30">
                            <div className="flex flex-wrap gap-1">
                                {registrations.links.map((link, idx) => (
                                    <Link
                                        key={idx}
                                        href={link.url || '#'}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        className={`rounded-md px-3 py-2 text-sm font-medium transition-colors ${
                                            link.active
                                                ? 'bg-indigo-600 text-white shadow-sm'
                                                : 'text-slate-600 hover:bg-slate-200 dark:text-slate-400 dark:hover:bg-slate-700'
                                        } ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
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
