import { home } from '@/routes';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText } from 'lucide-react';
import { termsAndConditions, helpAndSupport } from '@/routes/public';

type PageData = {
  title: string;
  content: string;
  updated_at?: string;
};

export default function PrivacyPolicy({ page }: { page: PageData }) {

  return (
    <div className="min-h-screen bg-zinc-50/50 dark:bg-zinc-950 text-zinc-900 dark:text-zinc-100 flex flex-col font-sans antialiased">
      <Head title={page.title} />

      {/* Main Content */}
      <main className="flex-1 py-12 md:py-16">
        <div className="max-w-3xl mx-auto px-4 sm:px-6">

          {/* Back Button */}
          <Link
            href={home.url()}
            className="inline-flex items-center gap-2 text-sm font-medium text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100 transition-colors mb-8 group"
          >
            <ArrowLeft className="h-4 w-4 transition-transform group-hover:-translate-x-1" />
            Back to home
          </Link>

          {/* Page Card */}
          <article className="bg-white dark:bg-zinc-900/50 border border-zinc-200/80 dark:border-zinc-800/80 rounded-3xl p-6 sm:p-10 md:p-12 shadow-sm dark:shadow-none transition-colors duration-200">



            <h1 className="text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-zinc-900 dark:text-zinc-50 mb-8 leading-tight">
              {page.title}
            </h1>

            {/* Document Content */}
            {page.content ? (
              <div
                className="prose dark:prose-invert max-w-none text-zinc-700 dark:text-zinc-300 
                  prose-headings:font-bold prose-headings:text-zinc-900 dark:prose-headings:text-zinc-50
                  prose-h2:text-xl prose-h2:sm:text-2xl prose-h2:mt-10 prose-h2:mb-4 prose-h2:border-b prose-h2:border-zinc-100 dark:prose-h2:border-zinc-800/50 prose-h2:pb-2
                  prose-h3:text-lg prose-h3:sm:text-xl prose-h3:mt-8 prose-h3:mb-3
                  prose-p:leading-relaxed prose-p:mb-6 prose-p:text-sm sm:prose-p:text-base
                  prose-ul:list-disc prose-ul:pl-6 prose-ul:mb-6 prose-ul:space-y-2
                  prose-ol:list-decimal prose-ol:pl-6 prose-ol:mb-6 prose-ol:space-y-2
                  prose-strong:font-semibold prose-strong:text-zinc-900 dark:prose-strong:text-zinc-50
                  prose-blockquote:border-l-4 prose-blockquote:border-zinc-300 dark:prose-blockquote:border-zinc-700 prose-blockquote:pl-4 prose-blockquote:italic prose-blockquote:my-6
                  prose-code:bg-zinc-100 dark:prose-code:bg-zinc-800 prose-code:px-1.5 prose-code:py-0.5 prose-code:rounded prose-code:text-xs prose-code:font-mono"
                dangerouslySetInnerHTML={{ __html: page.content }}
              />
            ) : (
              <div className="py-20 text-center text-zinc-500 dark:text-zinc-400">
                <FileText className="h-12 w-12 mx-auto mb-4 stroke-1 opacity-50" />
                <p>No content has been published for this page yet.</p>
              </div>
            )}
          </article>
        </div>
      </main>

      {/* Footer */}
      <footer className="border-t border-zinc-200/60 dark:border-zinc-800/60 py-8 bg-white dark:bg-zinc-950 transition-colors duration-200">
        <div className="max-w-3xl mx-auto px-4 sm:px-6 flex items-center justify-center gap-6 text-xs font-medium text-zinc-500 dark:text-zinc-400">
          <Link href={termsAndConditions.url()} className="hover:text-zinc-900 dark:hover:text-zinc-100 transition-colors">
            Terms & Conditions
          </Link>
          <Link href={helpAndSupport.url()} className="hover:text-zinc-900 dark:hover:text-zinc-100 transition-colors">
            Help & Support
          </Link>
        </div>
      </footer>
    </div>
  );
}
