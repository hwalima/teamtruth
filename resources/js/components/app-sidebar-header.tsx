import { Breadcrumbs } from '@/components/breadcrumbs';
import { MzitshwaLauncher } from '@/components/Mzitshwa';
import { ProfileMenu } from '@/components/profile-menu';
import NavigationTimer from '@/components/timesheets/NavigationTimer';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { WorkspaceSwitcher } from '@/components/workspace-switcher';
import { useLayout } from '@/contexts/LayoutContext';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Building2, ChevronsUpDown, Moon, Sun } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { route } from 'ziggy-js';

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') return;
    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${encodeURIComponent(value)};path=/;max-age=${maxAge};SameSite=Lax`;
};

const getCookie = (name: string): string | null => {
    if (typeof document === 'undefined') return null;
    const value = `; ${document.cookie}`;
    const parts = value.split(`; ${name}=`);
    if (parts.length === 2) {
        const cookieValue = parts.pop()?.split(';').shift();
        return cookieValue ? decodeURIComponent(cookieValue) : null;
    }
    return null;
};

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { t } = useTranslation();
    const { position } = useLayout();
    const { auth, erpContext } = usePage().props as any;
    const currentWorkspace = auth?.user?.current_workspace;
    const { globalSettings } = usePage().props as any;
    const isDemo = globalSettings?.is_demo || false;

    // Determine current mode from DB (non-demo) or cookie (demo)
    const getCurrentMode = (): 'light' | 'dark' => {
        if (isDemo) {
            try {
                const cookie = getCookie('themeSettings');
                if (cookie) {
                    const parsed = JSON.parse(cookie);
                    return parsed.appearance === 'dark' ? 'dark' : 'light';
                }
            } catch {}
            return 'light';
        }
        return globalSettings?.themeMode === 'dark' ? 'dark' : 'light';
    };

    const [isDark, setIsDark] = useState(() => globalSettings?.themeMode === 'dark');
    // Sync with globalSettings changes (main version)
    useEffect(() => {
        if (isDemo) return;
        setIsDark(globalSettings?.themeMode === 'dark');
    }, [globalSettings?.themeMode, isDemo]);

    // Sync with DOM dark class changes (demo version — settings page updates DOM directly)
    useEffect(() => {
        if (!isDemo) return;
        const observer = new MutationObserver(() => {
            const domIsDark = document.documentElement.classList.contains('dark');
            setIsDark(domIsDark);
        });
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, [isDemo]);

    const handleToggle = () => {
        const newMode = isDark ? 'light' : 'dark';
        setIsDark(!isDark);

        // Apply theme directly to DOM
        document.documentElement.classList.toggle('dark', newMode === 'dark');
        document.body.classList.toggle('dark', newMode === 'dark');

        if (isDemo) {
            // Demo: save to cookie directly with new mode value — no router call
            try {
                const existing = getCookie('themeSettings');
                const parsed = existing ? JSON.parse(existing) : {};
                const updated = { ...parsed, appearance: newMode };
                setCookie('themeSettings', JSON.stringify(updated));

                // Also sync brandSettings cookie so BrandContext/useBrandTheme don't overwrite the DOM
                const existingBrand = getCookie('brandSettings');
                const parsedBrand = existingBrand ? JSON.parse(existingBrand) : {};
                setCookie('brandSettings', JSON.stringify({ ...parsedBrand, themeMode: newMode }));
            } catch {
                setCookie('themeSettings', JSON.stringify({ appearance: newMode }));
            }
        } else {
            // Main: save to database
            router.post(
                route('settings.brand.update'),
                {
                    settings: {
                        themeMode: newMode,
                    },
                },
                { preserveScroll: true, preserveState: true },
            );
        }
    };

    return (
        <>
            <header className="border-sidebar-border/50 flex h-14 shrink-0 items-center gap-2 border-b px-3 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 sm:px-4 lg:px-10">
                <div className="flex w-full min-w-0 items-center justify-between">
                    <div className="flex min-w-0 items-center gap-2">
                        {position === 'left' && <SidebarTrigger className="-ml-1 shrink-0" />}
                        {auth?.user?.type === 'company' && !erpContext?.activeCompany && (
                            <div className="text-muted-foreground hidden shrink-0 items-center gap-1 text-sm sm:flex">
                                <Building2 className="h-4 w-4" />
                                <span className="max-w-[120px] truncate">{currentWorkspace?.name || 'No Workspace'}</span>
                                {breadcrumbs.length > 0 && <span className="mx-1">/</span>}
                            </div>
                        )}
                        {erpContext?.activeCompany && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        className="bg-background/70 hover:bg-muted flex max-w-[52vw] min-w-0 items-center gap-2 rounded-full border py-1 pr-2.5 pl-1 text-sm font-medium shadow-sm transition-colors sm:max-w-[260px]"
                                        title={erpContext.activeCompany.name}
                                    >
                                        <span className="bg-primary/10 text-primary flex h-7 w-7 shrink-0 items-center justify-center rounded-full">
                                            <Building2 className="h-4 w-4" />
                                        </span>
                                        <span className="min-w-0 truncate">{erpContext.activeCompany.name}</span>
                                        {erpContext.companies.length > 1 && <ChevronsUpDown className="text-muted-foreground h-3.5 w-3.5 shrink-0" />}
                                    </button>
                                </DropdownMenuTrigger>
                                {erpContext.companies.length > 1 && (
                                    <DropdownMenuContent align="start">
                                        {erpContext.companies.map((company: { id: number; name: string; code: string }) => (
                                            <DropdownMenuItem
                                                key={company.id}
                                                disabled={company.id === erpContext.activeCompany.id}
                                                onSelect={() => router.post(route('erp.companies.switch', company.id))}
                                            >
                                                {company.name} <span className="text-muted-foreground ml-2">{company.code}</span>
                                            </DropdownMenuItem>
                                        ))}
                                        <DropdownMenuItem onSelect={() => router.visit(route('erp.companies.index'))}>
                                            Manage companies
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                )}
                            </DropdownMenu>
                        )}
                        <div className="hidden min-w-0 md:block">
                            <Breadcrumbs items={breadcrumbs.map((b) => ({ label: b.title, href: b.href }))} />
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-2 pl-2">
                        {(usePage().props as any).isImpersonating && (
                            <button
                                onClick={() => router.post(route('impersonate.leave'))}
                                className="cursor-pointer rounded bg-red-500 px-2 py-1 text-xs text-white hover:bg-red-600"
                            >
                                {t('Return Back')}
                            </button>
                        )}
                        {auth?.user?.type !== 'superadmin' && (
                            <div className="hidden sm:block">
                                <NavigationTimer />
                            </div>
                        )}
                        {!erpContext?.activeCompany && (
                            <div className="hidden md:block">
                                <WorkspaceSwitcher />
                            </div>
                        )}
                        {/* Assistant and light/dark mode share one pill, so the bar stays calm on a phone. */}
                        <div className="bg-background/70 flex items-center gap-0.5 rounded-full border p-0.5 shadow-sm">
                            <MzitshwaLauncher className="hover:bg-primary/10 h-8 w-8 rounded-full border-0 bg-transparent shadow-none dark:bg-transparent" />
                            <span className="bg-border h-4 w-px" aria-hidden />
                            <button
                                onClick={handleToggle}
                                className="hover:bg-primary/10 flex h-8 w-8 cursor-pointer items-center justify-center rounded-full transition-colors"
                                title={isDark ? t('Switch to Light Mode') : t('Switch to Dark Mode')}
                                aria-label={isDark ? t('Switch to Light Mode') : t('Switch to Dark Mode')}
                            >
                                {isDark ? <Sun className="h-4 w-4 text-amber-400" /> : <Moon className="text-foreground/70 h-4 w-4" />}
                            </button>
                        </div>
                        <ProfileMenu />
                        {position === 'right' && <SidebarTrigger className="-mr-1 shrink-0" />}
                    </div>
                </div>
            </header>
        </>
    );
}
