import { ConfirmSaveDialog } from '@/components/confirm-save-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AdminSettingsLayout from '@/layouts/settings/admin-settings-layout';
import { cn } from '@/lib/utils';
import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, Flame, Save } from 'lucide-react';
import { useState, useRef } from 'react';

type FirebaseSettings = {
  has_credentials: boolean;
  credentials_path?: string | null;
};

type FirebaseSettingsPageProps = {
  firebase: FirebaseSettings;
};

/**
 * File upload row — for credential file uploads.
 */
function FileUploadRow({
  label,
  name,
  accept,
  description,
}: {
  label: string;
  name: string;
  accept: string;
  description?: string;
}) {
  const [isModalOpen, setIsModalOpen] = useState(false);
  const submitRef = useRef<HTMLButtonElement>(null);

  const handleConfirm = () => {
    setIsModalOpen(false);
    submitRef.current?.click();
  };

  return (
    <>
      <Form
        action="/settings/integration/firebase"
        method="post"
        options={{ preserveScroll: true }}
        encType="multipart/form-data"
        className="group rounded-lg border border-zinc-100 bg-zinc-50/50 p-4 transition-colors hover:border-zinc-200 dark:border-zinc-800/50 dark:bg-zinc-900/30 dark:hover:border-zinc-700"
      >
        {({ processing, recentlySuccessful, errors }) => (
          <div className="space-y-3">
            <div className="flex items-center justify-between gap-4">
              <Label htmlFor={name} className="text-sm font-medium">
                {label}
              </Label>
              <div className="flex items-center gap-2">
                <div
                  className={cn(
                    'transition-all duration-300',
                    recentlySuccessful
                      ? 'opacity-100 scale-100'
                      : 'opacity-0 scale-95',
                  )}
                >
                  <p className="flex items-center gap-1 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                    <CheckCircle2 className="h-3.5 w-3.5" /> Uploaded
                  </p>
                </div>
                <button type="submit" ref={submitRef} className="hidden" />
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={processing}
                  className="h-8 gap-1.5 text-xs"
                  onClick={() => setIsModalOpen(true)}
                >
                  <Save className="h-3 w-3" />
                  {processing ? 'Uploading...' : 'Upload'}
                </Button>
              </div>
            </div>

            <input
              id={name}
              name={name}
              type="file"
              accept={accept}
              className="block w-full text-sm text-zinc-500 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-100 file:px-4 file:py-2 dark:file:bg-zinc-800 dark:file:text-zinc-300"
            />

            {description && (
              <p className="text-xs text-zinc-500 dark:text-zinc-400">
                {description}
              </p>
            )}

            <InputError message={(errors as Record<string, string>)[name]} />
          </div>
        )}
      </Form>

      <ConfirmSaveDialog
        open={isModalOpen}
        onOpenChange={setIsModalOpen}
        onConfirm={handleConfirm}
      />
    </>
  );
}

export default function Firebase({ firebase }: FirebaseSettingsPageProps) {
  return (
    <AdminSettingsLayout title="Firebase settings">
      <Head title="Firebase settings" />

      <h1 className="sr-only">Firebase settings</h1>

      <div className="mx-auto max-w-3xl space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div className="flex items-start gap-4 border-b border-zinc-100 pb-6 dark:border-zinc-900">
          <div className="hidden rounded-lg border border-zinc-200/50 bg-zinc-50 p-3 text-zinc-700 dark:border-zinc-800/50 dark:bg-zinc-900 dark:text-zinc-300 sm:block">
            <Flame className="h-6 w-6" />
          </div>

          <div className="flex-1 space-y-2">
            <Heading
              variant="small"
              title="Firebase settings"
              description="Store Firebase credentials used by integrations."
            />
          </div>
        </div>

        <div className="space-y-4">
          <FileUploadRow
            label="Service account JSON"
            name="firebase_credentials_file"
            accept="application/json"
            description={
              firebase.has_credentials
                ? `Current: ${firebase.credentials_path || 'Set'}`
                : 'Not set'
            }
          />
        </div>
      </div>
    </AdminSettingsLayout>
  );
}
