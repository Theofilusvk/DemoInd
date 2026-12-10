<script setup>
import { computed } from 'vue';
import { ArrowLeft, ArrowRight, Check, Layers } from 'lucide-vue-next';
import { UiBadge, UiButton, UiCard } from '@/components/ui';
import { LARAVEL_VIEW_OPTIONS } from '@/utils/submissionHelpers';

const props = defineProps({
  stacks: {
    type: Array,
    default: () => [],
  },
  loading: {
    type: Boolean,
    default: false,
  },
  selectedSlug: {
    type: String,
    default: 'laravel',
  },
  laravelViews: {
    type: Array,
    default: () => ['blade'],
  },
});

const emit = defineEmits(['update:selectedSlug', 'update:laravelViews', 'prev', 'next']);

const visibleStacks = computed(() =>
  props.stacks.filter((stack) => stack.is_active || !['vue', 'react'].includes(stack.slug)),
);

const isLaravelSelected = computed(() => props.selectedSlug === 'laravel');
const hasValidLaravelViews = computed(
  () => !isLaravelSelected.value || (Array.isArray(props.laravelViews) && props.laravelViews.length > 0),
);

function selectStack(stack) {
  if (!stack.is_active) return;
  emit('update:selectedSlug', stack.slug);
}

function isViewChecked(value) {
  return Array.isArray(props.laravelViews) && props.laravelViews.includes(value);
}

function toggleLaravelView(value, checked) {
  const current = new Set(Array.isArray(props.laravelViews) ? props.laravelViews : []);
  if (checked) {
    current.add(value);
  } else {
    current.delete(value);
  }
  emit('update:laravelViews', Array.from(current));
}
</script>

<template>
  <UiCard padding="lg" class="space-y-5">
    <div class="space-y-1 border-b border-(--border) pb-4">
      <h2 class="text-base font-semibold text-(--ink-900)">
        Langkah 2: Pilih stack teknologi
      </h2>
      <p class="text-sm text-(--ink-500)">
        Pilih framework yang digunakan proyek Anda agar DemoInd menyiapkan panduan folder dan aturan validasi yang tepat.
      </p>
    </div>

    <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div
        v-for="n in 4"
        :key="n"
        class="h-32 rounded-md border border-(--border) bg-[#f7f9ef] animate-pulse"
      />
    </div>

    <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4" role="radiogroup" aria-label="Pilihan stack aplikasi">
      <button
        v-for="stack in visibleStacks"
        :key="stack.slug"
        type="button"
        role="radio"
        :aria-checked="selectedSlug === stack.slug ? 'true' : 'false'"
        :disabled="!stack.is_active"
        :class="[
          'text-left rounded-md border p-4 transition-colors flex flex-col justify-between gap-3',
          stack.is_active
            ? selectedSlug === stack.slug
              ? 'border-(--ink-900) bg-[#fafcf2] cursor-pointer'
              : 'border-(--border) bg-(--card) hover:border-(--ink-500) cursor-pointer'
            : 'border-(--border) bg-[#f5f7ee] opacity-65 cursor-not-allowed',
        ]"
        @click="selectStack(stack)"
      >
        <div class="space-y-2">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
              <span
                :class="[
                  'h-8 w-8 shrink-0 rounded-md border flex items-center justify-center',
                  selectedSlug === stack.slug && stack.is_active
                    ? 'bg-(--ink-900) text-(--yellow-300) border-(--ink-900)'
                    : 'bg-(--bg) text-(--ink-700) border-(--border)',
                ]"
              >
                <Check v-if="selectedSlug === stack.slug && stack.is_active" class="h-4 w-4" aria-hidden="true" />
                <Layers v-else class="h-4 w-4" aria-hidden="true" />
              </span>
              <div class="min-w-0">
                <p class="text-sm font-semibold text-(--ink-900) truncate">
                  {{ stack.name }}
                </p>
                <p class="font-mono text-xs text-(--ink-500) truncate">
                  {{ stack.version }}
                </p>
              </div>
            </div>

            <UiBadge :variant="stack.is_active ? 'success' : 'neutral'">
              {{ stack.is_active ? 'Aktif' : 'Segera' }}
            </UiBadge>
          </div>

          <p class="text-xs text-(--ink-700) leading-relaxed">
            {{ stack.description }}
          </p>
        </div>

        <p v-if="!stack.is_active" class="text-[11px] font-medium text-(--ink-500)">
          Dukungan stack ini sedang disiapkan dan belum dapat dipilih.
        </p>
        <p v-else class="text-[11px] font-medium text-(--status-success-text)">
          {{ selectedSlug === stack.slug ? 'Dipilih untuk deployment ini' : 'Klik untuk memilih stack ini' }}
        </p>
      </button>
    </div>

    <!-- Pilihan View / Frontend untuk Laravel (Checkbox Blade / Vue / React) -->
    <div
      v-if="isLaravelSelected && !loading"
      class="rounded-md border border-(--border) bg-[#fafbf5] p-4 space-y-3"
    >
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="space-y-0.5">
          <p class="text-sm font-semibold text-(--ink-900)">
            Pilih View / Frontend Laravel
          </p>
          <p class="text-xs text-(--ink-500)">
            Centang satu atau beberapa teknologi tampilan yang digunakan proyek Laravel Anda. Aturan Node/Vite hanya aktif jika Vue atau React dipilih.
          </p>
        </div>
        <UiBadge variant="info" mono>
          {{ laravelViews.length }} dipilih
        </UiBadge>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
        <label
          v-for="opt in LARAVEL_VIEW_OPTIONS"
          :key="opt.value"
          :class="[
            'rounded-md border p-3 flex items-start gap-2.5 cursor-pointer transition-colors',
            isViewChecked(opt.value)
              ? 'border-(--ink-900) bg-(--card)'
              : 'border-(--border) bg-(--card)/70 hover:border-(--ink-500)',
          ]"
        >
          <input
            type="checkbox"
            :checked="isViewChecked(opt.value)"
            class="mt-0.5 h-4 w-4 rounded-sm border-(--border) accent-(--ink-900) cursor-pointer"
            @change="toggleLaravelView(opt.value, $event.target.checked)"
          />
          <span class="space-y-0.5 text-xs">
            <span class="block font-semibold text-(--ink-900)">{{ opt.label }}</span>
            <span class="block text-(--ink-500) leading-relaxed">{{ opt.description }}</span>
          </span>
        </label>
      </div>

      <p
        v-if="!hasValidLaravelViews"
        role="alert"
        class="text-xs font-medium text-(--status-error-text)"
      >
        Pilih minimal 1 jenis view Laravel (Blade, Vue, atau React) sebelum melanjutkan.
      </p>
    </div>

    <div class="flex items-center justify-between gap-3 border-t border-(--border) pt-4">
      <UiButton variant="subtle" size="md" @click="emit('prev')">
        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
        <span>Kembali</span>
      </UiButton>

      <UiButton
        variant="primary"
        size="md"
        :disabled="!selectedSlug || !hasValidLaravelViews"
        @click="emit('next')"
      >
        <span>Lanjut ke susunan folder</span>
        <ArrowRight class="h-4 w-4" aria-hidden="true" />
      </UiButton>
    </div>
  </UiCard>
</template>
