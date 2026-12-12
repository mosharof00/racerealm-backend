import { ConfirmSaveDialog } from '@/components/confirm-save-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminSettingsLayout from '@/layouts/settings/admin-settings-layout';
import { cn } from '@/lib/utils';
import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, Globe, Save } from 'lucide-react';
import { useState, useRef } from 'react';

type GoogleSettings = {
  google_play_package_name: string;
  google_play_cert_fingerprint: string;
  google_application_credentials: string;
};

type GoogleSettingsPageProps = {
  google: GoogleSettings;
};

/**
 * Inline field row component — each setting gets its own mini-form
 * so only the changed value is submitted, protecting other env values.
 */
function SettingRow({
  label,
  name,
  defaultValue,
  placeholder,
  type = 'text',
  description,
}: {
  label: string;
  name: string;
  defaultValue: string;
  placeholder: string;
  type?: string;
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
        action="/settings/integration/google"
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
                    <CheckCircle2 className="h-3.5 w-3.5" /> Saved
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
                  {processing ? 'Saving...' : 'Save'}
                </Button>
              </div>
            </div>

            <Input
              id={name}
              name={name}
              type={type}
              defaultValue={defaultValue}
              placeholder={placeholder}
              className="h-10"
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

/**
 * File upload row — for credential file uploads.
 */
// function FileUploadRow({
//   label,
//   name,
//   accept,
//   description,
// }: {
//   label: string;
//   name: string;
//   accept: string;
//   description?: string;
// }) {
//   const [isModalOpen, setIsModalOpen] = useState(false);
//   const submitRef = useRef<HTMLButtonElement>(null);

//   const handleConfirm = () => {
//     setIsModalOpen(false);
//     submitRef.current?.click();
//   };

//   return (
//     <>
//       <Form
//         action="/settings/integration/google"
//         method="post"
//         options={{ preserveScroll: true }}
//         encType="multipart/form-data"
//         className="group rounded-lg border border-zinc-100 bg-zinc-50/50 p-4 transition-colors hover:border-zinc-200 dark:border-zinc-800/50 dark:bg-zinc-900/30 dark:hover:border-zinc-700"
//       >
//         {({ processing, recentlySuccessful, errors }) => (
//           <div className="space-y-3">
//             <div className="flex items-center justify-between gap-4">
//               <Label htmlFor={name} className="text-sm font-medium">
//                 {label}
//               </Label>
//               <div className="flex items-center gap-2">
//                 <div
//                   className={cn(
//                     'transition-all duration-300',
//                     recentlySuccessful
//                       ? 'opacity-100 scale-100'
//                       : 'opacity-0 scale-95',
//                   )}
//                 >
//                   <p className="flex items-center gap-1 text-xs font-medium text-emerald-600 dark:text-emerald-400">
//                     <CheckCircle2 className="h-3.5 w-3.5" /> Uploaded
//                   </p>
//                 </div>
//                 <button type="submit" ref={submitRef} className="hidden" />
//                 <Button
//                   type="button"
//                   variant="outline"
//                   size="sm"
//                   disabled={processing}
//                   className="h-8 gap-1.5 text-xs"
//                   onClick={() => setIsModalOpen(true)}
//                 >
//                   <Save className="h-3 w-3" />
//                   {processing ? 'Uploading...' : 'Upload'}
//                 </Button>
//               </div>
//             </div>

//             <input
//               id={name}
//               name={name}
//               type="file"
//               accept={accept}
//               className="block w-full text-sm text-zinc-500 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-100 file:px-4 file:py-2 dark:file:bg-zinc-800 dark:file:text-zinc-300"
//             />

//             {description && (
//               <p className="text-xs text-zinc-500 dark:text-zinc-400">
//                 {description}
//               </p>
//             )}

//             <InputError message={(errors as Record<string, string>)[name]} />
//           </div>
//         )}
//       </Form>

//       <ConfirmSaveDialog
//         open={isModalOpen}
//         onOpenChange={setIsModalOpen}
//         onConfirm={handleConfirm}
//       />
//     </>
//   );
// }

export default function Google({ google }: GoogleSettingsPageProps) {
  return (
    <AdminSettingsLayout title="Play store settings">
      <Head title="Play store settings" />

      <h1 className="sr-only">Play store settings</h1>

      <div className="mx-auto max-w-3xl space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div className="flex items-start gap-4 border-b border-zinc-100 pb-6 dark:border-zinc-900">
          <div className="hidden rounded-lg border border-zinc-200/50 bg-zinc-50 p-3 text-zinc-700 dark:border-zinc-800/50 dark:bg-zinc-900 dark:text-zinc-300 sm:block">
            <Globe className="h-6 w-6" />
          </div>

          <div className="flex-1 space-y-2">
            <Heading
              variant="small"
              title="Play store settings"
              description="Store Google API keys and credentials used by integrations."
            />

            <p className="text-sm text-zinc-500 dark:text-zinc-400">
              Each setting can be saved independently. Only the value you change will be updated.
            </p>
          </div>
        </div>

        <div className="space-y-4">
          <SettingRow
            label="Google Play package name"
            name="google_play_package_name"
            defaultValue={google.google_play_package_name}
            placeholder="com.example.app"
          />

          <SettingRow
            label="Google Play cert fingerprint"
            name="google_play_cert_fingerprint"
            defaultValue={google.google_play_cert_fingerprint}
            placeholder="SHA-256 fingerprint"
          />

          {/* <FileUploadRow
            label="Service account JSON"
            name="GOOGLE_APPLICATION_CREDENTIALS_FILE"
            accept="application/json"
            description={
              google.google_application_credentials
                ? `Current: ${google.google_application_credentials}`
                : 'Not set'
            }
          /> */}
        </div>
      </div>
    </AdminSettingsLayout>
  );
}
