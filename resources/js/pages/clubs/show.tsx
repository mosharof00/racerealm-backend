import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, EyeOff, Flag, MapPin, Pencil, Pin, RotateCcw, Trash2, UsersRound, XCircle } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

type Person = { key: string; name: string; email: string; avatar: string | null; active: boolean };
type Topic = { slug: string; name: string };

type Club = {
  id: number;
  name: string;
  location: string | null;
  description: string | null;
  avatar_url: string | null;
  cover_url: string | null;
  social_links: { platform: string; url: string }[];
  topic: Topic | null;
  organization: string | null;
  owner: Person | null;
  members: number;
  requests: number;
  posts: number;
  challenges: number;
  created_at: string | null;
  removed_at: string | null;
};

type MemberRow = { id: number; user: Person | null; since: string | null };
type PostRow = {
  id: number;
  text: string | null;
  image: string | null;
  hidden: boolean;
  pinned: boolean;
  open_reports: number;
  author: Person | null;
  created_at: string | null;
};
type ChallengeRow = {
  id: number;
  title: string;
  goal_type: string | null;
  goal_value: number | null;
  participants: number;
  start_date: string | null;
  end_date: string | null;
};
type Rows<T> = { data: T[]; links: { url: string | null; label: string; active: boolean }[] };

type PageProps = {
  club: Club;
  topics: Topic[];
  tab: 'members' | 'requests' | 'posts' | 'challenges';
  rows: Rows<unknown>;
  flash?: { success?: string; error?: string };
};

type Confirm = { title: string; text: string; button: string; run: (options: object) => void };

const formatDate = (value: string | null): string =>
  value ? new Intl.DateTimeFormat('en-US', { dateStyle: 'medium' }).format(new Date(value)) : '—';

/** Step goals are a count; distance and swimming goals are stored in metres. */
const formatGoal = (type: string | null, value: number): string => {
  if (type === 'steps') {
    return `${value.toLocaleString('en-US')} steps`;
  }

  const distance =
    value >= 1000
      ? `${(value / 1000).toLocaleString('en-US', { maximumFractionDigits: 2 })} km`
      : `${value.toLocaleString('en-US')} m`;

  return type === 'swimming' ? `${distance} swimming` : distance;
};

const textareaClass =
  'w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';

const FieldError = ({ message }: { message?: string }) =>
  message ? <p className="text-sm text-destructive">{message}</p> : null;

const PersonCell = ({ person, note }: { person: Person | null; note?: ReactNode }) => (
  <div className="flex min-w-0 items-center gap-3">
    {person?.avatar ? (
      <img src={person.avatar} alt="" className="h-9 w-9 shrink-0 rounded-full object-cover" />
    ) : (
      <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-bold">
        {person?.name[0]?.toUpperCase() ?? '?'}
      </div>
    )}
    <div className="min-w-0">
      {person ? (
        <Link href={`/users/${person.key}`} className="font-medium text-foreground hover:underline">
          {person.name}
        </Link>
      ) : (
        <span className="text-muted-foreground">Deleted user</span>
      )}
      {person && !person.active && (
        <Badge variant="destructive" className="ml-2">
          Suspended
        </Badge>
      )}
      <div className="truncate text-xs text-muted-foreground">{note ?? person?.email}</div>
    </div>
  </div>
);

function EditDialog({ club, topics, onClose }: { club: Club; topics: Topic[]; onClose: () => void }) {
  const form = useForm({
    name: club.name,
    topic: club.topic?.slug ?? '',
    location: club.location ?? '',
    description: club.description ?? '',
    remove_avatar: false,
    remove_cover: false,
    remove_links: false,
  });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.patch(`/clubs/${club.id}`, { preserveScroll: true, onSuccess: onClose });
  };
  const removals = [
    { key: 'remove_avatar', label: 'Remove the club photo', shown: club.avatar_url !== null },
    { key: 'remove_cover', label: 'Remove the cover photo', shown: club.cover_url !== null },
    { key: 'remove_links', label: 'Remove the social links', shown: club.social_links.length > 0 },
  ] as const;

  return (
    <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
      <DialogContent aria-describedby={undefined}>
        <DialogHeader>
          <DialogTitle>Edit club</DialogTitle>
        </DialogHeader>
        <form onSubmit={submit} className="space-y-4">
          <div className="space-y-1.5">
            <Label htmlFor="club-name">Name</Label>
            <Input id="club-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            <FieldError message={form.errors.name} />
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-1.5">
              <Label htmlFor="club-topic">Topic</Label>
              <select
                id="club-topic"
                value={form.data.topic}
                onChange={(e) => form.setData('topic', e.target.value)}
                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
              >
                <option value="">Choose a topic</option>
                {topics.map((topic) => (
                  <option key={topic.slug} value={topic.slug}>
                    {topic.name}
                  </option>
                ))}
              </select>
              <FieldError message={form.errors.topic} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="club-location">Location</Label>
              <Input
                id="club-location"
                value={form.data.location}
                onChange={(e) => form.setData('location', e.target.value)}
              />
              <FieldError message={form.errors.location} />
            </div>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="club-description">Description</Label>
            <textarea
              id="club-description"
              rows={5}
              value={form.data.description}
              onChange={(e) => form.setData('description', e.target.value)}
              className={textareaClass}
            />
            <FieldError message={form.errors.description} />
          </div>
          {removals
            .filter((item) => item.shown)
            .map((item) => (
              <div key={item.key} className="flex items-center gap-2">
                <Checkbox
                  id={item.key}
                  checked={form.data[item.key]}
                  onCheckedChange={(checked) => form.setData(item.key, checked === true)}
                />
                <Label htmlFor={item.key} className="font-normal">
                  {item.label}
                </Label>
              </div>
            ))}
          <DialogFooter>
            <Button type="button" variant="outline" disabled={form.processing} onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={form.processing}>
              Save
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function RemoveDialog({ club, onClose }: { club: Club; onClose: () => void }) {
  const form = useForm({ reason: '' });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.delete(`/clubs/${club.id}`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <AlertDialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
      <AlertDialogContent>
        <form onSubmit={submit} className="space-y-4">
          <AlertDialogHeader>
            <AlertDialogTitle>Remove {club.name}?</AlertDialogTitle>
            <AlertDialogDescription>
              The club, its posts and its challenges disappear from the app. Nothing is deleted, so you can restore the
              club later.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <div className="space-y-1.5">
            <Label htmlFor="reason">Reason, sent to the club owner</Label>
            <textarea
              id="reason"
              rows={3}
              maxLength={300}
              value={form.data.reason}
              onChange={(e) => form.setData('reason', e.target.value)}
              className={textareaClass}
            />
            <FieldError message={form.errors.reason} />
          </div>
          <AlertDialogFooter>
            <AlertDialogCancel type="button" disabled={form.processing}>
              Cancel
            </AlertDialogCancel>
            <Button type="submit" variant="destructive" disabled={form.processing}>
              Remove club
            </Button>
          </AlertDialogFooter>
        </form>
      </AlertDialogContent>
    </AlertDialog>
  );
}

export default function ClubShow() {
  const { club, topics, tab, rows, flash } = usePage<PageProps>().props;
  const [dialog, setDialog] = useState<'edit' | 'remove' | null>(null);
  const [confirm, setConfirm] = useState<Confirm | null>(null);
  const [busy, setBusy] = useState(false);
  const removed = club.removed_at !== null;

  const options = {
    preserveScroll: true,
    onStart: () => setBusy(true),
    onFinish: () => {
      setBusy(false);
      setConfirm(null);
    },
  };

  const tabs = [
    { key: 'members', label: 'Members', count: club.members },
    { key: 'requests', label: 'Requests', count: club.requests },
    { key: 'posts', label: 'Posts', count: club.posts },
    { key: 'challenges', label: 'Challenges', count: club.challenges },
  ] as const;

  const empty = {
    members: 'No members yet.',
    requests: 'No requests waiting.',
    posts: 'No posts yet.',
    challenges: 'No challenges yet.',
  }[tab];

  return (
    <AdminLayout>
      <Head title={club.name} />

      <div className="space-y-6">
        <Button asChild variant="ghost" size="sm" className="gap-1.5">
          <Link href="/clubs">
            <ArrowLeft className="h-4 w-4" />
            All clubs
          </Link>
        </Button>

        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-4 text-sm font-medium text-emerald-600 dark:text-emerald-400">
            <CheckCircle2 className="h-5 w-5 shrink-0" />
            {flash.success}
          </div>
        )}
        {flash?.error && (
          <div className="flex items-center gap-3 rounded-xl border border-red-500/20 bg-red-500/10 p-4 text-sm font-medium text-red-600 dark:text-red-400">
            <XCircle className="h-5 w-5 shrink-0" />
            {flash.error}
          </div>
        )}

        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
          {club.cover_url && <img src={club.cover_url} alt="" className="h-40 w-full object-cover" />}
          <div className="flex flex-col gap-6 p-6 lg:flex-row lg:justify-between">
            <div className="flex min-w-0 gap-4">
              {club.avatar_url ? (
                <img src={club.avatar_url} alt="" className="h-16 w-16 shrink-0 rounded-xl object-cover" />
              ) : (
                <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl bg-muted">
                  <UsersRound className="h-7 w-7 text-muted-foreground" />
                </div>
              )}
              <div className="min-w-0 space-y-2">
                <div className="flex flex-wrap items-center gap-2">
                  <h1 className="text-2xl font-bold tracking-tight">{club.name}</h1>
                  {club.topic && <Badge variant="outline">{club.topic.name}</Badge>}
                  {removed && <Badge variant="destructive">Removed {formatDate(club.removed_at)}</Badge>}
                </div>
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                  {club.location && (
                    <span className="inline-flex items-center gap-1">
                      <MapPin className="h-3.5 w-3.5" />
                      {club.location}
                    </span>
                  )}
                  <span>Created {formatDate(club.created_at)}</span>
                  {club.owner && (
                    <span>
                      Run by{' '}
                      <Link href={`/users/${club.owner.key}`} className="font-medium text-foreground hover:underline">
                        {club.owner.name}
                      </Link>
                      {club.organization && ` · ${club.organization}`}
                    </span>
                  )}
                </div>
                {club.description && (
                  <p className="max-w-2xl whitespace-pre-wrap break-words text-sm">{club.description}</p>
                )}
                {club.social_links.length > 0 && (
                  <ul className="space-y-0.5 text-sm text-muted-foreground">
                    {club.social_links.map((link) => (
                      <li key={link.platform} className="break-all">
                        <span className="capitalize">{link.platform}</span>: {link.url}
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </div>
            <div className="flex shrink-0 items-start gap-2">
              {removed ? (
                <Button
                  size="sm"
                  className="gap-1.5"
                  disabled={busy}
                  onClick={() => router.post(`/clubs/${club.id}/restore`, {}, options)}
                >
                  <RotateCcw className="h-3.5 w-3.5" />
                  Restore club
                </Button>
              ) : (
                <>
                  <Button size="sm" variant="outline" className="gap-1.5" onClick={() => setDialog('edit')}>
                    <Pencil className="h-3.5 w-3.5" />
                    Edit
                  </Button>
                  <Button size="sm" variant="destructive" className="gap-1.5" onClick={() => setDialog('remove')}>
                    <Trash2 className="h-3.5 w-3.5" />
                    Remove
                  </Button>
                </>
              )}
            </div>
          </div>
        </section>

        <div className="flex flex-wrap gap-2">
          {tabs.map((item) => (
            <Button
              key={item.key}
              size="sm"
              variant={tab === item.key ? 'default' : 'outline'}
              onClick={() => router.get(`/clubs/${club.id}`, { tab: item.key }, { preserveScroll: true, replace: true })}
            >
              {item.label} ({item.count})
            </Button>
          ))}
        </div>

        <div className="divide-y divide-border rounded-2xl border border-border bg-card shadow-sm">
          {rows.data.length === 0 && <p className="px-6 py-12 text-center text-sm text-muted-foreground">{empty}</p>}

          {(tab === 'members' || tab === 'requests') &&
            (rows.data as MemberRow[]).map((row) => (
              <div key={row.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                <PersonCell person={row.user} />
                <div className="flex flex-wrap items-center gap-2">
                  <span className="text-xs text-muted-foreground">
                    {tab === 'requests' ? 'Asked' : 'Joined'} {formatDate(row.since)}
                  </span>
                  {!removed && tab === 'members' && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() =>
                        setConfirm({
                          title: `Remove ${row.user?.name ?? 'this member'} from ${club.name}?`,
                          text: 'They can ask to join again.',
                          button: 'Remove member',
                          run: (o) => router.delete(`/clubs/${club.id}/members/${row.id}`, o),
                        })
                      }
                    >
                      Remove
                    </Button>
                  )}
                  {!removed &&
                    tab === 'requests' &&
                    [true, false].map((approve) => (
                      <Button
                        key={String(approve)}
                        size="sm"
                        variant={approve ? 'default' : 'outline'}
                        disabled={busy}
                        onClick={() => router.post(`/clubs/${club.id}/requests/${row.id}`, { approve }, options)}
                      >
                        {approve ? 'Approve' : 'Decline'}
                      </Button>
                    ))}
                </div>
              </div>
            ))}

          {tab === 'posts' &&
            (rows.data as PostRow[]).map((post) => (
              <div key={post.id} className="flex flex-col gap-4 px-5 py-4 lg:flex-row lg:justify-between">
                <div className="min-w-0 flex-1 space-y-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <PersonCell person={post.author} note={formatDate(post.created_at)} />
                    {post.pinned && <Badge variant="outline">Pinned</Badge>}
                    {post.hidden && <Badge variant="destructive">Hidden</Badge>}
                    {post.open_reports > 0 && (
                      <Badge asChild variant="destructive" className="gap-1">
                        <Link href="/moderation">
                          <Flag className="h-3 w-3" />
                          {post.open_reports} {post.open_reports === 1 ? 'report' : 'reports'}
                        </Link>
                      </Badge>
                    )}
                  </div>
                  <div className="flex gap-3">
                    {post.image && (
                      <img src={post.image} alt="" className="h-20 w-20 shrink-0 rounded-lg object-cover" />
                    )}
                    <p className="min-w-0 whitespace-pre-wrap break-words text-sm">
                      {post.text || <span className="italic text-muted-foreground">No text</span>}
                    </p>
                  </div>
                </div>
                {!removed && (
                  <div className="flex shrink-0 items-start gap-2">
                    {(!post.hidden || post.pinned) && (
                      <Button
                        size="sm"
                        variant="outline"
                        className="gap-1.5"
                        disabled={busy}
                        onClick={() =>
                          router.patch(`/clubs/${club.id}/posts/${post.id}/pin`, { pinned: !post.pinned }, options)
                        }
                      >
                        <Pin className="h-3.5 w-3.5" />
                        {post.pinned ? 'Unpin' : 'Pin'}
                      </Button>
                    )}
                    <Button
                      size="sm"
                      variant="outline"
                      className="gap-1.5"
                      disabled={busy}
                      onClick={() =>
                        setConfirm(
                          post.hidden
                            ? {
                                title: 'Show this post again?',
                                text: 'Everyone in the app can see it. Any open reports on it are dismissed.',
                                button: 'Show post',
                                run: (o) => router.post(`/moderation/posts/${post.id}`, { action: 'dismiss' }, o),
                              }
                            : {
                                title: 'Hide this post?',
                                text: 'It disappears from the app for everyone. Any open reports on it are resolved.',
                                button: 'Hide post',
                                run: (o) => router.post(`/moderation/posts/${post.id}`, { action: 'remove' }, o),
                              },
                        )
                      }
                    >
                      <EyeOff className="h-3.5 w-3.5" />
                      {post.hidden ? 'Show' : 'Hide'}
                    </Button>
                  </div>
                )}
              </div>
            ))}

          {tab === 'challenges' &&
            (rows.data as ChallengeRow[]).map((challenge) => (
              <div key={challenge.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div>
                  <div className="font-medium">{challenge.title}</div>
                  <div className="text-xs text-muted-foreground">
                    {formatDate(challenge.start_date)} – {formatDate(challenge.end_date)}
                    {challenge.goal_value !== null &&
                      ` · Goal: ${formatGoal(challenge.goal_type, challenge.goal_value)}`}
                  </div>
                </div>
                <span className="text-sm text-muted-foreground">
                  {challenge.participants} {challenge.participants === 1 ? 'participant' : 'participants'}
                </span>
              </div>
            ))}
        </div>

        {rows.links.length > 3 && (
          <div className="flex justify-end gap-1">
            {rows.links.map((link, index) => (
              <Button
                key={index}
                variant={link.active ? 'default' : 'outline'}
                size="sm"
                disabled={!link.url}
                onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true })}
                dangerouslySetInnerHTML={{ __html: link.label }}
              />
            ))}
          </div>
        )}
      </div>

      {dialog === 'edit' && <EditDialog club={club} topics={topics} onClose={() => setDialog(null)} />}
      {dialog === 'remove' && <RemoveDialog club={club} onClose={() => setDialog(null)} />}

      <AlertDialog open={confirm !== null} onOpenChange={(open) => !open && !busy && setConfirm(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{confirm?.title}</AlertDialogTitle>
            <AlertDialogDescription>{confirm?.text}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={busy}>Cancel</AlertDialogCancel>
            <Button disabled={busy} onClick={() => confirm?.run(options)}>
              {confirm?.button}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </AdminLayout>
  );
}
