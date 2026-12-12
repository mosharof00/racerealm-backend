import { Head, useForm } from '@inertiajs/react';
import {
    Plus,
    Tag as TagIcon,
    Trash2,
} from 'lucide-react';
import React, { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import InputError from '@/components/input-error';
import AdminLayout from '@/layouts/AdminLayout';

interface ShopPromoCode {
    id: number;
    code: string;
    discount_type: 'percentage' | 'fixed';
    discount_value: string;
    min_purchase: string;
    max_uses: number | null;
    used_count: number;
    status: 'active' | 'inactive';
    created_at: string;
}

interface PaginatedData<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    promoCodes: PaginatedData<ShopPromoCode>;
}

export default function PromoCodesIndex({ promoCodes }: Props) {
    const [isCreateOpen, setIsCreateOpen] = useState(false);

    const form = useForm({
        code: '',
        discount_type: 'percentage',
        discount_value: '',
        min_purchase: '0.00',
        max_uses: '',
        status: 'active',
    });

    const handleCreateSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/ecommerce/promo-codes', {
            onSuccess: () => {
                form.reset();
                setIsCreateOpen(false);
            },
        });
    };

    const handleDelete = (id: number) => {
        if (confirm('Are you sure you want to delete this promo code?')) {
            form.delete(`/ecommerce/promo-codes/${id}`);
        }
    };

    return (
        <AdminLayout>
            <Head title="Promo Codes Management" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Promo & Discount Codes
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Manage promotional discount codes and percentage vouchers.
                        </p>
                    </div>
                    <Button onClick={() => setIsCreateOpen(true)} className="bg-indigo-600 hover:bg-indigo-700">
                        <Plus className="mr-2 h-4 w-4" /> Create Promo Code
                    </Button>
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                            <tr>
                                <th className="px-6 py-4 font-semibold">Code</th>
                                <th className="px-6 py-4 font-semibold">Discount</th>
                                <th className="px-6 py-4 font-semibold">Min Purchase</th>
                                <th className="px-6 py-4 font-semibold">Usage</th>
                                <th className="px-6 py-4 font-semibold">Status</th>
                                <th className="px-6 py-4 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                            {promoCodes.data.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-6 py-12 text-center text-slate-500">
                                        No promo codes found. Click "Create Promo Code" to add one.
                                    </td>
                                </tr>
                            ) : (
                                promoCodes.data.map((item) => (
                                    <tr key={item.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                                        <td className="px-6 py-4 font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                            <div className="flex items-center gap-2">
                                                <TagIcon className="h-4 w-4" />
                                                {item.code}
                                            </div>
                                        </td>
                                        <td className="px-6 py-4 font-semibold">
                                            {item.discount_type === 'percentage'
                                                ? `${item.discount_value}% OFF`
                                                : `$${item.discount_value} OFF`}
                                        </td>
                                        <td className="px-6 py-4">${item.min_purchase}</td>
                                        <td className="px-6 py-4">
                                            {item.used_count} / {item.max_uses ?? '∞'}
                                        </td>
                                        <td className="px-6 py-4">
                                            {item.status === 'active' ? (
                                                <Badge className="bg-emerald-600">Active</Badge>
                                            ) : (
                                                <Badge variant="outline">Inactive</Badge>
                                            )}
                                        </td>
                                        <td className="px-6 py-4 text-right">
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="text-rose-600 hover:text-rose-700"
                                                onClick={() => handleDelete(item.id)}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Create Modal */}
                <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                    <DialogContent className="sm:max-w-[480px]">
                        <DialogHeader>
                            <DialogTitle>Create Promo Code</DialogTitle>
                        </DialogHeader>
                        <form onSubmit={handleCreateSubmit} className="space-y-4 pt-2">
                            <div className="space-y-1">
                                <Label htmlFor="code">Code *</Label>
                                <Input
                                    id="code"
                                    placeholder="e.g. RACE2026"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                    required
                                />
                                <InputError message={form.errors.code} />
                            </div>

                            <div className="grid grid-cols-2 gap-4">
                                <div className="space-y-1">
                                    <Label htmlFor="discount_type">Discount Type</Label>
                                    <select
                                        id="discount_type"
                                        value={form.data.discount_type}
                                        onChange={(e) => form.setData('discount_type', e.target.value as any)}
                                        className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                                    >
                                        <option value="percentage">Percentage (%)</option>
                                        <option value="fixed">Fixed Dollar ($)</option>
                                    </select>
                                    <InputError message={form.errors.discount_type} />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="discount_value">Discount Value *</Label>
                                    <Input
                                        id="discount_value"
                                        type="number"
                                        step="0.01"
                                        placeholder="e.g. 15"
                                        value={form.data.discount_value}
                                        onChange={(e) => form.setData('discount_value', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.discount_value} />
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-4">
                                <div className="space-y-1">
                                    <Label htmlFor="min_purchase">Min Purchase ($)</Label>
                                    <Input
                                        id="min_purchase"
                                        type="number"
                                        step="0.01"
                                        value={form.data.min_purchase}
                                        onChange={(e) => form.setData('min_purchase', e.target.value)}
                                    />
                                    <InputError message={form.errors.min_purchase} />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="max_uses">Max Uses (Optional)</Label>
                                    <Input
                                        id="max_uses"
                                        type="number"
                                        placeholder="Unlimited if empty"
                                        value={form.data.max_uses}
                                        onChange={(e) => form.setData('max_uses', e.target.value)}
                                    />
                                    <InputError message={form.errors.max_uses} />
                                </div>
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={form.processing} className="bg-indigo-600">
                                    Save Promo Code
                                </Button>
                            </div>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </AdminLayout>
    );
}
