import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, Smartphone } from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
} from '@/components/ui/sidebar';
import { beranda, dashboard } from '@/routes';
import type { NavItem } from '@/types';

const ATTENDEE_ROLES = ['guru', 'wali_kelas', 'pegawai', 'siswa'];

export function AppSidebar() {
    const roles = usePage().props.auth.roles;
    // Pindah peran (FR-NAV-06): pimpinan yang juga guru atau pegawai bisa membuka aplikasi presensinya.
    const mainNavItems: NavItem[] = [
        { title: 'Dasbor', href: dashboard(), icon: LayoutGrid },
        ...(roles.some((role) => ATTENDEE_ROLES.includes(role))
            ? [
                  {
                      title: 'Pindah ke aplikasi presensi',
                      href: beranda(),
                      icon: Smartphone,
                  },
              ]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
