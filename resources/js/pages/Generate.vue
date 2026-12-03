<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import CostPanel from '@/components/generations/CostPanel.vue';
import { postJson } from '@/lib/http';
import type { Balance, Quote } from '@/types/generations';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: '/generate' }],
    },
});

const props = defineProps<{
    balance: Balance;
    sizes: string[];
    qualities: string[];
    defaults: { size: string; quality: string };
    maxReferenceImages: number;
}>();

const sizeLabels: Record<string, string> = {
    '1024x1024': 'Square · 1:1',
    '1536x1024': 'Landscape · 3:2',
    '1024x1536': 'Portrait · 2:3',
};

const qualityLabels: Record<string, string> = {
    low: 'Low · draft',
    medium: 'Medium · standard',
    high: 'High · fine',
};

const form = useForm({
    prompt: '',
    size: props.defaults.size,
    quality: props.defaults.quality,
    reference_images: ['' as string],
});

const quote = ref<Quote | null>(null);
const affordable = ref(true);
const quoteError = ref<string | null>(null);
const quoteLoading = ref(false);

let debounce: number | undefined;

function references(): string[] {
    return form.reference_images.map((url) => url.trim()).filter(Boolean);
}

async function refreshQuote(): Promise<void> {
    quoteLoading.value = true;
    quoteError.value = null;

    try {
        const data = await postJson<{
            quote: Quote;
            balance: Balance & { affordable: boolean };
        }>('/generations/quote', {
            prompt: form.prompt,
            size: form.size,
            quality: form.quality,
            reference_images: references(),
        });

        quote.value = data.quote;
        affordable.value = data.balance.affordable;
    } catch {
        quoteError.value =
            'Could not calculate a price right now. Try again in a moment.';
    } finally {
        quoteLoading.value = false;
    }
}

watch(
    () => [
        form.prompt,
        form.size,
        form.quality,
        JSON.stringify(form.reference_images),
    ],
    () => {
        window.clearTimeout(debounce);
        debounce = window.setTimeout(refreshQuote, 250);
    },
);

onMounted(refreshQuote);

const characters = computed(() => [...form.prompt].length);

const canSubmit = computed(
    () =>
        form.prompt.trim().length > 0 &&
        affordable.value &&
        quote.value !== null &&
        !form.processing,
);

function addReference(): void {
    if (form.reference_images.length < props.maxReferenceImages) {
        form.reference_images.push('');
    }
}

function removeReference(index: number): void {
    form.reference_images.splice(index, 1);

    if (form.reference_images.length === 0) {
        form.reference_images.push('');
    }
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        prompt: data.prompt.trim(),
        reference_images: data.reference_images
            .map((url) => url.trim())
            .filter(Boolean),
    })).post('/generations', { preserveScroll: true });
}
</script>

<template>
    <Head title="Generate" />

    <div class="mx-auto w-full max-w-6xl p-4 md:p-8">
        <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="font-mono text-[10px] tracking-[0.28em] text-muted-foreground uppercase"
                >
                    New generation
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Describe the image. See the price first.
                </h1>
            </div>
            <div
                class="flex items-center gap-2 rounded-sm border border-border bg-card px-3 py-1.5 font-mono text-xs tabular-nums"
            >
                <span class="text-muted-foreground">Available</span>
                <span>{{ balance.available_display }}</span>
            </div>
        </header>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
            <form class="space-y-5" @submit.prevent="submit">
                <section
                    class="rounded-md border border-border bg-card p-4 md:p-5"
                >
                    <div class="flex items-baseline justify-between">
                        <label
                            for="prompt"
                            class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                        >
                            Prompt
                        </label>
                        <span
                            class="font-mono text-[10px] tabular-nums"
                            :class="
                                characters > 4000
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ characters }} / 4000
                        </span>
                    </div>

                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="6"
                        placeholder="A lighthouse in a storm, long exposure, contact print…"
                        class="mt-2 w-full resize-y rounded-sm border border-input bg-background p-3 text-sm leading-relaxed outline-none focus:ring-2 focus:ring-ring"
                    />

                    <p
                        v-if="form.errors.prompt"
                        class="mt-2 text-xs text-destructive"
                    >
                        {{ form.errors.prompt }}
                    </p>

                    <p
                        class="mt-2 text-[11px] leading-relaxed text-muted-foreground"
                    >
                        Keywords such as
                        <code class="font-mono">[succeed]</code>,
                        <code class="font-mono">[fail]</code> and
                        <code class="font-mono">[slow]</code> are understood by
                        Pixelforge.
                    </p>
                </section>

                <section
                    class="rounded-md border border-border bg-card p-4 md:p-5"
                >
                    <p
                        class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                    >
                        Size
                    </p>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        <button
                            v-for="size in sizes"
                            :key="size"
                            type="button"
                            class="flex items-center gap-3 rounded-sm border px-3 py-2 text-left text-xs transition-colors"
                            :class="
                                form.size === size
                                    ? 'border-primary bg-primary/10'
                                    : 'border-border hover:border-primary/40'
                            "
                            @click="form.size = size"
                        >
                            <span
                                class="block shrink-0 rounded-[2px] border border-current/40"
                                :class="
                                    size === '1024x1024'
                                        ? 'h-5 w-5'
                                        : size === '1536x1024'
                                          ? 'h-4 w-6'
                                          : 'h-6 w-4'
                                "
                            />
                            <span class="font-mono text-[10px] uppercase">
                                {{ sizeLabels[size] ?? size }}
                            </span>
                        </button>
                    </div>
                    <p
                        v-if="form.errors.size"
                        class="mt-2 text-xs text-destructive"
                    >
                        {{ form.errors.size }}
                    </p>
                </section>

                <section
                    class="rounded-md border border-border bg-card p-4 md:p-5"
                >
                    <p
                        class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                    >
                        Quality
                    </p>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        <button
                            v-for="quality in qualities"
                            :key="quality"
                            type="button"
                            class="rounded-sm border px-3 py-2 text-left font-mono text-[10px] uppercase transition-colors"
                            :class="
                                form.quality === quality
                                    ? 'border-primary bg-primary/10'
                                    : 'border-border hover:border-primary/40'
                            "
                            @click="form.quality = quality"
                        >
                            {{ qualityLabels[quality] ?? quality }}
                        </button>
                    </div>
                    <p
                        v-if="form.errors.quality"
                        class="mt-2 text-xs text-destructive"
                    >
                        {{ form.errors.quality }}
                    </p>
                </section>

                <section
                    class="rounded-md border border-border bg-card p-4 md:p-5"
                >
                    <div class="flex items-center justify-between">
                        <p
                            class="font-mono text-[10px] tracking-[0.24em] text-muted-foreground uppercase"
                        >
                            Reference images
                            <span class="normal-case">(optional)</span>
                        </p>
                        <button
                            type="button"
                            class="font-mono text-[10px] tracking-wider text-primary uppercase disabled:text-muted-foreground"
                            :disabled="
                                form.reference_images.length >=
                                maxReferenceImages
                            "
                            @click="addReference"
                        >
                            + Add
                        </button>
                    </div>

                    <div class="mt-2 space-y-2">
                        <div
                            v-for="(_, index) in form.reference_images"
                            :key="index"
                            class="flex gap-2"
                        >
                            <input
                                v-model="form.reference_images[index]"
                                type="url"
                                placeholder="https://example.com/reference.png"
                                class="w-full rounded-sm border border-input bg-background px-3 py-2 font-mono text-xs outline-none focus:ring-2 focus:ring-ring"
                            />
                            <button
                                type="button"
                                class="rounded-sm border border-border px-2 font-mono text-xs text-muted-foreground hover:text-destructive"
                                aria-label="Remove reference image"
                                @click="removeReference(index)"
                            >
                                ×
                            </button>
                        </div>
                    </div>

                    <p
                        v-if="form.errors.reference_images"
                        class="mt-2 text-xs text-destructive"
                    >
                        {{ form.errors.reference_images }}
                    </p>
                    <p
                        v-for="(error, key) in form.errors"
                        v-show="String(key).startsWith('reference_images.')"
                        :key="key"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ error }}
                    </p>
                </section>

                <p
                    v-if="quoteError"
                    class="rounded-sm bg-destructive/10 px-3 py-2 text-xs text-destructive"
                >
                    {{ quoteError }}
                </p>
            </form>

            <CostPanel
                :quote="quote"
                :balance="balance"
                :affordable="affordable"
                :loading="quoteLoading"
            >
                <button
                    type="button"
                    class="w-full rounded-sm bg-primary px-4 py-2.5 font-mono text-xs tracking-[0.12em] text-primary-foreground uppercase transition-opacity disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="!canSubmit"
                    @click="submit"
                >
                    {{ form.processing ? 'Submitting…' : 'Generate image' }}
                </button>
            </CostPanel>
        </div>
    </div>
</template>
