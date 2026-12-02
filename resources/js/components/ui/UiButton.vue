<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'default',
    },
    size: {
        type: String,
        default: 'default',
    },
});

/**
 * Compose the local shadcn-style button classes for the requested action.
 *
 * @returns {string} The classes applied to the rendered button.
 */
const buttonClass = computed(() => [
    'ui-button',
    `ui-button-${props.variant}`,
    `ui-button-${props.size}`,
]);
</script>

<template>
    <button v-bind="$attrs" :class="buttonClass">
        <slot />
    </button>
</template>
