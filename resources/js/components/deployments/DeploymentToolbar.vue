<script setup>
import { computed } from 'vue';
import { Plus, Search, X } from 'lucide-vue-next';
import { UiBadge, UiButton } from '@/components/ui';
import { DEPLOYMENT_STATUS_ORDER } from '@/utils/deploymentHelpers';

const props = defineProps({
  searchQuery: {
    type: String,
    default: '',
  },
  statusFilter: {
    type: String,
    default: 'all',
  },
  statusCounts: {
    type: Object,
    required: true,
  },
  totalCount: {
    type: Number,
    default: 0,
  },
  maxApps: {
    type: Number,
    default: 3,
  },
});

const emit = defineEmits([
  'update:searchQuery',
  'update:statusFilter',
  'go-submission',
]);

const quotaReached = computed(() => props.totalCount >= props.maxApps);

const visibleStatuses = computed(() =>
  DEPLOYMENT_STATUS_ORDER.filter(
    (key) => key === 'all' || key === props.statusFilter || (props.statusCounts[key] ?? 0) > 0,
  ),
);

const STATUS_LABELS = {
  all: 'Semua',
  draft: 'draft',
  success: 'success',
  running: 'running',
  queued: 'queued',
  failed: 'failed',
  stopped: 'stopped',
};
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div class="space-y-1">
        <div class="flex flex-wrap items-center gap-2.5">
          <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-(--ink-900)">
            Daftar Deployment
          </h1>
          <UiBadge :variant="quotaReached ? 'warning' : 'neutral'" mono>
            Kuota: {{ totalCount }}/{{ maxApps }} aplikasi
          </UiBadge>
        </div>
        <p class="text-sm text-(--ink-500)">
          Kelola aplikasi aktif, draft, dan kuota akun Anda.
        </p>
      </div>

      <UiButton
        variant="primary"
        size="md"
        :disabled="quotaReached"
        :title="
          quotaReached
            ? `Kuota maksimal ${maxApps} aplikasi tercapai. Hapus salah satu draft/aplikasi terlebih dahulu.`
            : 'Buat dan deploy aplikasi baru'
        "
        @click="emit('go-submission')"
      >
        <Plus class="h-4 w-4" aria-hidden="true" />
        <span>Deploy aplikasi baru</span>
      </UiButton>
    </div>

    <div
      v-if="totalCount > 0"
      class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-t border-(--border) pt-4"
    >
      <div
        role="group"
        aria-label="Filter status deployment"
        class="flex flex-wrap items-center gap-1.5"
      >
        <button
          v-for="statusKey in visibleStatuses"
          :key="statusKey"
          type="button"
          :aria-pressed="statusFilter === statusKey ? 'true' : 'false'"
          :class="[
            'h-8 px-2.5 inline-flex items-center gap-1.5 rounded-md border text-xs font-medium whitespace-nowrap shrink-0 transition-colors cursor-pointer',
            statusKey !== 'all' ? 'font-mono' : '',
            statusFilter === statusKey
              ? 'bg-(--ink-900) text-white border-(--ink-900)'
              : 'bg-(--card) text-(--ink-700) border-(--border) hover:border-(--ink-500) hover:text-(--ink-900)',
          ]"
          @click="emit('update:statusFilter', statusKey)"
        >
          <span>{{ STATUS_LABELS[statusKey] }}</span>
          <span
            :class="[
              'font-mono text-[11px] tabular-nums',
              statusFilter === statusKey ? 'text-(--yellow-300)' : 'text-(--ink-500)',
            ]"
          >
            {{ statusCounts[statusKey] ?? 0 }}
          </span>
        </button>
      </div>

      <div class="relative w-full lg:w-72 shrink-0">
        <Search
          class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-(--ink-500)"
          aria-hidden="true"
        />
        <input
          type="search"
          :value="searchQuery"
          aria-label="Cari aplikasi deployment"
          placeholder="Cari nama aplikasi atau URL..."
          class="w-full h-9 rounded-md border border-(--border) bg-(--card) pl-9 pr-8 text-sm text-(--ink-900) placeholder:text-(--ink-300) hover:border-(--ink-500) focus:border-(--ink-900) transition-colors"
          @input="emit('update:searchQuery', $event.target.value)"
        />
        <button
          v-if="searchQuery"
          type="button"
          aria-label="Hapus kata kunci pencarian"
          class="absolute right-1.5 top-1/2 -translate-y-1/2 h-6 w-6 inline-flex items-center justify-center rounded-md text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
          @click="emit('update:searchQuery', '')"
        >
          <X class="h-3.5 w-3.5" aria-hidden="true" />
        </button>
      </div>
    </div>
  </div>
</template>
