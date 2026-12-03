<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, FileText, LayoutGrid, Sparkles, Wallet } from '@lucide/vue';
import GithubIcon from '@/components/icons/GithubIcon.vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

const page = usePage<{ auth?: { user?: { is_admin?: boolean } } }>();

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        { title: 'Generate', href: '/generate', icon: Sparkles },
        { title: 'History', href: '/generations', icon: LayoutGrid },
        { title: 'Billing', href: '/billing', icon: Wallet },
    ];

    if (page.props.auth?.user?.is_admin) {
        items.push({ title: 'Report', href: '/admin/report', icon: FileText });
    }

    return items;
});

const footerNavItems: NavItem[] = [
    {
        title: 'Pixelforge API',
        href: 'https://pixelforge.promptedit.dev/docs',
        icon: BookOpen,
    },
    {
        title: 'Repository',
        href: 'https://github.com/wilsenhc/pixelforge-assessment',
        icon: GithubIcon,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/generate">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
