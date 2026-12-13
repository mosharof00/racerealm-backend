import type { AttributeItem } from '@/components/AttributeManager';
import { AttributeManager } from '@/components/AttributeManager';
import { ImageDropzone } from '@/components/ImageDropzone';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link, useForm, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Box, FileText, Info, Layers, Save, Search, Sparkles, Trash2, UploadCloud, X } from 'lucide-react';
import React, { useMemo, useState } from 'react';

interface Category {
    id: number;
    name: string;
}

interface Tag {
    id: number;
    name: string;
}

interface Props {
    categories: Category[];
    tags: Tag[];
    pointsPerDollar?: number;
    features?: Record<string, boolean>;
}

export interface LocalVariationItem {
    key: string;
    attribute_values: Record<string, string>;
    sku: string;
    regular_price: string;
    sale_price: string;
    weight: string;
    length: string;
    width: string;
    height: string;
    manage_stock: boolean;
    stock_quantity: string;
    stock_status: string;
    image: File | null;
}

function generateVariationCombinations(attributes: AttributeItem[]): Record<string, string>[] {
    const activeAttrs = attributes.filter(
        (a) => a.name.trim() !== '' && a.values.length > 0 && (a.used_for_variations ?? true)
    );

    if (activeAttrs.length === 0) {
        return [];
    }

    let combinations: Record<string, string>[] = [{}];

    for (const attr of activeAttrs) {
        const next: Record<string, string>[] = [];

        for (const combo of combinations) {
            for (const val of attr.values) {
                next.push({ ...combo, [attr.name.trim()]: val });
            }
        }

        combinations = next;
    }

    return combinations;
}

export default function CreateProduct({ categories, tags, pointsPerDollar = 10, features }: Props) {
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

    type TabKey = 'general' | 'inventory' | 'variations' | 'seo';
    const tabs = useMemo(() => {
        const list: { key: TabKey; label: string; icon: React.ReactNode }[] = [
            { key: 'general', label: 'General', icon: <FileText className="h-4 w-4" /> },
        ];

        if (showInventory) {
            list.push({ key: 'inventory', label: 'Inventory & Shipping', icon: <Box className="h-4 w-4" /> });
        }

        if (showVariations) {
            list.push({ key: 'variations', label: 'Attributes & Variations', icon: <Layers className="h-4 w-4" /> });
        }

        if (showSeo) {
            list.push({ key: 'seo', label: 'SEO', icon: <Search className="h-4 w-4" /> });
        }

        return list;
    }, [showInventory, showVariations, showSeo]);

    const [activeTab, setActiveTab] = useState<TabKey>('general');

    const [attributesList, setAttributesList] = useState<AttributeItem[]>([]);
    const [variationsData, setVariationsData] = useState<LocalVariationItem[]>([]);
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

    const { props: pageProps } = usePage();
    const pageErrors = (pageProps && (pageProps as any).errors) || {};

    const form = useForm<any>({
        name: '',
        slug: '',
        category_id: '',
        type: 'simple',
        short_description: '',
        description: '',
        status: 'published',
        is_featured: false,
        regular_price: '',
        sale_price: '',
        sale_end_date: '',
        points_price: '',
        sku: '',
        manage_stock: true,
        stock_quantity: '10',
        stock_status: 'in_stock',
        weight: '',
        length: '',
        width: '',
        height: '',
        tax_status: 'none',
        tax_rate: '',
        shipping_fee: '',
        downloadable: false,
        virtual: false,
        tag_ids: [] as number[],
        featured_image: null as File | null,
        gallery_images: [] as File[],
        seo: {
            focus_keyword: '',
            seo_title: '',
            meta_description: '',
            canonical_url: '',
            noindex: false,
        },
    });

    const handleAttributesChange = (attributes: AttributeItem[]) => {
        setAttributesList(attributes);
        const combos = generateVariationCombinations(attributes);
        setVariationsData((prev) => {
            return combos.map((combo, idx) => {
                const key = Object.entries(combo)
                    .map(([k, v]) => k + ':' + v)
                    .join('|');

                const existing = prev.find((item) => item.key === key);

                if (existing) {
                    return existing;
                }

                const baseSku = form.data.sku ? form.data.sku + '-' + (idx + 1) : 'SKU-' + (idx + 1);

                return {
                    key,
                    attribute_values: combo,
                    sku: baseSku,
                    regular_price: form.data.regular_price || '',
                    sale_price: form.data.sale_price || '',
                    weight: form.data.weight || '',
                    length: form.data.length || '',
                    width: form.data.width || '',
                    height: form.data.height || '',
                    manage_stock: form.data.manage_stock,
                    stock_quantity: form.data.stock_quantity || '10',
                    stock_status: form.data.stock_status || 'in_stock',
                    image: null as File | null,
                };
            });
        });
    };

    const handleUpdateVariationItem = (index: number, field: keyof LocalVariationItem, val: any) => {
        setVariationsData((prev) => {
            const updated = [...prev];
            updated[index] = { ...updated[index], [field]: val };

            return updated;
        });
    };

    const handleRemoveVariationItem = (index: number) => {
        setVariationsData((prev) => prev.filter((_, idx) => idx !== index));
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
            variations: showVariable && data.type === 'variable' ? variationsData : [],
        }));
        form.post('/ecommerce/products', { forceFormData: true });
    };

    const pointsRate = pointsPerDollar || 10;
    const calculatedPoints = form.data.regular_price
        ? Math.round(parseFloat(form.data.regular_price) * pointsRate)
        : 0;

    return (
        <AdminLayout>
            <Head title="Create Product" />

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
                                Create New Product
                            </h1>
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                Add a product to your rewards store catalog.
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Button type="button" variant="outline" asChild>
                            <Link href="/ecommerce/products">Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-indigo-600 hover:bg-indigo-700">
                            <Save className="mr-2 h-4 w-4" /> Save Product
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <div className="flex border-b border-slate-200 bg-white px-4 pt-2 dark:border-slate-800 dark:bg-slate-900 rounded-xl shadow-sm">
                            {tabs.map((tab) => (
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
                                    {tab.key === 'variations' && form.data.type === 'variable' && variationsData.length > 0 && (
                                        <span className="ml-1 rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                            {variationsData.length}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>

                        {activeTab === 'general' && (
                            <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <Label htmlFor="name">Product Name *</Label>
                                        <Input
                                            id="name"
                                            value={form.data.name}
                                            onChange={(e) => form.setData('name', e.target.value)}
                                            placeholder="e.g. Race Realm Premium T-Shirt"
                                            required
                                        />
                                        <InputError message={form.errors.name || pageErrors.name} />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="type">Product Type</Label>
                                        <select
                                            id="type"
                                            value={form.data.type}
                                            onChange={(e) => form.setData('type', e.target.value)}
                                            className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"
                                        >
                                            <option value="simple">Simple Product</option>
                                            {showVariable && (
                                                <option value="variable">Variable Product (Color, Size, etc.)</option>
                                            )}
                                            {feat('downloadable') && (
                                                <option value="downloadable">Downloadable Product</option>
                                            )}
                                        </select>
                                        <InputError message={form.errors.type || pageErrors.type} />
                                    </div>
                                </div>

                                {showVariable && form.data.type === 'variable' && (
                                    <div className="flex items-start gap-3 rounded-lg border border-indigo-200 bg-indigo-50/70 p-3.5 text-xs text-indigo-900 dark:border-indigo-900/50 dark:bg-indigo-950/30 dark:text-indigo-200">
                                        <Info className="h-4 w-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" />
                                        <div>
                                            <p className="font-semibold">Variable Product Selected</p>
                                            <p className="mt-0.5 text-indigo-700 dark:text-indigo-300">
                                                Go to the <button type="button" onClick={() => setActiveTab('variations')} className="underline font-bold hover:text-indigo-900">Attributes && Variations</button> tab to configure attributes and per-variation SKU, price, weight, and dimensions.
                                            </p>
                                        </div>
                                    </div>
                                )}

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="regular_price">Regular Price *</Label>
                                        <Input
                                            id="regular_price"
                                            type="number"
                                            step="0.01"
                                            value={form.data.regular_price}
                                            onChange={(e) => form.setData('regular_price', e.target.value)}
                                            placeholder="49.99"
                                            required
                                        />
                                        <InputError message={form.errors.regular_price || pageErrors.regular_price} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="sale_price">Sale Price (Optional)</Label>
                                        <Input
                                            id="sale_price"
                                            type="number"
                                            step="0.01"
                                            value={form.data.sale_price}
                                            onChange={(e) => form.setData('sale_price', e.target.value)}
                                            placeholder="39.99"
                                        />
                                        <InputError message={form.errors.sale_price || pageErrors.sale_price} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="sale_end_date">Sale End Date (Optional)</Label>
                                        <Input
                                            id="sale_end_date"
                                            type="datetime-local"
                                            value={form.data.sale_end_date}
                                            onChange={(e) => form.setData('sale_end_date', e.target.value)}
                                        />
                                        <InputError message={form.errors.sale_end_date || pageErrors.sale_end_date} />
                                    </div>
                                </div>



                                {showPoints && (
                                    <div className="space-y-1 rounded-lg border border-indigo-100 bg-indigo-50/50 p-4 dark:border-indigo-900/40 dark:bg-indigo-950/20">
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="points_price" className="text-indigo-900 dark:text-indigo-300">
                                                Points Redemption Price
                                            </Label>
                                            <span className="text-xs text-indigo-600 dark:text-indigo-400">
                                                Auto: {calculatedPoints} pts
                                            </span>
                                        </div>
                                        <Input
                                            id="points_price"
                                            type="number"
                                            value={form.data.points_price}
                                            onChange={(e) => form.setData('points_price', e.target.value)}
                                            placeholder={'Leave empty to auto-calculate (' + calculatedPoints + ' pts)'}
                                        />
                                    </div>
                                )}

                                {showShortDesc && (
                                    <div className="space-y-1">
                                        <Label htmlFor="short_description">Short Description</Label>
                                        <textarea
                                            id="short_description"
                                            rows={2}
                                            value={form.data.short_description}
                                            onChange={(e) => form.setData('short_description', e.target.value)}
                                            className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                                            placeholder="One-line summary shown in listings"
                                        />
                                    </div>
                                )}

                                <div className="space-y-1">
                                    <Label htmlFor="description">Description</Label>
                                    <textarea
                                        id="description"
                                        rows={6}
                                        value={form.data.description}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                        className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
                                        placeholder="Full product details, specs, and features"
                                    />
                                </div>
                            </div>
                        )}

                        {activeTab === 'inventory' && showInventory && (
                            <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className={'grid grid-cols-1 gap-4 ' + (form.data.manage_stock ? 'sm:grid-cols-2' : '')}>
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
                                    <input
                                        type="checkbox"
                                        id="manage_stock"
                                        checked={form.data.manage_stock}
                                        onChange={(e) => form.setData('manage_stock', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300 text-indigo-600"
                                    />
                                    <Label htmlFor="manage_stock" className="cursor-pointer">
                                        Manage stock automatically based on orders
                                    </Label>
                                </div>

                                {showVirtual && (
                                    <div className="flex items-center gap-3">
                                        <input
                                            type="checkbox"
                                            id="virtual"
                                            checked={form.data.virtual}
                                            onChange={(e) => form.setData('virtual', e.target.checked)}
                                            className="h-4 w-4 rounded border-slate-300 text-indigo-600"
                                        />
                                        <Label htmlFor="virtual" className="cursor-pointer">
                                            Virtual product (no shipping required)
                                        </Label>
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
                                                <select
                                                    id="tax_status"
                                                    value={form.data.tax_status}
                                                    onChange={(e) => form.setData('tax_status', e.target.value)}
                                                    className="w-full rounded-md border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"
                                                >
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
                                    <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                        <AttributeManager attributes={attributesList} onChange={handleAttributesChange} productType={form.data.type} />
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

                                {showVariable && form.data.type === 'variable' ? (
                                    <div className="space-y-4">
                                        <div className="flex items-center justify-between">
                                            <div className="flex items-center gap-2">
                                                <Sparkles className="h-4 w-4 text-indigo-600 dark:text-indigo-400" />
                                                <h4 className="font-semibold text-slate-900 dark:text-slate-100 text-sm">
                                                    Product Variations ({variationsData.length})
                                                </h4>
                                            </div>
                                            <span className="text-xs text-slate-500">
                                                Customize prices, SKU, weight && dimensions per variation SKU.
                                            </span>
                                        </div>

                                        {variationsData.length === 0 ? (
                                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
                                                <p className="text-xs text-slate-500">
                                                    Add attributes above (e.g. Color with values Red, Green) to generate variation SKUs.
                                                </p>
                                            </div>
                                        ) : (
                                            <div className="space-y-4">
                                                {variationsData.map((item, idx) => {
                                                    const titleStr = Object.entries(item.attribute_values || {})
                                                        .map(([k, v]) => k.toLowerCase() + ': ' + v.toLowerCase())
                                                        .join(' / ');

                                                    return (
                                                        <div key={item.key} className="rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                                                            <div className="flex items-center justify-between border-b border-slate-100 bg-slate-50/80 px-4 py-2.5 dark:border-slate-800 dark:bg-slate-800/50 rounded-t-xl">
                                                                <Badge variant="outline" className="border-slate-300 bg-white text-xs font-semibold capitalize text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                                                    {titleStr}
                                                                </Badge>
                                                                <Button type="button" size="icon" variant="ghost" className="h-8 w-8 text-rose-500 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40" onClick={() => handleRemoveVariationItem(idx)}>
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            </div>

                                                            <div className="p-4 space-y-4">
                                                                <div className="flex flex-col gap-4 sm:flex-row">
                                                                    {/* Image Swatch Box */}
                                                                    {/* <div className="relative flex h-36 w-36 shrink-0 flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 text-center transition-all hover:border-indigo-500 dark:border-slate-700 dark:bg-slate-950">
                                                                        {item.image ? (
                                                                            <img
                                                                                src={URL.createObjectURL(item.image)}
                                                                                alt={titleStr}
                                                                                className="h-full w-full rounded-md object-cover"
                                                                            />
                                                                        ) : (
                                                                            <div className="flex flex-col items-center justify-center p-2 text-slate-400">
                                                                                <ImagePlus className="h-7 w-7 text-slate-400 mb-1" />
                                                                                <span className="text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                                                                                    SET IMAGE
                                                                                </span>
                                                                            </div>
                                                                        )}
                                                                        <input
                                                                            type="file"
                                                                            accept="image/*"
                                                                            onChange={(e) => {
                                                                                if (e.target.files && e.target.files[0]) {
                                                                                    handleUpdateVariationItem(idx, 'image', e.target.files[0]);
                                                                                }
                                                                            }}
                                                                            className="absolute inset-0 cursor-pointer opacity-0"
                                                                            title="Click to upload variation image"
                                                                        />
                                                                    </div> */}
                                                                    <div className="flex-1 space-y-3">
                                                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                                            <div className="space-y-1">
                                                                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">REGULAR PRICE</Label>
                                                                                <Input type="number" step="0.01" value={item.regular_price} onChange={(e) => handleUpdateVariationItem(idx, 'regular_price', e.target.value)} placeholder="0.00" className="h-9 text-xs" />
                                                                            </div>
                                                                            <div className="space-y-1">
                                                                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">SALE PRICE</Label>
                                                                                <Input type="number" step="0.01" value={item.sale_price} onChange={(e) => handleUpdateVariationItem(idx, 'sale_price', e.target.value)} placeholder="0.00" className="h-9 text-xs" />
                                                                            </div>
                                                                        </div>

                                                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                                                            <div className="space-y-1">
                                                                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">SKU</Label>
                                                                                <Input value={item.sku} onChange={(e) => handleUpdateVariationItem(idx, 'sku', e.target.value)} placeholder="SKU-CODE" className="h-9 text-xs font-mono" />
                                                                            </div>
                                                                            <div className="space-y-1">
                                                                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">WEIGHT (KG)</Label>
                                                                                <Input type="number" step="0.01" value={item.weight} onChange={(e) => handleUpdateVariationItem(idx, 'weight', e.target.value)} placeholder="0.00" className="h-9 text-xs" />
                                                                            </div>
                                                                            <div className="space-y-1">
                                                                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">DIMENSIONS (L×W×H)</Label>
                                                                                <div className="grid grid-cols-3 gap-1">
                                                                                    <Input type="number" step="0.1" value={item.length} onChange={(e) => handleUpdateVariationItem(idx, 'length', e.target.value)} placeholder="L" className="h-9 px-1.5 text-center text-xs" title="Length (cm)" />
                                                                                    <Input type="number" step="0.1" value={item.width} onChange={(e) => handleUpdateVariationItem(idx, 'width', e.target.value)} placeholder="W" className="h-9 px-1.5 text-center text-xs" title="Width (cm)" />
                                                                                    <Input type="number" step="0.1" value={item.height} onChange={(e) => handleUpdateVariationItem(idx, 'height', e.target.value)} placeholder="H" className="h-9 px-1.5 text-center text-xs" title="Height (cm)" />
                                                                                </div>
                                                                            </div>
                                                                        </div>

                                                                        <div className="flex flex-col gap-3 pt-1 sm:flex-row sm:items-center sm:justify-between">
                                                                            <div className="flex items-center gap-2">
                                                                                <input type="checkbox" id={'create_manage_stock_' + idx} checked={item.manage_stock} onChange={(e) => handleUpdateVariationItem(idx, 'manage_stock', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                                                                <Label htmlFor={'create_manage_stock_' + idx} className="cursor-pointer text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">MANAGE STOCK AUTOMATICALLY?</Label>
                                                                            </div>

                                                                            {item.manage_stock ? (
                                                                                <div className="flex items-center gap-2">
                                                                                    <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 shrink-0">STOCK QTY</Label>
                                                                                    <Input type="number" value={item.stock_quantity} onChange={(e) => handleUpdateVariationItem(idx, 'stock_quantity', e.target.value)} className="h-8 w-24 text-xs" />
                                                                                    <span className="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                                                                                        ({Number(item.stock_quantity) > 0 ? 'Auto: In Stock' : 'Auto: Out of Stock'})
                                                                                    </span>
                                                                                </div>
                                                                            ) : (
                                                                                <div className="flex items-center gap-2">
                                                                                    <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 shrink-0">STOCK STATUS</Label>
                                                                                    <select value={item.stock_status} onChange={(e) => handleUpdateVariationItem(idx, 'stock_status', e.target.value)} className="h-8 rounded-md border border-slate-300 bg-transparent px-2.5 text-xs font-medium dark:border-slate-700 dark:bg-slate-900">
                                                                                        <option value="in_stock">In Stock</option>
                                                                                        <option value="out_of_stock">Out of Stock</option>
                                                                                    </select>
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </div>
                                ) : (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900/40">
                                        <p className="font-medium text-slate-700 dark:text-slate-300">
                                            Note: Product type is currently set to <strong>Simple Product</strong>.
                                        </p>
                                        <p className="mt-1">
                                            To let customers pick options (Color, Size), change <strong>Product Type</strong> in the General tab to <strong>Variable Product</strong>.
                                        </p>
                                    </div>
                                )}
                            </div>
                        )}

                        {activeTab === 'seo' && showSeo && (
                            <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <div className="space-y-1">
                                    <Label htmlFor="focus_keyword">Focus Keyword</Label>
                                    <Input id="focus_keyword" value={form.data.seo.focus_keyword} onChange={(e) => form.setData('seo', { ...form.data.seo, focus_keyword: e.target.value })} placeholder="e.g. racing helmet" />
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
                                <ImageDropzone label="Featured Image" value={form.data.featured_image} onChange={(file) => form.setData('featured_image', file)} />
                            </div>
                        )}

                        {showGallery && (
                            <div className="space-y-3 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                <Label className="text-sm font-semibold text-slate-900 dark:text-slate-100">Gallery Images</Label>
                                <label className="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/50 p-4 text-center text-xs transition-all hover:border-indigo-400 dark:border-slate-700 dark:bg-slate-900/30">
                                    <UploadCloud className="mb-1 h-5 w-5 text-indigo-500" />
                                    <span className="font-medium text-indigo-600 dark:text-indigo-400">Add gallery images</span>
                                    <input type="file" accept="image/*" multiple className="hidden" onChange={handleGalleryAdd} />
                                </label>
                                {galleryFiles.length > 0 && (
                                    <div className="grid grid-cols-3 gap-2">
                                        {galleryFiles.map((file, idx) => (
                                            <div key={idx} className="group relative overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                                                <img src={URL.createObjectURL(file)} alt={'gallery-' + idx} className="h-20 w-full object-cover" />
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
