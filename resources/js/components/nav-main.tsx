import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';

// Store expanded menu state in localStorage
const STORAGE_KEY = 'nav_expanded_items';

// Sidebar groups (Sales & Customers, Banking, ...) the user has folded away.
const GROUPS_KEY = 'nav_collapsed_groups';

const readCollapsedGroups = (): Record<string, boolean> => {
    try {
        const raw = typeof window === 'undefined' ? null : localStorage.getItem(GROUPS_KEY);
        const parsed = raw ? JSON.parse(raw) : {};
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
};

export function NavMain({
    items = [],
    position,
    sidebarStyle = 'plain',
    searching = false,
}: {
    items: NavItem[];
    position: 'left' | 'right';
    sidebarStyle?: string;
    searching?: boolean;
}) {
    const page = usePage();
    const { state, isMobile, setOpenMobile } = useSidebar();
    // On mobile the sidebar is always shown full-width — never treat it as collapsed
    const effectiveState = isMobile ? 'expanded' : state;
    const [expandedItems, setExpandedItems] = useState<Record<string, boolean>>({});
    const [collapsedGroups, setCollapsedGroups] = useState<Record<string, boolean>>(readCollapsedGroups);

    const saveCollapsedGroups = (next: Record<string, boolean>) => {
        setCollapsedGroups(next);
        try {
            localStorage.setItem(GROUPS_KEY, JSON.stringify(next));
        } catch {
            // Storage can be blocked (private mode); folding still works for this visit.
        }
    };

    const toggleGroup = (label: string) => saveCollapsedGroups({ ...collapsedGroups, [label]: !collapsedGroups[label] });
    // The section the page is scrolled to (#bills), so its menu link shows as the current one.
    const [hash, setHash] = useState(() => (typeof window === 'undefined' ? '' : window.location.hash));
    useEffect(() => {
        const sync = () => setHash(window.location.hash);
        sync();
        window.addEventListener('hashchange', sync);
        window.addEventListener('popstate', sync);
        return () => {
            window.removeEventListener('hashchange', sync);
            window.removeEventListener('popstate', sync);
        };
    }, [page.url]);

    // Reset and update expanded state when URL changes
    useEffect(() => {
        // Start with a clean slate - close all menus
        const newExpandedItems: Record<string, boolean> = {};

        // Process menus that should be expanded
        const processMenuItems = (menuItems: NavItem[], parentKey?: string) => {
            menuItems.forEach((item) => {
                // If this is the active item or contains the active item
                const isItemActive = isActive(item);
                const hasActiveChild = item.children && isChildActive(item.children);

                // If this item or its children are active, expand it
                if (parentKey && (isItemActive || hasActiveChild)) {
                    newExpandedItems[parentKey] = true;
                }

                // If this item has children and is active, has active children, or defaultOpen is true, expand it
                if (item.children && (isItemActive || hasActiveChild || item.defaultOpen === true)) {
                    newExpandedItems[item.title] = true;

                    // Recursively check children
                    processMenuItems(item.children, item.title);
                }

                // Check nested children with their own keys
                if (item.children) {
                    checkNestedChildren(item.children, 1, newExpandedItems);
                }
            });
        };

        processMenuItems(items);

        // Update state and save to localStorage
        setExpandedItems(newExpandedItems);
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(newExpandedItems));
        } catch (e) {
            console.error('Error saving navigation state:', e);
        }
    }, [page.url, hash, items]); // Re-run when URL changes or items change

    // Helper function to check nested children for active items
    const checkNestedChildren = (children: NavItem[], level: number, newExpandedItems: Record<string, boolean>) => {
        children.forEach((child) => {
            const childKey = `${level}-${child.title}`;
            const isChildItemActive = isActive(child);
            const hasActiveChild = child.children && isChildActive(child.children);

            if (child.children && (isChildItemActive || hasActiveChild)) {
                newExpandedItems[childKey] = true;
                checkNestedChildren(child.children, level + 1, newExpandedItems);
            }
        });
    };

    const toggleExpand = (title: string) => {
        const newExpandedItems = {
            ...expandedItems,
            [title]: !expandedItems[title],
        };

        setExpandedItems(newExpandedItems);

        // Save to localStorage
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(newExpandedItems));
        } catch (e) {
            console.error('Error saving navigation state:', e);
        }
    };

    // Opening a page re-opens the folded group it sits in, so the current link is never hidden.
    useEffect(() => {
        let label = '';
        let activeGroup = '';
        items.forEach((item) => {
            if (item.group) label = item.group;
            if (!activeGroup && (isActive(item) || isChildActive(item.children))) activeGroup = label;
        });
        if (activeGroup && collapsedGroups[activeGroup]) {
            saveCollapsedGroups({ ...collapsedGroups, [activeGroup]: false });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [page.url, hash, items]);

    // Only one link is active: the one that matches the current page best. A
    // longer path beats a shorter one, and a link to a section (#bills) or a
    // report (?report=aged-payables) beats the plain page when it matches.
    const matchScore = (href: string): number => {
        const origin = typeof window === 'undefined' ? 'http://localhost' : window.location.origin;
        const target = new URL(href, origin);
        const current = new URL(page.url, origin);
        const path = target.pathname.replace(/\/$/, '');
        const currentPath = current.pathname.replace(/\/$/, '');
        if (path !== currentPath && !currentPath.startsWith(path + '/')) return -1;

        let score = path.length * 10 + (path === currentPath ? 5 : 0);
        const wanted = [...target.searchParams.entries()];
        if (wanted.length > 0) {
            score += wanted.every(([key, value]) => current.searchParams.get(key) === value) ? 4 : -3;
        }
        if (target.hash) {
            score += target.hash === hash ? 4 : -3;
        }
        return score;
    };

    const activeItem = (() => {
        let best: NavItem | null = null;
        let bestScore = -1;
        const visit = (list: NavItem[]) =>
            list.forEach((item) => {
                if (item.href && item.target !== '_blank') {
                    const score = matchScore(item.href);
                    if (score > bestScore) {
                        best = item;
                        bestScore = score;
                    }
                }
                if (item.children) visit(item.children);
            });
        visit(items);
        return best as NavItem | null;
    })();

    const isActive = (item?: NavItem) => item !== undefined && item === activeItem;

    const isChildActive = (children?: NavItem[]): boolean => {
        if (!children) return false;
        return children.some((child) => isActive(child) || isChildActive(child.children));
    };

    const isColored = sidebarStyle === 'colored' || sidebarStyle === 'gradient';
    const activeClass = isColored ? 'data-[active=true]:bg-white/20 data-[active=true]:text-white' : '';

    const renderSubMenu = (children: NavItem[], level: number = 1): React.ReactNode => {
        return (
            <SidebarMenuSub>
                {children.map((child) => (
                    <div key={child.title}>
                        {child.children ? (
                            // Nested submenu item with children
                            <>
                                <SidebarMenuSubItem>
                                    <SidebarMenuSubButton
                                        isActive={isChildActive(child.children)}
                                        onClick={() => toggleExpand(`${level}-${child.title}`)}
                                        className={activeClass}
                                    >
                                        <div
                                            className={`flex items-center gap-2 ${position === 'right' ? 'justify-end text-right' : 'justify-start text-left'}`}
                                        >
                                            <span>{child.title}</span>
                                            {state !== 'collapsed' &&
                                                (expandedItems[`${level}-${child.title}`] ? (
                                                    <ChevronDown className="ml-auto h-3 w-3" />
                                                ) : (
                                                    <ChevronRight className="ml-auto h-3 w-3" />
                                                ))}
                                        </div>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>

                                {/* Render nested children */}
                                {expandedItems[`${level}-${child.title}`] && renderSubMenu(child.children, level + 1)}
                            </>
                        ) : (
                            // Regular submenu item
                            <SidebarMenuSubItem>
                                <SidebarMenuSubButton asChild isActive={isActive(child)} className={activeClass}>
                                    <Link
                                        href={child.href || '#'}
                                        preserveState={false}
                                        target={child.target}
                                        onClick={() => isMobile && setOpenMobile(false)}
                                        className={`flex items-center gap-2 ${position === 'right' ? 'justify-end text-right' : 'justify-start text-left'}`}
                                    >
                                        <span>{child.title}</span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        )}
                    </div>
                ))}
            </SidebarMenuSub>
        );
    };

    return (
        <>
            {(() => {
                const groups: { label: string; items: NavItem[] }[] = [];
                let currentGroup: { label: string; items: NavItem[] } | null = null;

                items.forEach((item) => {
                    if (item.group && item.group !== currentGroup?.label) {
                        if (currentGroup) groups.push(currentGroup);
                        currentGroup = { label: item.group, items: [item] };
                    } else {
                        if (!currentGroup) currentGroup = { label: '', items: [] };
                        currentGroup.items.push(item);
                    }
                });
                if (currentGroup) groups.push(currentGroup);

                return groups.map((group, groupIndex) => {
                    // While searching, and on the icon rail, every link shows.
                    const folded = Boolean(group.label) && !searching && effectiveState !== 'collapsed' && collapsedGroups[group.label] === true;

                    return (
                        <SidebarGroup key={groupIndex} className="px-1.5 py-0">
                            {group.label && (
                                <SidebarGroupLabel asChild className="h-8 p-0">
                                    <button
                                        type="button"
                                        onClick={() => toggleGroup(group.label)}
                                        aria-expanded={!folded}
                                        className={`group/label hover:bg-sidebar-accent/60 flex w-full cursor-pointer items-center gap-2 rounded-md px-2 transition-colors ${position === 'right' ? 'flex-row-reverse text-right' : 'text-left'}`}
                                    >
                                        <span className="text-muted-foreground group-hover/label:text-foreground truncate text-[11px] leading-none font-semibold tracking-[0.08em] uppercase">
                                            {group.label}
                                        </span>
                                        {folded && <span className="text-muted-foreground/70 text-[10px] font-medium">{group.items.length}</span>}
                                        <ChevronDown
                                            className={`text-muted-foreground/70 h-3.5 w-3.5 shrink-0 transition-transform duration-200 ${position === 'right' ? 'mr-auto' : 'ml-auto'} ${folded ? (position === 'right' ? 'rotate-90' : '-rotate-90') : ''}`}
                                        />
                                    </button>
                                </SidebarGroupLabel>
                            )}
                            {!folded && (
                                <SidebarMenu>
                                    {group.items.map((item) => (
                                        <div key={item.title}>
                                            {item.children ? (
                                                // Parent item with children
                                                <>
                                                    <SidebarMenuItem>
                                                        {effectiveState === 'collapsed' ? (
                                                            <DropdownMenu>
                                                                <DropdownMenuTrigger asChild>
                                                                    <SidebarMenuButton
                                                                        isActive={isChildActive(item.children)}
                                                                        tooltip={{ children: item.title }}
                                                                        className={activeClass}
                                                                    >
                                                                        {item.icon && <item.icon className="h-4 w-4" />}
                                                                    </SidebarMenuButton>
                                                                </DropdownMenuTrigger>
                                                                <DropdownMenuContent side="right" align="start" className="w-48">
                                                                    {item.children.map((child) => (
                                                                        <DropdownMenuItem key={child.title} asChild>
                                                                            <Link href={child.href || '#'} preserveState={false}>
                                                                                {child.title}
                                                                            </Link>
                                                                        </DropdownMenuItem>
                                                                    ))}
                                                                </DropdownMenuContent>
                                                            </DropdownMenu>
                                                        ) : (
                                                            <SidebarMenuButton
                                                                isActive={isChildActive(item.children)}
                                                                tooltip={{ children: item.title }}
                                                                onClick={() => toggleExpand(item.title)}
                                                                className={activeClass}
                                                            >
                                                                <div
                                                                    className={`flex w-full items-center gap-2 ${position === 'right' ? 'justify-end text-right' : 'justify-start text-left'}`}
                                                                >
                                                                    {position === 'right' ? (
                                                                        <>
                                                                            {expandedItems[item.title] ? (
                                                                                <ChevronDown className="h-3 w-3" />
                                                                            ) : (
                                                                                <ChevronRight className="h-3 w-3" />
                                                                            )}
                                                                            {item.icon && <item.icon className="h-4 w-4" />}
                                                                            <span>{item.title}</span>
                                                                        </>
                                                                    ) : (
                                                                        <>
                                                                            {item.icon && <item.icon className="h-4 w-4" />}
                                                                            <div className="flex items-center gap-1">
                                                                                <span>{item.title}</span>
                                                                                {item.badge && (
                                                                                    <span className="bg-primary rounded-full px-1.5 py-0.5 text-[10px] font-medium text-white">
                                                                                        {item.badge.label}
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                            {expandedItems[item.title] ? (
                                                                                <ChevronDown className="ml-auto h-3 w-3" />
                                                                            ) : (
                                                                                <ChevronRight className="ml-auto h-3 w-3" />
                                                                            )}
                                                                        </>
                                                                    )}
                                                                </div>
                                                            </SidebarMenuButton>
                                                        )}
                                                    </SidebarMenuItem>

                                                    {/* Child items */}
                                                    {effectiveState !== 'collapsed' && expandedItems[item.title] && renderSubMenu(item.children)}
                                                </>
                                            ) : (
                                                // Regular item without children
                                                <SidebarMenuItem>
                                                    <SidebarMenuButton
                                                        asChild
                                                        isActive={isActive(item)}
                                                        tooltip={{ children: item.title }}
                                                        className={activeClass}
                                                    >
                                                        {item.target === '_blank' ? (
                                                            <a
                                                                href={item.href || '#'}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className={`flex items-center gap-2 ${position === 'right' ? 'justify-end text-right' : 'justify-start text-left'}`}
                                                            >
                                                                {item.icon && <item.icon className="h-4 w-4" />}
                                                                {effectiveState !== 'collapsed' && <span>{item.title}</span>}
                                                            </a>
                                                        ) : (
                                                            <Link
                                                                href={item.href || '#'}
                                                                preserveState={false}
                                                                onClick={() => isMobile && setOpenMobile(false)}
                                                                className={`flex items-center gap-2 ${position === 'right' ? 'justify-end text-right' : 'justify-start text-left'}`}
                                                            >
                                                                {item.icon && <item.icon className="h-4 w-4" />}
                                                                {effectiveState !== 'collapsed' && <span>{item.title}</span>}
                                                            </Link>
                                                        )}
                                                    </SidebarMenuButton>
                                                </SidebarMenuItem>
                                            )}
                                        </div>
                                    ))}
                                </SidebarMenu>
                            )}
                        </SidebarGroup>
                    );
                });
            })()}
        </>
    );
}
