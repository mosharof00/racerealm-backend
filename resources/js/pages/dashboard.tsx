import { Head, Link, usePage } from '@inertiajs/react';
import {
  Activity,
  ArrowRight,
  Award,
  Calendar,
  CheckCircle2,
  ChevronRight,
  CreditCard,
  ExternalLink,
  Flame,
  Footprints,
  ShieldCheck,
  TrendingUp,
  Trophy,
  Users,
  Wallet,
  Zap,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

type DashboardStats = {
  metrics: {
    total_users: number;
    new_users_this_month: number;
    total_events: number;
    active_events: number;
    upcoming_events: number;
    completed_events: number;
    total_registrations: number;
    total_finished_racers: number;
    total_certificates: number;
    total_badges_earned: number;
    total_clubs: number;
    pending_withdrawals: number;
  };
  recent_events: Array<{
    id: number;
    title: string;
    slug: string;
    distance_meters: string | number | null;
    status: string;
    start_date: string | null;
    participants_count: number;
    cover_url: string | null;
  }>;
  recent_registrations: Array<{
    id: number;
    user_name: string;
    user_username: string | null;
    user_avatar: string | null;
    event_title: string;
    event_slug: string;
    bib_number: string | null;
    race_status: string;
    registered_at: string | null;
  }>;
  top_racers: Array<{
    id: number;
    name: string;
    username: string | null;
    avatar: string | null;
    points_balance: number;
    finished_races: number;
  }>;
};

type PageProps = {
  stats: DashboardStats;
};

const raceStatusStyles: Record<string, string> = {
  finished: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/20',
  in_progress: 'bg-blue-50 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-500/20',
  registered: 'bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-400 border-violet-200 dark:border-violet-500/20',
  completed: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/20',
  draft: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800',
  dnf: 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-500/20',
  dns: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800',
};

const formatDate = (dateString: string | null): string => {
  if (!dateString) return '—';
  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  }).format(new Date(dateString));
};

const formatDistance = (meters: string | number | null | undefined): string => {
  if (!meters) return '—';
  const num = Number(meters);
  if (num >= 1000) {
    return `${(num / 1000).toFixed(num % 1000 === 0 ? 0 : 1)} KM`;
  }
  return `${num} M`;
};

export default function Dashboard() {
  const { stats } = usePage<PageProps>().props;
  const metrics = stats?.metrics ?? {
    total_users: 0,
    new_users_this_month: 0,
    total_events: 0,
    active_events: 0,
    upcoming_events: 0,
    completed_events: 0,
    total_registrations: 0,
    total_finished_racers: 0,
    total_certificates: 0,
    total_badges_earned: 0,
    total_clubs: 0,
    pending_withdrawals: 0,
  };

  return (
    <AdminLayout title="Dashboard">
      <Head title="Admin Dashboard - Race Realm" />

      <div className="space-y-8">
        {/* Hero Welcome Banner */}
        <section className="relative overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 sm:p-8 shadow-sm">
          <div className="absolute -right-24 -top-24 h-56 w-56 rounded-full bg-violet-200/50 dark:bg-violet-900/20 blur-3xl" />
          <div className="absolute -left-24 -bottom-24 h-56 w-56 rounded-full bg-cyan-200/60 dark:bg-cyan-900/20 blur-3xl" />
          <div className="relative flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div className="space-y-2">
              <div className="inline-flex items-center gap-2 rounded-full border border-indigo-200 dark:border-indigo-500/20 bg-indigo-50 dark:bg-indigo-500/10 px-3 py-1 text-xs font-semibold text-indigo-700 dark:text-indigo-400">
                <Zap className="h-3.5 w-3.5" />
                Live Race Operations & Analytics
              </div>
              <h1 className="text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white sm:text-4xl">
                Race Realm Dashboard
              </h1>
              <p className="max-w-2xl text-sm text-slate-600 dark:text-slate-300">
                Real-time overview of athletes, running races, event registrations, certificates, and platform operations.
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <Link href="/users">
                <Button variant="outline" size="sm" className="gap-2 cursor-pointer">
                  <Users className="h-4 w-4" />
                  Manage Users
                </Button>
              </Link>
              <Link href="/events">
                <Button size="sm" className="gap-2 cursor-pointer bg-indigo-600 hover:bg-indigo-700 text-white">
                  <Trophy className="h-4 w-4" />
                  Manage Events
                </Button>
              </Link>
            </div>
          </div>
        </section>

        {/* Primary Metrics 4-Card Grid */}
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
            <CardHeader className="flex flex-row items-center justify-between pb-2">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                Total Users
              </CardDescription>
              <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                <Users className="h-5 w-5" />
              </div>
            </CardHeader>
            <CardContent>
              <div className="text-3xl font-extrabold text-slate-900 dark:text-white">
                {metrics.total_users.toLocaleString()}
              </div>
              <p className="text-xs text-slate-500 dark:text-slate-400 mt-1 flex items-center gap-1">
                <span className="font-semibold text-emerald-600 dark:text-emerald-400">
                  +{metrics.new_users_this_month}
                </span>{' '}
                joined this month
              </p>
            </CardContent>
          </Card>

          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
            <CardHeader className="flex flex-row items-center justify-between pb-2">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                Races & Events
              </CardDescription>
              <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400">
                <Trophy className="h-5 w-5" />
              </div>
            </CardHeader>
            <CardContent>
              <div className="text-3xl font-extrabold text-slate-900 dark:text-white">
                {metrics.total_events.toLocaleString()}
              </div>
              <p className="text-xs text-slate-500 dark:text-slate-400 mt-1 flex items-center gap-1.5">
                <span className="inline-block h-2 w-2 rounded-full bg-emerald-500" />
                <span>{metrics.active_events} in progress</span>
                <span>•</span>
                <span>{metrics.completed_events} completed</span>
              </p>
            </CardContent>
          </Card>

          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
            <CardHeader className="flex flex-row items-center justify-between pb-2">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                Registrations
              </CardDescription>
              <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 dark:bg-violet-500/10 text-violet-600 dark:text-violet-400">
                <Footprints className="h-5 w-5" />
              </div>
            </CardHeader>
            <CardContent>
              <div className="text-3xl font-extrabold text-slate-900 dark:text-white">
                {metrics.total_registrations.toLocaleString()}
              </div>
              <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                <span className="font-semibold text-indigo-600 dark:text-indigo-400">
                  {metrics.total_finished_racers}
                </span>{' '}
                racers crossed finish line
              </p>
            </CardContent>
          </Card>

          <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-md transition">
            <CardHeader className="flex flex-row items-center justify-between pb-2">
              <CardDescription className="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                Certificates Issued
              </CardDescription>
              <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                <Award className="h-5 w-5" />
              </div>
            </CardHeader>
            <CardContent>
              <div className="text-3xl font-extrabold text-slate-900 dark:text-white">
                {metrics.total_certificates.toLocaleString()}
              </div>
              <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                <span className="font-semibold text-emerald-600 dark:text-emerald-400">
                  {metrics.total_badges_earned}
                </span>{' '}
                badges unlocked
              </p>
            </CardContent>
          </Card>
        </div>

        {/* Secondary Operational Stats Row */}
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <div className="flex items-center gap-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm">
            <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 shrink-0">
              <Activity className="h-5 w-5" />
            </div>
            <div>
              <p className="text-xs text-slate-500 dark:text-slate-400">Active Races</p>
              <p className="text-lg font-bold text-slate-900 dark:text-white">{metrics.active_events}</p>
            </div>
          </div>

          <div className="flex items-center gap-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm">
            <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-orange-50 dark:bg-orange-500/10 text-orange-600 dark:text-orange-400 shrink-0">
              <Flame className="h-5 w-5" />
            </div>
            <div>
              <p className="text-xs text-slate-500 dark:text-slate-400">Running Clubs</p>
              <p className="text-lg font-bold text-slate-900 dark:text-white">{metrics.total_clubs}</p>
            </div>
          </div>

          <div className="flex items-center gap-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm">
            <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 shrink-0">
              <ShieldCheck className="h-5 w-5" />
            </div>
            <div>
              <p className="text-xs text-slate-500 dark:text-slate-400">Badges Earned</p>
              <p className="text-lg font-bold text-slate-900 dark:text-white">{metrics.total_badges_earned}</p>
            </div>
          </div>

          <div className="flex items-center gap-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm">
            <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 shrink-0">
              <Wallet className="h-5 w-5" />
            </div>
            <div>
              <p className="text-xs text-slate-500 dark:text-slate-400">Pending Payouts</p>
              <p className="text-lg font-bold text-slate-900 dark:text-white">
                {metrics.pending_withdrawals}
                {metrics.pending_withdrawals > 0 ? (
                  <span className="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                    Action
                  </span>
                ) : null}
              </p>
            </div>
          </div>
        </div>

        {/* 2-Column Content Layout */}
        <div className="grid gap-8">
          {/* Left 2 Cols: Recent Races & Registrations */}
          <div className="space-y-8">
            {/* Recent Races Card */}
            <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
              <CardHeader className="flex flex-row items-center justify-between pb-4">
                <div>
                  <CardTitle className="text-lg font-bold text-slate-900 dark:text-white">
                    Recent Races & Events
                  </CardTitle>
                  <CardDescription className="text-xs">
                    Latest event schedules, distances, and participant turnouts.
                  </CardDescription>
                </div>
                <Link
                  href="/events"
                  className="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                >
                  View all <ChevronRight className="h-3.5 w-3.5" />
                </Link>
              </CardHeader>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="min-w-full text-sm">
                    <thead className="border-y border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                      <tr>
                        <th className="px-4 py-3 text-left">Event</th>
                        <th className="px-4 py-3 text-left">Distance</th>
                        <th className="px-4 py-3 text-left">Date</th>
                        <th className="px-4 py-3 text-left">Athletes</th>
                        <th className="px-4 py-3 text-left">Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      {stats.recent_events && stats.recent_events.length > 0 ? (
                        stats.recent_events.map((event) => (
                          <tr
                            key={event.id}
                            className="border-b border-slate-100 dark:border-slate-800/60 last:border-b-0 hover:bg-slate-50 dark:hover:bg-slate-800/25 transition"
                          >
                            <td className="px-4 py-3.5 font-semibold text-slate-900 dark:text-white">
                              {event.title}
                            </td>
                            <td className="px-4 py-3.5 font-mono text-xs text-slate-600 dark:text-slate-300">
                              {formatDistance(event.distance_meters)}
                            </td>
                            <td className="px-4 py-3.5 text-xs text-slate-500 dark:text-slate-400">
                              {formatDate(event.start_date)}
                            </td>
                            <td className="px-4 py-3.5 text-xs font-medium text-slate-700 dark:text-slate-300">
                              {event.participants_count} joined
                            </td>
                            <td className="px-4 py-3.5">
                              <Badge
                                variant="outline"
                                className={
                                  raceStatusStyles[event.status] ||
                                  'bg-slate-100 dark:bg-slate-800 text-slate-600'
                                }
                              >
                                {event.status}
                              </Badge>
                            </td>
                          </tr>
                        ))
                      ) : (
                        <tr>
                          <td colSpan={5} className="px-4 py-8 text-center text-sm text-slate-500">
                            No events created yet.
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>

            {/* Recent Registrations Feed */}
            {/* <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
              <CardHeader className="pb-4">
                <CardTitle className="text-lg font-bold text-slate-900 dark:text-white">
                  Live Registration Feed
                </CardTitle>
                <CardDescription className="text-xs">
                  Latest participants registered for upcoming and ongoing races.
                </CardDescription>
              </CardHeader>
              <CardContent className="p-0">
                <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
                  {stats.recent_registrations && stats.recent_registrations.length > 0 ? (
                    stats.recent_registrations.map((reg) => (
                      <div
                        key={reg.id}
                        className="flex items-center justify-between p-4 hover:bg-slate-50 dark:hover:bg-slate-800/25 transition"
                      >
                        <div className="flex items-center gap-3">
                          {reg.user_avatar ? (
                            <img
                              src={reg.user_avatar}
                              alt={reg.user_name}
                              className="h-10 w-10 rounded-full object-cover border border-slate-200 dark:border-slate-800"
                            />
                          ) : (
                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 dark:text-indigo-400 font-bold text-xs">
                              {reg.user_name[0] || 'U'}
                            </div>
                          )}
                          <div>
                            <p className="font-semibold text-sm text-slate-900 dark:text-white">
                              {reg.user_name}
                            </p>
                            <p className="text-xs text-slate-500 dark:text-slate-400">
                              Registered for <span className="font-medium text-slate-700 dark:text-slate-300">{reg.event_title}</span>
                            </p>
                          </div>
                        </div>

                        <div className="flex items-center gap-3">
                          {reg.bib_number ? (
                            <span className="rounded bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-xs font-mono font-bold text-slate-700 dark:text-slate-300">
                              #{reg.bib_number}
                            </span>
                          ) : null}
                          <Badge
                            variant="outline"
                            className={
                              raceStatusStyles[reg.race_status] ||
                              'bg-slate-100 dark:bg-slate-800 text-slate-600'
                            }
                          >
                            {reg.race_status}
                          </Badge>
                        </div>
                      </div>
                    ))
                  ) : (
                    <div className="p-8 text-center text-sm text-slate-500">
                      No registrations recorded yet.
                    </div>
                  )}
                </div>
              </CardContent>
            </Card> */}
          </div>

          {/* Right Col: Top Racers & Quick Links */}
          {/* <div className="space-y-8">
            <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
              <CardHeader className="pb-3">
                <CardTitle className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                  <Trophy className="h-4 w-4 text-amber-500" />
                  Top Athletes Leaderboard
                </CardTitle>
                <CardDescription className="text-xs">
                  Highest ranking athletes across all events.
                </CardDescription>
              </CardHeader>
              <CardContent className="p-0">
                <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
                  {stats.top_racers && stats.top_racers.length > 0 ? (
                    stats.top_racers.map((racer, index) => (
                      <div key={racer.id} className="flex items-center justify-between p-3.5">
                        <div className="flex items-center gap-3">
                          <span
                            className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-extrabold ${
                              index === 0
                                ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
                                : index === 1
                                ? 'bg-slate-200 text-slate-800 dark:bg-slate-800 dark:text-slate-200'
                                : index === 2
                                ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400'
                                : 'text-slate-400'
                            }`}
                          >
                            {index + 1}
                          </span>
                          {racer.avatar ? (
                            <img
                              src={racer.avatar}
                              alt={racer.name}
                              className="h-8 w-8 rounded-full object-cover"
                            />
                          ) : (
                            <div className="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs font-bold">
                              {racer.name[0] || 'U'}
                            </div>
                          )}
                          <div>
                            <Link
                              href={`/users/${racer.username || racer.id}`}
                              className="text-xs font-bold text-slate-900 dark:text-white hover:underline"
                            >
                              {racer.name}
                            </Link>
                            <p className="text-[10px] text-slate-400">
                              {racer.finished_races} races finished
                            </p>
                          </div>
                        </div>

                        <Badge
                          variant="outline"
                          className="font-mono text-xs font-bold text-amber-600 bg-amber-50 dark:bg-amber-500/10 border-amber-200"
                        >
                          {racer.points_balance} pts
                        </Badge>
                      </div>
                    ))
                  ) : (
                    <div className="p-6 text-center text-xs text-slate-500">
                      No leaderboard athletes recorded yet.
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>

            <Card className="border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
              <CardHeader className="pb-3">
                <CardTitle className="text-base font-bold text-slate-900 dark:text-white">
                  Quick Navigation
                </CardTitle>
                <CardDescription className="text-xs">
                  Direct shortcuts to administrative sections.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-2">
                <Link
                  href="/users"
                  className="flex items-center justify-between p-2.5 rounded-lg border border-slate-100 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition text-sm font-medium text-slate-700 dark:text-slate-200"
                >
                  <div className="flex items-center gap-2.5">
                    <Users className="h-4 w-4 text-indigo-500" />
                    <span>User Management</span>
                  </div>
                  <ChevronRight className="h-4 w-4 text-slate-400" />
                </Link>

                <Link
                  href="/events"
                  className="flex items-center justify-between p-2.5 rounded-lg border border-slate-100 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition text-sm font-medium text-slate-700 dark:text-slate-200"
                >
                  <div className="flex items-center gap-2.5">
                    <Trophy className="h-4 w-4 text-amber-500" />
                    <span>Event Management</span>
                  </div>
                  <ChevronRight className="h-4 w-4 text-slate-400" />
                </Link>

                <Link
                  href="/withdraws"
                  className="flex items-center justify-between p-2.5 rounded-lg border border-slate-100 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition text-sm font-medium text-slate-700 dark:text-slate-200"
                >
                  <div className="flex items-center gap-2.5">
                    <Wallet className="h-4 w-4 text-emerald-500" />
                    <span>Organizer Withdrawals</span>
                  </div>
                  <ChevronRight className="h-4 w-4 text-slate-400" />
                </Link>
              </CardContent>
            </Card>
          </div> */}
        </div>
      </div>
    </AdminLayout>
  );
}
