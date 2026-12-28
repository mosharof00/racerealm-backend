import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Award, Calendar, CheckCircle2, Download, Edit3, Flame, Footprints, Mail, MapPin, Phone, Scale, ShieldCheck, Trophy, Trash2, Upload, User as UserIcon, X, XCircle } from 'lucide-react';
import { useCallback, useRef, useState } from 'react';
import type { DragEvent, FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';

// ── Types ──────────────────────────────────────────────

type User = {
  id: number;
  first_name: string | null;
  last_name: string | null;
  name: string;
  email: string;
  username: string | null;
  phone_number: string | null;
  gender: string | null;
  date_of_birth: string | null;
  country: string | null;
  location: string | null;
  daily_step_goal: number | null;
  target_weight: number | null;
  points_balance: number | null;
  lifetime_points: number | null;
  avatar: string | null;
  status: string | null;
  email_verified_at: string | null;
  event_attendees_count?: number;
  certificates_count?: number;
  badges_count?: number;
  created_at: string;
  updated_at: string;
  roles?: { id: number; name: string }[];
};

type EventRegistration = {
  id: number;
  bib_number: string | null;
  race_status: string;
  recorded_time: number | null;
  registered_at: string | null;
  event?: {
    id: number;
    title: string;
    slug: string;
    distance_meters: string | number | null;
    status: string;
    start_date: string | null;
    cover_url: string | null;
  } | null;
  event_ticket?: {
    id: number;
    name: string;
    price: string | number;
  } | null;
};

type Certificate = {
  id: number;
  certificate_code: string | null;
  title: string;
  file_url: string | null;
  issued_at: string | null;
  event?: {
    id: number;
    title: string;
    slug: string;
    distance_meters: string | number | null;
  } | null;
};

type BadgeItem = {
  id: number;
  name: string;
  description: string | null;
  icon_url: string | null;
  points_reward?: number;
  created_at?: string;
};

type PaginationLink = {
  url: string | null;
  label: string;
  active: boolean;
};

type PaginatedResponse<T> = {
  data: T[];
  links?: PaginationLink[];
  total?: number;
};

type PageProps = {
  user: User;
  event_registrations: PaginatedResponse<EventRegistration>;
  certificates: Certificate[];
  badges: BadgeItem[];
  flash?: {
    success?: string;
    error?: string;
  };
};

// ── Helpers ──────────────────────────────────────────────

const raceStatusStyles: Record<string, string> = {
  finished: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/20',
  in_progress: 'bg-blue-50 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-500/20',
  registered: 'bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border-violet-200 dark:border-violet-500/20',
  dnf: 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-500/20',
  dsq: 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-400 border-red-200 dark:border-red-500/20',
  dns: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800',
};

const formatDate = (dateString: string | null): string => {
  if (!dateString) {
    return '—';
  }

  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  }).format(new Date(dateString));
};

const formatSeconds = (seconds: number | null): string => {
  if (!seconds) {
    return '—';
  }

  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;

  return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
};

const formatDistance = (meters: string | number | null | undefined): string => {
  if (!meters) {
    return '—';
  }

  const num = Number(meters);

  if (num >= 1000) {
    return `${(num / 1000).toFixed(num % 1000 === 0 ? 0 : 1)} KM`;
  }

  return `${num} M`;
};

// ── Component ──────────────────────────────────────────────

export default function UsersShow() {
  const { user, event_registrations, certificates, badges, flash } = usePage<PageProps>().props;
  const [activeTab, setActiveTab] = useState<'races' | 'certificates' | 'badges'>('races');
  const [isEditOpen, setIsEditOpen] = useState(false);
  const [isDeleteOpen, setIsDeleteOpen] = useState(false);
  const [deleteType, setDeleteType] = useState<'soft' | 'permanent'>('soft');
  const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
  const [isDragging, setIsDragging] = useState(false);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  const [dismissedSuccess, setDismissedSuccess] = useState<string | null>(null);
  const showSuccess = Boolean(flash?.success) && flash?.success !== dismissedSuccess;

  // Edit User Form
  const editForm = useForm({
    first_name: user.first_name ?? '',
    last_name: user.last_name ?? '',
    username: user.username ?? '',
    email: user.email ?? '',
    phone_number: user.phone_number ?? '',
    password: '',
    status: user.status ?? 'active',
    is_verified: Boolean(user.email_verified_at),
    gender: user.gender ?? 'male',
    date_of_birth: user.date_of_birth ? user.date_of_birth.split('T')[0] : '',
    country: user.country ?? '',
    location: user.location ?? '',
    daily_step_goal: user.daily_step_goal ?? 10000,
    target_weight: user.target_weight ?? '',
    points_balance: user.points_balance ?? 0,
    avatar: null as File | null,
    remove_avatar: false,
  });

  const { setData: setEditData } = editForm;

  const handleAvatarFile = useCallback((file: File) => {
    if (!file.type.startsWith('image/')) {
      return;
    }

    setEditData('avatar', file);
    setEditData('remove_avatar', false);
    const reader = new FileReader();
    reader.onload = (e) => setAvatarPreview(e.target?.result as string);
    reader.readAsDataURL(file);
  }, [setEditData]);

  const handleDrop = useCallback(
    (e: DragEvent<HTMLDivElement>) => {
      e.preventDefault();
      setIsDragging(false);
      const file = e.dataTransfer.files?.[0];

      if (file) {
        handleAvatarFile(file);
      }
    },
    [handleAvatarFile],
  );

  const submitEdit = (e: FormEvent) => {
    e.preventDefault();
    editForm.post(`/users/${user.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        setIsEditOpen(false);
        setAvatarPreview(null);
      },
    });
  };

  const submitDelete = () => {
    if (deleteType === 'soft') {
      router.post(`/users/${user.id}/soft-delete`, {}, {
        onSuccess: () => setIsDeleteOpen(false),
      });
    } else {
      router.delete(`/users/${user.id}`, {
        onSuccess: () => setIsDeleteOpen(false),
      });
    }
  };

  return (
    <AdminLayout title={user.name || user.username || 'User Profile'}>
      <Head title={`${user.name || user.username} - User Details`} />

      <div className="space-y-6">
        {/* Navigation / Header */}
        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-center gap-3">
            <Link
              href="/users"
              className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition"
            >
              <ArrowLeft className="h-4 w-4" />
            </Link>
            <div>
              <div className="flex items-center gap-2">
                <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                  {user.name || user.username}
                </h1>
                <Badge
                  variant="outline"
                  className={
                    user.status === 'active'
                      ? 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/20'
                      : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800'
                  }
                >
                  {user.status || 'unknown'}
                </Badge>
                {user.roles && user.roles.map(role => (
                  <Badge key={role.id} variant="secondary" className="capitalize">
                    {role.name}
                  </Badge>
                ))}
                {user.email_verified_at ? (
                  <Badge
                    variant="outline"
                    className="bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/20 gap-1"
                  >
                    <CheckCircle2 className="h-3 w-3" />
                    Verified
                  </Badge>
                ) : (
                  <Badge
                    variant="outline"
                    className="bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-400 border-red-200 dark:border-red-500/20 gap-1"
                  >
                    <XCircle className="h-3 w-3" />
                    Unverified
                  </Badge>
                )}
              </div>
              <p className="text-xs text-slate-500 dark:text-slate-400 font-mono mt-0.5">
                @{user.username || 'no_username'} • Member since {formatDate(user.created_at)}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <Button
              type="button"
              variant="outline"
              size="sm"
              className="gap-1.5 cursor-pointer"
              onClick={() => setIsEditOpen(true)}
            >
              <Edit3 className="h-3.5 w-3.5" />
              Edit Profile
            </Button>
            <Button
              type="button"
              variant="outline"
              size="sm"
              className="gap-1.5 text-red-600 hover:text-red-700 hover:bg-red-50 dark:hover:bg-red-500/10 border-red-200 dark:border-red-500/20 cursor-pointer"
              onClick={() => setIsDeleteOpen(true)}
            >
              <Trash2 className="h-3.5 w-3.5" />
              Delete
            </Button>
          </div>
        </div>

        {/* Flash message */}
        {flash?.success && showSuccess ? (
          <div className="flex items-start justify-between gap-3 rounded-md border border-emerald-200 dark:border-emerald-500/20 bg-emerald-50 dark:bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-400">
            <span>{flash.success}</span>
            <button
              type="button"
              onClick={() => setDismissedSuccess(flash?.success ?? null)}
              className="rounded p-1 text-emerald-700 dark:text-emerald-400/80 transition hover:text-emerald-900"
              aria-label="Dismiss"
            >
              <X className="h-4 w-4" />
            </button>
          </div>
        ) : null}

        {/* Stats Grid */}
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
            <CardHeader className="pb-2">
              <CardDescription className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <Trophy className="h-4 w-4 text-amber-500" />
                Races & Events
              </CardDescription>
            </CardHeader>
            <CardContent>
              <p className="text-2xl font-bold text-slate-900 dark:text-white">
                {event_registrations?.total ?? event_registrations?.data?.length ?? 0}
              </p>
            </CardContent>
          </Card>

          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
            <CardHeader className="pb-2">
              <CardDescription className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <Award className="h-4 w-4 text-indigo-500" />
                Certificates
              </CardDescription>
            </CardHeader>
            <CardContent>
              <p className="text-2xl font-bold text-slate-900 dark:text-white">
                {certificates?.length ?? 0}
              </p>
            </CardContent>
          </Card>

          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
            <CardHeader className="pb-2">
              <CardDescription className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <ShieldCheck className="h-4 w-4 text-emerald-500" />
                Badges Unlocked
              </CardDescription>
            </CardHeader>
            <CardContent>
              <p className="text-2xl font-bold text-slate-900 dark:text-white">
                {badges?.length ?? 0}
              </p>
            </CardContent>
          </Card>

          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
            <CardHeader className="pb-2">
              <CardDescription className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <Flame className="h-4 w-4 text-orange-500" />
                Points Balance
              </CardDescription>
            </CardHeader>
            <CardContent>
              <p className="text-2xl font-bold text-slate-900 dark:text-white">
                {user.points_balance ?? 0}
              </p>
            </CardContent>
          </Card>
        </div>

        {/* User Profile Overview */}
        <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
          <CardContent className="p-6">
            <div className="flex flex-col gap-6 md:flex-row md:items-start">
              <div className="flex flex-col items-center gap-3 text-center md:items-start md:text-left">
                {user.avatar ? (
                  <img
                    src={user.avatar}
                    alt={user.name}
                    className="h-20 w-20 rounded-2xl object-cover border-2 border-slate-200 dark:border-slate-800 shadow-sm"
                  />
                ) : (
                  <div className="flex h-20 w-20 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-700 dark:text-indigo-400 text-2xl font-bold border-2 border-indigo-200 dark:border-indigo-900">
                    {user.first_name?.[0] || user.email[0]?.toUpperCase() || 'U'}
                  </div>
                )}
                <div>
                  <h2 className="text-lg font-bold text-slate-900 dark:text-white">{user.name}</h2>
                  <p className="text-xs text-slate-500 dark:text-slate-400 font-mono">@{user.username || 'no_username'}</p>
                </div>
              </div>

              <div className="flex-1 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 text-sm pt-2">
                <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                  <Mail className="h-4 w-4 text-slate-400 shrink-0" />
                  <span className="truncate">{user.email}</span>
                </div>
                <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                  <Phone className="h-4 w-4 text-slate-400 shrink-0" />
                  <span>{user.phone_number || 'No phone number'}</span>
                </div>
                <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                  <UserIcon className="h-4 w-4 text-slate-400 shrink-0" />
                  <span className="capitalize">{user.gender || 'Gender unstated'}</span>
                </div>
                <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                  <Calendar className="h-4 w-4 text-slate-400 shrink-0" />
                  <span>DOB: {formatDate(user.date_of_birth)}</span>
                </div>
                <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                  <MapPin className="h-4 w-4 text-slate-400 shrink-0" />
                  <span>{user.location || user.country || 'Location not set'}</span>
                </div>
                <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                  <Footprints className="h-4 w-4 text-slate-400 shrink-0" />
                  <span>Daily Goal: {user.daily_step_goal?.toLocaleString() ?? '10,000'} steps</span>
                </div>
                {user.target_weight ? (
                  <div className="flex items-center gap-2.5 text-slate-600 dark:text-slate-300">
                    <Scale className="h-4 w-4 text-slate-400 shrink-0" />
                    <span>Target Weight: {user.target_weight} kg</span>
                  </div>
                ) : null}
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Tabs Bar */}
        <div className="flex items-center gap-2 border-b border-slate-200 dark:border-slate-800 pb-2">
          <button
            type="button"
            onClick={() => setActiveTab('races')}
            className={`flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg transition ${
              activeTab === 'races'
                ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-sm'
                : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
            }`}
          >
            <Trophy className="h-4 w-4" />
            Race Registrations ({event_registrations?.data?.length ?? 0})
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('certificates')}
            className={`flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg transition ${
              activeTab === 'certificates'
                ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-sm'
                : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
            }`}
          >
            <Award className="h-4 w-4" />
            Certificates ({certificates?.length ?? 0})
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('badges')}
            className={`flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg transition ${
              activeTab === 'badges'
                ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-sm'
                : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
            }`}
          >
            <ShieldCheck className="h-4 w-4" />
            Badges ({badges?.length ?? 0})
          </button>
        </div>

        {/* Tab 1: Race Registrations */}
        {activeTab === 'races' ? (
          <div className="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
            <div className="overflow-x-auto">
              <table className="min-w-full text-sm">
                <thead className="border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 text-xs uppercase tracking-[0.2em] text-slate-500 dark:text-slate-400">
                  <tr>
                    <th className="px-4 py-4 text-left">Event</th>
                    <th className="px-4 py-4 text-left">Distance</th>
                    <th className="px-4 py-4 text-left">Bib Number</th>
                    <th className="px-4 py-4 text-left">Race Status</th>
                    <th className="px-4 py-4 text-left">Time Recorded</th>
                    <th className="px-4 py-4 text-left">Registered On</th>
                  </tr>
                </thead>
                <tbody>
                  {event_registrations?.data && event_registrations.data.length > 0 ? (
                    event_registrations.data.map((reg) => (
                      <tr
                        key={reg.id}
                        className="border-b border-slate-100 dark:border-slate-800/60 last:border-b-0 align-top hover:bg-slate-50 dark:hover:bg-slate-800/25 transition-colors"
                      >
                        <td className="px-4 py-4">
                          <div>
                            <p className="font-semibold text-slate-900 dark:text-white">
                              {reg.event?.title || 'Unknown Event'}
                            </p>
                            <p className="text-xs text-slate-500 dark:text-slate-400">
                              {reg.event_ticket?.name || 'Standard Entry'}
                            </p>
                          </div>
                        </td>
                        <td className="px-4 py-4 font-mono text-xs text-slate-600 dark:text-slate-300">
                          {formatDistance(reg.event?.distance_meters)}
                        </td>
                        <td className="px-4 py-4">
                          <span className="inline-flex items-center rounded bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-xs font-mono font-bold text-slate-800 dark:text-slate-200">
                            #{reg.bib_number || 'N/A'}
                          </span>
                        </td>
                        <td className="px-4 py-4">
                          <Badge
                            variant="outline"
                            className={
                              raceStatusStyles[reg.race_status] ||
                              'bg-slate-100 dark:bg-slate-800 text-slate-600'
                            }
                          >
                            {reg.race_status?.toUpperCase()}
                          </Badge>
                        </td>
                        <td className="px-4 py-4 font-mono text-xs text-slate-600 dark:text-slate-300">
                          {formatSeconds(reg.recorded_time)}
                        </td>
                        <td className="px-4 py-4 text-slate-600 dark:text-slate-300">
                          {formatDate(reg.registered_at)}
                        </td>
                      </tr>
                    ))
                  ) : (
                    <tr>
                      <td
                        colSpan={6}
                        className="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400"
                      >
                        No race registrations found for this user.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        ) : null}

        {/* Tab 2: Certificates */}
        {activeTab === 'certificates' ? (
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {certificates && certificates.length > 0 ? (
              certificates.map((cert) => (
                <Card
                  key={cert.id}
                  className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm"
                >
                  <CardHeader className="pb-3">
                    <div className="flex items-center justify-between">
                      <Badge variant="outline" className="font-mono text-xs text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-500/20 bg-amber-50 dark:bg-amber-500/10">
                        {cert.certificate_code || `CERT-${cert.id}`}
                      </Badge>
                      <span className="text-xs text-slate-400">{formatDate(cert.issued_at)}</span>
                    </div>
                    <CardTitle className="text-base font-bold text-slate-900 dark:text-white mt-2">
                      {cert.title}
                    </CardTitle>
                    <CardDescription className="text-xs">
                      {cert.event?.title ? `Event: ${cert.event.title}` : 'Race Completion'}
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="pt-0">
                    {cert.file_url ? (
                      <a
                        href={cert.file_url}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                      >
                        <Download className="h-3.5 w-3.5" />
                        View / Download PDF Certificate
                      </a>
                    ) : (
                      <span className="text-xs text-slate-400">PDF not generated yet</span>
                    )}
                  </CardContent>
                </Card>
              ))
            ) : (
              <div className="col-span-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-10 text-center text-sm text-slate-500 dark:text-slate-400">
                No certificates issued for this user yet.
              </div>
            )}
          </div>
        ) : null}

        {/* Tab 3: Badges */}
        {activeTab === 'badges' ? (
          <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            {badges && badges.length > 0 ? (
              badges.map((badge) => (
                <Card
                  key={badge.id}
                  className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 text-center shadow-sm"
                >
                  <div className="flex justify-center mb-2">
                    {badge.icon_url ? (
                      <img src={badge.icon_url} alt={badge.name} className="h-12 w-12 object-contain" />
                    ) : (
                      <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <Award className="h-6 w-6" />
                      </div>
                    )}
                  </div>
                  <h3 className="font-bold text-sm text-slate-900 dark:text-white">{badge.name}</h3>
                  <p className="text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">
                    {badge.description || 'Achievement unlocked'}
                  </p>
                  {badge.points_reward ? (
                    <Badge variant="outline" className="mt-2 text-xs text-amber-600 bg-amber-50 border-amber-200">
                      +{badge.points_reward} pts
                    </Badge>
                  ) : null}
                </Card>
              ))
            ) : (
              <div className="col-span-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-10 text-center text-sm text-slate-500 dark:text-slate-400">
                No achievement badges unlocked yet.
              </div>
            )}
          </div>
        ) : null}

        {/* ── Edit User Dialog ── */}
        <Dialog open={isEditOpen} onOpenChange={setIsEditOpen}>
          <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader>
              <DialogTitle>Edit user</DialogTitle>
              <DialogDescription>Update profile details for {user.name}.</DialogDescription>
            </DialogHeader>
            <form onSubmit={submitEdit} className="space-y-4">
              <div className="grid gap-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Full name
                  </label>
                  <Input
                    value={editForm.data.first_name}
                    onChange={(e) => editForm.setData('first_name', e.target.value)}
                  />
                  {editForm.errors.first_name ? (
                    <span className="text-xs text-red-500">{editForm.errors.first_name}</span>
                  ) : null}
                </div>
                {/* <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Last name
                  </label>
                  <Input
                    value={editForm.data.last_name}
                    onChange={(e) => editForm.setData('last_name', e.target.value)}
                  />
                  {editForm.errors.last_name ? (
                    <span className="text-xs text-red-500">{editForm.errors.last_name}</span>
                  ) : null}
                </div> */}
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Email
                  </label>
                  <Input
                    type="email"
                    value={editForm.data.email}
                    onChange={(e) => editForm.setData('email', e.target.value)}
                  />
                  {editForm.errors.email ? (
                    <span className="text-xs text-red-500">{editForm.errors.email}</span>
                  ) : null}
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Username
                  </label>
                  <Input
                    value={editForm.data.username}
                    onChange={(e) => editForm.setData('username', e.target.value)}
                  />
                  {editForm.errors.username ? (
                    <span className="text-xs text-red-500">{editForm.errors.username}</span>
                  ) : null}
                </div>
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Phone number
                  </label>
                  <Input
                    value={editForm.data.phone_number}
                    onChange={(e) => editForm.setData('phone_number', e.target.value)}
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    New password (leave blank to keep current)
                  </label>
                  <Input
                    type="password"
                    value={editForm.data.password}
                    onChange={(e) => editForm.setData('password', e.target.value)}
                    placeholder="••••••••"
                  />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Status
                  </label>
                  <select
                    value={editForm.data.status}
                    onChange={(e) => editForm.setData('status', e.target.value)}
                    className="h-10 w-full rounded-md border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-900 dark:text-white px-3 text-sm"
                  >
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                  </select>
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Verification
                  </label>
                  <select
                    value={editForm.data.is_verified ? '1' : '0'}
                    onChange={(e) => editForm.setData('is_verified', e.target.value === '1')}
                    className="h-10 w-full rounded-md border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-900 dark:text-white px-3 text-sm"
                  >
                    <option value="1">Verified</option>
                    <option value="0">Unverified</option>
                  </select>
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Gender
                  </label>
                  <select
                    value={editForm.data.gender}
                    onChange={(e) => editForm.setData('gender', e.target.value)}
                    className="h-10 w-full rounded-md border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-900 dark:text-white px-3 text-sm"
                  >
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-3 gap-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Date of birth
                  </label>
                  <Input
                    type="date"
                    value={editForm.data.date_of_birth}
                    onChange={(e) => editForm.setData('date_of_birth', e.target.value)}
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Country
                  </label>
                  <Input
                    value={editForm.data.country}
                    onChange={(e) => editForm.setData('country', e.target.value)}
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Location / City
                  </label>
                  <Input
                    value={editForm.data.location}
                    onChange={(e) => editForm.setData('location', e.target.value)}
                  />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Daily step goal
                  </label>
                  <Input
                    type="number"
                    value={editForm.data.daily_step_goal}
                    onChange={(e) => editForm.setData('daily_step_goal', Number(e.target.value))}
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Target weight (kg)
                  </label>
                  <Input
                    type="number"
                    step="0.1"
                    value={editForm.data.target_weight}
                    onChange={(e) => editForm.setData('target_weight', e.target.value)}
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                    Points balance
                  </label>
                  <Input
                    type="number"
                    value={editForm.data.points_balance}
                    onChange={(e) => editForm.setData('points_balance', Number(e.target.value))}
                  />
                </div>
              </div>

              {/* Avatar upload */}
              <div className="space-y-2">
                <label className="text-sm font-medium text-slate-700 dark:text-slate-300">
                  Avatar
                </label>
                <div
                  onDragOver={(e) => {
                    e.preventDefault();
                    setIsDragging(true);
                  }}
                  onDragLeave={() => setIsDragging(false)}
                  onDrop={handleDrop}
                  className={`border-2 border-dashed rounded-xl p-4 text-center transition cursor-pointer ${
                    isDragging
                      ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-500/10'
                      : 'border-slate-200 dark:border-slate-800'
                  }`}
                  onClick={() => fileInputRef.current?.click()}
                >
                  {avatarPreview ? (
                    <div className="flex flex-col items-center gap-2">
                      <img
                        src={avatarPreview}
                        alt="Preview"
                        className="h-16 w-16 rounded-full object-cover border"
                      />
                      <span className="text-xs text-indigo-600">Click to change</span>
                    </div>
                  ) : (
                    <div className="flex flex-col items-center gap-1 text-xs text-slate-500">
                      <Upload className="h-6 w-6 text-slate-400 mb-1" />
                      <span className="font-semibold text-slate-700 dark:text-slate-300">
                        Drag & drop avatar
                      </span>
                      <span>or click to browse (PNG, JPG, WEBP)</span>
                    </div>
                  )}
                  <input
                    type="file"
                    ref={fileInputRef}
                    accept="image/*"
                    className="hidden"
                    onChange={(e) => {
                      const f = e.target.files?.[0];

                      if (f) {
                        handleAvatarFile(f);
                      }
                    }}
                  />
                </div>
              </div>

              <DialogFooter className="pt-2">
                <Button type="button" variant="outline" onClick={() => setIsEditOpen(false)}>
                  Cancel
                </Button>
                <Button type="submit" disabled={editForm.processing}>
                  {editForm.processing ? 'Saving...' : 'Save changes'}
                </Button>
              </DialogFooter>
            </form>
          </DialogContent>
        </Dialog>

        {/* ── Delete User Dialog ── */}
        <Dialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
          <DialogContent className="sm:max-w-md">
            <DialogHeader>
              <DialogTitle>Delete user</DialogTitle>
              <DialogDescription>
                Choose how you would like to remove {user.name}.
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-3">
              <label
                className={`flex items-start gap-3 p-3 rounded-lg border cursor-pointer transition ${
                  deleteType === 'soft'
                    ? 'border-amber-300 bg-amber-50 dark:bg-amber-500/10'
                    : 'border-slate-200 dark:border-slate-800'
                }`}
              >
                <input
                  type="radio"
                  name="deleteType"
                  value="soft"
                  checked={deleteType === 'soft'}
                  onChange={() => setDeleteType('soft')}
                  className="mt-0.5"
                />
                <div>
                  <p className="text-sm font-medium text-slate-900 dark:text-white">
                    Deactivate (soft delete)
                  </p>
                  <p className="text-xs text-slate-500 dark:text-slate-400">
                    Marks user as inactive. Account data is preserved.
                  </p>
                </div>
              </label>

              <label
                className={`flex items-start gap-3 p-3 rounded-lg border cursor-pointer transition ${
                  deleteType === 'permanent'
                    ? 'border-red-300 bg-red-50 dark:bg-red-500/10'
                    : 'border-slate-200 dark:border-slate-800'
                }`}
              >
                <input
                  type="radio"
                  name="deleteType"
                  value="permanent"
                  checked={deleteType === 'permanent'}
                  onChange={() => setDeleteType('permanent')}
                  className="mt-0.5"
                />
                <div>
                  <p className="text-sm font-medium text-red-700 dark:text-red-400">
                    Permanent delete
                  </p>
                  <p className="text-xs text-red-500">
                    Completely removes the user profile. This action cannot be undone.
                  </p>
                </div>
              </label>
            </div>

            <DialogFooter className="pt-2">
              <Button variant="outline" onClick={() => setIsDeleteOpen(false)}>
                Cancel
              </Button>
              <Button variant="destructive" onClick={submitDelete}>
                {deleteType === 'soft' ? 'Deactivate' : 'Delete permanently'}
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      </div>
    </AdminLayout>
  );
}
