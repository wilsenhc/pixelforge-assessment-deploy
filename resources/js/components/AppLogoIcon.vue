<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        :class="className"
        aria-hidden="true"
        focusable="false"
        v-bind="$attrs"
    >
        <rect width="64" height="64" rx="14" fill="#E0A126" />
        <path
            fill="#171310"
            fill-rule="evenodd"
            d="M20 14h14a12 12 0 0 1 0 24h-6v12h-8V14Zm8 8v8h5a4 4 0 0 0 0-8h-5Z"
        />
    </svg>
</template>
