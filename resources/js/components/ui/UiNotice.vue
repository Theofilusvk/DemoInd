<script setup>
import { computed, onMounted, ref } from 'vue';
import { AlertTriangle, Info, ShieldCheck, X } from 'lucide-vue-next';
import { cn } from '@/utils/cn';

const props = defineProps({
  variant: {
    type: String,
    default: 'subtle', // 'subtle' | 'info' | 'warning'
  },
  dismissible: {
    type: Boolean,
    default: true,
  },
  storageKey: {
    type: String,
    default: '',
  },
  class: {
    type: String,
    default: '',
  },
});

const visible = ref(true);

onMounted(() => {
  if (props.storageKey && typeof window !== 'undefined') {
    try {
      if (window.sessionStorage.getItem(props.storageKey) === 'dismissed') {
        visible.value = false;
      }
    } catch {
      // Abaikan jika sessionStorage tidak tersedia
    }
  }
});

function dismiss() {
  visible.value = false;
  if (props.storageKey && typeof window !== 'undefined') {
    try {
      window.sessionStorage.setItem(props.storageKey, 'dismissed');
    } catch {
      // Abaikan error penyimpanan sesi
    }
  }
}

const variantClasses = computed(() => {
  if (props.variant === 'info') {
    return 'border-(--status-info-text)/20 bg-(--status-info-bg)/45 text-(--ink-700)';
  }
  if (props.variant === 'warning') {
    return 'border-(--status-warning-text)/25 bg-(--status-warning-bg)/55 text-(--ink-900)';
  }
  return 'border-(--border)/80 bg-[#fafbf5]/90 text-(--ink-700)';
});

const iconClasses = computed(() => {
  if (props.variant === 'info') return 'text-(--status-info-text)';
  if (props.variant === 'warning') return 'text-(--status-warning-text)';
  return 'text-(--ink-500)';
});

const DefaultIcon = computed(() => {
  if (props.variant === 'warning') return AlertTriangle;
  if (props.variant === 'info') return Info;
  return ShieldCheck;
});
</script>

<template>
  <Transition
    enter-active-class="transition-all duration-200 ease-out"
    enter-from-class="opacity-0 -translate-y-1"
    enter-to-class="opacity-100 translate-y-0"
    leave-active-class="transition-all duration-150 ease-in"
    leave-from-class="opacity-100 translate-y-0"
    leave-to-class="opacity-0 -translate-y-1"
  >
    <div
      v-if="visible"
      :class="cn(
        'rounded-lg border px-3 py-2 flex items-center justify-between gap-2.5 text-xs',
        variantClasses,
        props.class,
      )"
    >
      <div class="flex items-start gap-2 min-w-0">
        <slot name="icon">
          <component
            :is="DefaultIcon"
            :class="cn('h-3.5 w-3.5 shrink-0 mt-0.5', iconClasses)"
            aria-hidden="true"
          />
        </slot>
        <div class="min-w-0 leading-relaxed">
          <slot />
        </div>
      </div>

      <button
        v-if="dismissible"
        type="button"
        aria-label="Tutup pemberitahuan"
        title="Tutup"
        class="h-6 w-6 shrink-0 inline-flex items-center justify-center rounded-md text-(--ink-500) hover:text-(--ink-900) hover:bg-(--ink-900)/5 transition-colors cursor-pointer"
        @click="dismiss"
      >
        <X class="h-3.5 w-3.5" aria-hidden="true" />
      </button>
    </div>
  </Transition>
</template>
