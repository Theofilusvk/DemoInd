<script setup>
import { computed } from 'vue';
import { cva } from 'class-variance-authority';
import { Loader2 } from 'lucide-vue-next';
import { cn } from '@/utils/cn';

const buttonVariants = cva(
  'inline-flex items-center justify-center gap-2 rounded-lg font-medium whitespace-nowrap shrink-0 transition-all duration-200 ease-out active:scale-[0.99] cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100 select-none',
  {
    variants: {
      variant: {
        primary: 'bg-(--ink-900) text-white hover:bg-(--ink-700) border border-(--ink-900)',
        secondary: 'bg-(--yellow-300) text-(--ink-900) hover:bg-(--yellow-500) border border-(--ink-900)/15',
        outline: 'bg-transparent text-(--ink-900) border border-(--ink-900) hover:bg-(--green-100)/60',
        subtle: 'bg-(--card) text-(--ink-900) border border-(--border) hover:border-(--ink-500)',
        ghost: 'bg-transparent text-(--ink-700) border border-transparent hover:bg-(--border)/45 hover:text-(--ink-900)',
        danger: 'bg-(--status-error-bg) text-(--status-error-text) border border-(--status-error-text)/35 hover:bg-[#f6d3d0]',
      },
      size: {
        sm: 'h-9 px-3 text-xs',
        md: 'h-10 px-4 text-sm',
        lg: 'h-11 px-5 text-sm',
      },
    },
    defaultVariants: {
      variant: 'primary',
      size: 'md',
    },
  },
);

const props = defineProps({
  variant: {
    type: String,
    default: 'primary',
  },
  size: {
    type: String,
    default: 'md',
  },
  type: {
    type: String,
    default: 'button',
  },
  as: {
    type: [String, Object],
    default: 'button',
  },
  to: {
    type: [String, Object],
    default: undefined,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  class: {
    type: String,
    default: '',
  },
});

const classes = computed(() =>
  cn(buttonVariants({ variant: props.variant, size: props.size }), props.class),
);
</script>

<template>
  <component
    :is="to ? 'RouterLink' : as"
    :to="to"
    :type="!to && as === 'button' ? type : undefined"
    :disabled="!to ? disabled || loading : undefined"
    :aria-busy="loading ? 'true' : undefined"
    :class="classes"
  >
    <Loader2 v-if="loading" class="h-4 w-4 animate-spin shrink-0" aria-hidden="true" />
    <slot />
  </component>
</template>
