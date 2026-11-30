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
    <!-- A little house with a heart cut out of it: "family home". Monochrome, so it takes any colour. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 48 48"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    >
        <path
            fill="currentColor"
            fill-rule="evenodd"
            d="M24 5.5 L4.5 22.5 C3.7 23.2 4.2 24.5 5.3 24.5 H9 V40 C9 41.7 10.3 43 12 43 H36 C37.7 43 39 41.7 39 40 V24.5 H42.7 C43.8 24.5 44.3 23.2 43.5 22.5 Z M24 37 C24 37 15.5 31.3 15.5 25.8 C15.5 22.9 17.7 20.9 20.2 20.9 C21.9 20.9 23.3 21.9 24 23.4 C24.7 21.9 26.1 20.9 27.8 20.9 C30.3 20.9 32.5 22.9 32.5 25.8 C32.5 31.3 24 37 24 37 Z"
        />
    </svg>
</template>
