import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Edit,
    FolderTree,
    Plus,
    Search,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import React, { useState } from 'react';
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
import { Label } from '@/components/ui/label';

import InputError from '@/components/input-error';
import AdminLayout from '@/layouts/AdminLayout';

interface Category {
    id: number;
    name: string;
    slug: string;
    parent_id: number | null;
    parent?: { id: number; name: string } | null;
    icon_url: string | null;
    icon_full_url: string | null;
    description: string | null;
    status: 'published' | 'draft' | 'inactive';
}

interface SelectableParent {
    id: number;
    name: string;
}

interface PaginatedData<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    categories: PaginatedData<Category>;
    selectableParents: SelectableParent[];
    filters: { search: string };
}

export default function ShopCategoriesIndex({ categories, selectableParents, filters }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [editingCategory, setEditingCategory] = useState<Category | null>(null);
    const [deletingCategory, setDeletingCategory] = useState<Category | null>(null);

    const createForm = useForm({
        name: '',
        slug: '',
        parent_id: '',
        description: '',
        status: 'published',
        icon: null as File | null,
    });

    const editForm = useForm({
        name: '',
        slug: '',
        parent_id: '',
        description: '',
        status: 'published',
        icon: null as File | null,
    });

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/ecommerce/categories', { search }, { preserveState: true });
    };

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        createForm.post('/ecommerce/categories', {
            onSuccess: () => {
                setIsCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const openEdit = (category: Category) => {
        setEditingCategory(category);
        editForm.setData({
            name: category.name,
            slug: category.slug,
            parent_id: category.parent_id ? String(category.parent_id) : '',
            description: category.description || '',
            status: category.status,
            icon: null,
        });
    };

    const handleUpdate = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingCategory) return;

        editForm.post(`/ecommerce/categories/${editingCategory.id}`, {
            onSuccess: () => {
                setEditingCategory(null);
                editForm.reset();
            },
        });
    };

    const handleDelete = () => {
        if (!deletingCategory) return;
        router.delete(`/ecommerce/categories/${deletingCategory.id}`, {
            onSuccess: () => setDeletingCategory(null),
        });
    };

    return (
        <AdminLayout>
            <Head title="Shop Categories" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Shop Categories
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Organize your products with hierarchical categories.
                        </p>
                    </div>
                    <Button onClick={() => setIsCreateOpen(true)} className="bg-indigo-600 hover:bg-indigo-700">
                        <Plus className="mr-2 h-4 w-4" /> Add Category
                    </Button>
                </div>

                {/* Filter & Search */}
                <div className="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <form onSubmit={handleSearch} className="flex w-full max-w-sm items-center gap-2">
                        <div className="relative w-full">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                placeholder="Search categories..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9"
                            />
                        </div>
                        <Button type="submit" variant="secondary">Search</Button>
                    </form>
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                            <tr>
                                <th className="px-6 py-4 font-semibold">Category</th>
                                { /* <th className="px-6 py-4 font-semibold">Slug</th>
                                <th className="px-6 py-4 font-semibold">Parent</th>  */ }
                                <th className="px-6 py-4 font-semibold">Status</th>
                                <th className="px-6 py-4 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                            {categories.data.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="px-6 py-12 text-center text-slate-500">
                                        No categories found.
                                    </td>
                                </tr>
                            ) : (
                                categories.data.map((cat) => (
                                    <tr key={cat.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                                        <td className="px-6 py-4">
                                            <div className="flex items-center gap-3">
                                                {cat.icon_full_url ? (
                                                    <img
                                                        src={cat.icon_full_url}
                                                        alt={cat.name}
                                                        className="h-9 w-9 rounded-lg object-cover border border-slate-200 dark:border-slate-700"
                                                    />
                                                ) : (
                                                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-400">
                                                        <FolderTree className="h-5 w-5" />
                                                    </div>
                                                )}
                                                <div>
                                                    <span className="font-semibold text-slate-900 dark:text-slate-100">
                                                        {cat.name}
                                                    </span>
                                                    {cat.description && (
                                                        <p className="line-clamp-1 text-xs text-slate-500">
                                                            {cat.description}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </td>
                                        {/* <td className="px-6 py-4 font-mono text-xs text-slate-500">{cat.slug}</td>
                                        <td className="px-6 py-4">
                                            {cat.parent ? (
                                                <Badge variant="outline" className="font-normal">
                                                    {cat.parent.name}
                                                </Badge>
                                            ) : (
                                                <span className="text-xs text-slate-400">Root Category</span>
                                            )}
                                        </td> */}
                                        <td className="px-6 py-4">
                                            <Badge
                                                variant={cat.status === 'published' ? 'default' : 'secondary'}
                                                className={cat.status === 'published' ? 'bg-emerald-600' : ''}
                                            >
                                                {cat.status}
                                            </Badge>
                                        </td>
                                        <td className="px-6 py-4 text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button size="icon" variant="ghost" onClick={() => openEdit(cat)}>
                                                    <Edit className="h-4 w-4" />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    className="text-rose-600 hover:text-rose-700"
                                                    onClick={() => setDeletingCategory(cat)}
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
                    {categories.links && categories.links.length > 3 && (
                        <div className="flex items-center justify-between border-t border-slate-200 px-6 py-4 dark:border-slate-800">
                            <div className="flex gap-1">
                                {categories.links.map((link, idx) => (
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

            {/* Create Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Create Category</DialogTitle>
                        <DialogDescription>Add a new category to group shop products.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreate} className="space-y-4">
                        <div className="space-y-1">
                            <Label htmlFor="name">Category Name</Label>
                            <Input
                                id="name"
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                required
                            />
                            <InputError message={createForm.errors.name} />
                        </div>
                        {/* <div className="space-y-1">
                            <Label htmlFor="parent_id">Parent Category</Label>
                            <select
                                id="parent_id"
                                value={createForm.data.parent_id}
                                onChange={(e) => createForm.setData('parent_id', e.target.value)}
                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                            >
                                <option value="">None (Root Category)</option>
                                {selectableParents.map((p) => (
                                    <option key={p.id} value={p.id}>{p.name}</option>
                                ))}
                            </select>
                            <InputError message={createForm.errors.parent_id} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="icon">Icon Image</Label>
                            <Input
                                id="icon"
                                type="file"
                                accept="image/*"
                                onChange={(e) => createForm.setData('icon', e.target.files?.[0] || null)}
                            />
                            <InputError message={createForm.errors.icon} />
                        </div> */}
                        <div className="space-y-1">
                            <Label htmlFor="status">Status</Label>
                            <select
                                id="status"
                                value={createForm.data.status}
                                onChange={(e) => createForm.setData('status', e.target.value as any)}
                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                            >
                                <option value="published">Published</option>
                                <option value="draft">Draft</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <InputError message={createForm.errors.status} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="description">Description</Label>
                            <textarea
                                id="description"
                                rows={3}
                                value={createForm.data.description}
                                onChange={(e) => createForm.setData('description', e.target.value)}
                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                            />
                            <InputError message={createForm.errors.description} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>Cancel</Button>
                            <Button type="submit" disabled={createForm.processing} className="bg-indigo-600">
                                Create Category
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Dialog */}
            <Dialog open={!!editingCategory} onOpenChange={() => setEditingCategory(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit Category</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleUpdate} className="space-y-4">
                        <div className="space-y-1">
                            <Label htmlFor="edit_name">Category Name</Label>
                            <Input
                                id="edit_name"
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                required
                            />
                            <InputError message={editForm.errors.name} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="edit_status">Status</Label>
                            <select
                                id="edit_status"
                                value={editForm.data.status}
                                onChange={(e) => editForm.setData('status', e.target.value as any)}
                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                            >
                                <option value="published">Published</option>
                                <option value="draft">Draft</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <InputError message={editForm.errors.status} />
                        </div>
                        {/* <div className="space-y-1">
                            <Label htmlFor="edit_parent_id">Parent Category</Label>
                            <select
                                id="edit_parent_id"
                                value={editForm.data.parent_id}
                                onChange={(e) => editForm.setData('parent_id', e.target.value)}
                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                            >
                                <option value="">None (Root Category)</option>
                                {selectableParents
                                    .filter((p) => p.id !== editingCategory?.id)
                                    .map((p) => (
                                        <option key={p.id} value={p.id}>{p.name}</option>
                                    ))}
                            </select>
                            <InputError message={editForm.errors.parent_id} />
                        </div> */}
                        {/* <div className="space-y-1">
                            <Label htmlFor="edit_icon">Replace Icon Image</Label>
                            <Input
                                id="edit_icon"
                                type="file"
                                accept="image/*"
                                onChange={(e) => editForm.setData('icon', e.target.files?.[0] || null)}
                            />
                            <InputError message={editForm.errors.icon} />
                        </div> */}
                        <div className="space-y-1">
                            <Label htmlFor="edit_description">Description</Label>
                            <textarea
                                id="edit_description"
                                rows={3}
                                value={editForm.data.description}
                                onChange={(e) => editForm.setData('description', e.target.value)}
                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                            />
                            <InputError message={editForm.errors.description} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditingCategory(null)}>Cancel</Button>
                            <Button type="submit" disabled={editForm.processing} className="bg-indigo-600">
                                Save Changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation */}
            <Dialog open={!!deletingCategory} onOpenChange={() => setDeletingCategory(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Category</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to delete category "{deletingCategory?.name}"? Any child categories will be unassigned to root.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeletingCategory(null)}>Cancel</Button>
                        <Button variant="destructive" onClick={handleDelete}>Delete Category</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
