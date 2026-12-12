

export const getTagColor = (tag: string): string => {
    const lowercaseTag = tag.toLowerCase();

    if (lowercaseTag.includes('resilience') || lowercaseTag.includes('strength') || lowercaseTag.includes('courage')) {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30';
    }

    if (lowercaseTag.includes('duty') || lowercaseTag.includes('discipline') || lowercaseTag.includes('virtue')) {
        return 'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-300 border-blue-200 dark:border-blue-500/30';
    }

    if (lowercaseTag.includes('mortality') || lowercaseTag.includes('death') || lowercaseTag.includes('time')) {
        return 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300 border-rose-200 dark:border-rose-500/30';
    }

    if (lowercaseTag.includes('nature') || lowercaseTag.includes('universe') || lowercaseTag.includes('acceptance')) {
        return 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-300 border-green-200 dark:border-green-500/30';
    }

    if (lowercaseTag.includes('logic') || lowercaseTag.includes('reason') || lowercaseTag.includes('mind')) {
        return 'bg-indigo-100 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30';
    }

    if (lowercaseTag.includes('obstacle') || lowercaseTag.includes('adversity') || lowercaseTag.includes('control')) {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 border-amber-200 dark:border-amber-500/30';
    }

    return 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-800';
};
