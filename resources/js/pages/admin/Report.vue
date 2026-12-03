<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Report', href: '/admin/report' }],
    },
});

interface DayRow {
    date: string;
    generations: number;
    provider_cost_display: string;
    charged_display: string;
    profit_display: string;
}

interface UserRow {
    user_id: number;
    user_name: string;
    generations: number;
    provider_cost_display: string;
    charged_display: string;
    profit_display: string;
}

interface ReconciliationDay {
    date: string;
    ours_display: string;
    provider_display: string;
    delta_display: string;
    balanced: boolean;
}

interface Report {
    range: { start: string; end: string };
    summary: {
        generations: number;
        charged_display: string;
        provider_cost_display: string;
        profit_display: string;
        margin: number | null;
    };
    days: DayRow[];
    users: UserRow[];
    reconciliation: {
        days: ReconciliationDay[];
        ours_display: string;
        provider_display: string;
        delta_display: string;
        balanced: boolean;
        fetched_at: string | null;
        error: string | null;
    };
}

const props = defineProps<{ report: Report }>();

function fetchedAt(value: string | null): string {
    if (!value) {
        return 'never';
    }

    return new Date(value).toLocaleTimeString(undefined, {
        timeStyle: 'medium',
    });
}
</script>

<template>
    <Head title="Report" />

    <div class="mx-auto w-full max-w-6xl p-4 md:p-8">
        <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="font-mono text-[10px] tracking-[0.28em] text-muted-foreground uppercase"
                >
                    Operator report
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Spend, cost and profit
                </h1>
            </div>

            <form
                method="get"
                action="/admin/report"
                class="flex items-end gap-2"
            >
                <label class="font-mono text-[10px] uppercase">
                    <span class="block text-muted-foreground">Start</span>
                    <input
                        type="date"
                        name="start"
                        :value="report.range.start"
                        class="mt-1 rounded-sm border border-input bg-card px-2 py-1.5 font-mono text-xs"
                    />
                </label>
                <label class="font-mono text-[10px] uppercase">
                    <span class="block text-muted-foreground">End</span>
                    <input
                        type="date"
                        name="end"
                        :value="report.range.end"
                        class="mt-1 rounded-sm border border-input bg-card px-2 py-1.5 font-mono text-xs"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-sm border border-primary px-3 py-1.5 font-mono text-[10px] tracking-wider text-primary uppercase"
                >
                    Apply
                </button>
            </form>
        </header>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-md border border-border bg-card p-4">
                <p
                    class="font-mono text-[10px] tracking-[0.2em] text-muted-foreground uppercase"
                >
                    Charged
                </p>
                <p class="mt-2 font-mono text-2xl tabular-nums">
                    {{ report.summary.charged_display }}
                </p>
            </div>
            <div class="rounded-md border border-border bg-card p-4">
                <p
                    class="font-mono text-[10px] tracking-[0.2em] text-muted-foreground uppercase"
                >
                    Provider cost
                </p>
                <p class="mt-2 font-mono text-2xl tabular-nums">
                    {{ report.summary.provider_cost_display }}
                </p>
            </div>
            <div class="rounded-md border border-border bg-card p-4">
                <p
                    class="font-mono text-[10px] tracking-[0.2em] text-muted-foreground uppercase"
                >
                    Profit
                </p>
                <p class="mt-2 font-mono text-2xl tabular-nums">
                    {{ report.summary.profit_display }}
                </p>
            </div>
            <div class="rounded-md border border-border bg-card p-4">
                <p
                    class="font-mono text-[10px] tracking-[0.2em] text-muted-foreground uppercase"
                >
                    Generations · margin
                </p>
                <p class="mt-2 font-mono text-2xl tabular-nums">
                    {{ report.summary.generations }}
                    <span class="text-sm text-muted-foreground">
                        · {{ report.summary.margin ?? '—' }}%
                    </span>
                </p>
            </div>
        </section>

        <section
            class="mt-6 rounded-md border p-4"
            :class="
                report.reconciliation.error
                    ? 'border-amber-500/40 bg-amber-500/5'
                    : report.reconciliation.balanced
                      ? 'border-emerald-500/40 bg-emerald-500/5'
                      : 'border-destructive/40 bg-destructive/5'
            "
        >
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <div>
                    <p
                        class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                    >
                        Provider reconciliation
                    </p>
                    <p class="mt-1 text-sm">
                        <template v-if="report.reconciliation.error">
                            Could not read Pixelforge usage:
                            {{ report.reconciliation.error }}
                        </template>
                        <template v-else-if="report.reconciliation.balanced">
                            Our recorded provider cost matches Pixelforge
                            exactly.
                        </template>
                        <template v-else>
                            Our recorded cost differs from Pixelforge by
                            {{ report.reconciliation.delta_display }}.
                        </template>
                    </p>
                </div>
                <div class="font-mono text-xs tabular-nums">
                    ours {{ report.reconciliation.ours_display }} · provider
                    {{ report.reconciliation.provider_display }} · fetched
                    {{ fetchedAt(report.reconciliation.fetched_at) }}
                </div>
            </div>

            <div
                v-if="report.reconciliation.days.length > 0"
                class="mt-4 overflow-x-auto"
            >
                <table
                    class="w-full border-collapse font-mono text-[11px] tabular-nums"
                >
                    <thead>
                        <tr
                            class="border-b border-border text-left text-muted-foreground"
                        >
                            <th class="py-1.5 pr-4 font-normal uppercase">
                                Day
                            </th>
                            <th class="py-1.5 pr-4 font-normal uppercase">
                                Ours
                            </th>
                            <th class="py-1.5 pr-4 font-normal uppercase">
                                Pixelforge
                            </th>
                            <th class="py-1.5 font-normal uppercase">Delta</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="day in report.reconciliation.days"
                            :key="day.date"
                            class="border-b border-border/60"
                        >
                            <td class="py-1.5 pr-4">{{ day.date }}</td>
                            <td class="py-1.5 pr-4">{{ day.ours_display }}</td>
                            <td class="py-1.5 pr-4">
                                {{ day.provider_display }}
                            </td>
                            <td
                                class="py-1.5"
                                :class="
                                    day.balanced
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : 'text-destructive'
                                "
                            >
                                {{ day.delta_display }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-6 rounded-md border border-border bg-card">
            <header class="p-4 pb-2">
                <h2 class="text-sm font-medium">Per day</h2>
            </header>
            <div class="overflow-x-auto">
                <table
                    class="w-full border-collapse font-mono text-xs tabular-nums"
                >
                    <thead>
                        <tr
                            class="border-y border-border text-left text-[10px] tracking-wider text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-2 font-normal">Day</th>
                            <th class="px-4 py-2 font-normal">Generations</th>
                            <th class="px-4 py-2 font-normal">Provider cost</th>
                            <th class="px-4 py-2 font-normal">Charged</th>
                            <th class="px-4 py-2 font-normal">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="report.days.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                No billed generations in this range.
                            </td>
                        </tr>
                        <tr
                            v-for="day in report.days"
                            :key="day.date"
                            class="border-b border-border/60"
                        >
                            <td class="px-4 py-2">{{ day.date }}</td>
                            <td class="px-4 py-2">{{ day.generations }}</td>
                            <td class="px-4 py-2">
                                {{ day.provider_cost_display }}
                            </td>
                            <td class="px-4 py-2">{{ day.charged_display }}</td>
                            <td class="px-4 py-2">{{ day.profit_display }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-6 rounded-md border border-border bg-card">
            <header class="p-4 pb-2">
                <h2 class="text-sm font-medium">Per user</h2>
            </header>
            <div class="overflow-x-auto">
                <table
                    class="w-full border-collapse font-mono text-xs tabular-nums"
                >
                    <thead>
                        <tr
                            class="border-y border-border text-left text-[10px] tracking-wider text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-2 font-normal">User</th>
                            <th class="px-4 py-2 font-normal">Generations</th>
                            <th class="px-4 py-2 font-normal">Provider cost</th>
                            <th class="px-4 py-2 font-normal">Charged</th>
                            <th class="px-4 py-2 font-normal">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="report.users.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                No users billed in this range.
                            </td>
                        </tr>
                        <tr
                            v-for="user in report.users"
                            :key="user.user_id"
                            class="border-b border-border/60"
                        >
                            <td class="px-4 py-2">{{ user.user_name }}</td>
                            <td class="px-4 py-2">{{ user.generations }}</td>
                            <td class="px-4 py-2">
                                {{ user.provider_cost_display }}
                            </td>
                            <td class="px-4 py-2">
                                {{ user.charged_display }}
                            </td>
                            <td class="px-4 py-2">{{ user.profit_display }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
