import { Head, Link, router } from '@inertiajs/react';
import {
    Eye,
    PackageCheck,
    Search,
    ShoppingBag,
} from 'lucide-react';
import React, { useState, useEffect, useRef } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

import AdminLayout from '@/layouts/AdminLayout';

interface User {
    id: number;
    first_name: string | null;
    last_name: string | null;
    email: string;
}

interface OrderItem {
    id: number;
    name_snapshot: string;
    quantity: number;
}

interface Order {
    id: number;
    uid: string;
    status: 'pending' | 'processing' | 'shipped' | 'delivered' | 'cancelled' | 'refunded';
    payment_method: 'points' | 'cash' | 'stripe';
    payment_status?: string | null;
    total: string;
    points_used: number;
    created_at: string;
    user?: User;
    items?: OrderItem[];
}

interface PaginatedData<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    orders: PaginatedData<Order>;
    filters: {
        search?: string;
        status?: string;
        payment_method?: string;
    };
}

export default function OrdersIndex({ orders, filters }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || '');
    const [paymentMethod, setPaymentMethod] = useState(filters.payment_method || '');

    const isFirstRender = useRef(true);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                '/ecommerce/orders',
                { search, status, payment_method: paymentMethod },
                { preserveState: true, replace: true, preserveScroll: true }
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [search, status, paymentMethod]);

    const getStatusBadge = (st: Order['status']) => {
        switch (st) {
            case 'delivered':
                return <Badge className="bg-emerald-600">Delivered</Badge>;
            case 'shipped':
                return <Badge className="bg-blue-600">Shipped</Badge>;
            case 'processing':
                return <Badge className="bg-amber-600">Processing</Badge>;
            case 'pending':
                return <Badge variant="outline">Pending</Badge>;
            case 'cancelled':
                return <Badge variant="destructive">Cancelled</Badge>;
            case 'refunded':
                return <Badge variant="secondary">Refunded</Badge>;
            default:
                return <Badge>{st}</Badge>;
        }
    };

    return (
        <AdminLayout>
            <Head title="Orders Management" />

            <div className="space-y-6 p-4 sm:p-6 lg:p-8">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Orders Management
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Track participant purchases, fulfillment, and status updates.
                        </p>
                    </div>
                </div>

                {/* Filters */}
                <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col flex-wrap items-center gap-3 sm:flex-row">
                        <div className="relative w-full min-w-[220px] flex-1 sm:w-auto">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                placeholder="Search order UID, Stripe ID (pi_...), token, or customer..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="w-full pl-9"
                            />
                        </div>
                        <select
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                        >
                            <option value="" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">All Statuses</option>
                            <option value="pending" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Pending</option>
                            <option value="processing" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Processing</option>
                            <option value="shipped" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Shipped</option>
                            <option value="delivered" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Delivered</option>
                            <option value="cancelled" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Cancelled</option>
                            <option value="refunded" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Refunded</option>
                        </select>
                        <select
                            value={paymentMethod}
                            onChange={(e) => setPaymentMethod(e.target.value)}
                            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 cursor-pointer"
                        >
                            <option value="" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">All Payment Methods</option>
                            <option value="stripe" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Stripe</option>
                            <option value="points" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Points Redemption</option>
                            <option value="cash" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Cash / Gateway</option>
                        </select>
                    </div>
                </div>

                {/* Table - Added overflow-x-auto to prevent layout breaking */}
                <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full min-w-max text-left text-sm whitespace-nowrap">
                        <thead className="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                            <tr>
                                <th className="px-6 py-4 font-semibold">Order UID</th>
                                <th className="px-6 py-4 font-semibold">Customer</th>
                                <th className="px-6 py-4 font-semibold">Payment</th>
                                <th className="px-6 py-4 font-semibold">Payment Status</th>
                                <th className="px-6 py-4 font-semibold">Total</th>
                                <th className="px-6 py-4 font-semibold">Fulfillment Status</th>
                                {/* <th className="px-6 py-4 font-semibold">Update Status</th> */}
                                <th className="px-6 py-4 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                            {orders.data.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="px-6 py-12 text-center text-slate-500">
                                        No orders found.
                                    </td>
                                </tr>
                            ) : (
                                orders.data.map((order) => (
                                    <tr key={order.id} className="transition-colors hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                                        <td className="px-6 py-4">
                                            <div className="flex items-center gap-3">
                                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400">
                                                    <ShoppingBag className="h-5 w-5" />
                                                </div>
                                                <div className="flex flex-col">
                                                    <span className="font-mono font-medium text-slate-900 dark:text-slate-100">
                                                        {order.uid}
                                                    </span>
                                                    <span className="text-xs text-slate-500">
                                                        {new Date(order.created_at).toLocaleDateString()}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-6 py-4">
                                            {order.user ? (
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-slate-900 dark:text-slate-100">
                                                        {order.user.first_name} {order.user.last_name}
                                                    </span>
                                                    <span className="text-xs text-slate-500">{order.user.email}</span>
                                                </div>
                                            ) : (
                                                <span className="text-sm italic text-slate-400">Guest / Unknown</span>
                                            )}
                                        </td>
                                        <td className="px-6 py-4">
                                            {order.payment_method === 'points' ? (
                                                <Badge variant="secondary" className="bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400">
                                                    {order.points_used} pts
                                                </Badge>
                                            ) : order.payment_method === 'stripe' ? (
                                                <Badge variant="outline" className="border-indigo-300 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-400">
                                                    Stripe
                                                </Badge>
                                            ) : (
                                                <span className="text-sm font-medium capitalize text-slate-700 dark:text-slate-300">
                                                    {order.payment_method}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-6 py-4">
                                            <Badge
                                                variant="outline"
                                                className={`text-xs font-mono uppercase ${
                                                    order.payment_status === 'paid'
                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-950/50 dark:text-emerald-400'
                                                        : order.payment_status === 'failed'
                                                        ? 'bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-950/50 dark:text-rose-400'
                                                        : 'bg-amber-50 text-amber-700 border-amber-300 dark:bg-amber-950/50 dark:text-amber-400'
                                                }`}
                                            >
                                                {order.payment_status || 'unpaid'}
                                            </Badge>
                                        </td>
                                        <td className="px-6 py-4 text-base font-semibold text-slate-900 dark:text-slate-100">
                                            ${order.total}
                                        </td>
                                        <td className="px-6 py-4">
                                            {getStatusBadge(order.status)}
                                        </td>
                                        {/* <td className="px-6 py-4">
                                            <select
                                                value={order.status}
                                                onChange={(e) => handleStatusChange(order.id, e.target.value)}
                                                className="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                            >
                                                <option value="pending" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Pending</option>
                                                <option value="processing" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Processing</option>
                                                <option value="shipped" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Shipped</option>
                                                <option value="delivered" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Delivered</option>
                                                <option value="cancelled" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Cancelled</option>
                                                <option value="refunded" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">Refunded</option>
                                            </select>
                                        </td> */}
                                        <td className="px-6 py-4 text-right">
                                            <Button size="icon" variant="ghost" asChild className="hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-400">
                                                <Link href={`/ecommerce/orders/${order.uid}`}>
                                                    <Eye className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>

                    {/* Pagination */}
                    {orders.links && orders.links.length > 3 && (
                        <div className="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-800/30">
                            <div className="flex flex-wrap gap-1">
                                {orders.links.map((link, idx) => (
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