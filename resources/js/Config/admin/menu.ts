import type { InertiaLinkProps } from '@inertiajs/react';
import {
    ClipboardList,
    Coins,
    FileText,
    FolderTree,
    Globe,
    LifeBuoy,
    Mail,
    Package,
    Scale,
    Settings,
    ShoppingBag,
    Star,
    Tag,
    Ticket,
    Trophy,
    User,
    Users,
    WrenchIcon,
} from 'lucide-react';
import type { ComponentType, SVGProps } from 'react';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import * as account from '@/routes/account';
import { edit as editProfile } from '@/routes/profile';
import staticPages from '@/routes/static-pages';

type AdminMenuHref = NonNullable<InertiaLinkProps['href']>;

export type AdminMenuItem = {
    id: string;
    title: string;
    href?: AdminMenuHref | null;
    icon?: ComponentType<SVGProps<SVGSVGElement>>;
    permissions?: string[];
    roles?: string[];
    featureFlag?: string;
    relatedRoutes?: string[];
    children?: AdminMenuItem[];
    helperLabel?: string;
    description?: string;
};

export type AdminMenuItemColors = {
    defaultTextClass: string;
    hoverTextClass: string;
    activeTextClass: string;
    defaultBackgroundClass: string;
    hoverBackgroundClass: string;
    activeBackgroundClass: string;
};

export type AdminMenuSection = {
    id: string;
    title: string;
    description?: string;
    items: AdminMenuItem[];
    footerAction?: {
        label: string;
        href?: AdminMenuHref | null;
    };
};

type AccessContext = {
    userRoles: string[];
    userPermissions: string[];
    ecommerceFeatures?: Record<string, boolean>;
};

export const adminMenuSections: AdminMenuSection[] = [
    {
        id: 'overview',
        title: 'Overview',
        description: 'Platform insights and user administration',
        items: [
            {
                id: 'dashboard',
                title: 'Dashboard',
                href: dashboard(),
                icon: Settings,
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'users',
                title: 'User management',
                href: '/users',
                relatedRoutes: ['/users', '/users/[^/]+'],
                icon: Users,
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'events',
                title: 'Event management',
                href: '/events',
                relatedRoutes: ['/events', '/events/(?!registrations)[^/]+'],
                icon: Ticket,
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'event-registrations',
                title: 'Event Registrations',
                href: '/events/registrations',
                relatedRoutes: ['/events/registrations', '/events/registrations/[^/]+'],
                icon: ClipboardList,
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        id: 'ecommerce',
        title: 'Ecommerce',
        description: 'Rewards shop, products, orders, and configuration',
        items: [
            {
                id: 'products',
                title: 'Products',
                href: '/ecommerce/products',
                relatedRoutes: ['/ecommerce/products', '/ecommerce/products/[^/]+'],
                icon: Package,
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'categories',
                title: 'Categories',
                href: '/ecommerce/categories',
                relatedRoutes: ['/ecommerce/categories'],
                icon: FolderTree,
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'orders',
                title: 'Orders',
                href: '/ecommerce/orders',
                relatedRoutes: ['/ecommerce/orders', '/ecommerce/orders/[^/]+'],
                icon: ShoppingBag,
                roles: ['super-admin', 'admin'],
            },
            
            {
                id: 'shop-settings',
                title: 'Shop Settings',
                href: '/ecommerce/settings',
                relatedRoutes: ['/ecommerce/settings'],
                icon: Settings,
                featureFlag: 'points_redemption',
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        id: 'withdrawals',
        title: 'Withdrawals',
        description: 'Manage organizer payouts and withdrawal settings',
        items: [
            {
                id: 'withdrawals-list',
                title: 'Withdrawal Requests',
                href: '/withdrawals',
                relatedRoutes: ['/withdrawals', '/withdrawals/(?!settings)[^/]+'],
                icon: Coins,
                roles: ['super-admin', 'admin'],
            },
            {
                id: 'withdrawals-settings',
                title: 'Withdraw Settings',
                href: '/withdrawals/settings',
                relatedRoutes: ['/withdrawals/settings'],
                icon: Settings,
                roles: ['super-admin', 'admin'],
            },
        ],
    },
    {
        id: 'administration',
        title: 'Administration',
        description: 'Manage settings, policies, and system configuration',
        items: [
            {
                id: 'privacy-policy',
                title: 'Privacy Policy',
                href: staticPages.privacyPolicy.edit(),
                icon: FileText,
            },
            {
                id: 'terms-and-conditions',
                title: 'Terms and Conditions',
                href: staticPages.termsAndConditions.edit(),
                icon: Scale,
            },
            {
                id: 'help-support',
                title: 'Help & Support',
                href: staticPages.helpAndSupport.edit(),
                icon: LifeBuoy,
            },
            {
                id: 'settings',
                title: 'Settings',
                href: null,
                icon: Settings,
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
                children: [
                    {
                        id: 'account-settings',
                        title: 'Account settings',
                        href: account.edit(),
                        relatedRoutes: [
                            toUrl(editProfile()),
                            '/settings/password',
                            '/settings/appearance',
                            '/settings/account',
                            '',
                        ],
                        icon: User,
                        permissions: ['manage settings'],
                        roles: ['super-admin', 'admin'],
                        // children: [
                        //     {
                        //         id: 'account-settings-profile',
                        //         title: 'Profile',
                        //         href: editProfile(),
                        //         icon: UserIcon,
                        //         permissions: [],
                        //         roles: ['super-admin', 'admin'],
                        //     },
                        //     {
                        //         id: 'account-settings-password',
                        //         title: 'Password',
                        //         href: editPassword(),
                        //         icon: KeyIcon,
                        //         permissions: [],
                        //         roles: ['super-admin', 'admin'],
                        //     },
                        //     {
                        //         id: 'account-settings-appearance',
                        //         title: 'Appearance',
                        //         href: editAppearance(),
                        //         icon: Palette,
                        //         permissions: [],
                        //         roles: ['super-admin', 'admin'],
                        //     },
                        // ],
                    },
                    {
                        id: 'integration-settings',
                        title: 'Integration settings',
                        href: null,
                        icon: Mail,
                        permissions: ['manage settings'],
                        roles: ['super-admin', 'admin'],
                        children: [
                            {
                                id: 'integration-settings-smtp',
                                title: 'SMTP settings',
                                href: '/settings/integration/smtp',
                                permissions: ['manage settings'],
                                roles: ['super-admin', 'admin'],
                            },
                            {
                                id: 'integration-settings-stripe',
                                title: 'Stripe settings',
                                href: '/settings/integration/stripe',
                                permissions: ['manage settings'],
                                roles: ['super-admin', 'admin'],
                            },
                            // {
                            //     id: 'integration-settings-ai',
                            //     title: 'AI settings',
                            //     href: '/settings/integration/ai',
                            //     permissions: ['manage settings'],
                            //     roles: ['super-admin', 'admin'],
                            // },
                            {
                                id: 'integration-settings-google',
                                title: 'Play store settings',
                                href: '/settings/integration/google',
                                permissions: ['manage settings'],
                                roles: ['super-admin', 'admin'],
                            },
                            {
                                id: 'integration-settings-apple',
                                title: 'Apple settings',
                                href: '/settings/integration/apple',
                                permissions: ['manage settings'],
                                roles: ['super-admin', 'admin'],
                            },
                            {
                                id: 'integration-settings-firebase',
                                title: 'Firebase settings',
                                href: '/settings/integration/firebase',
                                permissions: ['manage settings'],
                                roles: ['super-admin', 'admin'],
                            },
                        ],
                    },
                    {
                        id: 'settings-system-branding',
                        title: 'System branding',
                        href: '/settings/system',
                        icon: Globe,
                        permissions: [],
                        roles: ['super-admin', 'admin'],
                    },
                ],
            },
            {
                id: 'development-tools',
                title: 'Development',
                href: null,
                icon: WrenchIcon,
                permissions: ['manage settings'],
                roles: ['super-admin', 'admin'],
                children: [
                    {
                        id: 'development-chat-broadcast-tester',
                        title: 'Chat broadcast tester',
                        href: '/settings/development/chat-broadcast-tester',
                        permissions: ['manage settings'],
                        roles: ['super-admin', 'admin'],
                    },
                    {
                        id: 'development-db-manager',
                        title: 'Database Manager',
                        href: '/settings/development/db-manager',
                        permissions: ['manage settings'],
                        roles: ['super-admin', 'admin'],
                    },
                ],
            },
        ],
    },
];

const matchesAccessRules = (
    item: AdminMenuItem,
    { userRoles, userPermissions, ecommerceFeatures }: AccessContext,
): boolean => {
    if (item.featureFlag && ecommerceFeatures) {
        if (ecommerceFeatures[item.featureFlag] === false) {
            return false;
        }
    }

    const hasRoleRule = Boolean(item.roles?.length);
    const hasPermissionRule = Boolean(item.permissions?.length);

    if (!hasRoleRule && !hasPermissionRule) {
        return true;
    }

    const roleMatch = item.roles?.some((role) => userRoles.includes(role));
    const permissionMatch = item.permissions?.some((permission) =>
        userPermissions.includes(permission),
    );

    return Boolean(roleMatch || permissionMatch);
};

export const filterAdminMenuByAccess = (
    items: AdminMenuItem[],
    accessContext: AccessContext,
): AdminMenuItem[] => {
    return items.reduce<AdminMenuItem[]>((authorizedItems, item) => {
        const authorizedChildren = item.children
            ? filterAdminMenuByAccess(item.children, accessContext)
            : undefined;

        const canAccessItem = matchesAccessRules(item, accessContext);
        const hasAuthorizedChildren = Boolean(authorizedChildren?.length);

        if (!canAccessItem && !hasAuthorizedChildren) {
            return authorizedItems;
        }

        if (!item.href && !hasAuthorizedChildren) {
            return authorizedItems;
        }

        authorizedItems.push({
            ...item,
            children: hasAuthorizedChildren ? authorizedChildren : undefined,
        });

        return authorizedItems;
    }, []);
};

export const filterAdminMenuSectionsByAccess = (
    sections: AdminMenuSection[],
    accessContext: AccessContext,
): AdminMenuSection[] => {
    return sections
        .map((section) => {
            const authorizedItems = filterAdminMenuByAccess(
                section.items,
                accessContext,
            );

            if (!authorizedItems.length) {
                return null;
            }

            return {
                ...section,
                items: authorizedItems,
            };
        })
        .filter((section): section is AdminMenuSection => section !== null);
};

export const adminMenu = adminMenuSections.flatMap((section) => section.items);
