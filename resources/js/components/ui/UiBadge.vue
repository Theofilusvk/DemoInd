<script setup>
import { computed } from 'vue';
import { cva } from 'class-variance-authority';
import { cn } from '@/utils/cn';

const badgeVariants = cva(
  'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap shrink-0 border leading-5',
  {
    variants: {
      variant: {
        success: 'bg-(--status-success-bg) text-(--status-success-text) border-(--status-success-text)/25',
        warning: 'bg-(--status-warning-bg) text-(--status-warning-text) border-(--status-warning-text)/25',
        error: 'bg-(--status-error-bg) text-(--status-error-text) border-(--status-error-text)/25',
        info: 'bg-(--status-info-bg) text-(--status-info-text) border-(--status-info-text)/25',
        neutral: 'bg-[#f1f4e8] text-(--ink-700) border-(--border)',
      },
    },
    defaultVariants: {
      variant: 'neutral',
    },
  },
);

const props = defineProps({
  variant: {
    type: String,
    default: 'neutral',
  },
  mono: {
    type: Boolean,
    default: false,
  },
  class: {
    type: String,
    default: '',
  },
});

const classes = computed(() =>
  cn(badgeVariants({ variant: props.variant }), props.mono ? 'font-mono text-[11px]' : '', props.class),
);
</script>

<template>
  <span :class="classes">
    <slot />
  </span>
</template>
