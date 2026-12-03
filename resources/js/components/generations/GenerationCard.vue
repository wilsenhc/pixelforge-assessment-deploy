<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import StatusPill from '@/components/generations/StatusPill.vue';
import type { Generation } from '@/types/generations';

const props = defineProps<{ generation: Generation }>();

const createdAt = computed(() => {
    if (!props.generation.created_at) {
        return '';
    }

    return new Date(props.generation.created_at).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
});

const placeholder = computed(() => {
    if (props.generation.image_expired) {
        return 'Link expired';
    }

    if (props.generation.status === 'failed') {
        return 'No image';
    }

    return 'In the darkroom';
});

function retry(): void {
    router.post(
        `/generations/${props.generation.id}/retry`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <article
        class="group flex flex-col overflow-hidden rounded-md border border-border bg-card transition-colors hover:border-primary/40"
    >
        <div
            class="relative aspect-square overflow-hidden border-b border-border bg-muted"
        >
            <img
                v-if="generation.image_url"
                :src="generation.image_url"
                :alt="generation.prompt"
                class="h-full w-full object-cover"
                loading="lazy"
            />
            <div
                v-else
                class="flex h-full flex-col items-center justify-center gap-2 p-6 text-center"
            >
                <span
                    class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                >
                    {{ placeholder }}
                </span>
                <p
                    v-if="generation.image_expired"
                    class="max-w-[28ch] text-xs leading-relaxed text-muted-foreground"
                >
                    Pixelforge image links expire 24 hours after completion.
                </p>
                <span
                    v-else-if="
                        generation.status !== 'failed' &&
                        generation.status !== 'succeeded'
                    "
                    class="h-9 w-9 animate-pulse rounded-full border border-dashed border-muted-foreground/40"
                />
            </div>

            <div class="absolute top-3 left-3">
                <StatusPill
                    :tone="generation.status_tone"
                    :label="generation.status_label"
                />
            </div>

            <span
                v-if="generation.attempt > 1"
                class="absolute top-3 right-3 rounded-sm border border-border bg-background/85 px-1.5 py-0.5 font-mono text-[10px] tracking-wider uppercase"
            >
                Attempt {{ generation.attempt }}
            </span>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <p class="line-clamp-3 text-sm leading-snug">
                {{ generation.prompt }}
            </p>

            <div
                class="flex flex-wrap gap-1.5 font-mono text-[10px] tracking-wider text-muted-foreground uppercase"
            >
                <span class="rounded-sm border border-border px-1.5 py-0.5">
                    {{ generation.size }}
                </span>
                <span class="rounded-sm border border-border px-1.5 py-0.5">
                    {{ generation.quality }}
                </span>
            </div>

            <p
                v-if="generation.error"
                class="rounded-sm bg-destructive/10 px-2 py-1.5 text-xs leading-relaxed text-destructive"
            >
                {{ generation.error.message }}
            </p>

            <div
                class="mt-auto flex items-end justify-between gap-3 border-t border-dashed border-border pt-3"
            >
                <div class="font-mono text-xs tabular-nums">
                    <p class="text-muted-foreground">
                        est {{ generation.quote.estimate_display }}
                    </p>
                    <p
                        v-if="generation.price.actual_display"
                        class="text-sm font-medium"
                    >
                        charged {{ generation.price.actual_display }}
                    </p>
                    <p v-else class="text-sm text-muted-foreground">&mdash;</p>
                </div>

                <button
                    v-if="generation.can_retry"
                    type="button"
                    class="rounded-sm border border-primary px-2.5 py-1 font-mono text-[10px] tracking-wider text-primary uppercase transition-colors hover:bg-primary hover:text-primary-foreground"
                    @click="retry"
                >
                    Retry
                </button>
            </div>

            <p class="font-mono text-[10px] text-muted-foreground">
                {{ createdAt }}
            </p>
        </div>
    </article>
</template>
