<script setup>
import {
  ArrowRight,
  ExternalLink,
  FileText,
  FolderGit2,
  Trash2,
  Upload,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiTable } from '@/components/ui';
import DeploymentStatusBadge from './DeploymentStatusBadge.vue';

defineProps({
  rows: {
    type: Array,
    default: () => [],
  },
  totalCount: {
    type: Number,
    default: 0,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  actionLoadingId: {
    type: [Number, String, null],
    default: null,
  },
});

const emit = defineEmits([
  'detail',
  'upload',
  'stop',
  'delete',
  'go-submission',
  'reset-filters',
]);

const columns = [
  { key: 'name', label: 'Aplikasi' },
  { key: 'active_version', label: 'Arsip', mono: true },
  { key: 'status', label: 'Status' },
  { key: 'last_deployed_at', label: 'Diperbarui', mono: true },
  { key: 'actions', label: 'Aksi', align: 'right' },
];

function stripProtocol(url) {
  return String(url ?? '').replace(/^https?:\/\//, '');
}
</script>

<template>
  <div class="space-y-2">
    <p
      v-if="rows.length > 0 && !loading"
      class="md:hidden text-xs text-(--ink-500)"
    >
      Geser tabel ke samping untuk melihat status, URL, dan tombol aksi.
    </p>

    <UiTable
      :columns="columns"
      :rows="rows"
      :loading="loading"
      caption="Daftar aplikasi yang di-deploy pada akun DemoInd Anda"
    >
    <template #cell-name="{ row }">
      <div class="min-w-[180px] max-w-[280px] space-y-1">
        <div class="flex items-center gap-2 flex-wrap">
          <button
            type="button"
            class="text-sm font-semibold text-(--ink-900) hover:underline underline-offset-2 text-left cursor-pointer"
            @click="emit('detail', row)"
          >
            {{ row.name }}
          </button>
          <UiBadge variant="neutral">
            {{ row.stack }}
          </UiBadge>
        </div>

        <a
          v-if="row.status === 'success'"
          :href="row.url"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1 font-mono text-xs text-(--ink-500) hover:text-(--ink-900) underline decoration-(--ink-300) underline-offset-2"
          :title="row.url"
        >
          <span class="truncate">{{ stripProtocol(row.url) }}</span>
          <ExternalLink class="h-3 w-3 shrink-0" aria-hidden="true" />
        </a>
        <p v-else class="text-xs text-(--ink-500) truncate" :title="row.description">
          {{ row.description || stripProtocol(row.url) }}
        </p>
      </div>
    </template>

    <template #cell-active_version="{ row }">
      <span class="font-mono text-xs font-medium text-(--ink-900) tabular-nums whitespace-nowrap max-w-[160px] truncate block" :title="row.current_version?.original_name || row.active_version">
        {{ row.current_version?.original_name || row.active_version }}
      </span>
    </template>

    <template #cell-status="{ row }">
      <DeploymentStatusBadge :status="row.status" />
    </template>

    <template #cell-last_deployed_at="{ row }">
      <span class="font-mono text-xs text-(--ink-700) tabular-nums whitespace-nowrap">
        {{ row.last_deployed_at }}
      </span>
    </template>

    <template #cell-actions="{ row }">
      <div class="flex items-center justify-end gap-1.5 flex-nowrap">
        <button
          type="button"
          :aria-label="`Detail ${row.name}`"
          class="h-7 px-2.5 inline-flex items-center gap-1 rounded-lg border border-(--border) bg-(--card) text-xs font-medium text-(--ink-900) hover:border-(--ink-900) whitespace-nowrap shrink-0 transition-colors cursor-pointer"
          @click="emit('detail', row)"
        >
          <FileText class="h-3 w-3 text-(--ink-700)" aria-hidden="true" />
          <span>Detail</span>
        </button>

        <button
          type="button"
          :aria-label="`Upload ulang arsip ${row.name}`"
          title="Upload ulang arsip (.zip)"
          :disabled="actionLoadingId === row.id"
          class="h-7 w-7 inline-flex items-center justify-center rounded-lg border border-(--border) bg-(--card) text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-900) shrink-0 transition-colors cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
          @click="emit('upload', row)"
        >
          <Upload class="h-3.5 w-3.5" aria-hidden="true" />
        </button>

        <button
          type="button"
          :aria-label="`Hapus ${row.name}`"
          :title="`Hapus ${row.status === 'draft' ? 'draft ' : ''}${row.name}`"
          :disabled="actionLoadingId === row.id"
          class="h-7 w-7 inline-flex items-center justify-center rounded-lg border border-(--status-error-text)/30 bg-(--card) text-(--status-error-text) hover:bg-(--status-error-bg) shrink-0 transition-colors cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
          @click="emit('delete', row)"
        >
          <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
        </button>
      </div>
    </template>

    <template #empty>
      <div v-if="totalCount === 0" class="py-6 max-w-md mx-auto text-center space-y-4">
        <div class="mx-auto h-11 w-11 rounded-md border border-(--border) bg-(--bg) flex items-center justify-center text-(--ink-700)">
          <FolderGit2 class="h-5 w-5" aria-hidden="true" />
        </div>
        <div class="space-y-1.5">
          <h2 class="text-base font-semibold text-(--ink-900)">
            Belum ada aplikasi yang di-deploy
          </h2>
          <p class="text-sm text-(--ink-500) leading-relaxed">
            Mulai dari tab Submission untuk menyusun struktur folder Laravel, memvalidasi arsip <span class="font-mono text-xs text-(--ink-700)">.zip</span>, dan menayangkan proyek pertama Anda.
          </p>
        </div>
        <div class="pt-1">
          <UiButton variant="primary" size="md" @click="emit('go-submission')">
            <span>Mulai di tab Submission</span>
            <ArrowRight class="h-4 w-4" aria-hidden="true" />
          </UiButton>
        </div>
      </div>

      <div v-else class="py-4 max-w-md mx-auto text-center space-y-3">
        <div class="space-y-1">
          <p class="text-sm font-semibold text-(--ink-900)">
            Tidak ada aplikasi yang cocok dengan filter saat ini
          </p>
          <p class="text-xs text-(--ink-500)">
            Coba ubah kata kunci pencarian atau tampilkan semua status deployment.
          </p>
        </div>
        <UiButton variant="outline" size="sm" @click="emit('reset-filters')">
          Reset filter
        </UiButton>
      </div>
    </template>
  </UiTable>
  </div>
</template>
