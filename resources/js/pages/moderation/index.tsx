import { Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Flag, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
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
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

type Report = {
  reason: string;
  details: string | null;
  status: string;
  reporter: string | null;
  created_at: string | null;
};

type QueueItem = {
  id: number;
  type: 'post' | 'comment';
  text: string | null;
  images: string[];
  post_slug: string | null;
  club: string | null;
  content_status: 'visible' | 'hidden' | 'deleted';
  author: { id: number; name: string; username: string | null; status: string } | null;
  reports_count: number;
  last_reported_at: string | null;
  reports: Report[];
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type PageProps = {
  items?: { data: QueueItem[]; links?: PaginationLink[] };
  counts?: { posts: number; comments: number };
  filters?: { type: 'posts' | 'comments'; status: 'open' | 'closed' };
  flash?: { success?: string; error?: string };
};

type Decision = { item: QueueItem; action: 'remove' | 'dismiss' };

const formatDate = (value: string | null): string =>
  value
    ? new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
      }).format(new Date(value))
    : '—';

const contentBadge = (status: QueueItem['content_status']) => {
  if (status === 'deleted') {
    return <Badge variant="destructive">Removed</Badge>;
  }

  if (status === 'hidden') {
    return (
      <Badge variant="default" className="bg-amber-500/10 text-amber-500 border-amber-500/20">
        Hidden
      </Badge>
    );
  }

  return (
    <Badge variant="default" className="bg-emerald-500/10 text-emerald-500 border-emerald-500/20">
      Visible
    </Badge>
  );
};

export default function ModerationIndex() {
  const { items, counts, filters, flash } = usePage<PageProps>().props;
  const type = filters?.type ?? 'posts';
  const status = filters?.status ?? 'open';

  const [decision, setDecision] = useState<Decision | null>(null);
  const [suspendAuthor, setSuspendAuthor] = useState(false);
  const [processing, setProcessing] = useState(false);

  const go = (next: { type?: string; status?: string }) =>
    router.get('/moderation', { type, status, ...next }, { preserveState: true, replace: true });

  const confirm = () => {
    if (!decision) {
      return;
    }

    const path = decision.item.type === 'comment' ? 'comments' : 'posts';
    router.post(
      `/moderation/${path}/${decision.item.id}`,
      { action: decision.action, suspend_author: suspendAuthor },
      {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
          setProcessing(false);
          setDecision(null);
          setSuspendAuthor(false);
        },
      },
    );
  };

  const noun = type === 'comments' ? 'comment' : 'post';

  return (
    <AdminLayout>
      <Head title="Reported content" />

      <div className="space-y-6">
        <div>
          <h1 className="text-2xl font-bold tracking-tight">Reported content</h1>
          <p className="text-sm text-muted-foreground">
            Posts and comments people reported in the app. Apple expects reports to be acted on within 24 hours.
          </p>
        </div>

        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-4 text-emerald-400">
            <CheckCircle2 className="h-5 w-5 shrink-0" />
            <div className="text-sm font-medium">{flash.success}</div>
          </div>
        )}

        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div className="flex flex-wrap gap-2">
            {[
              { key: 'posts', label: 'Posts', count: counts?.posts ?? 0 },
              { key: 'comments', label: 'Comments', count: counts?.comments ?? 0 },
            ].map((tab) => (
              <Button
                key={tab.key}
                size="sm"
                variant={type === tab.key ? 'default' : 'outline'}
                onClick={() => go({ type: tab.key })}
                className="gap-2"
              >
                {tab.label}
                <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-bold text-muted-foreground">
                  {tab.count}
                </span>
              </Button>
            ))}
          </div>
          <div className="flex gap-2">
            {[
              { key: 'open', label: 'Waiting for review' },
              { key: 'closed', label: 'Reviewed' },
            ].map((tab) => (
              <Button
                key={tab.key}
                size="sm"
                variant={status === tab.key ? 'secondary' : 'ghost'}
                onClick={() => go({ status: tab.key })}
              >
                {tab.label}
              </Button>
            ))}
          </div>
        </div>

        <div className="space-y-4">
          {items?.data && items.data.length > 0 ? (
            items.data.map((item) => (
              <div key={`${item.type}-${item.id}`} className="rounded-2xl border border-border bg-card p-5 shadow-sm">
                <div className="flex flex-col gap-4 lg:flex-row lg:justify-between">
                  <div className="min-w-0 flex-1 space-y-3">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                      <span className="font-semibold text-foreground">{item.author?.name ?? 'Unknown user'}</span>
                      {item.author?.username && <span className="text-muted-foreground">@{item.author.username}</span>}
                      {item.author && item.author.status !== 'active' && (
                        <Badge variant="destructive">Account {item.author.status}</Badge>
                      )}
                      {item.club && <Badge variant="outline">Club: {item.club}</Badge>}
                      {contentBadge(item.content_status)}
                    </div>

                    <p className="whitespace-pre-wrap break-words text-sm text-foreground">
                      {item.text || <span className="italic text-muted-foreground">No text</span>}
                    </p>

                    {item.images.length > 0 && (
                      <div className="flex flex-wrap gap-2">
                        {item.images.slice(0, 4).map((src) => (
                          <a key={src} href={src} target="_blank" rel="noreferrer">
                            <img src={src} alt="" className="h-20 w-20 rounded-lg border border-border object-cover" />
                          </a>
                        ))}
                      </div>
                    )}

                    <div className="space-y-1.5 rounded-xl bg-muted/40 p-3">
                      <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        <Flag className="h-3.5 w-3.5" />
                        {item.reports_count} {item.reports_count === 1 ? 'report' : 'reports'} · last {formatDate(item.last_reported_at)}
                      </div>
                      {item.reports.map((report, index) => (
                        <div key={index} className="text-sm">
                          <span className="font-medium text-foreground">{report.reason}</span>
                          <span className="text-muted-foreground"> by {report.reporter ?? 'deleted user'}</span>
                          {report.details && <span className="text-muted-foreground"> — “{report.details}”</span>}
                        </div>
                      ))}
                    </div>
                  </div>

                  {status === 'open' && (
                    <div className="flex shrink-0 flex-row gap-2 lg:flex-col">
                      <Button
                        size="sm"
                        variant="destructive"
                        className="gap-1.5"
                        onClick={() => setDecision({ item, action: 'remove' })}
                      >
                        <Trash2 className="h-3.5 w-3.5" />
                        Remove {noun}
                      </Button>
                      <Button
                        size="sm"
                        variant="outline"
                        className="gap-1.5"
                        onClick={() => setDecision({ item, action: 'dismiss' })}
                      >
                        <ShieldCheck className="h-3.5 w-3.5" />
                        Keep, dismiss reports
                      </Button>
                    </div>
                  )}
                </div>
              </div>
            ))
          ) : (
            <div className="rounded-2xl border border-border bg-card px-6 py-12 text-center text-muted-foreground">
              <ShieldCheck className="mx-auto mb-2 h-8 w-8 text-muted-foreground/50" />
              {status === 'open' ? `No reported ${type} waiting for review.` : `No reviewed ${type} yet.`}
            </div>
          )}
        </div>

        {items?.links && items.links.length > 3 && (
          <div className="flex justify-end gap-1">
            {items.links.map((link, i) => (
              <Button
                key={i}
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

      <AlertDialog
        open={decision !== null}
        onOpenChange={(open) => {
          if (!open && !processing) {
            setDecision(null);
            setSuspendAuthor(false);
          }
        }}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              {decision?.action === 'remove' ? `Remove this ${noun}?` : `Keep this ${noun}?`}
            </AlertDialogTitle>
            <AlertDialogDescription>
              {decision?.action === 'remove'
                ? `The ${noun} disappears for everyone and its reports are marked resolved.`
                : `The reports are dismissed and the ${noun} stays visible${type === 'posts' ? ' (it is restored if reports had hidden it)' : ''}.`}
            </AlertDialogDescription>
          </AlertDialogHeader>

          {decision?.item.author && decision.item.author.status === 'active' && (
            <div className="flex items-start gap-3 rounded-lg border border-border p-3">
              <Checkbox
                id="suspend-author"
                checked={suspendAuthor}
                onCheckedChange={(checked) => setSuspendAuthor(checked === true)}
              />
              <Label htmlFor="suspend-author" className="text-sm leading-snug font-normal">
                Also suspend {decision.item.author.name}. They are signed out everywhere and cannot sign in until an
                admin sets their account back to active on the Users page.
              </Label>
            </div>
          )}

          <AlertDialogFooter>
            <AlertDialogCancel disabled={processing}>Cancel</AlertDialogCancel>
            <Button
              variant={decision?.action === 'remove' ? 'destructive' : 'default'}
              disabled={processing}
              onClick={confirm}
            >
              {decision?.action === 'remove' ? `Remove ${noun}` : 'Dismiss reports'}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </AdminLayout>
  );
}
