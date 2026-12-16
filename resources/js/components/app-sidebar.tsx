import { Link } from '@inertiajs/react';
import { BookOpen, FolderGit2, LayoutGrid, Sliders, LineChart } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as coopIndex } from '@/actions/App/Http/Controllers/CoopController';
import { index as fuzzyRuleIndex } from '@/actions/App/Http/Controllers/FuzzyRuleController';
import { index as fcrReportIndex } from '@/actions/App/Http/Controllers/FcrReportController';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Manajemen Kandang',
        href: coopIndex.url(),
        icon: BookOpen,
    },
    {
        title: 'Rule Base Fuzzy',
        href: fuzzyRuleIndex.url(),
        icon: Sliders,
    },
    {
        title: 'Laporan FCR',
        href: fcrReportIndex.url(),
        icon: LineChart,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { isMobile, setOpenMobile } = useSidebar();
    const closeMobileSidebar = () => {
        if (isMobile) {
setOpenMobile(false);
}
    };

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} onClick={closeMobileSidebar}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} onNavigate={closeMobileSidebar} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser onNavigate={closeMobileSidebar} />
            </SidebarFooter>
        </Sidebar>
    );
}
