import { router } from '@inertiajs/react';
import { Image as ImageIcon, Save, Trash2 } from 'lucide-react';
import React, { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AttributeItem } from '@/components/AttributeManager';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';

export interface ProductVariation {
    id: number;
    sku: string | null;
    regular_price: string;
    sale_price: string | null;
    points_price?: number;
    manage_stock: boolean;
    stock_quantity: number;
    stock_status: string;
    weight: string | null;
    length: string | null;
    width: string | null;
    height: string | null;
    image_url: string | null;
    image_full_url?: string | null;
    attribute_values: Record<string, string>;
}

interface Props {
    variation: ProductVariation;
    availableAttributes?: AttributeItem[];
    allVariations?: ProductVariation[];
}

export function VariationCard({ variation, availableAttributes, allVariations }: Props) {
    const [attributeValues, setAttributeValues] = useState<Record<string, string>>(variation.attribute_values || {});
    const [regularPrice, setRegularPrice] = useState(variation.regular_price || '');
    const [salePrice, setSalePrice] = useState(variation.sale_price || '');
    const [sku, setSku] = useState(variation.sku || '');
    const [weight, setWeight] = useState(variation.weight || '');
    const [length, setLength] = useState(variation.length || '');
    const [width, setWidth] = useState(variation.width || '');
    const [height, setHeight] = useState(variation.height || '');
    const [manageStock, setManageStock] = useState(variation.manage_stock ?? true);
    const [stockQuantity, setStockQuantity] = useState(String(variation.stock_quantity ?? 0));
    const [stockStatus, setStockStatus] = useState(variation.stock_status || 'in_stock');
    const [imageFile, setImageFile] = useState<File | null>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(variation.image_full_url || variation.image_url || null);
    const [isSaving, setIsSaving] = useState(false);

    const isDuplicate = React.useMemo(() => {
        if (!allVariations || Object.keys(attributeValues).length === 0) return false;

        const currentClean: Record<string, string> = {};
        Object.entries(attributeValues).forEach(([k, v]) => {
            if (v && v.trim() !== '') currentClean[k.toLowerCase()] = v.trim().toLowerCase();
        });

        if (Object.keys(currentClean).length === 0) return false;

        return allVariations.some((other) => {
            if (other.id === variation.id) return false;
            const otherClean: Record<string, string> = {};
            Object.entries(other.attribute_values || {}).forEach(([k, v]) => {
                if (v && String(v).trim() !== '') otherClean[k.toLowerCase()] = String(v).trim().toLowerCase();
            });

            if (Object.keys(otherClean).length !== Object.keys(currentClean).length) return false;

            return Object.keys(currentClean).every(
                (k) => otherClean[k] && otherClean[k] === currentClean[k]
            );
        });
    }, [allVariations, attributeValues, variation.id]);

    const handleAttributeChange = (name: string, value: string) => {
        setAttributeValues((prev) => ({
            ...prev,
            [name]: value,
        }));
    };

    const handleImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files[0]) {
            const file = e.target.files[0];
            setImageFile(file);
            setImagePreview(URL.createObjectURL(file));
        }
    };

    const handleSave = () => {
        if (isDuplicate) {
            alert('A variation with these exact attribute values already exists. Each variation must have a unique combination.');
            return;
        }

        setIsSaving(true);
        const formData = new FormData();
        formData.append('regular_price', regularPrice);
        if (salePrice) formData.append('sale_price', salePrice);
        if (sku) formData.append('sku', sku);
        if (weight) formData.append('weight', weight);
        if (length) formData.append('length', length);
        if (width) formData.append('width', width);
        if (height) formData.append('height', height);
        formData.append('manage_stock', manageStock ? '1' : '0');
        formData.append('stock_quantity', stockQuantity);
        formData.append('stock_status', stockStatus);
        formData.append('attribute_values', JSON.stringify(attributeValues));
        if (imageFile) formData.append('image', imageFile);

        router.post(`/ecommerce/variations/${variation.id}`, formData, {
            onFinish: () => setIsSaving(false),
            preserveScroll: true,
        });
    };

    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/ecommerce/variations/${variation.id}`, {
            preserveScroll: true,
            onFinish: () => setIsDeleting(false),
        });
    };

    const titleStr = Object.entries(attributeValues || {})
        .filter(([_, v]) => Boolean(v))
        .map(([k, v]) => `${k}: ${v}`)
        .join(' / ');

    return (
        <div className="rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900 transition-all">
            {/* Header Bar matching Screenshot */}
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/80 px-4 py-2.5 dark:border-slate-800 dark:bg-slate-800/50 rounded-t-xl">
                <div className="flex flex-wrap items-center gap-3">
                    {availableAttributes && availableAttributes.length > 0 ? (
                        availableAttributes
                            .filter((attr) => attr.name.trim() !== '')
                            .map((attr) => {
                                const currentVal = attributeValues[attr.name] || '';
                                return (
                                    <div key={attr.name} className="flex items-center gap-1.5">
                                        <span className="text-xs font-semibold capitalize text-slate-700 dark:text-slate-300">
                                            {attr.name}:
                                        </span>
                                        <select
                                            value={currentVal}
                                            onChange={(e) => handleAttributeChange(attr.name, e.target.value)}
                                            className="h-8 rounded-md border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                        >
                                            <option value="" className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">
                                                -- Select {attr.name} --
                                            </option>
                                            {attr.values.map((val) => (
                                                <option key={val} value={val} className="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">
                                                    {val}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                );
                            })
                    ) : (
                        <Badge variant="outline" className="border-slate-300 bg-white text-xs font-semibold capitalize text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                            {titleStr || `Variation SKU #${variation.id}`}
                        </Badge>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    {isDuplicate && (
                        <Badge variant="outline" className="border-rose-300 bg-rose-50 text-[11px] font-medium text-rose-600 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-400">
                            Duplicate Combination!
                        </Badge>
                    )}
                    <AlertDialog>
                        <AlertDialogTrigger asChild>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                className="h-8 w-8 text-rose-500 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                title="Delete Variation SKU"
                            >
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent className="max-w-md">
                            <AlertDialogHeader>
                                <AlertDialogTitle className="text-slate-900 dark:text-slate-100">
                                    Delete Product Variation?
                                </AlertDialogTitle>
                                <AlertDialogDescription className="text-sm text-slate-500 dark:text-slate-400">
                                    Are you sure you want to delete this variation SKU ({titleStr || variation.sku || `#${variation.id}`})? This action cannot be undone.
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter className="mt-4 gap-2">
                                <AlertDialogCancel className="border-slate-300 dark:border-slate-700">
                                    Cancel
                                </AlertDialogCancel>
                                <AlertDialogAction
                                    onClick={handleConfirmDelete}
                                    disabled={isDeleting}
                                    className="bg-rose-600 hover:bg-rose-700 text-white"
                                >
                                    {isDeleting ? 'Deleting...' : 'Delete Variation'}
                                </AlertDialogAction>
                            </AlertDialogFooter>
                        </AlertDialogContent>
                    </AlertDialog>
                </div>
            </div>

            {/* Content Body */}
            <div className="p-4 space-y-4">
                <div className="flex flex-col gap-4 sm:flex-row">
                    {/* Form Fields Grid */}
                    <div className="flex-1 space-y-3">

                        {/* Row 1: Regular Price & Sale Price */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    REGULAR PRICE ($ / ৳)
                                </Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    value={regularPrice}
                                    onChange={(e) => setRegularPrice(e.target.value)}
                                    placeholder="0.00"
                                    className="h-9 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    SALE PRICE ($ / ৳)
                                </Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    value={salePrice}
                                    onChange={(e) => setSalePrice(e.target.value)}
                                    placeholder="0.00"
                                    className="h-9 text-xs"
                                />
                            </div>
                        </div>

                        {/* Row 2: SKU, Weight (KG), Dimensions (L x W x H) (CM) */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="space-y-1">
                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    SKU
                                </Label>
                                <Input
                                    value={sku}
                                    onChange={(e) => setSku(e.target.value)}
                                    placeholder="SKU-CODE"
                                    className="h-9 text-xs font-mono"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    WEIGHT (KG)
                                </Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    value={weight}
                                    onChange={(e) => setWeight(e.target.value)}
                                    placeholder="0.00"
                                    className="h-9 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    DIMENSIONS (L×W×H) (CM)
                                </Label>
                                <div className="grid grid-cols-3 gap-1">
                                    <Input
                                        type="number"
                                        step="0.1"
                                        value={length}
                                        onChange={(e) => setLength(e.target.value)}
                                        placeholder="L"
                                        className="h-9 px-1.5 text-center text-xs"
                                        title="Length"
                                    />
                                    <Input
                                        type="number"
                                        step="0.1"
                                        value={width}
                                        onChange={(e) => setWidth(e.target.value)}
                                        placeholder="W"
                                        className="h-9 px-1.5 text-center text-xs"
                                        title="Width"
                                    />
                                    <Input
                                        type="number"
                                        step="0.1"
                                        value={height}
                                        onChange={(e) => setHeight(e.target.value)}
                                        placeholder="H"
                                        className="h-9 px-1.5 text-center text-xs"
                                        title="Height"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Row 3: Manage Stock & Stock Status */}
                        <div className="flex flex-col gap-3 pt-1 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    id={`manage_stock_${variation.id}`}
                                    checked={manageStock}
                                    onChange={(e) => setManageStock(e.target.checked)}
                                    className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                <Label htmlFor={`manage_stock_${variation.id}`} className="cursor-pointer text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                    MANAGE STOCK AUTOMATICALLY?
                                </Label>
                            </div>

                            {manageStock ? (
                                <div className="flex items-center gap-2">
                                    <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 shrink-0">
                                        STOCK QTY
                                    </Label>
                                    <Input
                                        type="number"
                                        value={stockQuantity}
                                        onChange={(e) => setStockQuantity(e.target.value)}
                                        className="h-8 w-24 text-xs"
                                    />
                                    <span className="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                                        ({Number(stockQuantity) > 0 ? 'Auto: In Stock' : 'Auto: Out of Stock'})
                                    </span>
                                </div>
                            ) : (
                                <div className="flex items-center gap-2">
                                    <Label className="text-[11px] font-bold uppercase tracking-wider text-slate-500 shrink-0">
                                        STOCK STATUS
                                    </Label>
                                    <select
                                        value={stockStatus}
                                        onChange={(e) => setStockStatus(e.target.value)}
                                        className="h-8 rounded-md border border-slate-300 bg-transparent px-2.5 text-xs font-medium dark:border-slate-700 dark:bg-slate-900"
                                    >
                                        <option value="in_stock">In Stock</option>
                                        <option value="out_of_stock">Out of Stock</option>
                                    </select>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Footer Action */}
                <div className="flex justify-end pt-2 border-t border-slate-100 dark:border-slate-800">
                    <Button
                        type="button"
                        size="sm"
                        onClick={handleSave}
                        disabled={isSaving}
                        className="bg-indigo-600 hover:bg-indigo-700 text-xs"
                    >
                        <Save className="mr-1.5 h-3.5 w-3.5" />
                        {isSaving ? 'Saving...' : 'Save Variation'}
                    </Button>
                </div>
            </div>
        </div>
    );
}
