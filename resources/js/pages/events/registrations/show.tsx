import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, AlertTriangle, ArrowLeft, Calendar, CheckCircle2, Clock, CreditCard, FileText, MapPin, Tag, Ticket, Trash2 } from 'lucide-react';
import React, { useState } from 'react';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface User {
    id: number;
    username?: string;
    first_name: string | null;
    last_name: string | null;
    email: string;
    phone_number?: string | null;
    avatar_url?: string | null;
}

interface EventTicket {
    id: number;
    event_id: number;
    name: string;
    price: string;
    is_free: boolean;
    points_awarded?: number;
}

interface EventItem {
    id: number;
    title: string;
    slug: string;
    type?: string;
    start_date?: string | null;
    end_date?: string | null;
    location_name?: string | null;
    description?: string | null;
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

interface Props {
    registration: Registration;
}

interface PendingChange {
    type: 'status' | 'bib' | 'delete';
    title: string;
    description: string;
    oldValue?: string;
    newValue?: string;
    isDangerous?: boolean;
}

const STATUS_LABELS: Record<string, string> = {
    pending_payment: 'Pending Payment',
    registered: 'Registered',
    in_progress: 'In Progress',
    completed: 'Finished',
    finished: 'Finished',
    dns: 'Did Not Start',
    dnf: 'Did Not Finish',
    dsq: 'Disqualified (DSQ)',
};

const STATUS_STYLES: Record<string, string> = {
    registered: 'bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800',
    pending_payment: 'bg-amber-50 text-amber-700 border-amber-300 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-800',
    completed: 'bg-blue-50 text-blue-700 border-blue-300 dark:bg-blue-950/50 dark:text-blue-400 dark:border-blue-800',
    finished: 'bg-blue-50 text-blue-700 border-blue-300 dark:bg-blue-950/50 dark:text-blue-400 dark:border-blue-800',
    in_progress: 'bg-indigo-50 text-indigo-700 border-indigo-300 dark:bg-indigo-950/50 dark:text-indigo-400 dark:border-indigo-800',
    dns: 'bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800',
    dnf: 'bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800',
    dsq: 'bg-red-50 text-red-700 border-red-300 dark:bg-red-950/50 dark:text-red-400 dark:border-red-800',
};

const PAYMENT_STYLES: Record<string, string> = {
    paid: 'bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800',
    pending: 'bg-amber-50 text-amber-700 border-amber-300 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-800',
    unpaid: 'bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800',
};

export default function EventRegistrationShow({ registration }: Props) {
    const [bibNumber, setBibNumber] = useState(registration.bib_number || '');
    const [pendingChange, setPendingChange] = useState<PendingChange | null>(null);

    const attendeeData = registration.attendee_data || {};

    const fullName =
        attendeeData.full_name ||
        attendeeData.name ||
        `${attendeeData.first_name || ''} ${attendeeData.last_name || ''}`.trim() ||
        `${registration.user?.first_name || ''} ${registration.user?.last_name || ''}`.trim() ||
        registration.user?.username ||
        'Participant';

    const emailAddress =
        attendeeData.email ||
        attendeeData.email_address ||
        registration.user?.email ||
        '—';

    // Separate technical metadata from attendee custom form responses
    const internalKeys = [
        'payment_method',
        'payment_status',
        'subtotal',
        'discount_amount',
        'total',
        'checkout_token',
        'promo_code',
        'promo_code_id',
        'paid_at',
        'stripe_payment_id',
    ];

    // Priority ordering for common form fields
    const priorityOrder = [
        'first_name',
        'last_name',
        'full_name',
        'name',
        'email',
        'email_address',
        'phone',
        'phone_number',
        'mobile',
        'location',
        'country',
        'city',
        'address',
        'gender',
        'sex',
        'date_of_birth',
        'dob',
        'birth_date',
        'age',
    ];

    const sortedCustomResponses = Object.entries(attendeeData)
        .filter(([key]) => !internalKeys.includes(key))
        .sort(([keyA], [keyB]) => {
            const indexA = priorityOrder.indexOf(keyA.toLowerCase());
            const indexB = priorityOrder.indexOf(keyB.toLowerCase());

            if (indexA !== -1 && indexB !== -1) {
                return indexA - indexB;
            }

            if (indexA !== -1) {
                return -1;
            }

            if (indexB !== -1) {
                return 1;
            }

            return keyA.localeCompare(keyB);
        });

    // Payment & Pricing values
    const promoCode = attendeeData.promo_code || null;
    const discountAmount = attendeeData.discount_amount || '0.00';
    const subtotal = attendeeData.subtotal || registration.ticket?.price || '0.00';
    const finalTotal =
        attendeeData.total ||
        (Number(discountAmount) > 0
            ? Math.max(0, Number(subtotal) - Number(discountAmount)).toFixed(2)
            : subtotal);
    const paymentMethod =
        attendeeData.payment_method ||
        (registration.ticket?.is_free || Number(subtotal) === 0 ? 'free' : 'stripe');
    const paymentTime = attendeeData.paid_at || null;

    const isPaid =
        registration.race_status === 'registered' ||
        registration.race_status === 'completed' ||
        registration.race_status === 'in_progress' ||
        attendeeData.payment_status === 'paid' ||
        registration.ticket?.is_free;

    const paymentStatus = isPaid
        ? 'paid'
        : (attendeeData.payment_status ||
          (registration.race_status === 'pending_payment' ? 'pending' : 'unpaid'));

    const dateFormatted = new Date(registration.created_at).toISOString().slice(0, 10).replace(/-/g, '');
    const referenceCode = attendeeData.checkout_token || `REG-${dateFormatted}-${String(registration.id).padStart(4, '0')}`;

    // Status Change Handler
    const handleInitiateStatusChange = (newStatus: string) => {
        if (newStatus === registration.race_status) {
            return;
        }

        const isDangerous = ['dns', 'dnf', 'dsq', 'pending_payment'].includes(newStatus);
        setPendingChange({
            type: 'status',
            oldValue: registration.race_status,
            newValue: newStatus,
            title: 'Change Registration Status?',
            description: `Are you sure you want to change registration #${referenceCode} status from "${registration.race_status.toUpperCase()}" to "${newStatus.toUpperCase()}"?`,
            isDangerous,
        });
    };

    // Bib Change Handler
    const handleInitiateBibChange = (e: React.FormEvent) => {
        e.preventDefault();
        const trimmed = bibNumber.trim();
        const current = (registration.bib_number || '').trim();

        if (trimmed === current) {
            return;
        }

        setPendingChange({
            type: 'bib',
            oldValue: current || 'Unassigned',
            newValue: trimmed || 'Unassigned',
            title: 'Update Race Bib Number?',
            description: trimmed
                ? `Are you sure you want to assign bib number "${trimmed}" to ${fullName}?`
                : `Are you sure you want to remove the bib number for ${fullName}?`,
            isDangerous: false,
        });
    };

    // Delete Handler
    const handleInitiateDelete = () => {
        setPendingChange({
            type: 'delete',
            title: 'Delete Registration?',
            description: `Are you sure you want to permanently delete registration #${referenceCode} for "${fullName}"? This action cannot be undone.`,
            isDangerous: true,
        });
    };

    // Confirm Action
    const handleConfirmChange = () => {
        if (!pendingChange) {
            return;
        }

        if (pendingChange.type === 'status' && pendingChange.newValue) {
            router.patch(
                `/events/registrations/${registration.id}/status`,
                { race_status: pendingChange.newValue },
                {
                    preserveScroll: true,
                    onFinish: () => setPendingChange(null),
                }
            );
        } else if (pendingChange.type === 'bib') {
            router.patch(
                `/events/registrations/${registration.id}/bib`,
                { bib_number: bibNumber.trim() || null },
                {
                    preserveScroll: true,
                    onFinish: () => setPendingChange(null),
                }
            );
        } else if (pendingChange.type === 'delete') {
            router.delete(`/events/registrations/${registration.id}`, {
                onSuccess: () => router.visit('/events/registrations'),
                onFinish: () => setPendingChange(null),
            });
        }
    };

    const getStatusBadge = (st: Registration['race_status']) => (
        <Badge className={`border px-2.5 py-1 text-xs font-semibold ${STATUS_STYLES[st] ?? 'bg-slate-50 text-slate-600 border-slate-200'}`}>
            {STATUS_LABELS[st] ?? st}
        </Badge>
    );

    const getPaymentBadge = (st: string) => (
        <Badge className={`flex items-center border px-2.5 py-1 text-xs font-semibold uppercase ${PAYMENT_STYLES[st] ?? PAYMENT_STYLES.unpaid}`}>
            {st === 'paid' && <CheckCircle2 className="mr-1 h-3.5 w-3.5" />}
            {st}
        </Badge>
    );

    return (
        <AdminLayout>
            <Head title={`Registration #${referenceCode} - ${fullName}`} />

            <div className="space-y-6 p-4 sm:p-6 lg:p-8">
                {/* Back Link & Header */}
                <div className="flex flex-col gap-4 border-b border-slate-200 pb-5 dark:border-slate-800 md:flex-row md:items-center md:justify-between">
                    <div className="flex items-start gap-4">
                        <Button size="icon" variant="outline" className="mt-1 shrink-0" asChild>
                            <Link href="/events/registrations">
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100 font-mono">
                                    Registration #{referenceCode}
                                </h1>
                                {getStatusBadge(registration.race_status)}
                                {getPaymentBadge(paymentStatus)}
                                {registration.bib_number && (
                                    <span className="font-mono text-xs font-bold px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700">
                                        Bib #{registration.bib_number}
                                    </span>
                                )}
                            </div>
                            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500 dark:text-slate-400">
                                <span className="flex items-center gap-1.5">
                                    <Calendar className="h-4 w-4" />
                                    {registration.registered_at && (
                                        <span>Registered on {new Date(registration.registered_at).toLocaleString()}</span>
                                    )}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Main 2-Column Grid */}
                <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    {/* Left Column (xl:col-span-2) */}
                    <div className="space-y-6 xl:col-span-2">
                        {/* Participant Details & Form Responses Card */}
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            {/* Card Header with User Profile Details */}
                            <div className="border-b border-slate-200 bg-slate-50/60 p-5 dark:border-slate-800 dark:bg-slate-800/40">
                                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                    {registration.user ? (
                                        <Link
                                            href={`/users/${registration.user.username || registration.user.id}`}
                                            className="group flex items-center gap-4 transition-opacity hover:opacity-90 w-fit"
                                        >
                                            {registration.user.avatar_url ? (
                                                <img
                                                    src={registration.user.avatar_url}
                                                    alt={fullName}
                                                    className="h-12 w-12 shrink-0 rounded-full object-cover border border-slate-200 dark:border-slate-700 group-hover:border-indigo-500 transition-colors"
                                                />
                                            ) : (
                                                <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-400 font-bold text-lg border border-indigo-200 dark:border-indigo-800 group-hover:border-indigo-500 transition-colors">
                                                    {fullName.charAt(0).toUpperCase()}
                                                </div>
                                            )}
                                            <div>
                                                <h3 className="text-base font-bold text-slate-900 group-hover:text-indigo-600 dark:text-slate-100 dark:group-hover:text-indigo-400 transition-colors">
                                                    {fullName}
                                                </h3>
                                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                                    {emailAddress}
                                                </p>
                                            </div>
                                        </Link>
                                    ) : (
                                        <div className="flex items-center gap-4">
                                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 font-bold text-lg">
                                                {fullName.charAt(0).toUpperCase()}
                                            </div>
                                            <div>
                                                <h3 className="text-base font-bold text-slate-900 dark:text-slate-100">
                                                    {fullName}
                                                </h3>
                                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                                    {emailAddress}
                                                </p>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* Card Body - Attendee Submitted Answers Form */}
                            <div className="p-6">
                                <div className="mb-4 flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                    <FileText className="h-4 w-4 text-indigo-500" />
                                    <h4 className="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Attendee Registration Information
                                    </h4>
                                </div>

                                {sortedCustomResponses.length > 0 ? (
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {sortedCustomResponses.map(([key, value]) => {
                                            const label = key
                                                .replace(/_/g, ' ')
                                                .replace(/\b\w/g, (c) => c.toUpperCase());
                                            const displayValue =
                                                typeof value === 'object'
                                                    ? JSON.stringify(value)
                                                    : String(value || '—');

                                            return (
                                                <div key={key}>
                                                    <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">
                                                        {label}
                                                    </label>
                                                    <div className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-medium text-slate-900 dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-100">
                                                        {displayValue}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">
                                                Full Name
                                            </label>
                                            <div className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-medium text-slate-900 dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-100">
                                                {fullName}
                                            </div>
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">
                                                Email Address
                                            </label>
                                            <div className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-medium text-slate-900 dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-100">
                                                {emailAddress}
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Event Details Card */}
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="border-b border-slate-200 bg-slate-50/60 p-5 dark:border-slate-800 dark:bg-slate-800/40 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <Calendar className="h-5 w-5 text-indigo-500" />
                                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                                        Event Information
                                    </h3>
                                </div>
                                {registration.event && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={`/events/${registration.event.id}`}>
                                            View Event Page
                                        </Link>
                                    </Button>
                                )}
                            </div>

                            <div className="p-6">
                                {registration.event ? (
                                    <div className="space-y-3">
                                        <div className="flex items-center gap-2">
                                            <h4 className="text-lg font-bold text-slate-900 dark:text-slate-100">
                                                {registration.event.title}
                                            </h4>
                                            <Badge variant="outline" className="uppercase text-[10px]">
                                                {registration.event.type || 'Physical'} Event
                                            </Badge>
                                        </div>

                                        {registration.event.location_name && (
                                            <div className="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                                <MapPin className="h-4 w-4 text-slate-400 shrink-0" />
                                                <span>{registration.event.location_name}</span>
                                            </div>
                                        )}

                                        {registration.event.start_date && (
                                            <div className="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                                <Clock className="h-4 w-4 text-slate-400 shrink-0" />
                                                <span>
                                                    Start: {new Date(registration.event.start_date).toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                ) : (
                                    <p className="text-sm text-slate-400 italic">No associated event found.</p>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Right Column (xl:col-span-1) - Action & Management Sidebars */}
                    <div className="space-y-6 xl:col-span-1">
                        {/* Registration Status Controls Card */}
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 space-y-4">
                            <div className="flex items-center justify-between">
                                <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                                    Registration Controls
                                </h3>
                                {getStatusBadge(registration.race_status)}
                            </div>

                            <div className="space-y-2 pt-1">
                                <Label htmlFor="status-select" className="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Update Status
                                </Label>
                                <select
                                    id="status-select"
                                    value={pendingChange?.type === 'status' ? pendingChange.newValue : registration.race_status}
                                    onChange={(e) => handleInitiateStatusChange(e.target.value)}
                                    className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                                >
                                    <option value="pending_payment">Pending Payment</option>
                                    <option value="registered">Registered</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="finished">Finished</option>
                                    <option value="completed">Completed</option>
                                    <option value="dns">Did Not Start (DNS)</option>
                                    <option value="dnf">Did Not Finish (DNF)</option>
                                    <option value="dsq">Disqualified (DSQ)</option>
                                </select>
                            </div>

                            {/* Bib Assignment */}
                            <form onSubmit={handleInitiateBibChange} className="space-y-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                                <Label htmlFor="bib-input" className="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Race Bib Number
                                </Label>
                                <div className="flex gap-2">
                                    <Input
                                        id="bib-input"
                                        placeholder="Enter Bib Number"
                                        value={bibNumber}
                                        onChange={(e) => setBibNumber(e.target.value)}
                                        className="font-mono"
                                    />
                                    <Button
                                        type="submit"
                                        disabled={bibNumber.trim() === (registration.bib_number || '').trim()}
                                        size="sm"
                                        className="shrink-0"
                                    >
                                        Save
                                    </Button>
                                </div>
                            </form>
                        </div>

                        {/* Payment Info Card */}
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 space-y-4">
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <CreditCard className="h-5 w-5 text-emerald-600 dark:text-emerald-400" />
                                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                                        Payment Info
                                    </h3>
                                </div>
                                {getPaymentBadge(paymentStatus)}
                            </div>

                            <div className="space-y-3 text-sm divide-y divide-slate-100 dark:divide-slate-800">
                                <div className="flex justify-between pt-1">
                                    <span className="text-slate-500">Invoice / Ref #</span>
                                    <span className="font-mono text-xs font-semibold text-slate-900 dark:text-slate-100">
                                        {referenceCode}
                                    </span>
                                </div>

                                <div className="flex justify-between pt-3">
                                    <span className="text-slate-500">Method</span>
                                    <span className="font-semibold capitalize text-slate-900 dark:text-slate-100">
                                        {paymentMethod === 'free' ? 'Free Admission' : paymentMethod}
                                    </span>
                                </div>

                                {paymentTime && (
                                    <div className="flex justify-between pt-3">
                                        <span className="text-slate-500">Payment Time</span>
                                        <span className="font-mono text-xs text-slate-700 dark:text-slate-300">
                                            {new Date(paymentTime).toLocaleString()}
                                        </span>
                                    </div>
                                )}

                                {promoCode && (
                                    <div className="flex justify-between items-center pt-3">
                                        <span className="text-slate-500">Promo Code</span>
                                        <Badge className="bg-purple-100 text-purple-700 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 font-mono">
                                            <Tag className="mr-1 h-3 w-3" />
                                            {promoCode}
                                        </Badge>
                                    </div>
                                )}

                                <div className="flex justify-between pt-3">
                                    <span className="text-slate-500">Ticket Base Price</span>
                                    <span className="text-slate-900 dark:text-slate-100 font-medium">
                                        ${Number(subtotal).toFixed(2)}
                                    </span>
                                </div>

                                {Number(discountAmount) > 0 && (
                                    <div className="flex justify-between pt-3 text-emerald-600 dark:text-emerald-400 font-medium">
                                        <span>Discount</span>
                                        <span>-${Number(discountAmount).toFixed(2)}</span>
                                    </div>
                                )}

                                <div className="flex justify-between pt-3 font-bold text-base text-slate-900 dark:text-slate-100">
                                    <span>Total Amount</span>
                                    <span className="text-indigo-600 dark:text-indigo-400">
                                        {Number(finalTotal) <= 0 ? 'Free' : `$${Number(finalTotal).toFixed(2)}`}
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Ticket Summary Card */}
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 space-y-4">
                            <div className="flex items-center gap-2">
                                <Ticket className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                                <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                                    Ticket Details
                                </h3>
                            </div>

                            <div className="space-y-2.5 divide-y divide-slate-100 dark:divide-slate-800 text-sm">
                                <div className="flex justify-between pt-1">
                                    <span className="text-slate-500">Ticket Tier</span>
                                    <span className="font-medium text-slate-900 dark:text-slate-100">
                                        {registration.ticket?.name || 'General Admission'}
                                    </span>
                                </div>
                                <div className="flex justify-between pt-2.5">
                                    <span className="text-slate-500">Price</span>
                                    <span className="font-semibold text-slate-900 dark:text-slate-100">
                                        {registration.ticket?.is_free || Number(registration.ticket?.price) === 0
                                            ? 'Free'
                                            : `$${registration.ticket?.price}`}
                                    </span>
                                </div>
                                {registration.ticket?.points_awarded !== undefined && (
                                    <div className="flex justify-between pt-2.5">
                                        <span className="text-slate-500">Completion Points</span>
                                        <span className="font-semibold text-amber-600 dark:text-amber-400">
                                            +{registration.ticket.points_awarded} pts
                                        </span>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Danger Zone Card */}
                        <div className="rounded-xl border border-rose-200 bg-rose-50/50 p-6 dark:border-rose-900/50 dark:bg-rose-950/20 space-y-3">
                            <div className="flex items-center gap-2 text-rose-600 dark:text-rose-400">
                                <AlertTriangle className="h-5 w-5" />
                                <h3 className="font-semibold text-sm">Danger Zone</h3>
                            </div>
                            <p className="text-xs text-rose-600/80 dark:text-rose-400/80">
                                Permanently delete this registration and all associated participant records.
                            </p>
                            <Button
                                variant="destructive"
                                onClick={handleInitiateDelete}
                                className="w-full bg-rose-600 hover:bg-rose-700 text-white font-semibold"
                            >
                                <Trash2 className="mr-2 h-4 w-4" />
                                Delete Registration
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Confirmation Modal */}
                <AlertDialog open={!!pendingChange} onOpenChange={(open) => {
                    if (!open) {
                        setPendingChange(null);
                    }
                }}>
                    <AlertDialogContent className="max-w-md border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900 shadow-xl">
                        <AlertDialogHeader>
                            <AlertDialogTitle className="flex items-center gap-2.5 text-lg font-bold text-slate-900 dark:text-slate-100">
                                <AlertCircle className={`h-5 w-5 shrink-0 ${pendingChange?.isDangerous ? 'text-rose-500' : 'text-indigo-500 dark:text-indigo-400'}`} />
                                {pendingChange?.title}
                            </AlertDialogTitle>
                            <AlertDialogDescription className="text-sm leading-relaxed text-slate-600 dark:text-slate-300 mt-2">
                                {pendingChange?.description}
                            </AlertDialogDescription>
                            {pendingChange?.isDangerous && (
                                <div className="mt-3 rounded-lg border border-rose-200 bg-rose-50/80 p-3 text-xs text-rose-800 dark:border-rose-900/40 dark:bg-rose-950/30 dark:text-rose-300">
                                    Warning: This action may affect event participation, timing tracking, and attendee records.
                                </div>
                            )}
                        </AlertDialogHeader>
                        <AlertDialogFooter className="mt-5 flex gap-2 sm:justify-end">
                            <AlertDialogCancel
                                onClick={() => {
                                    setPendingChange(null);
                                    setBibNumber(registration.bib_number || '');
                                }}
                                className="border-slate-300 bg-transparent text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Cancel
                            </AlertDialogCancel>
                            <AlertDialogAction
                                onClick={handleConfirmChange}
                                className={
                                    pendingChange?.isDangerous
                                        ? 'bg-rose-600 text-white hover:bg-rose-700 dark:bg-rose-600 dark:hover:bg-rose-700 shadow-sm font-semibold'
                                        : 'bg-indigo-600 text-white hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-700 shadow-sm font-semibold'
                                }
                            >
                                Confirm Update
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </div>
        </AdminLayout>
    );
}