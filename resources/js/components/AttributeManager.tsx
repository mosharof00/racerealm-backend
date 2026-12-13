import { Plus, X, Palette, Check } from 'lucide-react';
import React, { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export interface AttributeItem {
    name: string;
    values: string[];
    used_for_variations?: boolean;
}

interface AttributeManagerProps {
    attributes: AttributeItem[];
    onChange: (attributes: AttributeItem[]) => void;
    productType?: string;
}

const PRESET_COLORS = [
    { name: 'Red', hex: '#EF4444' },
    { name: 'Blue', hex: '#3B82F6' },
    { name: 'Green', hex: '#10B981' },
    { name: 'Black', hex: '#18181B' },
    { name: 'White', hex: '#FFFFFF', border: true },
    { name: 'Yellow', hex: '#F59E0B' },
    { name: 'Purple', hex: '#8B5CF6' },
    { name: 'Pink', hex: '#EC4899' },
    { name: 'Orange', hex: '#F97316' },
    { name: 'Teal', hex: '#14B8A6' },
    { name: 'Navy', hex: '#1E3A8A' },
    { name: 'Gray', hex: '#6B7280' },
];

const PRESET_SIZES = ['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL'];

export function AttributeManager({ attributes, onChange, productType }: AttributeManagerProps) {
    const [newValueInputs, setNewValueInputs] = useState<{ [key: number]: string }>({});
    const [pickerColors, setPickerColors] = useState<{ [key: number]: string }>({});

    const isSimple = productType === 'simple';

    const isColorAttribute = (name: string) => {
        return name.trim().toLowerCase().includes('color');
    };

    const isSizeAttribute = (name: string) => {
        return name.trim().toLowerCase().includes('size');
    };

    const handleAddAttribute = (suggestedName: string = '') => {
        onChange([
            ...attributes,
            {
                name: suggestedName,
                values: [],
                used_for_variations: !isSimple,
            },
        ]);
    };

    const handleRemoveAttribute = (index: number) => {
        const updated = attributes.filter((_, idx) => idx !== index);
        onChange(updated);
    };

    const handleUpdateName = (index: number, name: string) => {
        const updated = [...attributes];
        updated[index].name = name;
        onChange(updated);
    };

    const handleAddValue = (index: number, val: string) => {
        const trimmed = val.trim();

        if (!trimmed) {
            return;
        }

        const updated = [...attributes];

        if (isSimple) {
            updated[index].values = [trimmed];
        } else {
            if (!updated[index].values.includes(trimmed)) {
                updated[index].values = [...updated[index].values, trimmed];
            }
        }

        onChange(updated);

        setNewValueInputs((prev) => ({ ...prev, [index]: '' }));
    };

    const handleRemoveValue = (attrIndex: number, valIndex: number) => {
        const updated = [...attributes];
        updated[attrIndex].values = updated[attrIndex].values.filter((_, idx) => idx !== valIndex);
        onChange(updated);
    };

    const getColorHex = (valueName: string): string | null => {
        const found = PRESET_COLORS.find(
            (c) => c.name.toLowerCase() === valueName.trim().toLowerCase()
        );

        if (found) {
            return found.hex;
        }

        if (/^#([0-9A-F]{3}){1,2}$/i.test(valueName.trim())) {
            return valueName.trim();
        }

        return null;
    };

    return (
        <div className="space-y-6">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 className="font-semibold text-slate-900 dark:text-slate-100">
                        Product Attributes & Variations
                    </h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                        Add attributes like Color or Size. Use the color picker wheel/hex input or preset palette to add colors.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {attributes.length === 0 && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="text-xs"
                                onClick={() => handleAddAttribute('Color')}
                            >
                                <Palette className="mr-1 h-3.5 w-3.5 text-indigo-500" /> + Color
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="text-xs"
                                onClick={() => handleAddAttribute('Size')}
                            >
                                + Size
                            </Button>
                        </>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => handleAddAttribute()}
                        className="bg-indigo-600 hover:bg-indigo-700"
                    >
                        <Plus className="mr-1 h-3.5 w-3.5" /> Add Attribute
                    </Button>
                </div>
            </div>

            {attributes.length === 0 ? (
                <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50/50 p-8 text-center dark:border-slate-800 dark:bg-slate-900/30">
                    <p className="text-sm font-medium text-slate-600 dark:text-slate-400">
                        No attributes added yet.
                    </p>
                    <p className="mt-1 text-xs text-slate-400">
                        Click "Add Attribute" above to create variation attributes like Color or Size.
                    </p>
                </div>
            ) : (
                <div className="space-y-4">
                    {attributes.map((attr, attrIdx) => {
                        const isColor = isColorAttribute(attr.name);
                        const isSize = isSizeAttribute(attr.name);
                        const currentInput = newValueInputs[attrIdx] || '';
                        const currentColorHex = pickerColors[attrIdx] || '#3B82F6';

                        return (
                            <div
                                key={attrIdx}
                                className="space-y-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition-all dark:border-slate-800 dark:bg-slate-900"
                            >
                                {/* Row Header */}
                                <div className="flex items-center gap-3">
                                    <div className="w-1/3 min-w-[140px]">
                                        <Input
                                            placeholder="Attribute Name (e.g. Color)"
                                            value={attr.name}
                                            onChange={(e) => handleUpdateName(attrIdx, e.target.value)}
                                            className="font-medium text-slate-900 dark:text-slate-100"
                                        />
                                    </div>
                                    <div className="flex-1 flex items-center justify-end gap-3">
                                        {/* {isSimple ? (
                                            <span className="text-[11px] font-medium text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/40 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-900/50">
                                                Single Value (Simple Product)
                                            </span>
                                        ) : (
                                            <label className="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-400 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={attr.used_for_variations ?? true}
                                                    onChange={(e) => {
                                                        const updated = [...attributes];
                                                        updated[attrIdx].used_for_variations = e.target.checked;
                                                        onChange(updated);
                                                    }}
                                                    className="h-3.5 w-3.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                />
                                                Used for variations
                                            </label>
                                        )} */}
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="text-rose-500 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                            onClick={() => handleRemoveAttribute(attrIdx)}
                                        >
                                            <X className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </div>

                                {/* Active Tags List */}
                                <div className="flex flex-wrap items-center gap-2 pt-1">
                                    {attr.values.map((val, valIdx) => {
                                        const hex = isColor ? getColorHex(val) : null;

                                        return (
                                            <Badge
                                                key={valIdx}
                                                variant="secondary"
                                                className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg group transition-all"
                                            >
                                                {hex && (
                                                    <span
                                                        className="h-3 w-3 rounded-full border border-slate-300 dark:border-slate-600 shadow-xs shrink-0"
                                                        style={{ backgroundColor: hex }}
                                                    />
                                                )}
                                                <span>{val}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => handleRemoveValue(attrIdx, valIdx)}
                                                    className="ml-1 text-slate-400 hover:text-rose-600 transition-colors"
                                                >
                                                    <X className="h-3 w-3" />
                                                </button>
                                            </Badge>
                                        );
                                    })}

                                    {attr.values.length === 0 && (
                                        <span className="text-xs text-amber-600 dark:text-amber-400 font-medium">
                                            No values added yet. Add items below.
                                        </span>
                                    )}
                                </div>

                                {/* Helper Presets & Color Picker Section */}
                                <div className="space-y-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                                    {/* Color Picker Swatch Box + Hex Input (As requested in image) */}
                                    {isColor && (
                                        <div className="space-y-2">
                                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                                Color Picker & Swatch:
                                            </p>
                                            <div className="flex items-center gap-3">
                                                {/* Visual Color Square Swatch with hidden input[type=color] */}
                                                <div className="relative h-10 w-12 shrink-0 overflow-hidden rounded-lg border-2 border-slate-300 bg-white p-0.5 shadow-sm hover:border-indigo-500 dark:border-slate-700">
                                                    <div
                                                        className="h-full w-full rounded"
                                                        style={{ backgroundColor: currentColorHex }}
                                                    />
                                                    <input
                                                        type="color"
                                                        value={currentColorHex}
                                                        onChange={(e) =>
                                                            setPickerColors((prev) => ({
                                                                ...prev,
                                                                [attrIdx]: e.target.value,
                                                            }))
                                                        }
                                                        className="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                                                        title="Click to open color spectrum picker"
                                                    />
                                                </div>

                                                {/* Hex Code Input */}
                                                <Input
                                                    value={currentColorHex}
                                                    onChange={(e) =>
                                                        setPickerColors((prev) => ({
                                                            ...prev,
                                                            [attrIdx]: e.target.value,
                                                        }))
                                                    }
                                                    placeholder="#3B82F6"
                                                    className="w-36 font-mono text-sm uppercase"
                                                />

                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() => {
                                                        const matched = PRESET_COLORS.find(
                                                            (c) =>
                                                                c.hex.toLowerCase() ===
                                                                currentColorHex.toLowerCase()
                                                        );
                                                        const valToAdd = matched ? matched.name : currentColorHex;
                                                        handleAddValue(attrIdx, valToAdd);
                                                    }}
                                                    className="bg-indigo-600 hover:bg-indigo-700 text-xs"
                                                >
                                                    <Plus className="mr-1 h-3.5 w-3.5" /> Add Color
                                                </Button>
                                            </div>

                                            {/* Preset Swatches */}
                                            <div className="flex flex-wrap items-center gap-1.5 pt-1">
                                                {PRESET_COLORS.map((color) => {
                                                    const isSelected = attr.values.some(
                                                        (v) => v.toLowerCase() === color.name.toLowerCase()
                                                    );

                                                    return (
                                                        <button
                                                            key={color.name}
                                                            type="button"
                                                            onClick={() => {
                                                                setPickerColors((prev) => ({
                                                                    ...prev,
                                                                    [attrIdx]: color.hex,
                                                                }));

                                                                if (isSelected) {
                                                                    handleRemoveValue(
                                                                        attrIdx,
                                                                        attr.values.findIndex(
                                                                            (v) =>
                                                                                v.toLowerCase() ===
                                                                                color.name.toLowerCase()
                                                                        )
                                                                    );
                                                                } else {
                                                                    handleAddValue(attrIdx, color.name);
                                                                }
                                                            }}
                                                            className={`flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-medium border transition-all ${
                                                                isSelected
                                                                    ? 'border-indigo-600 bg-indigo-50 text-indigo-700 dark:border-indigo-500 dark:bg-indigo-950/60 dark:text-indigo-300'
                                                                    : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                                                            }`}
                                                        >
                                                            <span
                                                                className="h-3 w-3 rounded-full border border-slate-300 dark:border-slate-600 shadow-xs"
                                                                style={{ backgroundColor: color.hex }}
                                                            />
                                                            {color.name}
                                                            {isSelected && <Check className="h-3 w-3 ml-0.5 text-indigo-600 dark:text-indigo-400" />}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    )}

                                    {/* Size Quick Buttons */}
                                    {isSize && (
                                        <div className="space-y-1.5">
                                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                                Quick Size Presets:
                                            </p>
                                            <div className="flex flex-wrap gap-1.5">
                                                {PRESET_SIZES.map((size) => {
                                                    const isSelected = attr.values.includes(size);

                                                    return (
                                                        <button
                                                            key={size}
                                                            type="button"
                                                            onClick={() =>
                                                                isSelected
                                                                    ? handleRemoveValue(
                                                                          attrIdx,
                                                                          attr.values.indexOf(size)
                                                                      )
                                                                    : handleAddValue(attrIdx, size)
                                                            }
                                                            className={`rounded-lg px-2.5 py-1 text-xs font-semibold border transition-all ${
                                                                isSelected
                                                                    ? 'border-indigo-600 bg-indigo-600 text-white'
                                                                    : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                                                            }`}
                                                        >
                                                            {size}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    )}

                                    {/* Manual Text Add Input */}
                                    {!isColor && (
                                        <div className="flex items-center gap-2 pt-1">
                                            <Input
                                                placeholder={`Add ${attr.name || 'value'} one by one (Press Enter)`}
                                                value={currentInput}
                                                onChange={(e) =>
                                                    setNewValueInputs((prev) => ({
                                                        ...prev,
                                                        [attrIdx]: e.target.value,
                                                    }))
                                                }
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        handleAddValue(attrIdx, currentInput);
                                                    }
                                                }}
                                                className="flex-1 text-xs"
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="secondary"
                                                onClick={() => handleAddValue(attrIdx, currentInput)}
                                                className="text-xs"
                                            >
                                                <Plus className="mr-1 h-3.5 w-3.5" /> Add
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
