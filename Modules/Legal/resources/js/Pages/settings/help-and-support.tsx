import { LifeBuoy } from 'lucide-react';
import StaticPageEditor from './static-page-editor';

export default function HelpAndSupportPage() {
  return (
    <StaticPageEditor
      pageTitle="Help & Support"
      pageDescription="Manage the help and support page shown to users and visitors."
      action="/settings/help-and-support"
      icon={LifeBuoy}
    />
  );
}
