import { Head, router, usePage, useForm, Link } from '@inertiajs/react';
import { 
  ArrowLeft, Check, Ticket, Star, Power, PowerOff, Trash2, 
  MapPin, Calendar, Navigation, Image as ImageIcon,
  ShieldAlert, Building2, Layers, AlignLeft, LayoutList, Bell, Repeat, Users
} from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import AdminLayout from '@/layouts/AdminLayout';

type EventTicket = {
  id: number;
  event_id: number;
  name: string;
  price: string;
  quantity: number;
  is_free: boolean;
  is_access_open: boolean;
  access_code_enabled: boolean;
  access_code: string | null;
  min_per_user: number;
  max_per_user: number;
  sold_count: number;
  points_awarded: number;
};

type EventModel = {
  id: number;
  title: string;
  slug: string;
  type: string;
  description: string | null;
  distance_meters: string | null;
  location_name: string | null;
  cover_url: string | null;
  auto_assign_race_bib: boolean;
  status: string;
  visibility: string;
  start_date: string | null;
  end_date: string | null;
  created_at: string;
  is_featured: boolean;
  reminder: number | null;
  has_recurrence: boolean;
  organization?: {
    name: string;
    email: string;
    slug: string;
  };
  category?: {
    name: string;
    slug: string;
  };
  required_attendee_info?: {
    key: string;
    label: string;
    type: string;
    options?: string[];
  }[];
  sections?: {
    title: string;
    description: string;
    image_url: string | null;
  }[];
  tickets?: EventTicket[];
};

type PageProps = {
  event: EventModel;
  flash?: {
    success?: string;
    error?: string;
  };
};

const formatDate = (dateString: string | null): string => {
  if (!dateString) return '—';
  return new Intl.DateTimeFormat('en-US', {
    month: 'long',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  }).format(new Date(dateString));
};

export default function EventShow() {
  const { event, flash } = usePage<PageProps>().props;

  const toggleStatus = () => {
    router.patch(`/events/${event.id}/status`, {}, { preserveScroll: true });
  };

  const toggleFeature = () => {
    router.patch(`/events/${event.id}/feature`, {}, { preserveScroll: true });
  };

  const deleteEvent = () => {
    if (confirm('Are you sure you want to delete this event? This action cannot be undone.')) {
      router.delete(`/events/${event.id}`);
    }
  };

  return (
    <AdminLayout title="Event Details">
      <Head title={`${event.title} - Event Management`} />

      <div className="space-y-6">
        <div className="flex items-center gap-4">
          <Button variant="outline" size="icon" className="rounded-full" asChild>
            <Link href="/events">
              <ArrowLeft className="w-4 h-4" />
            </Link>
          </Button>
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
              {event.title}
            </h1>
            <div className="flex items-center gap-2 mt-1 text-sm text-slate-500 dark:text-slate-400">
              <span>{event.slug}</span>
              <span>&bull;</span>
              <span className="capitalize">{event.type}</span>
              {event.category && (
                <>
                  <span>&bull;</span>
                  <span>{event.category.name}</span>
                </>
              )}
            </div>
          </div>
          <div className="ml-auto flex items-center gap-2">
             <Badge variant={event.status === 'publish' ? 'default' : 'secondary'} className="px-3 py-1">
                {event.status.toUpperCase()}
              </Badge>
              {event.is_featured && (
                <Badge className="bg-amber-500 hover:bg-amber-600 px-3 py-1">
                  <Star className="w-3 h-3 mr-1 fill-white" /> FEATURED
                </Badge>
              )}
          </div>
        </div>

        {flash?.success && (
          <div className="flex items-center gap-2 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/20">
            <Check className="w-4 h-4" />
            {flash.success}
          </div>
        )}

        <div className="grid grid-cols-1 xl:grid-cols-3 gap-6">
          {/* Main Details Area */}
          <div className="xl:col-span-2 space-y-6">
            
            {/* Hero Cover Image */}
            <section className="rounded-2xl border bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
              {event.cover_url ? (
                <div className="w-full relative bg-slate-950 aspect-[21/9] max-h-[400px]">
                  <img 
                    src={event.cover_url} 
                    alt="Event Cover" 
                    className="object-contain w-full h-full"
                  />
                  <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent pointer-events-none" />
                  <div className="absolute bottom-4 left-6 text-white">
                    <Badge variant="outline" className="border-white/40 text-white bg-black/40 backdrop-blur-md mb-2 capitalize">
                      {event.visibility} Event
                    </Badge>
                  </div>
                </div>
              ) : (
                <div className="h-48 w-full flex flex-col items-center justify-center bg-slate-50 dark:bg-slate-800/50 border-b">
                  <ImageIcon className="w-10 h-10 text-slate-300 dark:text-slate-600 mb-2" />
                  <span className="text-sm text-slate-400">No cover image</span>
                </div>
              )}
              
              <div className="p-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                  {/* Left Column Data */}
                  <div className="space-y-6">
                    <div>
                      <h4 className="text-sm font-medium text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <Calendar className="w-4 h-4" /> Schedule
                      </h4>
                      <div className="space-y-2">
                        <div className="flex flex-col">
                          <span className="text-xs text-slate-400 uppercase">Start</span>
                          <span className="font-medium text-slate-900 dark:text-white">{formatDate(event.start_date)}</span>
                        </div>
                        <div className="flex flex-col">
                          <span className="text-xs text-slate-400 uppercase">End</span>
                          <span className="font-medium text-slate-900 dark:text-white">{formatDate(event.end_date)}</span>
                        </div>
                      </div>
                    </div>

                    <div>
                      <h4 className="text-sm font-medium text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-3">
                        <Building2 className="w-4 h-4" /> Organization
                      </h4>
                      {event.organization ? (
                        <div className="text-sm">
                          <div className="font-medium text-slate-900 dark:text-white">{event.organization.name}</div>
                          <div className="text-slate-500 dark:text-slate-400">{event.organization.email}</div>
                        </div>
                      ) : (
                        <span className="text-sm text-slate-400">None</span>
                      )}
                    </div>
                  </div>
                  
                  {/* Right Column Data */}
                  <div className="space-y-6">
                    <div>
                      <h4 className="text-sm font-medium text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <MapPin className="w-4 h-4" /> Location & Route
                      </h4>
                      <div className="text-sm font-medium text-slate-900 dark:text-white mb-2">
                        {event.location_name || 'No location specified'}
                      </div>
                      <div className="flex flex-col mt-2">
                        <span className="text-xs text-slate-400 uppercase">Distance</span>
                        <span className="font-medium text-slate-900 dark:text-white">
                          {event.distance_meters ? `${(parseInt(event.distance_meters) / 1000).toFixed(2)} km` : '—'}
                        </span>
                      </div>
                    </div>
                    
                    <div>
                      <h4 className="text-sm font-medium text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <ShieldAlert className="w-4 h-4" /> Options & Settings
                      </h4>
                      <div className="space-y-3">
                        <div className="flex items-center justify-between text-sm">
                          <span className="text-slate-700 dark:text-slate-300">Auto-assign Race Bib</span>
                          <Badge variant={event.auto_assign_race_bib ? 'default' : 'outline'}>{event.auto_assign_race_bib ? 'Enabled' : 'Disabled'}</Badge>
                        </div>
                        <div className="flex items-center justify-between text-sm">
                          <span className="text-slate-700 dark:text-slate-300 flex items-center gap-1"><Repeat className="w-3 h-3" /> Recurrence</span>
                          <span className="font-medium">{event.has_recurrence ? 'Yes' : 'No'}</span>
                        </div>
                        <div className="flex items-center justify-between text-sm">
                          <span className="text-slate-700 dark:text-slate-300 flex items-center gap-1"><Bell className="w-3 h-3" /> Reminder</span>
                          <span className="font-medium">{event.reminder ? `${event.reminder}h before` : 'None'}</span>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                {event.description && (
                  <div className="mt-8 pt-6 border-t border-slate-100 dark:border-slate-800">
                    <h4 className="text-sm font-medium text-slate-500 dark:text-slate-400 mb-3 flex items-center gap-2">
                      <AlignLeft className="w-4 h-4" /> Description
                    </h4>
                    <p className="text-sm text-slate-700 dark:text-slate-300 whitespace-pre-wrap leading-relaxed">
                      {event.description}
                    </p>
                  </div>
                )}
              </div>
            </section>

            {/* Sections Display */}
            {event.sections && event.sections.length > 0 && (
              <section className="rounded-2xl border bg-white dark:bg-slate-900 shadow-sm overflow-hidden p-6 space-y-6">
                <h3 className="font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                  <Layers className="w-5 h-5 text-indigo-500" /> Event Sections
                </h3>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                  {event.sections.map((section, idx) => (
                    <div key={idx} className="border border-slate-100 dark:border-slate-800 rounded-xl overflow-hidden bg-slate-50 dark:bg-slate-800/50">
                      {section.image_url && (
                        <div className="h-32 w-full bg-slate-200 dark:bg-slate-950">
                          <img src={section.image_url} alt={section.title} className="w-full h-full object-cover" />
                        </div>
                      )}
                      <div className="p-4 space-y-2">
                        <h4 className="font-medium text-sm text-slate-900 dark:text-white">{section.title}</h4>
                        <p className="text-xs text-slate-600 dark:text-slate-400 line-clamp-3">{section.description}</p>
                      </div>
                    </div>
                  ))}
                </div>
              </section>
            )}

            {/* Required Attendee Info */}
            {event.required_attendee_info && event.required_attendee_info.length > 0 && (
              <section className="rounded-2xl border bg-white dark:bg-slate-900 shadow-sm overflow-hidden p-6">
                <h3 className="font-semibold text-slate-900 dark:text-white flex items-center gap-2 mb-4">
                  <LayoutList className="w-5 h-5 text-indigo-500" /> Required Attendee Information
                </h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                  {event.required_attendee_info.map((info, idx) => (
                    <div key={idx} className="bg-slate-50 dark:bg-slate-800/50 px-3 py-2 rounded-lg border border-slate-100 dark:border-slate-800">
                      <div className="text-xs text-slate-500 dark:text-slate-400 uppercase">{info.type}</div>
                      <div className="text-sm font-medium text-slate-900 dark:text-white">{info.label}</div>
                      {info.options && info.options.length > 0 && (
                        <div className="text-xs text-slate-500 mt-1 truncate">
                          {info.options.join(', ')}
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              </section>
            )}

          </div>

          <div className="space-y-6">
            {/* Admin Actions */}
            <section className="rounded-2xl border bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
              <div className="bg-slate-50 dark:bg-slate-800/50 px-6 py-4 border-b">
                <h3 className="font-semibold text-slate-900 dark:text-white">Admin Actions</h3>
              </div>
              <div className="p-6 space-y-3">
                <Button 
                  onClick={toggleStatus} 
                  variant="outline" 
                  className="w-full justify-start shadow-sm"
                >
                  {event.status === 'publish' ? (
                    <><PowerOff className="w-4 h-4 mr-3 text-red-500" /> Deactivate Event</>
                  ) : (
                    <><Power className="w-4 h-4 mr-3 text-emerald-500" /> Activate Event</>
                  )}
                </Button>
                
                <Button 
                  onClick={toggleFeature} 
                  variant="outline" 
                  className="w-full justify-start shadow-sm"
                >
                  <Star className={`w-4 h-4 mr-3 ${event.is_featured ? 'fill-amber-400 text-amber-400' : 'text-slate-400'}`} />
                  {event.is_featured ? 'Remove from Featured' : 'Feature Event'}
                </Button>
                
                <div className="pt-4 mt-4 border-t border-slate-100 dark:border-slate-800">
                  <Button 
                    onClick={deleteEvent} 
                    variant="ghost" 
                    className="w-full justify-start text-red-600 hover:text-red-700 hover:bg-red-50 dark:text-red-500 dark:hover:text-red-400 dark:hover:bg-red-950/30"
                  >
                    <Trash2 className="w-4 h-4 mr-3" />
                    Delete Event
                  </Button>
                </div>
              </div>
            </section>

            {/* Ticket Management */}
            <section className="rounded-2xl border bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
              <div className="bg-slate-50 dark:bg-slate-800/50 px-6 py-4 border-b flex items-center justify-between">
                <h3 className="font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                  <Ticket className="w-4 h-4 text-indigo-500" /> Event Tickets
                </h3>
                <Badge variant="secondary">{event.tickets?.length || 0}</Badge>
              </div>
              
              <div className="divide-y divide-slate-100 dark:divide-slate-800">
                {event.tickets && event.tickets.length > 0 ? (
                  event.tickets.map(ticket => (
                    <TicketItem key={ticket.id} ticket={ticket} />
                  ))
                ) : (
                  <div className="p-10 text-center text-slate-500 dark:text-slate-400">
                    <Ticket className="w-10 h-10 mx-auto mb-3 opacity-20" />
                    <p className="text-sm">No tickets available.</p>
                  </div>
                )}
              </div>
            </section>
          </div>
        </div>
      </div>
    </AdminLayout>
  );
}

// Subcomponent for each ticket to handle its own points form state
function TicketItem({ ticket }: { ticket: EventTicket }) {
  const { data, setData, patch, processing, errors } = useForm({
    points_awarded: ticket.points_awarded || 0,
  });

  const handleAssignPoints = (e: FormEvent) => {
    e.preventDefault();
    patch(`/events/${ticket.id}/points`, {
      preserveScroll: true,
    });
  };

  return (
    <div className="p-6">
      <div className="mb-4">
        <div className="flex items-start justify-between">
          <div className="text-sm font-semibold text-slate-900 dark:text-white">
            {ticket.name}
          </div>
          <div className="text-xs font-medium px-2 py-1 bg-indigo-50 dark:bg-indigo-500/10 text-indigo-700 dark:text-indigo-400 rounded">
            {ticket.is_free ? 'Free' : `$${ticket.price}`}
          </div>
        </div>
        
        <div className="mt-4 grid grid-cols-2 gap-2 text-xs">
          <div className="bg-slate-50 dark:bg-slate-800/50 p-2 rounded flex flex-col">
            <span className="text-slate-500 dark:text-slate-400">Inventory</span>
            <span className="font-medium text-slate-900 dark:text-white">{ticket.quantity} total</span>
          </div>
          <div className="bg-slate-50 dark:bg-slate-800/50 p-2 rounded flex flex-col">
            <span className="text-slate-500 dark:text-slate-400">Sold</span>
            <span className="font-medium text-slate-900 dark:text-white">{ticket.sold_count}</span>
          </div>
          <div className="bg-slate-50 dark:bg-slate-800/50 p-2 rounded flex flex-col col-span-2">
            <span className="text-slate-500 dark:text-slate-400">Limit per user</span>
            <span className="font-medium text-slate-900 dark:text-white">{ticket.min_per_user} - {ticket.max_per_user} tickets</span>
          </div>
          {ticket.access_code_enabled && (
            <div className="bg-amber-50 dark:bg-amber-500/10 p-2 rounded flex flex-col col-span-2 border border-amber-100 dark:border-amber-500/20">
              <span className="text-amber-600 dark:text-amber-500 font-medium">Access Code Required</span>
              <span className="font-mono text-amber-900 dark:text-amber-300 text-[10px] mt-1">{ticket.access_code}</span>
            </div>
          )}
        </div>
      </div>

      <form onSubmit={handleAssignPoints} className="space-y-3 pt-4 border-t border-slate-100 dark:border-slate-800">
        <Label htmlFor={`points_${ticket.id}`} className="text-sm font-medium">Assign Points</Label>
        <div className="flex gap-2">
          <Input
            id={`points_${ticket.id}`}
            type="number"
            min="0"
            value={data.points_awarded}
            onChange={(e) => setData('points_awarded', parseInt(e.target.value) || 0)}
            className={errors.points_awarded ? 'border-red-500 focus-visible:ring-red-500 h-9 text-sm' : 'h-9 text-sm'}
            placeholder="0"
          />
          <Button type="submit" size="sm" disabled={processing} className="min-w-[80px]">
            {processing ? 'Saving' : 'Save'}
          </Button>
        </div>
        {errors.points_awarded && (
          <p className="text-xs text-red-500">{errors.points_awarded}</p>
        )}
      </form>
    </div>
  );
}
