import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/AdminLayout';
import { Head, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Star,
    XCircle,
} from 'lucide-react';
import React, { useState } from 'react';


interface User {
    id: number;
    first_name: string | null;
    last_name: string | null;
    email: string;
}

interface Product {
    id: number;
    name: string;
    slug: string;
}

interface ProductReview {
    id: number;
    rating: number;
    title: string | null;
    body: string | null;
    status: 'pending' | 'approved' | 'rejected';
    created_at: string;
    user?: User;
    product?: Product;
}

interface PaginatedData<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    reviews: PaginatedData<ProductReview>;
    filters: {
        status?: string;
    };
}

export default function ReviewsIndex({ reviews, filters }: Props) {
    const [statusFilter, setStatusFilter] = useState(filters.status || '');

    const handleFilterChange = (st: string) => {
        setStatusFilter(st);
        router.get('/ecommerce/reviews', { status: st }, { preserveState: true });
    };

    const handleStatusUpdate = (reviewId: number, status: 'approved' | 'rejected') => {
        router.patch(`/ecommerce/reviews/${reviewId}/status`, { status });
    };

    const renderStars = (rating: number) => {
        return (
            <div className="flex items-center gap-0.5 text-amber-400">
                {[1, 2, 3, 4, 5].map((s) => (
                    <Star
                        key={s}
                        className={`h-4 w-4 ${s <= rating ? 'fill-amber-400' : 'text-slate-300 dark:text-slate-700'}`}
                    />
                ))}
            </div>
        );
    };

    return (
        <AdminLayout>
            <Head title="Product Reviews Moderation" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Product Reviews & Moderation
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Approve or reject customer submitted product ratings and feedback.
                        </p>
                    </div>
                </div>

                {/* Filter Tabs */}
                <div className="flex border-b border-slate-200 bg-white px-4 pt-2 dark:border-slate-800 dark:bg-slate-900 rounded-xl shadow-sm">
                    {['', 'pending', 'approved', 'rejected'].map((st) => (
                        <button
                            key={st}
                            type="button"
                            onClick={() => handleFilterChange(st)}
                            className={`border-b-2 px-4 py-3 text-sm font-medium capitalize transition-all ${
                                statusFilter === st
                                    ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400'
                                    : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'
                            }`}
                        >
                            {st === '' ? 'All Reviews' : st}
                        </button>
                    ))}
                </div>

                {/* Reviews List */}
                <div className="space-y-4">
                    {reviews.data.length === 0 ? (
                        <div className="rounded-xl border border-slate-200 bg-white p-12 text-center text-slate-500 dark:border-slate-800 dark:bg-slate-900">
                            No product reviews found for this status.
                        </div>
                    ) : (
                        reviews.data.map((item) => (
                            <div
                                key={item.id}
                                className="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-900"
                            >
                                <div className="space-y-2">
                                    <div className="flex items-center gap-3">
                                        {renderStars(item.rating)}
                                        {item.status === 'approved' && <Badge className="bg-emerald-600">Approved</Badge>}
                                        {item.status === 'pending' && <Badge className="bg-amber-600">Pending</Badge>}
                                        {item.status === 'rejected' && <Badge variant="destructive">Rejected</Badge>}
                                    </div>

                                    {item.title && (
                                        <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                                            {item.title}
                                        </h3>
                                    )}

                                    {item.body && (
                                        <p className="text-sm text-slate-600 dark:text-slate-300">
                                            "{item.body}"
                                        </p>
                                    )}

                                    <div className="flex flex-wrap items-center gap-2 text-xs text-slate-400">
                                        <span>Product: <strong className="text-slate-700 dark:text-slate-300">{item.product?.name || 'Unknown'}</strong></span>
                                        <span>•</span>
                                        <span>By: {item.user ? `${item.user.first_name} ${item.user.last_name}` : 'Guest'}</span>
                                        <span>•</span>
                                        <span>{new Date(item.created_at).toLocaleDateString()}</span>
                                    </div>
                                </div>

                                <div className="flex items-center gap-2 pt-2 sm:pt-0">
                                    {item.status !== 'approved' && (
                                        <Button
                                            size="sm"
                                            onClick={() => handleStatusUpdate(item.id, 'approved')}
                                            className="bg-emerald-600 hover:bg-emerald-700"
                                        >
                                            <CheckCircle2 className="mr-1.5 h-4 w-4" /> Approve
                                        </Button>
                                    )}
                                    {item.status !== 'rejected' && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => handleStatusUpdate(item.id, 'rejected')}
                                            className="text-rose-600 border-rose-200 hover:bg-rose-50 dark:hover:bg-rose-950"
                                        >
                                            <XCircle className="mr-1.5 h-4 w-4" /> Reject
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </div>
            </div>
        </AdminLayout>
    );
}
