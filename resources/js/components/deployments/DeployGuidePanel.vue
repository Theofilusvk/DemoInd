<script setup>
import { computed, ref, watch } from 'vue';
import {
  AlertCircle,
  Check,
  Container,
  Copy,
  Download,
  ExternalLink,
  RefreshCw,
  Rocket,
  Server,
} from 'lucide-vue-next';
import { UiBadge, UiButton } from '@/components/ui';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { useToastStore } from '@/stores/toast';

const props = defineProps({
  applicationId: {
    type: Number,
    required: true,
  },
  hasValidatedVersion: {
    type: Boolean,
    default: false,
  },
  refreshKey: {
    type: Number,
    default: 0,
  },
  deploying: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['deploy']);
const toastStore = useToastStore();

const guideData = ref(null);
const runtimeStatus = ref(null);
const loading = ref(false);
const loadingRuntime = ref(false);
const loadError = ref('');
const copiedDockerfile = ref(false);
const downloadingDockerfile = ref(false);
const showDockerfile = ref(false);

const dockerSpecs = computed(() => guideData.value?.guides?.docker?.prerequisites ?? []);

const runtimeBadge = computed(() => {
  if (!runtimeStatus.value) return { label: 'Memeriksa...', variant: 'neutral' };
  if (runtimeStatus.value.running) return { label: 'Container Aktif', variant: 'success' };
  if (runtimeStatus.value.state === 'daemon_offline') return { label: 'Docker Offline', variant: 'error' };
  if (runtimeStatus.value.state === 'not_created') return { label: 'Belum Dibangun', variant: 'neutral' };
  return { label: runtimeStatus.value.state || 'Berhenti', variant: 'warning' };
});

async function fetchGuideAndRuntime() {
  if (!props.applicationId) return;
  loading.value = true;
  loadError.value = '';
  try {
    const [guideRes, rtRes] = await Promise.all([
      applicationApi.getDeployGuide(props.applicationId, { target: 'docker' }),
      applicationApi.getRuntimeStatus(props.applicationId).catch(() => null),
    ]);
    guideData.value = guideRes;
    runtimeStatus.value = rtRes;
  } catch (err) {
    loadError.value = extractApiError(err, 'Gagal memuat informasi runtime Docker.');
  } finally {
    loading.value = false;
  }
}

async function refreshRuntime() {
  if (!props.applicationId || loadingRuntime.value) return;
  loadingRuntime.value = true;
  try {
    runtimeStatus.value = await applicationApi.getRuntimeStatus(props.applicationId);
  } finally {
    loadingRuntime.value = false;
  }
}

watch(
  () => [props.applicationId, props.refreshKey],
  () => {
    fetchGuideAndRuntime();
  },
  { immediate: true },
);

function triggerBlobDownload(blob, filename) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

async function copyDockerfile() {
  const content = guideData.value?.dockerfile_preview;
  if (!content) return;
  try {
    await navigator.clipboard?.writeText(content);
    copiedDockerfile.value = true;
    setTimeout(() => {
      copiedDockerfile.value = false;
    }, 1800);
  } catch {
    copiedDockerfile.value = false;
  }
}

async function handleDownloadDockerfile() {
  downloadingDockerfile.value = true;
  try {
    const { blob, filename } = await applicationApi.downloadDockerfile(props.applicationId);
    triggerBlobDownload(blob, filename);
    toastStore.push({
      title: 'Dockerfile diunduh',
      variant: 'success',
    });
  } catch (err) {
    toastStore.push({
      title: 'Gagal mengunduh Dockerfile',
      description: extractApiError(err, 'Coba beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    downloadingDockerfile.value = false;
  }
}
</script>

<template>
  <section aria-labelledby="detail-runtime-heading" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2 flex-wrap">
        <h3
          id="detail-runtime-heading"
          class="text-xs font-semibold uppercase tracking-wide text-(--ink-500) inline-flex items-center gap-1.5"
        >
          <Server class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
          <span>Docker Engine Runtime (Server)</span>
        </h3>
        <UiBadge v-if="guideData" :variant="guideData.has_database ? 'info' : 'neutral'" mono>
          {{ guideData.has_database ? 'Pakai database' : 'Tanpa database' }}
        </UiBadge>
      </div>

      <UiButton
        variant="primary"
        size="sm"
        :disabled="!hasValidatedVersion || deploying"
        :loading="deploying"
        :title="
          hasValidatedVersion
            ? 'Build image Docker dan jalankan container di server'
            : 'Unggah dan validasi arsip ZIP terlebih dahulu'
        "
        @click="emit('deploy', { target: 'docker' })"
      >
        <Rocket class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Deploy / Rebuild di Server</span>
      </UiButton>
    </div>

    <div
      v-if="loadError"
      role="alert"
      class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3.5 py-2.5 flex items-center justify-between gap-3 text-xs text-(--status-error-text)"
    >
      <div class="flex items-center gap-2 min-w-0">
        <AlertCircle class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span>{{ loadError }}</span>
      </div>
      <UiButton variant="outline" size="sm" @click="fetchGuideAndRuntime">
        Muat ulang
      </UiButton>
    </div>

    <div
      v-else-if="loading && !guideData"
      class="rounded-md border border-(--border) bg-(--card) p-4 text-xs text-(--ink-500)"
    >
      Memeriksa status runtime Docker server...
    </div>

    <template v-else-if="guideData">
      <!-- Status Container Langsung di Server -->
      <div class="rounded-md border border-(--border) bg-[#fafbf5] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2 flex-wrap">
            <UiBadge :variant="runtimeBadge.variant">
              {{ runtimeBadge.label }}
            </UiBadge>
            <code class="font-mono text-xs text-(--ink-900)">
              {{ runtimeStatus?.container_name || guideData.container_name }}
            </code>
          </div>

          <button
            type="button"
            class="h-7 px-2 inline-flex items-center gap-1 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) cursor-pointer"
            :disabled="loadingRuntime"
            @click="refreshRuntime"
          >
            <RefreshCw :class="['h-3 w-3', loadingRuntime ? 'animate-spin' : '']" aria-hidden="true" />
            <span>Cek status</span>
          </button>
        </div>

        <div class="text-xs text-(--ink-700) flex flex-wrap items-center gap-2">
          <span>URL Aplikasi:</span>
          <a
            v-if="runtimeStatus?.running"
            :href="runtimeStatus.url || guideData.app_url"
            target="_blank"
            rel="noopener noreferrer"
            class="font-mono font-semibold text-(--ink-900) underline underline-offset-2 inline-flex items-center gap-1"
          >
            <span>{{ runtimeStatus.url || guideData.app_url }}</span>
            <ExternalLink class="h-3 w-3" aria-hidden="true" />
          </a>
          <code v-else class="font-mono text-(--ink-500)">
            {{ runtimeStatus?.url || guideData.app_url }}
          </code>
        </div>

        <ul class="space-y-1 text-xs text-(--ink-700) list-disc pl-4 pt-2 border-t border-(--border)/60">
          <li v-for="(req, idx) in dockerSpecs" :key="idx">
            {{ req }}
          </li>
        </ul>
      </div>

      <!-- Pratinjau & Unduh Dockerfile Otomatis -->
      <div v-if="guideData.dockerfile_preview" class="rounded-md border border-(--border) bg-(--card) p-3.5 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-(--ink-900) hover:underline underline-offset-2 cursor-pointer"
            @click="showDockerfile = !showDockerfile"
          >
            <Container class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
            <span>{{ showDockerfile ? 'Sembunyikan Dockerfile' : 'Lihat Dockerfile Otomatis' }}</span>
          </button>

          <div class="flex items-center gap-1.5">
            <button
              type="button"
              class="h-7 px-2 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) transition-colors cursor-pointer"
              @click="copyDockerfile"
            >
              <Check v-if="copiedDockerfile" class="h-3.5 w-3.5 text-(--status-success-text)" aria-hidden="true" />
              <Copy v-else class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ copiedDockerfile ? 'Tersalin' : 'Salin' }}</span>
            </button>

            <UiButton
              variant="outline"
              size="sm"
              :loading="downloadingDockerfile"
              @click="handleDownloadDockerfile"
            >
              <Download class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Unduh Dockerfile</span>
            </UiButton>
          </div>
        </div>

        <pre
          v-if="showDockerfile"
          class="rounded-md border border-(--ink-900) bg-(--terminal-bg) text-(--terminal-text) p-3.5 max-h-56 overflow-auto font-mono text-[11px] leading-5"
        >{{ guideData.dockerfile_preview }}</pre>
      </div>
    </template>
  </section>
</template>
