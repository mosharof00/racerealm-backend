import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    Edit,
    Package,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import React, { useState, useEffect, useRef } from 'react';

interface Category {
    id: number;
    name: string;
}

interface Product {
    id: number;
    name: string;
    slug: string;
    type: string;
    status: 'published' | 'draft' | 'inactive';
    regular_price: string;
    sale_price: string | null;
    points_price: number;
    sku: string | null;
    manage_stock: boolean;
    stock_quantity: number;
    stock_status: 'in_stock' | 'out_of_stock';
    featured_image_full_url: string | null;
    category?: Category | null;
}

interface PaginatedData<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    products: PaginatedData<Product>;
    categories: Category[];
    filters: {
        search?: string;
        category_id?: string;
        status?: string;
        type?: string;
    };
    lowStockThreshold: number;
}

export default function ProductsIndex({ products, categories, filters, lowStockThreshold }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [categoryId, setCategoryId] = useState(filters.category_id || '');
    const [status, setStatus] = useState(filters.status || '');
    const [type, setType] = useState(filters.type || '');
    const [deletingProduct, setDeletingProduct] = useState<Product | null>(null);

    const isFirstRender = useRef(true);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;

            return;
        }

        const timer = setTimeout(() => {
            router.get(
                '/ecommerce/products',
                { search, category_id: categoryId, status, type },
                { preserveState: true, replace: true, preserveScroll: true }
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [search, categoryId, status, type]);

    const handleFilter = (e: React.FormEvent) => {
        e.preventDefault();
    };

    const handleDelete = () => {
        if (!deletingProduct) {
            return;
        }

        router.delete(`/ecommerce/products/${deletingProduct.id}`, {
            onSuccess: () => setDeletingProduct(null),
        });
    };

    return (
        <AdminLayout>
            <Head title="Products Catalog" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Products Catalog
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Manage items, prices, inventory, and rewards store items.
                        </p>
                    </div>
                    <Button asChild className="bg-indigo-600 hover:bg-indigo-700">
                        <Link href="/ecommerce/products/create">
                            <Plus className="mr-2 h-4 w-4" /> Add Product
                        </Link>
                    </Button>
                </div>

                {/* Filters */}
                <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <form onSubmit={handleFilter} className="flex flex-wrap items-center gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                placeholder="Search by name, SKU..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9"
                            />
                        </div>
                        <select
                            value={categoryId}
                            onChange={(e) => setCategoryId(e.target.value)}
                            className="rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                        >
                            <option value="">All Categories</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                            ))}
                        </select>
                        <select
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                            className="rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                        >
                            <option value="">All Statuses</option>
                            <option value="published">Published</option>
                            <option value="draft">Draft</option>
                            <option value="inactive">Inactive</option>
                        </select>
                        <select
                            value={type}
                            onChange={(e) => setType(e.target.value)}
                            className="rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                        >
                            <option value="">All Types</option>
                            <option value="simple">Simple Product</option>
                            <option value="variable">Variable Product</option>
                            {/* <option value="downloadable">Downloadable</option> */}
                        </select>
                        {/* <Button type="submit" variant="secondary">Filter</Button> */}
                    </form>
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                            <tr>
                                <th className="px-6 py-4 font-semibold">Product</th>
                                <th className="px-6 py-4 font-semibold">Category</th>
                                <th className="px-6 py-4 font-semibold">Price</th>
                                <th className="px-6 py-4 font-semibold">Points</th>
                                <th className="px-6 py-4 font-semibold">Stock</th>
                                <th className="px-6 py-4 font-semibold">Status</th>
                                <th className="px-6 py-4 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                            {products.data.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-6 py-12 text-center text-slate-500">
                                        No products found.
                                    </td>
                                </tr>
                            ) : (
                                products.data.map((prod) => (
                                    <tr key={prod.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                                        <td className="px-6 py-4">
                                            <div className="flex items-center gap-3">
                                                {prod.featured_image_full_url ? (
                                                    <img
                                                        src={prod.featured_image_full_url}
                                                        alt={prod.name}
                                                        className="h-10 w-10 rounded-lg object-cover border border-slate-200 dark:border-slate-700"
                                                    />
                                                ) : (
                                                    <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-400">
                                                        <Package className="h-5 w-5" />
                                                    </div>
                                                )}
                                                <div>
                                                    <span className="font-semibold text-slate-900 dark:text-slate-100">
                                                        {prod.name}
                                                    </span>
                                                    {prod.sku && (
                                                        <p className="font-mono text-xs text-slate-400">
                                                            SKU: {prod.sku}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-6 py-4">
                                            {prod.category ? (
                                                <Badge variant="outline" className="font-normal">
                                                    {prod.category.name}
                                                </Badge>
                                            ) : (
                                                <span className="text-xs text-slate-400">Uncategorized</span>
                                            )}
                                        </td>
                                        <td className="px-6 py-4">
                                            <div>
                                                <span className="font-semibold text-slate-900 dark:text-slate-100">
                                                    ${prod.sale_price ? prod.sale_price : prod.regular_price}
                                                </span>
                                                {prod.sale_price && (
                                                    <span className="ml-2 text-xs text-slate-400 line-through">
                                                        ${prod.regular_price}
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-6 py-4">
                                            <span className="font-mono text-xs font-semibold text-amber-600 dark:text-amber-400">
                                                {prod.points_price} pts
                                            </span>
                                        </td>
                                        <td className="px-6 py-4">
                                            {prod.manage_stock ? (
                                                <Badge
                                                    variant="secondary"
                                                    className={
                                                        prod.stock_quantity <= 0 
                                                            ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-400' 
                                                            : prod.stock_quantity <= lowStockThreshold 
                                                                ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400' 
                                                                : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400'
                                                    }
                                                >
                                                    {prod.stock_quantity <= 0 
                                                        ? 'Out of stock' 
                                                        : prod.stock_quantity <= lowStockThreshold 
                                                            ? `Low stock (${prod.stock_quantity})` 
                                                            : `${prod.stock_quantity} in stock`}
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    {prod.stock_status === 'in_stock' ? 'In Stock' : 'Out of Stock'}
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-6 py-4">
                                            <Badge
                                                variant={prod.status === 'published' ? 'default' : 'secondary'}
                                                className={prod.status === 'published' ? 'bg-emerald-600' : ''}
                                            >
                                                {prod.status}
                                            </Badge>
                                        </td>
                                        <td className="px-6 py-4 text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button size="icon" variant="ghost" asChild>
                                                    <Link href={`/ecommerce/products/${prod.id}/edit`}>
                                                        <Edit className="h-4 w-4" />
                                                    </Link>
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    className="text-rose-600 hover:text-rose-700"
                                                    onClick={() => setDeletingProduct(prod)}
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>

                    {/* Pagination */}
                    {products.links && products.links.length > 3 && (
                        <div className="flex items-center justify-between border-t border-slate-200 px-6 py-4 dark:border-slate-800">
                            <div className="flex gap-1">
                                {products.links.map((link, idx) => (
                                    <Link
                                        key={idx}
                                        href={link.url || '#'}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        className={`rounded-lg px-3 py-1.5 text-xs font-medium transition-all ${
                                            link.active
                                                ? 'bg-indigo-600 text-white'
                                                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800'
                                        } ${!link.url ? 'pointer-events-none opacity-40' : ''}`}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Delete Confirmation */}
            <Dialog open={!!deletingProduct} onOpenChange={() => setDeletingProduct(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Product</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to delete product "{deletingProduct?.name}"?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeletingProduct(null)}>Cancel</Button>
                        <Button variant="destructive" onClick={handleDelete}>Delete Product</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
