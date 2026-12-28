import { Head, Link, router, usePage } from '@inertiajs/react';
import { MapPin, Search, UsersRound } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';

type Club = {
  id: number;
  name: string;
  location: string | null;
  avatar_url: string | null;
  topic: { slug: string; name: string } | null;
  organization: string | null;
  owner: { key: string; name: string; email: string } | null;
  members: number;
  requests: number;
  posts: number;
  challenges: number;
  created_at: string | null;
  removed_at: string | null;
};

type Filters = { search: string; status: 'active' | 'removed'; topic: string };

type PageProps = {
  clubs: { data: Club[]; links: { url: string | null; label: string; active: boolean }[] };
  counts: { active: number; removed: number };
  topics: { slug: string; name: string }[];
  filters: Filters;
};

const formatDate = (value: string | null): string =>
  value ? new Intl.DateTimeFormat('en-US', { dateStyle: 'medium' }).format(new Date(value)) : '—';

export default function ClubsIndex() {
  const { clubs, counts, topics, filters } = usePage<PageProps>().props;
  const [search, setSearch] = useState(filters.search);
  const firstRender = useRef(true);

  const go = (next: Partial<Filters>) => {
    const query = Object.fromEntries(Object.entries({ ...filters, search, ...next }).filter(([, value]) => value));
    router.get('/clubs', query, { preserveState: true, preserveScroll: true, replace: true });
  };

  useEffect(() => {
    if (firstRender.current) {
      firstRender.current = false;

      return;
    }

    const timer = setTimeout(() => go({ search: search.trim() }), 300);

    return () => clearTimeout(timer);
    // Only typing starts a search; the other filters load straight away.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  return (
    <AdminLayout>
      <Head title="Clubs" />

      <div className="space-y-6">
        <div>
          <h1 className="text-2xl font-bold tracking-tight">Clubs</h1>
          <p className="text-sm text-muted-foreground">
            Clubs that organizers run in the app, with their members, posts and challenges.
          </p>
        </div>

        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div className="flex flex-1 flex-col gap-3 sm:flex-row">
            <div className="relative w-full max-w-sm">
              <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Search by club, place or organizer"
                aria-label="Search clubs"
                className="pl-10"
              />
            </div>
            <select
              value={filters.topic}
              onChange={(event) => go({ topic: event.target.value })}
              aria-label="Topic"
              className="h-9 rounded-md border border-input bg-background px-3 text-sm"
            >
              <option value="">All topics</option>
              {topics.map((topic) => (
                <option key={topic.slug} value={topic.slug}>
                  {topic.name}
                </option>
              ))}
            </select>
          </div>
          <div className="flex gap-2">
            {(['active', 'removed'] as const).map((status) => (
              <Button
                key={status}
                size="sm"
                variant={filters.status === status ? 'default' : 'outline'}
                onClick={() => go({ status })}
              >
                {status === 'active' ? 'Active' : 'Removed'} ({counts[status]})
              </Button>
            ))}
          </div>
        </div>

        <div className="overflow-x-auto rounded-2xl border border-border bg-card shadow-sm">
          <table className="min-w-full text-sm">
            <thead className="border-b border-border bg-muted/40 text-left text-xs uppercase tracking-wider text-muted-foreground">
              <tr>
                <th className="px-4 py-3">Club</th>
                <th className="px-4 py-3">Organizer</th>
                <th className="px-4 py-3 text-right">Members</th>
                <th className="px-4 py-3 text-right">Posts</th>
                <th className="px-4 py-3 text-right">Challenges</th>
                <th className="px-4 py-3">{filters.status === 'removed' ? 'Removed' : 'Created'}</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {clubs.data.map((club) => (
                <tr key={club.id} className="border-b border-border last:border-b-0 hover:bg-muted/30">
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-3">
                      {club.avatar_url ? (
                        <img src={club.avatar_url} alt="" className="h-10 w-10 shrink-0 rounded-lg object-cover" />
                      ) : (
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-muted">
                          <UsersRound className="h-5 w-5 text-muted-foreground" />
                        </div>
                      )}
                      <div className="min-w-0">
                        <Link href={`/clubs/${club.id}`} className="font-semibold text-foreground hover:underline">
                          {club.name}
                        </Link>
                        <div className="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                          {club.topic && <span>{club.topic.name}</span>}
                          {club.location && (
                            <span className="inline-flex items-center gap-1">
                              <MapPin className="h-3 w-3" />
                              {club.location}
                            </span>
                          )}
                        </div>
                      </div>
                    </div>
                  </td>
                  <td className="px-4 py-3">
                    <div className="text-foreground">{club.organization ?? '—'}</div>
                    <div className="text-xs text-muted-foreground">{club.owner?.email}</div>
                  </td>
                  <td className="px-4 py-3 text-right tabular-nums">
                    {club.members}
                    {club.requests > 0 && (
                      <div>
                        <Badge variant="outline" className="mt-1 whitespace-nowrap">
                          {club.requests} waiting
                        </Badge>
                      </div>
                    )}
                  </td>
                  <td className="px-4 py-3 text-right tabular-nums">{club.posts}</td>
                  <td className="px-4 py-3 text-right tabular-nums">{club.challenges}</td>
                  <td className="whitespace-nowrap px-4 py-3 text-muted-foreground">
                    {formatDate(club.removed_at ?? club.created_at)}
                  </td>
                  <td className="px-4 py-3 text-right">
                    <Button asChild size="sm" variant="outline">
                      <Link href={`/clubs/${club.id}`}>View</Link>
                    </Button>
                  </td>
                </tr>
              ))}
              {clubs.data.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-4 py-12 text-center text-muted-foreground">
                    {filters.search || filters.topic
                      ? 'No clubs match these filters.'
                      : filters.status === 'removed'
                        ? 'No removed clubs.'
                        : 'No clubs yet. Organizers create them in the app.'}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {clubs.links.length > 3 && (
          <div className="flex justify-end gap-1">
            {clubs.links.map((link, index) => (
              <Button
                key={index}
                variant={link.active ? 'default' : 'outline'}
                size="sm"
                disabled={!link.url}
                onClick={() => link.url && router.get(link.url)}
                dangerouslySetInnerHTML={{ __html: link.label }}
              />
            ))}
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
