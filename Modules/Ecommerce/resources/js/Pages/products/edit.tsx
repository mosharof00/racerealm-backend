import type { AttributeItem} from '@/components/AttributeManager';
import { AttributeManager } from '@/components/AttributeManager';
import { ImageDropzone } from '@/components/ImageDropzone';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import type { ProductVariation} from '@/components/VariationCard';
import { VariationCard } from '@/components/VariationCard';
import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Box,
    CheckCircle2,
    FileText,
    Layers,
    Plus,
    RefreshCw,
    Save,
    Search,
    UploadCloud,
    X,
} from 'lucide-react';
import React, { useCallback, useEffect, useMemo, useState } from 'react';

interface Category {
    id: number;
    name: string;
}

interface Tag {
    id: number;
    name: string;
}

interface SeoData {
    focus_keyword?: string | null;
    seo_title?: string | null;
    meta_description?: string | null;
    canonical_url?: string | null;
    noindex?: boolean;
}

interface ProductAttribute {
    id?: number;
    name: string;
    values: string[] | string;
    is_visible?: boolean;
    used_for_variations?: boolean;
}

interface Product {
    id: number;
    name: string;
    slug: string;
    category_id: number | null;
    type: string;
    short_description: string | null;
    description: string | null;
    status: 'published' | 'draft' | 'inactive';
    is_featured: boolean;
    regular_price: string;
    sale_price: string | null;
    sale_end_date?: string | null;
    points_price: number;
    sku: string | null;
    manage_stock: boolean;
    stock_quantity: number;
    stock_status: 'in_stock' | 'out_of_stock';
    weight?: string | null;
    length?: string | null;
    width?: string | null;
    height?: string | null;
    tax_status?: string | null;
    tax_rate?: string | null;
    shipping_fee?: string | null;
    virtual?: boolean;
    featured_image_full_url: string | null;
    images_full_urls?: string[];
    tags?: Tag[];
    seo?: SeoData | null;
    attributes?: ProductAttribute[];
    variations?: ProductVariation[];
}

interface Props {
    product: Product;
    categories: Category[];
    tags: Tag[];
    pointsPerDollar?: number;
    features?: Record<string, boolean>;
}

export default function EditProduct({ product, categories, tags, pointsPerDollar = 10, features }: Props) {
    // Master feature switch helper - a feature is ON unless explicitly false.
    const feat = (key: string): boolean => features?.[key] !== false;

    const showInventory = feat('inventory');
    const showVariable = feat('variable_products');
    const showAttributes = feat('attributes');
    const showVariations = showVariable || showAttributes;
    const showSeo = feat('seo');
    const showGallery = feat('gallery');
    const showFeaturedImage = feat('featured_image');
    const showShortDesc = feat('short_description');
    const showTax = feat('tax');
    const showVirtual = feat('virtual');
    const showPoints = feat('points_redemption');
    const showTags = feat('tags');

    const { props: pageProps } = usePage();
    const pageErrors = (pageProps && (pageProps as any).errors) || {};

    const form = useForm<any>({
        name: product.name,
        slug: product.slug,
        category_id: product.category_id ? String(product.category_id) : '',
        type: product.type,
        short_description: product.short_description || '',
        description: product.description || '',
        status: product.status,
        is_featured: product.is_featured,
        regular_price: product.regular_price,
        sale_price: product.sale_price || '',
        sale_end_date: product.sale_end_date || '',
        points_price: String(product.points_price),
        sku: product.sku || '',
        manage_stock: product.manage_stock,
        stock_quantity: String(product.stock_quantity),
        stock_status: product.stock_status,
        tax_status: product.tax_status || 'none',
        tax_rate: product.tax_rate || '',
        shipping_fee: product.shipping_fee || '',
        virtual: product.virtual || false,
        tag_ids: product.tags ? product.tags.map((t) => t.id) : [],
        featured_image: null as File | null,
        gallery_images: [] as File[],
        seo: {
            focus_keyword: product.seo?.focus_keyword || '',
            seo_title: product.seo?.seo_title || '',
            meta_description: product.seo?.meta_description || '',
            canonical_url: product.seo?.canonical_url || '',
            noindex: product.seo?.noindex || false,
        },
    });

    type TabKey = 'general' | 'inventory' | 'variations' | 'seo';
    const tabs = useMemo(() => {
        const list: { key: TabKey; label: string; icon: React.ReactNode }[] = [
            { key: 'general', label: 'General', icon: <FileText className="h-4 w-4" /> },
        ];

        if (showInventory) {
            list.push({ key: 'inventory', label: 'Inventory & Shipping', icon: <Box className="h-4 w-4" /> });
        }

        if (showVariations && (form.data.type === 'variable' || showAttributes)) {
            list.push({ key: 'variations', label: 'Attributes & Variations', icon: <Layers className="h-4 w-4" /> });
        }

        if (showSeo) {
            list.push({ key: 'seo', label: 'SEO Analysis', icon: <Search className="h-4 w-4" /> });
        }

        return list;
    }, [showInventory, showVariations, showSeo, form.data.type, showAttributes]);

    const [activeTab, setActiveTab] = useState<TabKey>('general');
    const [galleryFiles, setGalleryFiles] = useState<File[]>([]);
    const [tagSearch, setTagSearch] = useState('');
    const [isCreatingTag, setIsCreatingTag] = useState(false);

    const handleCreateTag = () => {
        if (!tagSearch.trim() || isCreatingTag) {
            return;
        }

        setIsCreatingTag(true);
        const nameToCreate = tagSearch.trim();
        router.post(
            '/ecommerce/tags',
            { name: nameToCreate },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page: any) => {
                    setTagSearch('');
                    setIsCreatingTag(false);
                    const newTags = page.props.tags as Tag[];
                    const justCreated = newTags.find((t) => t.name.toLowerCase() === nameToCreate.toLowerCase());

                    if (justCreated && !form.data.tag_ids.includes(justCreated.id)) {
                        form.setData('tag_ids', [...form.data.tag_ids, justCreated.id]);
                    }
                },
                onError: () => setIsCreatingTag(false),
            }
        );
    };

    const initialAttributes: AttributeItem[] = product.attributes && product.attributes.length > 0
        ? product.attributes.map((a) => ({
            name: a.name,
            values: Array.isArray(a.values) ? a.values : (typeof a.values === 'string' ? a.values.split('|').map((s) => s.trim()) : []),
            used_for_variations: a.used_for_variations ?? true,
        }))
        : [];

    const [attributesDraft, setAttributesDraft] = useState<{
        source: Product['attributes'];
        values: AttributeItem[];
    }>();
    const attributesList = attributesDraft && attributesDraft.source === product.attributes
        ? attributesDraft.values
        : initialAttributes;
    const [savingAttributes, setSavingAttributes] = useState(false);
    const [generatingVariations, setGeneratingVariations] = useState(false);
    const [addingManualVariation, setAddingManualVariation] = useState(false);

    const getValidAttributesPayload = () => {
        return attributesList
            .filter((attr) => attr.name.trim() !== '' && attr.values.length > 0)
            .map((a) => ({
                name: a.name.trim(),
                values: Array.isArray(a.values) ? a.values.join(' | ') : a.values,
                used_for_variations: a.used_for_variations ?? true,
            }));
    };

    const handleSaveAttributes = () => {
        const validAttributes = getValidAttributesPayload();
        setSavingAttributes(true);
        router.post(
            '/ecommerce/products/' + product.id + '/attributes',
            { attributes: validAttributes },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setSavingAttributes(false),
            }
        );
    };

    const handleGenerateVariations = () => {
        const validAttributes = getValidAttributesPayload();
        setGeneratingVariations(true);
        router.post(
            '/ecommerce/products/' + product.id + '/variations/generate',
            { attributes: validAttributes },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setGeneratingVariations(false),
            }
        );
    };

    const handleAddManualVariation = () => {
        setAddingManualVariation(true);
        router.post(
            '/ecommerce/products/' + product.id + '/variations/store',
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setAddingManualVariation(false),
            }
        );
    };

    const handleTagToggle = (tagId: number) => {
        const current = form.data.tag_ids as number[];

        if (current.includes(tagId)) {
            form.setData('tag_ids', current.filter((id) => id !== tagId));
        } else {
            form.setData('tag_ids', [...current, tagId]);
        }
    };

    const handleGalleryAdd = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files.length > 0) {
            const incoming = Array.from(e.target.files);
            const merged = [...galleryFiles, ...incoming];
            setGalleryFiles(merged);
            form.setData('gallery_images', merged);
        }

        e.target.value = '';
    };

    const [formToast, setFormToast] = useState<{ type: 'success' | 'error'; message: string } | null>(null);
    const flash = (pageProps as { flash?: { success?: string; error?: string } }).flash;
    const [dismissedFlash, setDismissedFlash] = useState<typeof flash>();
    const flashToast = useMemo(() => {
        if (!flash || flash === dismissedFlash) {
            return null;
        }

        if (flash.success) {
            return { type: 'success' as const, message: flash.success };
        }

        return flash.error ? { type: 'error' as const, message: flash.error } : null;
    }, [flash, dismissedFlash]);
    const toastMessage = formToast ?? flashToast;

    const dismissToast = useCallback(() => {
        setFormToast(null);
        setDismissedFlash(flash);
    }, [flash]);

    useEffect(() => {
        if (toastMessage) {
            const timer = setTimeout(dismissToast, 5000);

            return () => clearTimeout(timer);
        }
    }, [dismissToast, toastMessage]);

    const allErrors = { ...pageErrors, ...form.errors };

    const getTabErrorsCount = (tabKey: string): number => {
        const errorKeys = Object.keys(allErrors);

        if (errorKeys.length === 0) {
            return 0;
        }

        return errorKeys.filter((key) => {
            if (tabKey === 'general') {
                return [
                    'name',
                    'slug',
                    'type',
                    'regular_price',
                    'sale_price',
                    'sale_end_date',
                    'short_description',
                    'description',
                    'featured_image',
                    'gallery_images',
                    'status',
                    'is_featured',
                    'category_id',
                    'tag_ids',
                    'points_price',
                    'tax_status',
                    'tax_rate',
                    'virtual',
                    'downloadable',
                ].includes(key);
            }

            if (tabKey === 'inventory') {
                return [
                    'sku',
                    'manage_stock',
                    'stock_quantity',
                    'stock_status',
                    'weight',
                    'length',
                    'width',
                    'height',
                    'shipping_fee',
                ].includes(key);
            }

            if (tabKey === 'variations') {
                return (
                    key === 'attributes' ||
                    key.startsWith('attributes.') ||
                    key === 'variations' ||
                    key.startsWith('variations.') ||
                    key === 'attribute_values'
                );
            }

            if (tabKey === 'seo') {
                return (
                    key === 'seo' ||
                    key.startsWith('seo.') ||
                    key === 'seo_title' ||
                    key === 'meta_description' ||
                    key === 'focus_keyword' ||
                    key === 'canonical_url'
                );
            }

            return false;
        }).length;
    };

    const handleGalleryRemove = (index: number) => {
        const merged = galleryFiles.filter((_, idx) => idx !== index);
        setGalleryFiles(merged);
        form.setData('gallery_images', merged);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data: any) => ({
            ...data,
            attributes: showAttributes
                ? attributesList
                    .filter((attr) => attr.name.trim() !== '' && attr.values.length > 0)
                    .map((attr) => ({
                        name: attr.name.trim(),
                        values: Array.isArray(attr.values) ? attr.values.join(' | ') : attr.values,
                        used_for_variations: attr.used_for_variations ?? true,
                    }))
                : [],
        }));
        form.post('/ecommerce/products/' + product.id, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setFormToast({
                    type: 'success',
                    message: 'Product updated successfully.',
                });
            },
            onError: (errs) => {
                setFormToast({
                    type: 'error',
                    message: 'Validation error: Please review the highlighted tabs marked with "!"',
                });

                // Auto-switch to first tab that has an error
                const tabOrder: TabKey[] = ['general', 'inventory', 'variations', 'seo'];

                for (const t of tabOrder) {
                    const hasErr = Object.keys(errs).some((k) => {
                        if (t === 'general') {
                            return ['name', 'slug', 'type', 'regular_price', 'sale_price', 'short_description', 'description', 'featured_image', 'status', 'category_id'].includes(k);
                        }

                        if (t === 'inventory') {
                            return ['sku', 'weight', 'length', 'width', 'height', 'shipping_fee', 'stock_quantity', 'stock_status'].includes(k);
                        }

                        if (t === 'variations') {
                            return k === 'attributes' || k.startsWith('attributes.') || k === 'variations';
                        }

                        if (t === 'seo') {
                            return k === 'seo' || k.startsWith('seo.');
                        }

                        return false;
                    });

                    if (hasErr) {
                        setActiveTab(t);
                        break;
                    }
                }
            },
        });
    };

    const pointsRate = pointsPerDollar || 10;
    const calculatedPoints = form.data.regular_price
        ? Math.round(parseFloat(form.data.regular_price) * pointsRate)
        : 0;

    const existingGallery = product.images_full_urls || [];

    return (
        <AdminLayout>
            <Head title={'Edit Product - ' + product.name} />

            {/* Floating Toast Notification */}
            {toastMessage && (
                <div className="fixed top-5 right-5 z-50 flex items-center gap-3 rounded-lg border p-4 shadow-xl backdrop-blur-md transition-all duration-300 animate-in fade-in slide-in-from-top-3 max-w-md bg-white border-slate-200 text-slate-900 dark:bg-slate-900/95 dark:border-slate-700 dark:text-slate-100">
                    {toastMessage.type === 'success' ? (
                        <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-500" />
                    ) : (
                        <AlertCircle className="h-5 w-5 shrink-0 text-rose-500" />
                    )}
                    <span className="text-sm font-medium">{toastMessage.message}</span>
                    <button
                        type="button"
                        onClick={dismissToast}
                        className="ml-auto rounded p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-6 p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Button size="icon" variant="outline" asChild>
                            <Link href="/ecommerce/products">
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                                Edit Product: {product.name}
                            </h1>
                            <p className="font-mono text-xs text-slate-500">Slug: {product.slug}</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Button type="button" variant="outline" asChild>
                            <Link href="/ecommerce/products">Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-indigo-600 hover:bg-indigo-700">
                            <Save className="mr-2 h-4 w-4" /> Save Changes
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <div className="flex border-b border-slate-200 bg-white px-4 pt-2 dark:border-slate-800 dark:bg-slate-900 rounded-xl shadow-sm">
                            {tabs.map((tab) => {
                                const errorCount = getTabErrorsCount(tab.key);

                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setActiveTab(tab.key)}
                                        className={'flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-all ' + (
                                            activeTab === tab.key
                                                ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400'
                                                : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'
                                        )}
                                    >
                                        {tab.icon} {tab.label}
                                        {errorCount > 0 && (
                                            <span
                                                title={`${errorCount} error(s) in this tab`}
                                                className="flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white shadow-xs animate-pulse"
                                            >
                                                !
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>

                        {activeTab === 'general' && (
                            <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-1 sm:col-span-2">
                                        <Label htmlFor="name">Product Name *</Label>
                                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                                        <InputError message={form.errors.name || pageErrors.name} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="type">Product Type</Label>
                                        <select id="type" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700">
                                            <option value="simple">Simple Product</option>
                                            {showVariable && <option value="variable">Variable Product</option>}
                                            {feat('downloadable') && <option value="downloadable">Downloadable Product</option>}
                                        </select>
                                        <InputError message={form.errors.type || pageErrors.type} />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="regular_price">Regular Price *</Label>
                                        <Input id="regular_price" type="number" step="0.01" value={form.data.regular_price} onChange={(e) => form.setData('regular_price', e.target.value)} required />
                                        <InputError message={form.errors.regular_price || pageErrors.regular_price} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="sale_price">Sale Price (Optional)</Label>
                                        <Input id="sale_price" type="number" step="0.01" value={form.data.sale_price} onChange={(e) => form.setData('sale_price', e.target.value)} />
                                        <InputError message={form.errors.sale_price || pageErrors.sale_price} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="sale_end_date">Sale End Date (Optional)</Label>
                                        <Input id="sale_end_date" type="datetime-local" value={form.data.sale_end_date} onChange={(e) => form.setData('sale_end_date', e.target.value)} />
                                        <InputError message={form.errors.sale_end_date || pageErrors.sale_end_date} />
                                    </div>
                                </div>

                                {showPoints && (
                                    <div className="space-y-1 rounded-lg border border-indigo-100 bg-indigo-50/50 p-4 dark:border-indigo-900/40 dark:bg-indigo-950/20">
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="points_price" className="text-indigo-900 dark:text-indigo-300">Points Redemption Price</Label>
                                            <span className="text-xs text-indigo-600 dark:text-indigo-400">Auto: {calculatedPoints} pts</span>
                                        </div>
                                        <Input id="points_price" type="number" value={form.data.points_price} onChange={(e) => form.setData('points_price', e.target.value)} />
                                    </div>
                                )}

                                {showShortDesc && (
                                    <div className="space-y-1">
                                        <Label htmlFor="short_description">Short Description</Label>
                                        <textarea id="short_description" rows={2} value={form.data.short_description} onChange={(e) => form.setData('short_description', e.target.value)} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700" />
                                    </div>
                                )}

                                <div className="space-y-1">
                                    <Label htmlFor="description">Long Description</Label>
                                    <textarea id="description" rows={6} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700" />
                                </div>
                            </div>
                        )}

                        {activeTab === 'inventory' && showInventory && (
                            <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    {form.data.type === 'simple' && (
                                        <div className="space-y-1">
                                            <Label htmlFor="sku">SKU Code</Label>
                                            <Input
                                                id="sku"
                                                value={form.data.sku}
                                                onChange={(e) => form.setData('sku', e.target.value)}
                                                placeholder="e.g. RR-HELM-001"
                                            />
                                        </div>
                                    )}
                                    {form.data.manage_stock ? (
                                        <div className="space-y-1">
                                            <Label htmlFor="stock_quantity">Stock Quantity</Label>
                                            <Input
                                                id="stock_quantity"
                                                type="number"
                                                value={form.data.stock_quantity}
                                                onChange={(e) => form.setData('stock_quantity', e.target.value)}
                                            />
                                            <span className="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                                                ({Number(form.data.stock_quantity) > 0 ? 'Auto: In Stock' : 'Auto: Out of Stock'})
                                            </span>
                                        </div>
                                    ) : (
                                        <div className="space-y-1">
                                            <Label htmlFor="stock_status">Stock Status</Label>
                                            <select
                                                id="stock_status"
                                                value={form.data.stock_status}
                                                onChange={(e) => form.setData('stock_status', e.target.value)}
                                                className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"
                                            >
                                                <option value="in_stock">In Stock</option>
                                                <option value="out_of_stock">Out of Stock</option>
                                                <option value="on_backorder">On Backorder</option>
                                            </select>
                                        </div>
                                    )}
                                </div>

                                <div className="flex items-center gap-3 pt-2">
                                    <input type="checkbox" id="manage_stock" checked={form.data.manage_stock} onChange={(e) => form.setData('manage_stock', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                                    <Label htmlFor="manage_stock" className="cursor-pointer">Manage stock automatically based on orders</Label>
                                </div>

                                {showVirtual && (
                                    <div className="flex items-center gap-3">
                                        <input type="checkbox" id="virtual" checked={form.data.virtual} onChange={(e) => form.setData('virtual', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                                        <Label htmlFor="virtual" className="cursor-pointer">Virtual product (no shipping required)</Label>
                                    </div>
                                )}

                                {showTax && (
                                    <div className="pt-4 border-t border-slate-100 dark:border-slate-800 space-y-4">
                                        <h4 className="font-semibold text-slate-900 dark:text-slate-100 text-sm">
                                            Tax & Fees
                                        </h4>
                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <Label htmlFor="tax_status">Tax Status</Label>
                                                <select id="tax_status" value={form.data.tax_status} onChange={(e) => form.setData('tax_status', e.target.value)} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700">
                                                    <option value="taxable">Taxable</option>
                                                    <option value="shipping">Shipping only</option>
                                                    <option value="none">None</option>
                                                </select>
                                            </div>
                                            {form.data.tax_status !== 'none' && (
                                                <div className="space-y-1">
                                                    <Label htmlFor="tax_rate">Tax Rate (%)</Label>
                                                    <Input
                                                        id="tax_rate"
                                                        type="number"
                                                        step="0.01"
                                                        value={form.data.tax_rate}
                                                        onChange={(e) => form.setData('tax_rate', e.target.value)}
                                                        placeholder="e.g. 5.00"
                                                    />
                                                    {parseFloat(form.data.tax_rate) > 0 && (
                                                        <div className="mt-2 text-xs font-medium text-indigo-700 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-500/10 p-2 rounded">
                                                            <strong>Estimated Tax: </strong>
                                                            {form.data.tax_status === 'taxable' ? (
                                                                <span>${((parseFloat(form.data.sale_price) > 0 && parseFloat(form.data.sale_price) < parseFloat(form.data.regular_price) ? parseFloat(form.data.sale_price) : parseFloat(form.data.regular_price || 0)) * (parseFloat(form.data.tax_rate) / 100)).toFixed(2)} (on product price)</span>
                                                            ) : (
                                                                <span>${(parseFloat(form.data.shipping_fee || 0) * (parseFloat(form.data.tax_rate) / 100)).toFixed(2)} (on shipping fee)</span>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                )}

                                <div className="pt-4 border-t border-slate-100 dark:border-slate-800 space-y-4">
                                    <h4 className="font-semibold text-slate-900 dark:text-slate-100 text-sm">
                                        Weight & Shipping Dimensions
                                    </h4>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                        <div className="space-y-1">
                                            <Label htmlFor="weight">Weight (KG)</Label>
                                            <Input
                                                id="weight"
                                                type="number"
                                                step="0.01"
                                                value={form.data.weight}
                                                onChange={(e) => form.setData('weight', e.target.value)}
                                                placeholder="0.00"
                                            />
                                        </div>

                                        <div className="space-y-1">
                                            <Label>Dimensions (L×W×H) (CM)</Label>
                                            <div className="grid grid-cols-3 gap-2">
                                                <Input type="number" step="0.1" value={form.data.length} onChange={(e) => form.setData('length', e.target.value)} placeholder="L" title="Length (cm)" />
                                                <Input type="number" step="0.1" value={form.data.width} onChange={(e) => form.setData('width', e.target.value)} placeholder="W" title="Width (cm)" />
                                                <Input type="number" step="0.1" value={form.data.height} onChange={(e) => form.setData('height', e.target.value)} placeholder="H" title="Height (cm)" />
                                            </div>
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="shipping_fee">Flat Shipping Fee</Label>
                                            <Input
                                                id="shipping_fee"
                                                type="number"
                                                step="0.01"
                                                value={form.data.shipping_fee}
                                                onChange={(e) => form.setData('shipping_fee', e.target.value)}
                                                placeholder="0.00"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}

                        {activeTab === 'variations' && showVariations && (
                            <div className="space-y-6">
                                {showAttributes && (
                                    <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                        <AttributeManager attributes={attributesList} onChange={(values) => setAttributesDraft({ source: product.attributes, values })} productType={form.data.type} />
                                        <div className="flex flex-wrap gap-3 pt-2">
                                            <Button type="button" onClick={handleSaveAttributes} disabled={savingAttributes} variant="secondary">
                                                {savingAttributes ? 'Saving...' : 'Save Attributes'}
                                            </Button>
                                            {showVariable && (
                                                <>
                                                    <Button type="button" onClick={handleGenerateVariations} disabled={generatingVariations} className="bg-indigo-600 hover:bg-indigo-700">
                                                        <RefreshCw className={`mr-2 h-4 w-4 ${generatingVariations ? 'animate-spin' : ''}`} /> {generatingVariations ? 'Generating...' : 'Auto-Generate Variations'}
                                                    </Button>
                                                    <Button type="button" onClick={handleAddManualVariation} disabled={addingManualVariation} variant="outline">
                                                        <Plus className="mr-2 h-4 w-4" /> {addingManualVariation ? 'Adding...' : 'Add Manual Variation'}
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                )}

                                {form.data.type === 'variable' && (
                                    <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                        <div className="space-y-1 max-w-md">
                                            <Label htmlFor="sku_prefix">Parent Base SKU (Prefix)</Label>
                                            <Input
                                                id="sku_prefix"
                                                value={form.data.sku}
                                                onChange={(e) => form.setData('sku', e.target.value)}
                                                placeholder="e.g. RR-HELM"
                                            />
                                            <p className="text-[11px] text-slate-400">
                                                Base prefix used to automatically generate variation SKUs (e.g. RR-HELM-1).
                                            </p>
                                        </div>
                                    </div>
                                )}

                                {showVariable && (
                                    <div className="space-y-4">
                                        <div className="flex items-center justify-between">
                                            <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                                                Product Variations ({product.variations?.length || 0})
                                            </h3>
                                            <p className="text-xs text-slate-500">
                                                Each variation is an individual SKU with its own image, prices, weight, dimensions, and stock.
                                            </p>
                                        </div>
                                        {!product.variations || product.variations.length === 0 ? (
                                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
                                                <p className="py-2 text-sm text-slate-500">
                                                    No variations yet. Add attributes above and click "Generate Variations".
                                                </p>
                                            </div>
                                        ) : (
                                            <div className="space-y-4">
                                                {product.variations.map((v) => (
                                                    <VariationCard
                                                        key={v.id}
                                                        variation={v}
                                                        availableAttributes={attributesList}
                                                        allVariations={product.variations}
                                                    />
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}

                        {activeTab === 'seo' && showSeo && (
                            <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="space-y-1">
                                    <Label htmlFor="focus_keyword">Focus Keyword</Label>
                                    <Input id="focus_keyword" value={form.data.seo.focus_keyword} onChange={(e) => form.setData('seo', { ...form.data.seo, focus_keyword: e.target.value })} />
                                </div>
                                <div className="space-y-1">
                                    <div className="flex justify-between">
                                        <Label htmlFor="seo_title">SEO Title</Label>
                                        <span className="text-xs text-slate-400">{form.data.seo.seo_title.length} / 60 chars</span>
                                    </div>
                                    <Input id="seo_title" value={form.data.seo.seo_title} onChange={(e) => form.setData('seo', { ...form.data.seo, seo_title: e.target.value })} />
                                </div>
                                <div className="space-y-1">
                                    <div className="flex justify-between">
                                        <Label htmlFor="meta_description">Meta Description</Label>
                                        <span className="text-xs text-slate-400">{form.data.seo.meta_description.length} / 160 chars</span>
                                    </div>
                                    <textarea id="meta_description" rows={3} value={form.data.seo.meta_description} onChange={(e) => form.setData('seo', { ...form.data.seo, meta_description: e.target.value })} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700" />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="canonical_url">Canonical URL (Optional)</Label>
                                    <Input id="canonical_url" value={form.data.seo.canonical_url} onChange={(e) => form.setData('seo', { ...form.data.seo, canonical_url: e.target.value })} placeholder="https://..." />
                                </div>
                                <div className="flex items-center gap-3">
                                    <input type="checkbox" id="noindex" checked={form.data.seo.noindex} onChange={(e) => form.setData('seo', { ...form.data.seo, noindex: e.target.checked })} className="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                                    <Label htmlFor="noindex" className="cursor-pointer">Discourage search engines (noindex)</Label>
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="space-y-6">
                        <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <h3 className="font-semibold text-slate-900 dark:text-slate-100">Publish Settings</h3>
                            <div className="space-y-1">
                                <Label htmlFor="status">Product Status</Label>
                                <select id="status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value as any)} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700">
                                    <option value="published">Published</option>
                                    <option value="draft">Draft</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div className="flex items-center gap-3 pt-1">
                                <input type="checkbox" id="is_featured" checked={form.data.is_featured} onChange={(e) => form.setData('is_featured', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                                <Label htmlFor="is_featured" className="cursor-pointer">Mark as Featured Product</Label>
                            </div>
                        </div>

                        <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <h3 className="font-semibold text-slate-900 dark:text-slate-100">Organization</h3>
                            <div className="space-y-1">
                                <Label htmlFor="category_id">Category</Label>
                                <select id="category_id" value={form.data.category_id} onChange={(e) => form.setData('category_id', e.target.value)} className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700">
                                    <option value="">Uncategorized</option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </select>
                            </div>

                            {showTags && (
                                <div className="space-y-2">
                                    <Label>Tags</Label>
                                    <div className="flex items-center gap-2 pb-2">
                                        <Input
                                            type="text"
                                            placeholder="Search or add tag..."
                                            className="h-8 text-xs"
                                            value={tagSearch}
                                            onChange={(e) => setTagSearch(e.target.value)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter') {
                                                    e.preventDefault();
                                                    const exactMatch = tags.find(t => t.name.toLowerCase() === tagSearch.trim().toLowerCase());

                                                    if (exactMatch) {
                                                        if (!(form.data.tag_ids as number[]).includes(exactMatch.id)) {
                                                            handleTagToggle(exactMatch.id);
                                                        }

                                                        setTagSearch('');
                                                    } else {
                                                        handleCreateTag();
                                                    }
                                                }
                                            }}
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="h-8 text-xs shrink-0"
                                            disabled={isCreatingTag || !tagSearch.trim()}
                                            onClick={() => {
                                                const exactMatch = tags.find(t => t.name.toLowerCase() === tagSearch.trim().toLowerCase());

                                                if (exactMatch) {
                                                    if (!(form.data.tag_ids as number[]).includes(exactMatch.id)) {
                                                        handleTagToggle(exactMatch.id);
                                                    }

                                                    setTagSearch('');
                                                } else {
                                                    handleCreateTag();
                                                }
                                            }}
                                        >
                                            {isCreatingTag ? 'Adding...' : 'Add'}
                                        </Button>
                                    </div>
                                    {tags.filter(t => t.name.toLowerCase().includes(tagSearch.toLowerCase())).length > 0 ? (
                                        <div className="flex flex-wrap gap-2 max-h-36 overflow-y-auto">
                                            {tags.filter(t => t.name.toLowerCase().includes(tagSearch.toLowerCase())).map((t) => {
                                                const isSelected = (form.data.tag_ids as number[]).includes(t.id);

                                                return (
                                                    <button key={t.id} type="button" onClick={() => handleTagToggle(t.id)} className={'rounded-lg px-2.5 py-1 text-xs font-medium transition-all ' + (isSelected ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400')}>
                                                        {t.name}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    ) : (
                                        <p className="text-xs text-slate-500">
                                            {tags.length === 0 ? 'No tags available.' : 'No tags match your search.'}
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>

                        {showFeaturedImage && (
                            <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <ImageDropzone label="Featured Image" value={form.data.featured_image} existingUrl={product.featured_image_full_url} onChange={(file) => form.setData('featured_image', file)} />
                            </div>
                        )}

                        {showGallery && (
                            <div className="space-y-3 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <Label className="text-sm font-semibold text-slate-900 dark:text-slate-100">Gallery Images</Label>
                                {existingGallery.length > 0 && (
                                    <div className="grid grid-cols-3 gap-2">
                                        {existingGallery.map((url, idx) => (
                                            <div key={'ex-' + idx} className="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                                                <img src={url} alt={'gallery-existing-' + idx} className="h-20 w-full object-cover" />
                                            </div>
                                        ))}
                                    </div>
                                )}
                                <label className="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/50 p-4 text-center text-xs transition-all hover:border-indigo-400 dark:border-slate-700 dark:bg-slate-900/30">
                                    <UploadCloud className="mb-1 h-5 w-5 text-indigo-500" />
                                    <span className="font-medium text-indigo-600 dark:text-indigo-400">Add more gallery images</span>
                                    <input type="file" accept="image/*" multiple className="hidden" onChange={handleGalleryAdd} />
                                </label>
                                {galleryFiles.length > 0 && (
                                    <div className="grid grid-cols-3 gap-2">
                                        {galleryFiles.map((file, idx) => (
                                            <div key={idx} className="group relative overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                                                <img src={URL.createObjectURL(file)} alt={'gallery-new-' + idx} className="h-20 w-full object-cover" />
                                                <button type="button" onClick={() => handleGalleryRemove(idx)} className="absolute right-1 top-1 rounded-full bg-rose-600/90 p-0.5 text-white opacity-0 transition group-hover:opacity-100">
                                                    <X className="h-3 w-3" />
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </form>
        </AdminLayout>
    );
}
