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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Calendar,
    Check,
    Copy,
    CreditCard,
    ExternalLink,
    FileText,
    MapPin,
    Package,
    Truck,
    User as UserIcon,
} from 'lucide-react';
import React, { useState } from 'react';

interface User {
    id: number;
    first_name: string | null;
    last_name: string | null;
    email: string;
}

interface OrderItem {
    id: number;
    name_snapshot: string;
    sku_snapshot: string | null;
    unit_price: string;
    points_price: number;
    quantity: number;
    line_total: string;
}

interface Order {
    id: number;
    uid: string;
    status: 'pending' | 'processing' | 'shipped' | 'delivered' | 'cancelled' | 'refunded';
    payment_status?: string;
    payment_method: string;
    subtotal: string;
    discount_amount: string;
    tax_amount: string;
    shipping_amount: string;
    total: string;
    points_used: number;
    checkout_token?: string | null;
    transaction_id?: string | null;
    shipping_address?: Record<string, string> | null;
    billing_address?: Record<string, string> | null;
    note?: string | null;
    placed_at?: string | null;
    created_at: string;
    user?: User;
    items?: OrderItem[];
}

interface Props {
    order: Order;
}

interface PendingStatusChange {
    type: 'order_status' | 'payment_status';
    oldValue: string;
    newValue: string;
    title: string;
    description: string;
    isDangerous?: boolean;
}

export default function ShowOrder({ order }: Props) {
    const [pendingChange, setPendingChange] = useState<PendingStatusChange | null>(null);
    const [copiedField, setCopiedField] = useState<string | null>(null);

    const extractTokenFromNote = (note: string | null | undefined, pattern: RegExp): string | null => {
        if (!note) {
            return null;
        }

        const match = note.match(pattern);

        return match ? match[1] : null;
    };

    const stripeTransactionId = order.transaction_id || extractTokenFromNote(order.note, /\[Stripe:\s*([^\]]+)\]/i);
    const stripeCheckoutToken = order.checkout_token || extractTokenFromNote(order.note, /\[Token:\s*([^\]]+)\]/i);
    const cleanNote = order.note ? order.note.replace(/\[(Token|Stripe):[^\]]+\]/gi, '').trim() : '';

    const isStripePayment = order.payment_method === 'stripe' || Boolean(stripeTransactionId) || Boolean(stripeCheckoutToken);

    const getStripeDashboardUrl = (txnId?: string | null) => {
        if (!txnId) {
            return 'https://dashboard.stripe.com/payments';
        }

        if (txnId.startsWith('cs_')) {
            return `https://dashboard.stripe.com/checkout/sessions/${txnId}`;
        }

        return `https://dashboard.stripe.com/payments/${txnId}`;
    };

    const stripeDashboardUrl = getStripeDashboardUrl(stripeTransactionId);

    const handleCopy = (text: string, field: string) => {
        navigator.clipboard.writeText(text);
        setCopiedField(field);
        setTimeout(() => setCopiedField(null), 2000);
    };

    const handleInitiateStatusChange = (newStatus: string) => {
        if (newStatus === order.status) {
            return;
        }

        const isDangerous = ['cancelled', 'refunded'].includes(newStatus);
        setPendingChange({
            type: 'order_status',
            oldValue: order.status,
            newValue: newStatus,
            title: 'Change Order Status?',
            description: `Are you sure you want to change order #${order.uid} status from "${order.status.toUpperCase()}" to "${newStatus.toUpperCase()}"?`,
            isDangerous,
        });
    };

    const handleInitiatePaymentStatusChange = (newPaymentStatus: string) => {
        const current = order.payment_status || 'unpaid';

        if (newPaymentStatus === current) {
            return;
        }

        const isDangerous = ['failed', 'refunded'].includes(newPaymentStatus);
        setPendingChange({
            type: 'payment_status',
            oldValue: current,
            newValue: newPaymentStatus,
            title: 'Change Payment Status?',
            description: `Are you sure you want to change payment status from "${current.toUpperCase()}" to "${newPaymentStatus.toUpperCase()}"?`,
            isDangerous,
        });
    };

    const handleConfirmChange = () => {
        if (!pendingChange) {
            return;
        }

        if (pendingChange.type === 'order_status') {
            router.patch(
                `/ecommerce/orders/${order.id}/status`,
                { status: pendingChange.newValue },
                {
                    preserveScroll: true,
                    onFinish: () => setPendingChange(null),
                }
            );
        } else {
            router.patch(
                `/ecommerce/orders/${order.id}/payment-status`,
                { payment_status: pendingChange.newValue },
                {
                    preserveScroll: true,
                    onFinish: () => setPendingChange(null),
                }
            );
        }
    };

    const getStatusBadgeVariant = (status: string) => {
        switch (status) {
            case 'pending':
                return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-800';
            case 'processing':
                return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/50 dark:text-blue-400 dark:border-blue-800';
            case 'shipped':
            case 'delivered':
                return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800';
            case 'cancelled':
            case 'refunded':
                return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800';
            default:
                return 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
        }
    };

    const getPaymentBadgeVariant = (status?: string) => {
        switch (status?.toLowerCase()) {
            case 'paid':
                return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800';
            case 'unpaid':
            case 'pending':
                return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-800';
            case 'failed':
                return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800';
            case 'refunded':
                return 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/50 dark:text-purple-400 dark:border-purple-800';
            default:
                return 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
        }
    };

    return (
        <AdminLayout>
            <Head title={`Order ${order.uid}`} />

            <div className="space-y-6 p-4 sm:p-6 lg:p-8">
                {/* Clean Header Section */}
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between border-b border-slate-200 pb-5 dark:border-slate-800">
                    <div className="flex items-start gap-4">
                        <Button size="icon" variant="outline" className="mt-1 shrink-0" asChild>
                            <Link href="/ecommerce/orders">
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                                    Order #{order.uid}
                                </h1>
                                <Badge className={`uppercase font-mono text-xs border ${getStatusBadgeVariant(order.status)}`}>
                                    {order.status}
                                </Badge>
                            </div>
                            <div className="mt-2 flex items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
                                <Calendar className="h-4 w-4" />
                                <span>Placed on {new Date(order.placed_at || order.created_at).toLocaleString()}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    {/* Left Column — Items & Summary */}
                    <div className="space-y-6 xl:col-span-2">
                        {/* Items Table */}
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="border-b border-slate-200 bg-slate-50/50 p-5 dark:border-slate-800 dark:bg-slate-800/30">
                                <h3 className="flex items-center gap-2 font-semibold text-slate-900 dark:text-slate-100">
                                    <Package className="h-5 w-5 text-indigo-500" />
                                    Order Items
                                </h3>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-max text-left text-sm whitespace-nowrap">
                                    <thead className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                                        <tr>
                                            <th className="px-6 py-4 font-semibold">Item Details</th>
                                            <th className="px-6 py-4 font-semibold text-center">Qty</th>
                                            <th className="px-6 py-4 font-semibold text-right">Price</th>
                                            <th className="px-6 py-4 text-right font-semibold">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/50">
                                        {order.items?.map((item) => (
                                            <tr key={item.id} className="transition-colors hover:bg-slate-50/50 dark:hover:bg-slate-800/20">
                                                <td className="px-6 py-4">
                                                    <div className="flex flex-col">
                                                        <span className="font-medium text-slate-900 dark:text-slate-100">
                                                            {item.name_snapshot}
                                                        </span>
                                                        <span className="mt-1 font-mono text-xs text-slate-400">
                                                            SKU: {item.sku_snapshot || 'N/A'}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 text-center font-medium">
                                                    x{item.quantity}
                                                </td>
                                                <td className="px-6 py-4 text-right">
                                                    {order.payment_method === 'points' ? (
                                                        <span className="font-mono text-xs font-medium text-amber-600 dark:text-amber-400">
                                                            {item.points_price} pts
                                                        </span>
                                                    ) : (
                                                        <span className="text-slate-600 dark:text-slate-300">
                                                            ${item.unit_price}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 text-right font-semibold text-slate-900 dark:text-slate-100">
                                                    {order.payment_method === 'points' ? (
                                                        <span className="font-mono text-sm text-amber-600 dark:text-amber-400">
                                                            {item.points_price * item.quantity} pts
                                                        </span>
                                                    ) : (
                                                        `$${item.line_total}`
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Order Summary */}
                        <div className="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="p-6 md:p-8">
                                <h3 className="mb-6 font-semibold text-slate-900 dark:text-slate-100">Order Summary</h3>
                                <div className="mx-auto max-w-md space-y-4 text-sm ml-auto mr-0">
                                    <div className="flex justify-between text-slate-600 dark:text-slate-400">
                                        <span>Subtotal</span>
                                        <span className="font-medium text-slate-900 dark:text-slate-200">${order.subtotal}</span>
                                    </div>
                                    {parseFloat(order.discount_amount || '0') > 0 && (
                                        <div className="flex justify-between text-emerald-600 dark:text-emerald-400">
                                            <span>Product Discount</span>
                                            <span className="font-medium">-${order.discount_amount}</span>
                                        </div>
                                    )}
                                    {parseFloat(order.tax_amount || '0') > 0 && (
                                        <div className="flex justify-between text-slate-600 dark:text-slate-400">
                                            <span>Tax</span>
                                            <span className="font-medium text-slate-900 dark:text-slate-200">+${order.tax_amount}</span>
                                        </div>
                                    )}
                                    {parseFloat(order.shipping_amount || '0') > 0 && (
                                        <div className="flex justify-between text-slate-600 dark:text-slate-400">
                                            <span>Shipping & Delivery Fee</span>
                                            <span className="font-medium text-slate-900 dark:text-slate-200">+${order.shipping_amount}</span>
                                        </div>
                                    )}
                                    {order.points_used > 0 && (
                                        <div className="flex justify-between font-medium text-amber-600 dark:text-amber-400">
                                            <span>Points Redeemed</span>
                                            <span>-{order.points_used} pts</span>
                                        </div>
                                    )}
                                    <div className="mt-6 flex items-center justify-between rounded-lg bg-slate-50 p-4 dark:bg-slate-800/50">
                                        <span className="text-base font-bold text-slate-900 dark:text-slate-100">Total</span>
                                        <span className="text-xl font-bold text-indigo-600 dark:text-indigo-400">
                                            {order.payment_method === 'points' ? `${order.points_used} pts` : `$${order.total}`}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Order Note */}
                        {cleanNote && (
                            <div className="rounded-xl border border-amber-200 bg-amber-50/50 p-6 shadow-sm dark:border-amber-900/30 dark:bg-amber-950/10">
                                <div className="mb-3 flex items-center gap-2 font-semibold text-amber-800 dark:text-amber-400">
                                    <FileText className="h-5 w-5" /> Customer Notes
                                </div>
                                <p className="text-sm leading-relaxed text-amber-900/80 dark:text-amber-200/70">
                                    {cleanNote}
                                </p>
                            </div>
                        )}

                        {/* Stripe Payment & Transaction Details Card */}
                        {isStripePayment && (
                            <div className="rounded-xl border border-indigo-200 bg-indigo-50/30 p-6 shadow-sm dark:border-indigo-900/40 dark:bg-indigo-950/10">
                                <div className="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-indigo-100 pb-4 dark:border-indigo-900/30">
                                    <div className="flex items-center gap-3">
                                        <div className="flex h-10 w-10 items-center justify-center rounded-full bg-indigo-100 text-indigo-600 dark:bg-indigo-900/50 dark:text-indigo-400">
                                            <CreditCard className="h-5 w-5" />
                                        </div>
                                        <div>
                                            <h3 className="font-semibold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                                                Stripe Transaction Info
                                                <Badge className="text-[10px] font-mono uppercase bg-indigo-100 text-indigo-700 border-indigo-200 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800">
                                                    Stripe
                                                </Badge>
                                            </h3>
                                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                                Online payment tracking and gateway reference
                                            </p>
                                        </div>
                                    </div>

                                    {stripeTransactionId && (
                                        <a
                                            href={stripeDashboardUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-indigo-700 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                        >
                                            <ExternalLink className="h-3.5 w-3.5" />
                                            View in Stripe Dashboard
                                        </a>
                                    )}
                                </div>

                                <div className="space-y-3">
                                    {stripeTransactionId && (
                                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-lg border border-indigo-100/70 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900/80">
                                            <span className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                                Payment Intent / Charge ID
                                            </span>
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono text-xs font-medium text-slate-900 dark:text-slate-100 select-all">
                                                    {stripeTransactionId}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => handleCopy(stripeTransactionId, 'transaction')}
                                                    className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 transition-colors"
                                                    title="Copy ID"
                                                >
                                                    {copiedField === 'transaction' ? (
                                                        <Check className="h-3.5 w-3.5 text-emerald-500" />
                                                    ) : (
                                                        <Copy className="h-3.5 w-3.5" />
                                                    )}
                                                </button>
                                            </div>
                                        </div>
                                    )}

                                    {/* {stripeCheckoutToken && (
                                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-lg border border-indigo-100/70 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900/80">
                                            <span className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                                Checkout Token
                                            </span>
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono text-xs font-medium text-slate-900 dark:text-slate-100 select-all">
                                                    {stripeCheckoutToken}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => handleCopy(stripeCheckoutToken, 'token')}
                                                    className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 transition-colors"
                                                    title="Copy Token"
                                                >
                                                    {copiedField === 'token' ? (
                                                        <Check className="h-3.5 w-3.5 text-emerald-500" />
                                                    ) : (
                                                        <Copy className="h-3.5 w-3.5" />
                                                    )}
                                                </button>
                                            </div>
                                        </div>
                                    )} */}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Right Column — Actions & Info */}
                    <div className="space-y-6">
                        
                        {/* Fulfillment Action Card */}
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="mb-5 flex items-center justify-between">
                                <div className="flex items-center gap-3">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-blue-600 dark:bg-blue-900/50 dark:text-blue-400">
                                        <Truck className="h-5 w-5" />
                                    </div>
                                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">Fulfillment</h3>
                                </div>
                            </div>
                            
                            <div className="space-y-3">
                                <label className="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">
                                    Update Order Status
                                </label>
                                <select
                                    value={pendingChange?.type === 'order_status' ? pendingChange.newValue : order.status}
                                    onChange={(e) => handleInitiateStatusChange(e.target.value)}
                                    className="w-full rounded-md border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium text-slate-900 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                                >
                                    <option value="pending">Pending</option>
                                    <option value="processing">Processing</option>
                                    <option value="shipped">Shipped</option>
                                    <option value="delivered">Delivered</option>
                                    <option value="cancelled">Cancelled</option>
                                    <option value="refunded">Refunded</option>
                                </select>
                            </div>
                        </div>

                        {/* Payment Info Card */}
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="mb-5 flex items-center justify-between">
                                <div className="flex items-center gap-3">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-900/50 dark:text-emerald-400">
                                        <CreditCard className="h-5 w-5" />
                                    </div>
                                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">Payment Info</h3>
                                </div>
                                <Badge className={`uppercase text-xs font-mono border ${getPaymentBadgeVariant(order.payment_status || 'unpaid')}`}>
                                    {order.payment_status || 'unpaid'}
                                </Badge>
                            </div>
                            
                            <div className="space-y-4">
                                <div className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 p-3 text-sm dark:border-slate-800 dark:bg-slate-800/50">
                                    <span className="text-slate-500 dark:text-slate-400">Method</span>
                                    <span className="font-semibold capitalize text-slate-900 dark:text-slate-100">
                                        {order.payment_method}
                                    </span>
                                </div>

                                {stripeTransactionId && (
                                    <div className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 p-3 text-sm dark:border-slate-800 dark:bg-slate-800/50">
                                        <span className="text-slate-500 dark:text-slate-400">Stripe Ref</span>
                                        <a
                                            href={stripeDashboardUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1 font-mono text-xs font-semibold text-indigo-600 hover:text-indigo-700 hover:underline dark:text-indigo-400"
                                            title="Open in Stripe Dashboard"
                                        >
                                            {stripeTransactionId.length > 18 ? `${stripeTransactionId.substring(0, 16)}...` : stripeTransactionId}
                                            <ExternalLink className="h-3 w-3" />
                                        </a>
                                    </div>
                                )}

                                <div className="space-y-2 pt-2">
                                    <label className="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">
                                        Update Payment Status
                                    </label>
                                    <select
                                        value={pendingChange?.type === 'payment_status' ? pendingChange.newValue : (order.payment_status || 'unpaid')}
                                        onChange={(e) => handleInitiatePaymentStatusChange(e.target.value)}
                                        className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                                    >
                                        <option value="unpaid">Unpaid</option>
                                        <option value="pending">Pending</option>
                                        <option value="paid">Paid</option>
                                        <option value="refunded">Refunded</option>
                                        <option value="failed">Failed</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        {/* Customer Info Card */}
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="mb-4 flex items-center gap-3">
                                <div className="flex h-10 w-10 items-center justify-center rounded-full bg-indigo-100 text-indigo-600 dark:bg-indigo-900/50 dark:text-indigo-400">
                                    <UserIcon className="h-5 w-5" />
                                </div>
                                <h3 className="font-semibold text-slate-900 dark:text-slate-100">Customer Details</h3>
                            </div>
                            {order.user ? (
                                <div className="space-y-1">
                                    <p className="font-medium text-slate-900 dark:text-slate-100">
                                        {order.user.first_name} {order.user.last_name}
                                    </p>
                                    <p className="text-sm text-slate-500 dark:text-slate-400">
                                        {order.user.email}
                                    </p>
                                </div>
                            ) : (
                                <div className="rounded-md bg-slate-50 p-3 text-sm text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                                    Guest Customer
                                </div>
                            )}
                        </div>

                        {/* Shipping Address Card */}
                        {order.shipping_address && (
                            <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="mb-4 flex items-center gap-3">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                        <MapPin className="h-5 w-5" />
                                    </div>
                                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">Shipping Address</h3>
                                </div>
                                <div className="space-y-2 text-sm">
                                    {Object.entries(order.shipping_address).map(([k, v]) => (
                                        v && (
                                            <div key={k} className="grid grid-cols-3 gap-2 border-b border-slate-50 pb-2 last:border-0 dark:border-slate-800/50">
                                                <span className="text-slate-500 capitalize dark:text-slate-400">
                                                    {k.replace(/_/g, ' ')}
                                                </span>
                                                <span className="col-span-2 font-medium text-slate-900 dark:text-slate-200">
                                                    {String(v)}
                                                </span>
                                            </div>
                                        )
                                    ))}
                                </div>
                            </div>
                        )}

                        {/* Billing Address Card */}
                        {order.billing_address && (
                            <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="mb-4 flex items-center gap-3">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                        <MapPin className="h-5 w-5" />
                                    </div>
                                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">Billing Address</h3>
                                </div>
                                <div className="space-y-2 text-sm">
                                    {Object.entries(order.billing_address).map(([k, v]) => (
                                        v && (
                                            <div key={k} className="grid grid-cols-3 gap-2 border-b border-slate-50 pb-2 last:border-0 dark:border-slate-800/50">
                                                <span className="text-slate-500 capitalize dark:text-slate-400">
                                                    {k.replace(/_/g, ' ')}
                                                </span>
                                                <span className="col-span-2 font-medium text-slate-900 dark:text-slate-200">
                                                    {String(v)}
                                                </span>
                                            </div>
                                        )
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                {/* Status Change Confirmation Modal */}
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
                                    Warning: Changing status to <strong className="uppercase">{pendingChange?.newValue}</strong> may affect customer notifications and order fulfillment.
                                </div>
                            )}
                        </AlertDialogHeader>
                        <AlertDialogFooter className="mt-5 flex gap-2 sm:justify-end">
                            <AlertDialogCancel
                                onClick={() => setPendingChange(null)}
                                className="border-slate-300 bg-transparent text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Cancel
                            </AlertDialogCancel>
                            <AlertDialogAction
                                onClick={handleConfirmChange}
                                className={
                                    pendingChange?.isDangerous
                                        ? 'bg-rose-600 text-white hover:bg-rose-700 dark:bg-rose-600 dark:text-white dark:hover:bg-rose-700 shadow-sm font-semibold'
                                        : 'bg-indigo-600 text-white hover:bg-indigo-700 dark:bg-indigo-600 dark:text-white dark:hover:bg-indigo-700 shadow-sm font-semibold'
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
