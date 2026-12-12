import { ConfirmSaveDialog } from '@/components/confirm-save-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminSettingsLayout from '@/layouts/settings/admin-settings-layout';
import { cn } from '@/lib/utils';
import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, Mail, Save } from 'lucide-react';
import { useState, useRef } from 'react';

type SmtpSettings = {
  mail_mailer: string;
  mail_host: string;
  mail_port: string;
  mail_username: string;
  mail_password: string;
  mail_from_address: string;
  mail_from_name: string;
  mail_encryption: string;
};

type SmtpSettingsPageProps = {
  smtp: SmtpSettings;
};

const mailerOptions = [
  { value: 'smtp', label: 'SMTP' },
  { value: 'sendmail', label: 'Sendmail' },
  { value: 'mailgun', label: 'Mailgun' },
  { value: 'ses', label: 'SES' },
  { value: 'log', label: 'Log' },
];

const encryptionOptions = [
  { value: '', label: 'None' },
  { value: 'tls', label: 'TLS' },
  { value: 'ssl', label: 'SSL' },
];

const selectClassName =
  'h-10 w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm shadow-sm outline-none transition focus:border-zinc-400 focus:ring-2 focus:ring-zinc-200 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-100 dark:focus:border-zinc-700 dark:focus:ring-zinc-900';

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
        action="/settings/integration/smtp"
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

function SettingSelectRow({
  label,
  name,
  defaultValue,
  options,
  description,
  required = false,
}: {
  label: string;
  name: string;
  defaultValue?: string;
  options: { value: string; label: string }[];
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
        action="/settings/integration/smtp"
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

            <select
              id={name}
              name={name}
              defaultValue={defaultValue}
              className={selectClassName}
              required={required}
            >
              {options.map((option) => (
                <option key={option.value || 'none'} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>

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

export default function Smtp({ smtp }: SmtpSettingsPageProps) {
  return (
    <AdminSettingsLayout title="SMTP settings">
      <Head title="SMTP settings" />

      <h1 className="sr-only">SMTP settings</h1>

      <div className="mx-auto max-w-3xl space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div className="flex items-start gap-4 border-b border-zinc-100 pb-6 dark:border-zinc-900">
          <div className="hidden rounded-lg border border-zinc-200/50 bg-zinc-50 p-3 text-zinc-700 dark:border-zinc-800/50 dark:bg-zinc-900 dark:text-zinc-300 sm:block">
            <Mail className="h-6 w-6" />
          </div>

          <div className="flex-1 space-y-2">
            <Heading
              variant="small"
              title="SMTP settings"
              description="Update the mail connection used for outgoing notifications and emails."
            />

            <p className="text-sm text-zinc-500 dark:text-zinc-400">
              Each setting can be saved independently. Only the value you change will be updated.
            </p>
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2">
            <SettingSelectRow
              label="Mailer"
              name="mail_mailer"
              defaultValue={smtp.mail_mailer}
              options={mailerOptions}
              required
            />
          </div>

          <SettingRow
            label="Mail host"
            name="mail_host"
            defaultValue={smtp.mail_host}
            placeholder="smtp.mailtrap.io"
            required
          />

          <SettingRow
            label="Mail port"
            name="mail_port"
            type="number"
            defaultValue={smtp.mail_port}
            placeholder="587"
            required
          />

          <SettingRow
            label="Mail username"
            name="mail_username"
            defaultValue={smtp.mail_username}
            placeholder="your-username"
          />

          <SettingRow
            label="Mail password"
            name="mail_password"
            type="password"
            defaultValue={smtp.mail_password}
            placeholder="••••••••"
          />

          <SettingRow
            label="From address"
            name="mail_from_address"
            type="email"
            defaultValue={smtp.mail_from_address}
            placeholder="no-reply@example.com"
            required
          />

          <SettingRow
            label="From name"
            name="mail_from_name"
            defaultValue={smtp.mail_from_name}
            placeholder="Acme Dashboard"
            required
          />

          <div className="sm:col-span-2">
            <SettingSelectRow
              label="Encryption"
              name="mail_encryption"
              defaultValue={smtp.mail_encryption}
              options={encryptionOptions}
            />
          </div>
        </div>
      </div>
    </AdminSettingsLayout>
  );
}
