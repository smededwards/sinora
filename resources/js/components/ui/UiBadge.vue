<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'secondary',
    },
});

/**
 * Compose the local shadcn-style badge classes for a status label.
 *
 * @returns {string} The classes applied to the rendered badge.
 */
const badgeClass = computed(() => ['ui-badge', `ui-badge-${props.variant}`]);
</script>

<template>
    <span v-bind="$attrs" :class="badgeClass">
        <slot />
    </span>
</template>
