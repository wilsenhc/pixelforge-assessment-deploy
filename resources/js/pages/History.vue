<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import GenerationCard from '@/components/generations/GenerationCard.vue';
import { useGenerationChannel } from '@/composables/useGenerationChannel';
import type { Balance, Generation, Paginated } from '@/types/generations';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: '/generations' }],
    },
});

const props = defineProps<{
    generations: Paginated<Generation>;
    filters: { status: string };
    balance: Balance;
}>();

const page = usePage<{ auth: { user: { id: number } } }>();

const items = ref<Generation[]>([...props.generations.data]);

watch(
    () => props.generations.data,
    (data) => {
        items.value = [...data];
    },
);

const { connected } = useGenerationChannel(
    page.props.auth.user.id,
    (updated: Generation) => {
        const index = items.value.findIndex(
            (generation) => generation.id === updated.id,
        );

        if (index === -1) {
            items.value = [updated, ...items.value];

            return;
        }

        items.value[index] = { ...items.value[index], ...updated };
    },
);

const tabs = [
    { value: 'all', label: 'All' },
    { value: 'in_progress', label: 'In progress' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
];

const total = computed(() => props.generations.total);
</script>

<template>
    <Head title="History" />

    <div class="mx-auto w-full max-w-6xl p-4 md:p-8">
        <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="font-mono text-[10px] tracking-[0.28em] text-muted-foreground uppercase"
                >
                    Contact sheet
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Your generations
                </h1>
            </div>
            <div class="flex items-center gap-3">
                <span
                    class="hidden items-center gap-1.5 font-mono text-[10px] uppercase sm:inline-flex"
                    :class="
                        connected ? 'text-emerald-600' : 'text-muted-foreground'
                    "
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full"
                        :class="
                            connected ? 'bg-emerald-500' : 'bg-muted-foreground'
                        "
                    />
                    {{ connected ? 'Live' : 'Refreshing' }}
                </span>
                <div
                    class="flex items-center gap-2 rounded-sm border border-border bg-card px-3 py-1.5 font-mono text-xs tabular-nums"
                >
                    <span class="text-muted-foreground">Available</span>
                    <span>{{ balance.available_display }}</span>
                </div>
                <Link
                    href="/generate"
                    class="rounded-sm bg-primary px-3 py-1.5 font-mono text-[10px] tracking-wider text-primary-foreground uppercase"
                >
                    New
                </Link>
            </div>
        </header>

        <nav class="mb-5 flex flex-wrap gap-1" aria-label="Filter generations">
            <Link
                v-for="tab in tabs"
                :key="tab.value"
                :href="`/generations?status=${tab.value}`"
                preserve-scroll
                class="rounded-sm border px-2.5 py-1 font-mono text-[10px] tracking-wider uppercase transition-colors"
                :class="
                    filters.status === tab.value
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-border text-muted-foreground hover:border-primary/40'
                "
            >
                {{ tab.label }}
            </Link>
            <span
                class="ml-auto self-center font-mono text-[10px] text-muted-foreground tabular-nums"
            >
                {{ total }} total
            </span>
        </nav>

        <div
            v-if="items.length === 0"
            class="rounded-md border border-dashed border-border px-6 py-20 text-center"
        >
            <p
                class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
            >
                Empty sheet
            </p>
            <p
                class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-muted-foreground"
            >
                Nothing has been exposed yet. Write a prompt, check the price,
                and the first print will appear here.
            </p>
            <Link
                href="/generate"
                class="mt-5 inline-block rounded-sm border border-primary px-3 py-1.5 font-mono text-[10px] tracking-wider text-primary uppercase"
            >
                Generate an image
            </Link>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <GenerationCard
                v-for="generation in items"
                :key="generation.id"
                :generation="generation"
            />
        </div>

        <nav
            v-if="generations.last_page > 1"
            class="mt-6 flex flex-wrap items-center justify-center gap-1"
            aria-label="Pagination"
        >
            <template v-for="(link, index) in generations.links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="rounded-sm border px-2.5 py-1 font-mono text-[10px] uppercase"
                    :class="
                        link.active
                            ? 'border-primary bg-primary/10 text-primary'
                            : 'border-border text-muted-foreground hover:border-primary/40'
                    "
                    v-html="link.label"
                />
                <span
                    v-else
                    class="rounded-sm border border-border/50 px-2.5 py-1 font-mono text-[10px] text-muted-foreground/50 uppercase"
                    v-html="link.label"
                />
            </template>
        </nav>
    </div>
</template>
