<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    tone: 'pending' | 'active' | 'success' | 'danger';
    label: string;
}>();

const tones = {
    pending:
        'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    active: 'border-sky-500/40 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    success:
        'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    danger: 'border-red-500/40 bg-red-500/10 text-red-700 dark:text-red-300',
} as const;

const classes = computed(() => tones[props.tone] ?? tones.pending);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-sm border px-2 py-0.5 font-mono text-[10px] tracking-[0.12em] uppercase"
        :class="classes"
    >
        <span class="h-1.5 w-1.5 rounded-full bg-current" />
        {{ label }}
    </span>
</template>
