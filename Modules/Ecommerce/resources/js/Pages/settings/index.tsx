import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';
import type { InertiaFormProps } from '@inertiajs/react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Coins, Edit3, Plus, Save, Settings, Trash2, Trophy, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';

type PointsConfig = {
    points_per_dollar: number;
    points_redemption_enabled: boolean;
    min_points_redeem: number;
};

type DeliveryConfig = {
    delivery_charge: number;
    free_delivery_threshold: number;
    delivery_enabled: boolean;
};

type RewardTier = {
    id: number;
    name: string;
    slug: string;
    min_points: number;
    color: string | null;
    status: string;
    is_active: boolean;
};

type PageProps = {
    pointsConfig: PointsConfig;
    deliveryConfig?: DeliveryConfig;
    tiers: RewardTier[];
    flash?: { success?: string; error?: string };
};

type ConfigFormData = {
    points_per_dollar: string;
    points_redemption_enabled: boolean;
    min_points_redeem: string;
};

type DeliveryFormData = {
    delivery_charge: string;
    free_delivery_threshold: string;
    delivery_enabled: boolean;
};

type TierFormData = {
    name: string;
    min_points: string;
    color: string;
    status: 'active' | 'inactive';
};

const emptyTierForm: TierFormData = {
    name: '',
    min_points: '0',
    color: '#3B82F6',
    status: 'active',
};

const routes = {
    updatePoints: '/ecommerce/settings/points',
    updateDelivery: '/ecommerce/settings/delivery',
    storeTier: '/ecommerce/settings/reward-tiers',
    updateTier: (id: number) => `/ecommerce/settings/reward-tiers/${id}`,
    destroyTier: (id: number) => `/ecommerce/settings/reward-tiers/${id}`,
};

export default function ShopSettingsIndex() {
    const { pointsConfig, deliveryConfig, tiers, flash } = usePage<PageProps>().props;

    const [activeTab, setActiveTab] = useState<'points' | 'delivery' | 'reward-tiers'>('points');
    const [dismissedSuccess, setDismissedSuccess] = useState<string | null>(null);
    const showSuccess =
        Boolean(flash?.success) && flash?.success !== dismissedSuccess;

    // Points Config Form
    const pointsForm = useForm<ConfigFormData>({
        points_per_dollar: String(pointsConfig.points_per_dollar ?? 10),
        points_redemption_enabled: Boolean(pointsConfig.points_redemption_enabled),
        min_points_redeem: String(pointsConfig.min_points_redeem ?? 100),
    });

    useEffect(() => {
        pointsForm.setData({
            points_per_dollar: String(pointsConfig.points_per_dollar ?? 10),
            points_redemption_enabled: Boolean(pointsConfig.points_redemption_enabled),
            min_points_redeem: String(pointsConfig.min_points_redeem ?? 100),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pointsConfig]);

    const submitPoints = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setDialogMode('confirm-points');
    };

    const confirmUpdatePoints = () => {
        pointsForm.post(routes.updatePoints, {
            preserveScroll: true,
            onSuccess: closeDialog,
        });
    };

    // Delivery Config Form
    const deliveryForm = useForm<DeliveryFormData>({
        delivery_charge: String(deliveryConfig?.delivery_charge ?? 0),
        free_delivery_threshold: String(deliveryConfig?.free_delivery_threshold ?? 0),
        delivery_enabled: Boolean(deliveryConfig?.delivery_enabled ?? true),
    });

    useEffect(() => {
        deliveryForm.setData({
            delivery_charge: String(deliveryConfig?.delivery_charge ?? 0),
            free_delivery_threshold: String(deliveryConfig?.free_delivery_threshold ?? 0),
            delivery_enabled: Boolean(deliveryConfig?.delivery_enabled ?? true),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [deliveryConfig]);

    const submitDelivery = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setDialogMode('confirm-delivery');
    };

    const confirmUpdateDelivery = () => {
        deliveryForm.post(routes.updateDelivery, {
            preserveScroll: true,
            onSuccess: closeDialog,
        });
    };

    // Reward Tier & Config Dialogs State
    type DialogMode = 'create' | 'edit' | 'delete' | 'confirm-points' | 'confirm-delivery' | null;
    const [dialogMode, setDialogMode] = useState<DialogMode>(null);
    const [activeTier, setActiveTier] = useState<RewardTier | null>(null);

    const tierForm = useForm<TierFormData>({ ...emptyTierForm });

    const openCreateTier = () => {
        tierForm.setData({ ...emptyTierForm });
        tierForm.clearErrors();
        setActiveTier(null);
        setDialogMode('create');
    };

    const openEditTier = (tier: RewardTier) => {
        tierForm.setData({
            name: tier.name,
            min_points: String(tier.min_points),
            color: tier.color ?? '#3B82F6',
            status: tier.is_active ? 'active' : 'inactive',
        });
        tierForm.clearErrors();
        setActiveTier(tier);
        setDialogMode('edit');
    };

    const openDeleteTier = (tier: RewardTier) => {
        setActiveTier(tier);
        setDialogMode('delete');
    };

    const closeDialog = () => {
        setDialogMode(null);
        setActiveTier(null);
    };

    const submitCreateTier = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        tierForm.post(routes.storeTier, {
            preserveScroll: true,
            onSuccess: closeDialog,
        });
    };

    const submitEditTier = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();

        if (!activeTier) {
            return;
        }

        tierForm.patch(routes.updateTier(activeTier.id), {
            preserveScroll: true,
            onSuccess: closeDialog,
        });
    };

    const confirmDeleteTier = () => {
        if (!activeTier) {
            return;
        }

        router.delete(routes.destroyTier(activeTier.id), {
            preserveScroll: true,
            onSuccess: closeDialog,
        });
    };

    return (
        <AdminLayout title="Shop Settings">
            <Head title="Shop Settings" />

            <div className="mx-auto max-w-5xl space-y-8">
                {/* Header Banner */}
                <section className="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div className="absolute -right-24 -top-24 h-48 w-48 rounded-full bg-amber-200/60 blur-3xl dark:bg-amber-500/10" />
                    <div className="absolute -bottom-24 -left-24 h-48 w-48 rounded-full bg-blue-200/60 blur-3xl dark:bg-blue-500/10" />
                    <div className="relative space-y-2">
                        <p className="text-xs font-semibold uppercase tracking-[0.3em] text-slate-500 dark:text-slate-400">
                            Ecommerce
                        </p>
                        <h1 className="flex items-center gap-2 text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">
                            <Settings className="h-7 w-7 text-amber-500" />
                            Shop Settings
                        </h1>
                        <p className="max-w-2xl text-sm text-slate-600 dark:text-slate-300">
                            Manage points configuration, delivery settings, and reward tiers for your store.
                        </p>
                    </div>
                </section>

                {flash?.success && showSuccess ? (
                    <div className="flex items-start justify-between gap-3 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <span>{flash.success}</span>
                        <button
                            type="button"
                            onClick={() => setDismissedSuccess(flash?.success ?? null)}
                            className="rounded p-1 text-emerald-700 transition hover:text-emerald-900 dark:text-emerald-400/80"
                            aria-label="Dismiss"
                        >
                            <X className="h-4 w-4" />
                        </button>
                    </div>
                ) : null}

                {/* Tabs */}
                <div className="flex items-center border-b border-slate-200 dark:border-slate-800">
                    <button
                        type="button"
                        onClick={() => setActiveTab('points')}
                        className={`flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors ${
                            activeTab === 'points'
                                ? 'border-amber-500 text-amber-600 dark:text-amber-400'
                                : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'
                        }`}
                    >
                        <Coins className="h-4 w-4" />
                        Points & Redemption
                    </button>
                    {/* <button
                        type="button"
                        onClick={() => setActiveTab('delivery')}
                        className={`flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors ${
                            activeTab === 'delivery'
                                ? 'border-amber-500 text-amber-600 dark:text-amber-400'
                                : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'
                        }`}
                    >
                        <Truck className="h-4 w-4" />
                        Delivery Settings
                    </button> */}
                    <button
                        type="button"
                        onClick={() => setActiveTab('reward-tiers')}
                        className={`flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors ${
                            activeTab === 'reward-tiers'
                                ? 'border-amber-500 text-amber-600 dark:text-amber-400'
                                : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'
                        }`}
                    >
                        <Trophy className="h-4 w-4" />
                        Reward Tiers ({tiers.length})
                    </button>
                </div>

                {/* Tab 1: Points Config */}
                {activeTab === 'points' && (
                    <form
                        onSubmit={submitPoints}
                        className="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="points_per_dollar">
                                Points per dollar <span className="text-red-500">*</span>
                            </Label>
                            <Input
                                id="points_per_dollar"
                                type="number"
                                min={0}
                                step="0.01"
                                value={pointsForm.data.points_per_dollar}
                                onChange={(e) => pointsForm.setData('points_per_dollar', e.target.value)}
                                className={pointsForm.errors.points_per_dollar ? 'border-red-500' : ''}
                            />
                            <p className="text-xs text-slate-400">
                                How many points equal $1 (used to convert item price to points cost).
                            </p>
                            {pointsForm.errors.points_per_dollar ? (
                                <p className="text-xs text-red-500">{pointsForm.errors.points_per_dollar}</p>
                            ) : null}
                        </div>

                        {/* <div className="space-y-1.5">
                            <Label htmlFor="min_points_redeem">
                                Minimum points to redeem <span className="text-red-500">*</span>
                            </Label>
                            <Input
                                id="min_points_redeem"
                                type="number"
                                min={0}
                                value={pointsForm.data.min_points_redeem}
                                onChange={(e) => pointsForm.setData('min_points_redeem', e.target.value)}
                                className={pointsForm.errors.min_points_redeem ? 'border-red-500' : ''}
                            />
                            <p className="text-xs text-slate-400">
                                The lowest points balance a user needs before they can pay with points.
                            </p>
                            {pointsForm.errors.min_points_redeem ? (
                                <p className="text-xs text-red-500">{pointsForm.errors.min_points_redeem}</p>
                            ) : null}
                        </div> */}

                        {/* <div className="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-3 dark:border-slate-800">
                            <div>
                                <p className="text-sm font-medium text-slate-700 dark:text-slate-300">
                                    Points redemption enabled
                                </p>
                                <p className="text-xs text-slate-400">
                                    Allow users to purchase shop items using points.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => pointsForm.setData('points_redemption_enabled', !pointsForm.data.points_redemption_enabled)}
                                className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none ${
                                    pointsForm.data.points_redemption_enabled ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'
                                }`}
                                role="switch"
                                aria-checked={pointsForm.data.points_redemption_enabled}
                            >
                                <span
                                    className={`pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${
                                        pointsForm.data.points_redemption_enabled ? 'translate-x-4' : 'translate-x-0'
                                    }`}
                                />
                            </button>
                        </div> */}

                        <div className="flex justify-end">
                            <Button type="submit" disabled={pointsForm.processing} className="gap-1.5">
                                <Save className="h-4 w-4" />
                                {pointsForm.processing ? 'Saving...' : 'Save Configuration'}
                            </Button>
                        </div>
                    </form>
                )}

                {/* Tab 2: Delivery Settings */}
                {activeTab === 'delivery' && (
                    <form
                        onSubmit={submitDelivery}
                        className="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="delivery_charge">
                                Delivery Charge ($) <span className="text-red-500">*</span>
                            </Label>
                            <Input
                                id="delivery_charge"
                                type="number"
                                min={0}
                                step="0.01"
                                value={deliveryForm.data.delivery_charge}
                                onChange={(e) => deliveryForm.setData('delivery_charge', e.target.value)}
                                placeholder="0.00"
                                className={deliveryForm.errors.delivery_charge ? 'border-red-500' : ''}
                            />
                            <p className="text-xs text-slate-400">
                                Flat delivery charge applied to orders at checkout.
                            </p>
                            {deliveryForm.errors.delivery_charge ? (
                                <p className="text-xs text-red-500">{deliveryForm.errors.delivery_charge}</p>
                            ) : null}
                        </div>

                        {/* <div className="space-y-1.5">
                            <Label htmlFor="free_delivery_threshold">
                                Free Delivery Minimum Order Amount ($)
                            </Label>
                            <Input
                                id="free_delivery_threshold"
                                type="number"
                                min={0}
                                step="0.01"
                                value={deliveryForm.data.free_delivery_threshold}
                                onChange={(e) => deliveryForm.setData('free_delivery_threshold', e.target.value)}
                                placeholder="0.00"
                                className={deliveryForm.errors.free_delivery_threshold ? 'border-red-500' : ''}
                            />
                            <p className="text-xs text-slate-400">
                                Orders with a subtotal equal to or greater than this amount will have free delivery ($0.00 fee). Set to 0 to disable free delivery threshold.
                            </p>
                            {deliveryForm.errors.free_delivery_threshold ? (
                                <p className="text-xs text-red-500">{deliveryForm.errors.free_delivery_threshold}</p>
                            ) : null}
                        </div> */}

                         {/* <div className="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-3 dark:border-slate-800">
                            <div>
                                <p className="text-sm font-medium text-slate-700 dark:text-slate-300">
                                    Enable Delivery Fee
                                </p>
                                <p className="text-xs text-slate-400">
                                    Calculate and apply delivery charges during checkout.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => deliveryForm.setData('delivery_enabled', !deliveryForm.data.delivery_enabled)}
                                className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none ${
                                    deliveryForm.data.delivery_enabled ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'
                                }`}
                                role="switch"
                                aria-checked={deliveryForm.data.delivery_enabled}
                            >
                                <span
                                    className={`pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${
                                        deliveryForm.data.delivery_enabled ? 'translate-x-4' : 'translate-x-0'
                                    }`}
                                />
                            </button>
                        </div>  */}

                        <div className="flex justify-end">
                            <Button type="submit" disabled={deliveryForm.processing} className="gap-1.5">
                                <Save className="h-4 w-4" />
                                {deliveryForm.processing ? 'Saving...' : 'Save Configuration'}
                            </Button>
                        </div>
                    </form>
                )}

                {/* Tab 3: Reward Tiers */}
                {activeTab === 'reward-tiers' && (
                    <div className="space-y-4">
                        <div className="flex justify-end">
                            <Button onClick={openCreateTier} className="gap-1.5">
                                <Plus className="h-4 w-4" />
                                Add Tier
                            </Button>
                        </div>

                        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead className="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-[0.2em] text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                        <tr>
                                            <th className="px-4 py-4 text-left">Tier</th>
                                            <th className="px-4 py-4 text-left">Min Points</th>
                                            <th className="px-4 py-4 text-left">Status</th>
                                            <th className="px-4 py-4 text-left">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {tiers.length > 0 ? (
                                            tiers.map((tier) => (
                                                <tr
                                                    key={tier.id}
                                                    className="border-b border-slate-100 transition-colors last:border-b-0 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50 dark:hover:bg-slate-800/25"
                                                >
                                                    <td className="px-4 py-4">
                                                        <div className="flex items-center gap-2">
                                                            <div
                                                                className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white"
                                                                style={{ backgroundColor: tier.color ?? '#3B82F6' }}
                                                            >
                                                                <Trophy className="h-4 w-4" />
                                                            </div>
                                                            <span className="font-semibold text-slate-900 dark:text-white">
                                                                {tier.name}
                                                            </span>
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-4">
                                                        <span className="font-mono text-sm text-slate-600 dark:text-slate-300">
                                                            {tier.min_points.toLocaleString()}
                                                            <span className="ml-1 text-slate-400">pts</span>
                                                        </span>
                                                    </td>

                                                    <td className="px-4 py-4">
                                                        <Badge
                                                            variant="outline"
                                                            className={
                                                                tier.is_active
                                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-400'
                                                                    : 'border-slate-200 bg-slate-100 text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400'
                                                            }
                                                        >
                                                            {tier.is_active ? 'Active' : 'Inactive'}
                                                        </Badge>
                                                    </td>

                                                    <td className="px-4 py-4">
                                                        <div className="flex items-center gap-2">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="gap-1.5"
                                                                onClick={() => openEditTier(tier)}
                                                            >
                                                                <Edit3 className="h-3.5 w-3.5" />
                                                                Edit
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="gap-1.5 border-red-200 text-red-600 hover:bg-red-50 dark:border-red-500/20 dark:text-red-400 dark:hover:bg-red-500/10"
                                                                onClick={() => openDeleteTier(tier)}
                                                            >
                                                                <Trash2 className="h-3.5 w-3.5" />
                                                                Delete
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={4} className="px-4 py-20 text-center">
                                                    <div className="flex flex-col items-center gap-4">
                                                        <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-100 to-blue-100 dark:from-amber-500/10 dark:to-blue-500/10">
                                                            <Trophy className="h-8 w-8 text-amber-500 dark:text-amber-400" />
                                                        </div>
                                                        <div className="space-y-1">
                                                            <p className="font-semibold text-slate-900 dark:text-white">
                                                                No reward tiers yet
                                                            </p>
                                                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                                                Add your first tier to power the loyalty program.
                                                            </p>
                                                        </div>
                                                        <Button onClick={openCreateTier} className="mt-2 gap-1.5">
                                                            <Plus className="h-4 w-4" />
                                                            Add Tier
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Create Tier Dialog */}
            <Dialog open={dialogMode === 'create'} onOpenChange={(open) => {
                if (!open) {
                    closeDialog();
                }
            }}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Add Reward Tier</DialogTitle>
                        <DialogDescription>
                            Create a new loyalty tier. Each tier must use a unique minimum points value.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitCreateTier} className="space-y-4">
                        <TierFormFields form={tierForm} />
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={closeDialog}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={tierForm.processing}>
                                {tierForm.processing ? 'Saving...' : 'Create Tier'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Tier Dialog */}
            <Dialog open={dialogMode === 'edit'} onOpenChange={(open) => {
                if (!open) {
                    closeDialog();
                }
            }}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Edit Reward Tier</DialogTitle>
                        <DialogDescription>
                            Update the details for{' '}
                            <span className="font-semibold text-slate-900 dark:text-white">
                                {activeTier?.name}
                            </span>
                            .
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitEditTier} className="space-y-4">
                        <TierFormFields form={tierForm} />
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={closeDialog}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={tierForm.processing}>
                                {tierForm.processing ? 'Saving...' : 'Save Changes'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Delete Tier Dialog */}
            <Dialog open={dialogMode === 'delete'} onOpenChange={(open) => {
                if (!open) {
                    closeDialog();
                }
            }}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete Reward Tier</DialogTitle>
                        <DialogDescription>
                            This action cannot be undone. The tier will be permanently removed.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm dark:border-rose-900/50 dark:bg-rose-900/20">
                        <p className="font-semibold text-rose-900 dark:text-rose-300">
                            {activeTier?.name}
                        </p>
                        <p className="mt-0.5 text-xs italic text-rose-700 dark:text-rose-400">
                            Unlocks at {activeTier?.min_points.toLocaleString()} pts
                        </p>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={closeDialog}>
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={confirmDeleteTier}>
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Confirm Points Config Dialog */}
            <Dialog open={dialogMode === 'confirm-points'} onOpenChange={(open) => {
                if (!open) {
                    closeDialog();
                }
            }}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Confirm Points Configuration Update</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to save these changes to the points configuration? This will update system settings.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={closeDialog}>
                            Cancel
                        </Button>
                        <Button disabled={pointsForm.processing} onClick={confirmUpdatePoints}>
                            {pointsForm.processing ? 'Saving...' : 'Confirm & Save'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Confirm Delivery Config Dialog */}
            <Dialog open={dialogMode === 'confirm-delivery'} onOpenChange={(open) => {
                if (!open) {
                    closeDialog();
                }
            }}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Confirm Delivery Configuration Update</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to save these changes to the delivery configuration? This will update system environment settings.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={closeDialog}>
                            Cancel
                        </Button>
                        <Button disabled={deliveryForm.processing} onClick={confirmUpdateDelivery}>
                            {deliveryForm.processing ? 'Saving...' : 'Confirm & Save'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}

function TierFormFields({ form }: { form: InertiaFormProps<TierFormData> }) {
    return (
        <>
            <div className="space-y-1.5">
                <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Name <span className="text-red-500">*</span>
                </label>
                <Input
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    placeholder="e.g. Bronze"
                    className={form.errors.name ? 'border-red-500' : ''}
                />
                {form.errors.name ? (
                    <p className="text-xs text-red-500">{form.errors.name}</p>
                ) : null}
            </div>

            <div className="space-y-1.5">
                <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Minimum Points <span className="text-red-500">*</span>
                </label>
                <Input
                    type="number"
                    min={0}
                    value={form.data.min_points}
                    onChange={(e) => form.setData('min_points', e.target.value)}
                    placeholder="e.g. 5000"
                    className={form.errors.min_points ? 'border-red-500' : ''}
                />
                <p className="text-xs text-slate-400">
                    Must be unique. Tiers are ordered by this value.
                </p>
                {form.errors.min_points ? (
                    <p className="text-xs text-red-500">{form.errors.min_points}</p>
                ) : null}
            </div>

            <div className="space-y-1.5">
                <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Badge Color
                    <span className="ml-1.5 text-xs font-normal text-slate-400">(optional)</span>
                </label>
                <div className="flex items-center gap-3">
                    <input
                        type="color"
                        value={form.data.color || '#3B82F6'}
                        onChange={(e) => form.setData('color', e.target.value)}
                        className="h-9 w-14 cursor-pointer rounded border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900"
                    />
                    <Input
                        value={form.data.color}
                        onChange={(e) => form.setData('color', e.target.value)}
                        placeholder="#3B82F6"
                        className={form.errors.color ? 'border-red-500' : ''}
                    />
                </div>
                {form.errors.color ? (
                    <p className="text-xs text-red-500">{form.errors.color}</p>
                ) : null}
            </div>

            <div className="flex items-center gap-3">
                <button
                    type="button"
                    onClick={() => form.setData('status', form.data.status === 'active' ? 'inactive' : 'active')}
                    className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none ${
                        form.data.status === 'active' ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'
                    }`}
                    role="switch"
                    aria-checked={form.data.status === 'active'}
                >
                    <span
                        className={`pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${
                            form.data.status === 'active' ? 'translate-x-4' : 'translate-x-0'
                        }`}
                    />
                </button>
                <span className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    {form.data.status === 'active' ? 'Active' : 'Inactive'}
                </span>
            </div>
        </>
    );
}
