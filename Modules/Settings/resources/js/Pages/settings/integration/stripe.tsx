import { ConfirmSaveDialog } from '@/components/confirm-save-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminSettingsLayout from '@/layouts/settings/admin-settings-layout';
import { cn } from '@/lib/utils';
import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, CreditCard, Copy, Check, Save, ShieldCheck, AlertCircle } from 'lucide-react';
import { useState, useRef } from 'react';

type StripeSettings = {
  stripe_key: string;
  has_stripe_secret: boolean;
  has_stripe_webhook_secret: boolean;
};

type StripeSettingsPageProps = {
  stripe: StripeSettings;
};

function SettingRow({
  label,
  name,
  defaultValue,
  placeholder,
  type = 'text',
  description,
  isConfigured,
}: {
  label: string;
  name: string;
  defaultValue?: string;
  placeholder: string;
  type?: string;
  description?: string;
  isConfigured?: boolean;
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
        action="/settings/integration/stripe"
        method="post"
        options={{ preserveScroll: true }}
        className="group rounded-lg border border-zinc-100 bg-zinc-50/50 p-4 transition-colors hover:border-zinc-200 dark:border-zinc-800/50 dark:bg-zinc-900/30 dark:hover:border-zinc-700"
      >
        {({ processing, recentlySuccessful, errors }) => (
          <div className="space-y-3">
            <div className="flex items-center justify-between gap-4">
              <div className="flex items-center gap-2">
                <Label htmlFor={name} className="text-sm font-medium">
                  {label}
                </Label>
                {isConfigured !== undefined ? (
                  isConfigured ? (
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400">
                      <ShieldCheck className="h-3 w-3" /> Configured
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-950/60 dark:text-amber-400">
                      <AlertCircle className="h-3 w-3" /> Not Configured
                    </span>
                  )
                ) : null}
              </div>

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
                  onClick={() => setIsModalOpen(true)}
                  className="h-8 gap-1.5 text-xs font-medium"
                >
                  <Save className="h-3.5 w-3.5" /> {processing ? 'Saving...' : 'Save'}
                </Button>
              </div>
            </div>

            {description ? (
              <p className="text-xs text-muted-foreground">{description}</p>
            ) : null}

            <Input
              id={name}
              name={name}
              type={type}
              defaultValue={defaultValue}
              placeholder={placeholder}
              className="bg-white font-mono text-xs dark:bg-zinc-950"
            />

            <InputError message={(errors as Record<string, string>)[name]} />
          </div>
        )}
      </Form>

      <ConfirmSaveDialog
        open={isModalOpen}
        onOpenChange={setIsModalOpen}
        onConfirm={handleConfirm}
        title={`Save ${label}`}
        description={`Are you sure you want to update ${label.toLowerCase()}?`}
      />
    </>
  );
}

export default function StripeSettingsPage({ stripe }: StripeSettingsPageProps) {
  const [copied, setCopied] = useState(false);
  const webhookUrl = typeof window !== 'undefined'
    ? `${window.location.origin}/api/v1/stripe/webhook`
    : 'https://aarongonzales01_backend.test/api/v1/stripe/webhook';

  const copyWebhookUrl = () => {
    navigator.clipboard.writeText(webhookUrl);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <AdminSettingsLayout title="Stripe Settings">
      <Head title="Stripe Settings" />

      <div className="space-y-6">
        <div>
          <Heading
            title="Stripe Payment Integration"
            description="Manage your Stripe API keys and webhook secret for processing payments."
          />
        </div>

        {/* Webhook Info Card */}
        <div className="rounded-xl border border-blue-100 bg-blue-50/50 p-5 dark:border-blue-900/40 dark:bg-blue-950/20">
          <div className="flex items-start gap-4">
            <div className="rounded-lg bg-blue-100 p-2.5 dark:bg-blue-900/60">
              <CreditCard className="h-5 w-5 text-blue-600 dark:text-blue-400" />
            </div>
            <div className="flex-1 space-y-2">
              <h4 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                Stripe Webhook Configuration
              </h4>
              <p className="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">
                Add this Webhook URL in your Stripe Dashboard under <span className="font-semibold text-zinc-900 dark:text-zinc-100">Developers &rarr; Webhooks</span> for events: <code className="rounded bg-blue-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-blue-700 dark:bg-blue-900/60 dark:text-blue-300">checkout.session.completed</code> and <code className="rounded bg-blue-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-blue-700 dark:bg-blue-900/60 dark:text-blue-300">payment_intent.succeeded</code>.
              </p>
              <div className="flex items-center gap-2 pt-1">
                <Input
                  readOnly
                  value={webhookUrl}
                  className="h-8 bg-white font-mono text-xs text-zinc-700 dark:bg-zinc-900 dark:text-zinc-300"
                />
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  onClick={copyWebhookUrl}
                  className="h-8 gap-1.5 text-xs"
                >
                  {copied ? (
                    <>
                      <Check className="h-3.5 w-3.5 text-emerald-600" /> Copied
                    </>
                  ) : (
                    <>
                      <Copy className="h-3.5 w-3.5" /> Copy
                    </>
                  )}
                </Button>
              </div>
            </div>
          </div>
        </div>

        {/* Credentials Form Section */}
        <div className="space-y-4">
          <SettingRow
            label="Stripe Publishable Key"
            name="stripe_key"
            defaultValue={stripe.stripe_key}
            placeholder="pk_live_... or pk_test_..."
            description="Your Stripe publishable API key used on client-side requests."
          />

          <SettingRow
            label="Stripe Secret Key"
            name="stripe_secret"
            isConfigured={stripe.has_stripe_secret}
            placeholder={
              stripe.has_stripe_secret
                ? '•••••••••••••••••••• (Configured - enter new key to update)'
                : 'sk_live_... or sk_test_...'
            }
            type="password"
            description="Your Stripe secret API key used for secure server API calls."
          />

          <SettingRow
            label="Stripe Webhook Signing Secret"
            name="stripe_webhook_secret"
            isConfigured={stripe.has_stripe_webhook_secret}
            placeholder={
              stripe.has_stripe_webhook_secret
                ? '•••••••••••••••••••• (Configured - enter new secret to update)'
                : 'whsec_...'
            }
            type="password"
            description="Signing secret provided by Stripe for verifying webhook signatures."
          />
        </div>
      </div>
    </AdminSettingsLayout>
  );
}
