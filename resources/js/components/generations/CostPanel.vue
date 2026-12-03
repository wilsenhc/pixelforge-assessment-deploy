<script setup lang="ts">
import type { Balance, Quote } from '@/types/generations';

defineProps<{
    quote: Quote | null;
    balance: Balance;
    affordable: boolean;
    loading?: boolean;
}>();

const tokens = new Intl.NumberFormat();
</script>

<template>
    <aside
        class="sticky top-6 rounded-md border border-border bg-card p-5 shadow-[0_1px_0_0_var(--border)]"
    >
        <div class="flex items-baseline justify-between gap-2">
            <h2
                class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
            >
                Estimated charge
            </h2>
            <span class="font-mono text-[10px] text-muted-foreground">
                incl. {{ (quote?.markup_basis_points ?? 2500) / 100 }}% markup
            </span>
        </div>

        <p class="mt-3 font-mono text-4xl tracking-tight tabular-nums">
            {{ quote?.display.price_estimate ?? '—' }}
        </p>
        <p class="mt-1 font-mono text-xs text-muted-foreground tabular-nums">
            between {{ quote?.display.price_min ?? '—' }} and
            {{ quote?.display.price_max ?? '—' }}
        </p>

        <div class="my-4 border-t border-dashed border-border" />

        <dl v-if="quote" class="space-y-1.5 font-mono text-[11px] tabular-nums">
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">Prompt text</dt>
                <dd>{{ tokens.format(quote.tokens.text.estimate) }} tok</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">Reference images</dt>
                <dd>{{ tokens.format(quote.tokens.images) }} tok</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">Output</dt>
                <dd>{{ tokens.format(quote.tokens.output) }} tok</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-muted-foreground">Reasoning</dt>
                <dd>
                    {{ tokens.format(quote.tokens.reasoning.estimate) }} tok
                </dd>
            </div>
        </dl>

        <div class="my-4 border-t border-dashed border-border" />

        <div class="flex justify-between font-mono text-xs tabular-nums">
            <span class="text-muted-foreground">Available</span>
            <span>{{ balance.available_display }}</span>
        </div>

        <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
            We reserve up to
            {{ quote?.display.price_max ?? '—' }} and charge the exact amount
            once the image is done. A failed generation is free.
        </p>

        <div class="mt-4">
            <slot />
        </div>

        <p
            v-if="!affordable"
            class="mt-3 rounded-sm bg-destructive/10 px-2 py-1.5 text-xs leading-relaxed text-destructive"
        >
            Not enough credits for this generation.
            <a href="/billing" class="underline underline-offset-2">
                Add credits
            </a>
            .
        </p>

        <p class="mt-3 text-[11px] leading-relaxed text-muted-foreground">
            Prompt parsing and reasoning token counts are only final when the
            generation completes, which is why the price is a range.
        </p>
    </aside>
</template>
