<script setup>
import { computed, ref, watch } from 'vue';
import {
  AlertCircle,
  Check,
  Container,
  Copy,
  Download,
  FileCode2,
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

const activeTarget = ref('vps');
const guideData = ref(null);
const loading = ref(false);
const loadError = ref('');
const copiedScript = ref(false);
const copiedDockerfile = ref(false);
const copiedStepIndex = ref(-1);
const downloadingScript = ref(false);
const downloadingGuide = ref(false);
const downloadingDockerfile = ref(false);
const showDockerfile = ref(false);

const activeGuide = computed(() => guideData.value?.guides?.[activeTarget.value] ?? null);

async function fetchGuide() {
  if (!props.applicationId) return;
  loading.value = true;
  loadError.value = '';
  try {
    guideData.value = await applicationApi.getDeployGuide(props.applicationId, {
      target: activeTarget.value,
    });
  } catch (err) {
    loadError.value = extractApiError(err, 'Gagal memuat panduan & skrip deploy.');
  } finally {
    loading.value = false;
  }
}

watch(
  () => [props.applicationId, props.refreshKey, activeTarget.value],
  () => {
    fetchGuide();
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

async function copyScript() {
  const content = guideData.value?.script_preview;
  if (!content) return;
  try {
    await navigator.clipboard?.writeText(content);
    copiedScript.value = true;
    setTimeout(() => {
      copiedScript.value = false;
    }, 1800);
  } catch {
    copiedScript.value = false;
  }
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
      description: 'Gunakan docker build & docker run sesuai komentar batas resource pada berkas.',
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

async function copyStepCommand(command, index) {
  if (!command) return;
  try {
    await navigator.clipboard?.writeText(command);
    copiedStepIndex.value = index;
    setTimeout(() => {
      copiedStepIndex.value = -1;
    }, 1500);
  } catch {
    copiedStepIndex.value = -1;
  }
}

async function handleDownloadScript() {
  downloadingScript.value = true;
  try {
    const { blob, filename } = await applicationApi.downloadDeployScript(props.applicationId, {
      target: activeTarget.value,
    });
    triggerBlobDownload(blob, filename);
    toastStore.push({
      title: `Skrip ${filename} diunduh`,
      description: 'Skrip berisi seluruh nilai environment variable aplikasi Anda.',
      variant: 'success',
    });
  } catch (err) {
    toastStore.push({
      title: 'Gagal mengunduh skrip deploy',
      description: extractApiError(err, 'Coba beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    downloadingScript.value = false;
  }
}

async function handleDownloadGuide() {
  downloadingGuide.value = true;
  try {
    const { blob, filename } = await applicationApi.downloadDeployGuide(props.applicationId, {
      target: activeTarget.value,
    });
    triggerBlobDownload(blob, filename);
    toastStore.push({
      title: `Panduan ${filename} diunduh`,
      variant: 'success',
    });
  } catch (err) {
    toastStore.push({
      title: 'Gagal mengunduh panduan deploy',
      description: extractApiError(err, 'Coba beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    downloadingGuide.value = false;
  }
}
</script>

<template>
  <section aria-labelledby="detail-guide-heading" class="space-y-4 border-t border-(--border) pt-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2 flex-wrap">
        <h3
          id="detail-guide-heading"
          class="text-xs font-semibold uppercase tracking-wide text-(--ink-500) inline-flex items-center gap-1.5"
        >
          <Server class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
          <span>Panduan &amp; Skrip Deploy</span>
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
            ? 'Jalankan deploy dan simpan skrip & log ke riwayat'
            : 'Unggah dan validasi arsip ZIP terlebih dahulu'
        "
        @click="emit('deploy', { target: activeTarget })"
      >
        <Rocket class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Generate &amp; Deploy</span>
      </UiButton>
    </div>

    <!-- Pemilih target deploy -->
    <div role="tablist" aria-label="Target server deploy" class="inline-flex rounded-md border border-(--border) bg-(--bg) p-1 gap-1">
      <button
        type="button"
        role="tab"
        :aria-selected="activeTarget === 'vps' ? 'true' : 'false'"
        :class="[
          'h-7 px-3 rounded-sm text-xs font-medium transition-colors cursor-pointer',
          activeTarget === 'vps'
            ? 'bg-(--ink-900) text-white'
            : 'text-(--ink-700) hover:text-(--ink-900)',
        ]"
        @click="activeTarget = 'vps'"
      >
        VPS (Ubuntu / Nginx)
      </button>
      <button
        type="button"
        role="tab"
        :aria-selected="activeTarget === 'shared_hosting' ? 'true' : 'false'"
        :class="[
          'h-7 px-3 rounded-sm text-xs font-medium transition-colors cursor-pointer',
          activeTarget === 'shared_hosting'
            ? 'bg-(--ink-900) text-white'
            : 'text-(--ink-700) hover:text-(--ink-900)',
        ]"
        @click="activeTarget = 'shared_hosting'"
      >
        Shared Hosting (cPanel)
      </button>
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
      <UiButton variant="outline" size="sm" @click="fetchGuide">
        Muat ulang
      </UiButton>
    </div>

    <div
      v-else-if="loading && !guideData"
      class="rounded-md border border-(--border) bg-(--card) p-4 text-xs text-(--ink-500)"
    >
      Menyusun skrip dan panduan deploy...
    </div>

    <template v-else-if="guideData">
      <!-- Pratinjau skrip deploy.sh -->
      <div class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="text-xs font-semibold text-(--ink-900) inline-flex items-center gap-1.5">
            <FileCode2 class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
            <span class="font-mono">{{ guideData.script_filename }}</span>
          </p>

          <div class="flex items-center gap-1.5">
            <button
              type="button"
              class="h-7 px-2 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) transition-colors cursor-pointer"
              @click="copyScript"
            >
              <Check v-if="copiedScript" class="h-3.5 w-3.5 text-(--status-success-text)" aria-hidden="true" />
              <Copy v-else class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ copiedScript ? 'Tersalin' : 'Salin skrip' }}</span>
            </button>

            <UiButton
              variant="outline"
              size="sm"
              :loading="downloadingScript"
              @click="handleDownloadScript"
            >
              <Download class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Unduh .sh</span>
            </UiButton>
          </div>
        </div>

        <pre class="rounded-md border border-(--ink-900) bg-(--terminal-bg) text-(--terminal-text) p-3.5 max-h-60 overflow-auto font-mono text-[11px] leading-5">{{ guideData.script_preview }}</pre>

        <p class="text-[11px] text-(--ink-500)">
          Pratinjau menyamarkan variabel <em>secret</em> menjadi <code class="font-mono">********</code>. Nilai asli terisi otomatis pada berkas hasil <strong>Unduh .sh</strong>.
        </p>
      </div>

      <!-- Pratinjau & Unduh Dockerfile container -->
      <div v-if="guideData.dockerfile_preview" class="rounded-md border border-(--border) bg-(--card) p-3.5 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-(--ink-900) hover:underline underline-offset-2 cursor-pointer"
            @click="showDockerfile = !showDockerfile"
          >
            <Container class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
            <span>{{ showDockerfile ? 'Sembunyikan Dockerfile' : 'Lihat Dockerfile (Container)' }}</span>
          </button>

          <div class="flex items-center gap-1.5">
            <button
              type="button"
              class="h-7 px-2 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) transition-colors cursor-pointer"
              @click="copyDockerfile"
            >
              <Check v-if="copiedDockerfile" class="h-3.5 w-3.5 text-(--status-success-text)" aria-hidden="true" />
              <Copy v-else class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ copiedDockerfile ? 'Tersalin' : 'Salin Dockerfile' }}</span>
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

      <!-- Panduan langkah demi langkah -->
      <div v-if="activeGuide" class="rounded-md border border-(--border) bg-[#fafbf5] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h4 class="text-xs font-semibold text-(--ink-900)">
            {{ activeGuide.title }}
          </h4>
          <UiButton
            variant="subtle"
            size="sm"
            :loading="downloadingGuide"
            @click="handleDownloadGuide"
          >
            <Download class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Unduh panduan .md</span>
          </UiButton>
        </div>

        <ul class="space-y-1 text-xs text-(--ink-700) list-disc pl-4">
          <li v-for="(req, idx) in activeGuide.prerequisites" :key="idx">
            {{ req }}
          </li>
        </ul>

        <ol class="divide-y divide-(--border) border border-(--border) rounded-md bg-(--card)">
          <li
            v-for="(step, idx) in activeGuide.steps"
            :key="idx"
            class="p-3 space-y-1.5"
          >
            <div class="flex items-center justify-between gap-2">
              <p class="text-xs font-semibold text-(--ink-900)">
                {{ idx + 1 }}. {{ step.title }}
              </p>
              <button
                type="button"
                aria-label="Salin perintah langkah"
                class="h-6 px-2 inline-flex items-center gap-1 rounded-sm border border-(--border) bg-(--bg) text-[11px] font-medium text-(--ink-700) hover:text-(--ink-900) cursor-pointer"
                @click="copyStepCommand(step.command, idx)"
              >
                <Check v-if="copiedStepIndex === idx" class="h-3 w-3 text-(--status-success-text)" aria-hidden="true" />
                <Copy v-else class="h-3 w-3" aria-hidden="true" />
                <span>{{ copiedStepIndex === idx ? 'Tersalin' : 'Salin' }}</span>
              </button>
            </div>
            <pre class="rounded-sm bg-(--bg) border border-(--border) px-2.5 py-1.5 font-mono text-[11px] text-(--ink-900) overflow-x-auto">{{ step.command }}</pre>
            <p class="text-xs text-(--ink-500) leading-relaxed">
              {{ step.note }}
            </p>
          </li>
        </ol>
      </div>
    </template>
  </section>
</template>
