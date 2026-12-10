<script setup>
import { computed } from 'vue';
import { cn } from '@/utils/cn';

const props = defineProps({
  title: {
    type: String,
    default: '',
  },
  description: {
    type: String,
    default: '',
  },
  padded: {
    type: Boolean,
    default: true,
  },
  class: {
    type: String,
    default: '',
  },
});

const hasHeader = computed(() => Boolean(props.title || props.description));
</script>

<template>
  <section
    :class="cn(
      'rounded-lg bg-(--card) border border-(--border)/90 shadow-[0_1px_2px_rgba(28,36,23,0.04)]',
      props.class,
    )"
  >
    <header
      v-if="hasHeader || $slots.header"
      class="flex items-start justify-between gap-4 border-b border-(--border) px-5 py-4"
    >
      <slot name="header">
        <div class="min-w-0">
          <h3 v-if="title" class="text-base font-semibold text-(--ink-900)">
            {{ title }}
          </h3>
          <p v-if="description" class="mt-0.5 text-sm text-(--ink-500)">
            {{ description }}
          </p>
        </div>
      </slot>
      <div v-if="$slots.actions" class="shrink-0 flex items-center gap-2">
        <slot name="actions" />
      </div>
    </header>

    <div :class="padded ? 'p-5' : ''">
      <slot />
    </div>

    <footer
      v-if="$slots.footer"
      class="border-t border-(--border) bg-[#fafbf5] px-5 py-3.5 rounded-b-lg"
    >
      <slot name="footer" />
    </footer>
  </section>
</template>
