import type { InertiaLinkProps } from '@inertiajs/react';
import { dashboard } from '@/routes';
import * as account from '@/routes/account';
import { edit as editProfile } from '@/routes/profile';
import staticPages from '@/routes/static-pages';

export type GlobalSearchItem = {
    id: string;
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    description?: string;
    roles?: string[];
    permissions?: string[];
};

export type GlobalSearchSection = {
    title: string;
    items: GlobalSearchItem[];
};

export const globalSearchSections: GlobalSearchSection[] = [
    {
        title: 'Overview',
        items: [
            {
                id: 'dashboard',
                title: 'Dashboard',
                href: dashboard(),
                description: 'Platform insights and user administration',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'users',
                title: 'User management',
                href: '/users',
                description: 'Manage users, roles, and system access',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'events',
                title: 'Event management',
                href: '/events',
                description: 'Manage events, ticket types, and event details',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'event-registrations',
                title: 'Event Registrations',
                href: '/events/registrations',
                description: 'View and manage event attendee registrations',
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        title: 'Ecommerce',
        items: [
            {
                id: 'products',
                title: 'Products',
                href: '/ecommerce/products',
                description: 'Manage products, inventory, and rewards shop catalog',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'categories',
                title: 'Categories',
                href: '/ecommerce/categories',
                description: 'Manage product categories and classifications',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'orders',
                title: 'Orders',
                href: '/ecommerce/orders',
                description: 'View and manage customer shop orders',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'shop-settings',
                title: 'Shop Settings',
                href: '/ecommerce/settings',
                description: 'Configure shop points, redemption, and reward rules',
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        title: 'Withdrawals',
        items: [
            {
                id: 'withdrawals-list',
                title: 'Withdrawal Requests',
                href: '/withdrawals',
                description: 'Manage organizer payouts and withdrawal requests',
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'withdrawals-settings',
                title: 'Withdraw Settings',
                href: '/withdrawals/settings',
                description: 'Configure withdrawal thresholds and payout options',
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        title: 'Administration',
        items: [
            {
                id: 'privacy-policy',
                title: 'Privacy Policy',
                href: staticPages.privacyPolicy.edit(),
                description: 'Edit platform privacy policy text',
            },
            {
                id: 'terms-and-conditions',
                title: 'Terms and Conditions',
                href: staticPages.termsAndConditions.edit(),
                description: 'Edit platform terms and conditions text',
            },
            {
                id: 'help-support',
                title: 'Help & Support',
                href: staticPages.helpAndSupport.edit(),
                description: 'Edit platform help and support text',
            },
        ],
    },
    {
        title: 'Administration / Settings / Account',
        items: [
            {
                id: 'account-settings',
                title: 'Account settings',
                href: account.edit(),
                description: 'Manage your primary account details',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'account-settings-profile',
                title: 'Profile settings',
                href: editProfile(),
                description: 'Update your personal profile information',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'account-settings-password',
                title: 'Password settings',
                href: '/settings/password',
                description: 'Change your account security password',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'account-settings-appearance',
                title: 'Appearance settings',
                href: '/settings/appearance',
                description: 'Manage platform UI theme (Dark/Light mode)',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        title: 'Administration / Settings / Integrations',
        items: [
            {
                id: 'integration-settings-smtp',
                title: 'SMTP settings',
                href: '/settings/integration/smtp',
                description: 'Configure email delivery credentials',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'integration-settings-stripe',
                title: 'Stripe settings',
                href: '/settings/integration/stripe',
                description: 'Configure Stripe API keys and webhook signing secret',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'integration-settings-google',
                title: 'Play store settings',
                href: '/settings/integration/google',
                description: 'Configure Google Play Store and API services',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'integration-settings-apple',
                title: 'Apple settings',
                href: '/settings/integration/apple',
                description: 'Configure Apple login and integrations',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'integration-settings-firebase',
                title: 'Firebase settings',
                href: '/settings/integration/firebase',
                description: 'Configure Firebase services and credentials',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        title: 'Administration / Settings / System',
        items: [
            {
                id: 'settings-system-branding',
                title: 'System branding',
                href: '/settings/system',
                description: 'Update application name, logo, and generic branding',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        title: 'Development',
        items: [
            {
                id: 'development-chat-broadcast-tester',
                title: 'Chat broadcast tester',
                href: '/settings/development/chat-broadcast-tester',
                description: 'Test WebSocket events and real-time chat broadcasting',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'development-db-manager',
                title: 'Database Manager',
                href: '/settings/development/db-manager',
                description: 'Manage and inspect database schemas and tables',
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
            },
        ],
    },
];

export const globalSearchItems: (GlobalSearchItem & { section: string })[] =
    globalSearchSections.flatMap((section) =>
        section.items.map((item) => ({ ...item, section: section.title })),
    );

