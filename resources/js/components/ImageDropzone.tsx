import { UploadCloud, X } from 'lucide-react';
import React, { useEffect, useRef, useState } from 'react';

interface ImageDropzoneProps {
    value?: File | string | null;
    onChange: (file: File | null) => void;
    label?: string;
    description?: string;
    existingUrl?: string | null;
    className?: string;
}

export function ImageDropzone({
    value,
    onChange,
    label = 'Featured Image',
    description = 'PNG, JPG, WEBP or GIF (max 10MB)',
    existingUrl,
    className = '',
}: ImageDropzoneProps) {
    const [isDragging, setIsDragging] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const imageRef = useRef<HTMLImageElement>(null);
    const localFile = value instanceof File;
    const displayUrl = typeof value === 'string' && value ? value : existingUrl;

    useEffect(() => {
        const image = imageRef.current;

        if (value instanceof File && image) {
            const url = URL.createObjectURL(value);
            image.src = url;

            return () => URL.revokeObjectURL(url);
        }
    }, [value]);

    const handleDragOver = (e: React.DragEvent) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDragging(true);
    };

    const handleDragLeave = (e: React.DragEvent) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDragging(false);
    };

    const handleDrop = (e: React.DragEvent) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDragging(false);

        if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            const file = e.dataTransfer.files[0];

            if (file.type.startsWith('image/')) {
                onChange(file);
            }
        }
    };

    const handleFileSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files.length > 0) {
            onChange(e.target.files[0]);
        }
    };

    const handleRemove = (e: React.MouseEvent) => {
        e.stopPropagation();
        onChange(null);

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    return (
        <div className={`space-y-2 ${className}`}>
            {label ? (
                <label className="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {label}
                </label>
            ) : null}

            <input
                ref={inputRef}
                type="file"
                accept="image/*"
                className="hidden"
                onChange={handleFileSelect}
            />

            {localFile || displayUrl ? (
                <div className="group relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50 p-2 transition-all dark:border-slate-800 dark:bg-slate-900/50">
                    <div className="relative flex h-52 w-full items-center justify-center overflow-hidden rounded-lg bg-slate-100/80 p-2 dark:bg-slate-800/50">
                        <img
                            ref={imageRef}
                            src={localFile ? undefined : displayUrl ?? undefined}
                            alt="Selected preview"
                            className="max-h-full max-w-full rounded-md object-contain transition-transform duration-300 group-hover:scale-105"
                        />
                        <div className="absolute inset-0 flex items-center justify-center gap-2 bg-slate-900/40 opacity-0 transition-opacity group-hover:opacity-100">
                            <button
                                type="button"
                                onClick={() => inputRef.current?.click()}
                                className="rounded-lg bg-white/90 px-3 py-1.5 text-xs font-semibold text-slate-800 transition hover:bg-white"
                            >
                                Change
                            </button>
                            <button
                                type="button"
                                onClick={handleRemove}
                                className="flex items-center gap-1 rounded-lg bg-red-600/90 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-red-600"
                            >
                                <X className="h-3.5 w-3.5" /> Remove
                            </button>
                        </div>
                    </div>
                    {value instanceof File ? (
                        <div className="mt-2 flex items-center justify-between px-1 text-xs text-slate-500 dark:text-slate-400">
                            <span className="max-w-[200px] truncate font-medium">{value.name}</span>
                            <span>{(value.size / (1024 * 1024)).toFixed(2)} MB</span>
                        </div>
                    ) : null}
                </div>
            ) : (
                <div
                    onDragOver={handleDragOver}
                    onDragLeave={handleDragLeave}
                    onDrop={handleDrop}
                    onClick={() => inputRef.current?.click()}
                    className={`relative flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed p-6 text-center transition-all duration-200 ${
                        isDragging
                            ? 'scale-[0.99] border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/30'
                            : 'border-slate-300 bg-slate-50/50 hover:border-indigo-400 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900/30 dark:hover:bg-slate-900/60'
                    }`}
                >
                    <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400">
                        <UploadCloud className="h-6 w-6" />
                    </div>
                    <p className="text-sm font-medium text-slate-700 dark:text-slate-200">
                        <span className="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                            Click to upload
                        </span>{' '}
                        or drag and drop
                    </p>
                    <p className="mt-1 text-xs text-slate-400 dark:text-slate-500">
                        {description}
                    </p>
                </div>
            )}
        </div>
    );
}
