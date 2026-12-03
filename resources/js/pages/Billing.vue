<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import type { Balance, LedgerEntry } from '@/types/generations';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Billing', href: '/billing' }],
    },
});

const props = defineProps<{
    balance: Balance;
    transactions: LedgerEntry[];
}>();

const presets = ['5', '10', '25'];

const form = useForm({ amount: '10' });

function purchase(amount?: string): void {
    if (amount) {
        form.amount = amount;
    }

    form.post('/billing/purchase', {
        preserveScroll: true,
        onSuccess: () => form.reset('amount'),
    });
}

function when(value: string | null): string {
    if (!value) {
        return '';
    }

    return new Date(value).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
</script>

<template>
    <Head title="Billing" />

    <div class="mx-auto w-full max-w-4xl p-4 md:p-8">
        <header class="mb-6">
            <p
                class="font-mono text-[10px] tracking-[0.28em] text-muted-foreground uppercase"
            >
                Account
            </p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">Billing</h1>
        </header>

        <div class="grid gap-6 md:grid-cols-[320px_minmax(0,1fr)]">
            <section class="rounded-md border border-border bg-card p-5">
                <p
                    class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                >
                    Available credits
                </p>
                <p class="mt-3 font-mono text-4xl tracking-tight tabular-nums">
                    {{ balance.available_display }}
                </p>
                <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
                    Credits are US dollars. Generations hold their maximum price
                    until they finish, and a failed generation costs nothing.
                </p>

                <div class="mt-5 border-t border-dashed border-border pt-4">
                    <p
                        class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                    >
                        Demo purchase
                    </p>
                    <div class="mt-2 grid grid-cols-3 gap-2">
                        <button
                            v-for="preset in presets"
                            :key="preset"
                            type="button"
                            class="rounded-sm border border-border px-2 py-2 font-mono text-xs tabular-nums transition-colors hover:border-primary hover:text-primary disabled:opacity-40"
                            :disabled="form.processing"
                            @click="purchase(preset)"
                        >
                            ${{ preset }}
                        </button>
                    </div>

                    <div class="mt-2 flex gap-2">
                        <div class="relative flex-1">
                            <span
                                class="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 font-mono text-xs text-muted-foreground"
                            >
                                $
                            </span>
                            <input
                                v-model="form.amount"
                                type="text"
                                inputmode="decimal"
                                class="w-full rounded-sm border border-input bg-background py-2 pr-2.5 pl-6 font-mono text-xs tabular-nums outline-none focus:ring-2 focus:ring-ring"
                                aria-label="Custom credit amount"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-sm border border-primary px-3 py-2 font-mono text-[10px] tracking-wider text-primary uppercase disabled:opacity-40"
                            :disabled="form.processing"
                            @click="purchase()"
                        >
                            Add
                        </button>
                    </div>

                    <p
                        v-if="form.errors.amount"
                        class="mt-2 text-xs text-destructive"
                    >
                        {{ form.errors.amount }}
                    </p>
                    <p class="mt-2 text-[11px] text-muted-foreground">
                        This is a fake purchase for the assessment. No card is
                        collected.
                    </p>
                </div>
            </section>

            <section class="rounded-md border border-border bg-card">
                <header class="flex items-baseline justify-between p-5 pb-3">
                    <h2 class="text-sm font-medium">Ledger</h2>
                    <span
                        class="font-mono text-[10px] text-muted-foreground uppercase"
                    >
                        Newest first
                    </span>
                </header>

                <div
                    v-if="transactions.length === 0"
                    class="px-5 pb-8 text-sm text-muted-foreground"
                >
                    No credit activity yet.
                </div>

                <ul
                    v-else
                    class="divide-y divide-border border-t border-border"
                >
                    <li
                        v-for="entry in transactions"
                        :key="entry.id"
                        class="flex items-start justify-between gap-4 px-5 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-xs font-medium">
                                {{ entry.type_label }}
                            </p>
                            <p
                                class="mt-0.5 truncate font-mono text-[10px] text-muted-foreground"
                            >
                                {{ when(entry.created_at) }}
                                <span v-if="entry.note">
                                    · {{ entry.note }}</span
                                >
                            </p>
                        </div>
                        <div class="text-right font-mono text-xs tabular-nums">
                            <p
                                :class="
                                    entry.amount.startsWith('-')
                                        ? 'text-destructive'
                                        : 'text-emerald-600 dark:text-emerald-400'
                                "
                            >
                                {{ entry.amount_display }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                {{ entry.balance_after_display }}
                            </p>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
