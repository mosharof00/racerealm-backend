import { ConfirmSaveDialog } from '@/components/confirm-save-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminSettingsLayout from '@/layouts/settings/admin-settings-layout';
import { cn } from '@/lib/utils';
import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, Save, Sparkles } from 'lucide-react';
import { useState, useRef } from 'react';

type OpenAiSettings = {
  configured: boolean;
};

type OpenAiSettingsPageProps = {
  openAi: OpenAiSettings;
};

/**
 * Inline field row — each setting gets its own mini-form
 * so only the changed value is submitted, protecting other env values.
 */
function SettingRow({
  label,
  name,
  defaultValue,
  placeholder,
  type = 'text',
  description,
  required = false,
}: {
  label: string;
  name: string;
  defaultValue?: string;
  placeholder: string;
  type?: string;
  description?: string;
  required?: boolean;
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
        action="/settings/integration/ai"
        method="post"
        options={{ preserveScroll: true }}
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
              required={required}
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

export default function Ai({ openAi }: OpenAiSettingsPageProps) {
  return (
    <AdminSettingsLayout title="AI settings">
      <Head title="AI settings" />

      <h1 className="sr-only">AI settings</h1>

      <div className="mx-auto max-w-3xl space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div className="flex items-start gap-4 border-b border-zinc-100 pb-6 dark:border-zinc-900">
          <div className="hidden rounded-lg border border-zinc-200/50 bg-zinc-50 p-3 text-zinc-700 dark:border-zinc-800/50 dark:bg-zinc-900 dark:text-zinc-300 sm:block">
            <Sparkles className="h-6 w-6" />
          </div>

          <div className="flex-1 space-y-2">
            <Heading
              variant="small"
              title="AI settings"
              description="Store the OpenAI API key used by your AI integrations."
            />

            <p className="text-sm text-zinc-500 dark:text-zinc-400">
              {openAi.configured
                ? 'An OpenAI key is already configured. Enter a new value to replace it.'
                : 'No OpenAI key is configured yet.'}
            </p>
          </div>
        </div>

        <div className="space-y-4">
          <SettingRow
            label="OpenAI API key"
            name="openai_api_key"
            type="password"
            placeholder="sk-..."
            required={true}
          />
        </div>
      </div>
    </AdminSettingsLayout>
  );
}
