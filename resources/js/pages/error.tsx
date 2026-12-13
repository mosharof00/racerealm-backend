import { Head, Link } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, Clock, FileQuestion, Lock, ServerCrash, ShieldAlert } from 'lucide-react';
import React from 'react';
import { Button } from '@/components/ui/button';

interface ErrorProps {
    status: number;
}

export default function ErrorPage({ status }: ErrorProps) {
    const errorDetails = (code: number | string) => {
        const statusCode = Number(code);

        switch (statusCode) {
            case 401:
                return {
                    title: 'Unauthorized',
                    description: "You need to be logged in to access this page. Please log in and try again.",
                    icon: <Lock className="h-16 w-16 text-indigo-500 animate-pulse" />,
                    accentColor: 'from-indigo-500/20 to-blue-500/20',
                    borderColor: 'border-indigo-500/30',
                };
            case 404:
                return {
                    title: 'Page Not Found',
                    description: "Sorry, we couldn't find the page you're looking for. It might have been moved or deleted.",
                    icon: <FileQuestion className="h-16 w-16 text-indigo-500 animate-pulse" />,
                    accentColor: 'from-indigo-500/20 to-purple-500/20',
                    borderColor: 'border-indigo-500/30',
                };
            case 403:
                return {
                    title: 'Access Denied',
                    description: "You don't have permission to access this resource. Please contact your administrator or try logging in again.",
                    icon: <Lock className="h-16 w-16 text-amber-500 animate-bounce" />,
                    accentColor: 'from-amber-500/20 to-orange-500/20',
                    borderColor: 'border-amber-500/30',
                };
            case 429:
                return {
                    title: 'Too Many Requests',
                    description: "You've sent too many requests in a short period. Please wait a moment before trying again.",
                    icon: <Clock className="h-16 w-16 text-amber-500 animate-pulse" />,
                    accentColor: 'from-amber-500/20 to-yellow-500/20',
                    borderColor: 'border-amber-500/30',
                };
            case 503:
                return {
                    title: 'Service Unavailable',
                    description: "We're temporarily down for maintenance. Please check back in a few moments.",
                    icon: <ShieldAlert className="h-16 w-16 text-teal-500 animate-pulse" />,
                    accentColor: 'from-teal-500/20 to-emerald-500/20',
                    borderColor: 'border-teal-500/30',
                };
            case 419:
                return {
                    title: 'Page Expired',
                    description: 'Your session has expired due to inactivity. Please refresh the page and try again.',
                    icon: <AlertCircle className="h-16 w-16 text-rose-500 animate-spin" />,
                    accentColor: 'from-rose-500/20 to-pink-500/20',
                    borderColor: 'border-rose-500/30',
                };
            case 500:
            default:
                return {
                    title: 'Internal Server Error',
                    description: "An unexpected error occurred on our server. We are looking into it. Please try again later.",
                    icon: <ServerCrash className="h-16 w-16 text-rose-500 animate-bounce" />,
                    accentColor: 'from-rose-500/20 to-red-500/20',
                    borderColor: 'border-red-500/30',
                };
        }
    };

    const details = errorDetails(status);

    return (
        <div className="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-950 font-sans text-slate-100 antialiased selection:bg-indigo-500 selection:text-white">
            {/* Background elements */}
            <div className="absolute inset-0 z-0">
                <div className="absolute -top-40 -left-40 h-[600px] w-[600px] rounded-full bg-indigo-600/10 blur-[120px] transition-all" />
                <div className="absolute -bottom-40 -right-40 h-[600px] w-[600px] rounded-full bg-purple-600/10 blur-[120px] transition-all" />
                <div className="absolute top-1/2 left-1/2 h-full w-full -translate-x-1/2 -translate-y-1/2 bg-[radial-gradient(ellipse_at_center,rgba(255,255,255,0.015),transparent_60%)]" />
            </div>

            <Head title={`${status} - ${details.title}`} />

            <div className="relative z-10 w-full max-w-lg px-6 text-center">
                {/* Error status card */}
                <div className={`mb-8 flex flex-col items-center justify-center rounded-3xl border ${details.borderColor} bg-slate-900/60 p-8 shadow-2xl backdrop-blur-xl md:p-12`}>
                    <div className={`mb-6 flex h-24 w-24 items-center justify-center rounded-2xl bg-gradient-to-br ${details.accentColor} shadow-inner`}>
                        {details.icon}
                    </div>

                    <div className="mb-2 text-sm font-semibold tracking-widest text-indigo-400 uppercase">
                        Error {status}
                    </div>

                    <h1 className="mb-4 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">
                        {details.title}
                    </h1>

                    <p className="text-base text-slate-400 leading-relaxed">
                        {details.description}
                    </p>

                    <div className="mt-8 flex w-full flex-col sm:flex-row gap-4 justify-center">
                        <Button
                            asChild
                            variant="default"
                            className="h-11 bg-indigo-600 px-6 font-medium text-white hover:bg-indigo-500 hover:-translate-y-[1px] transition-all duration-200 shadow-md shadow-indigo-600/20"
                        >
                            <Link href="/">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Back to safety
                            </Link>
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => window.location.reload()}
                            className="h-11 border-slate-700 bg-transparent text-slate-300 hover:bg-slate-800 hover:text-white transition-all duration-200"
                        >
                            Try Refreshing
                        </Button>
                    </div>
                </div>

                <div className="text-xs text-slate-600">
                    If you believe this is a bug, please contact support.
                </div>
            </div>
        </div>
    );
}
