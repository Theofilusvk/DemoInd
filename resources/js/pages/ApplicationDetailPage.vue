<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  AlertCircle,
  AlertTriangle,
  ArrowLeft,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Copy,
  ExternalLink,
  Play,
  RefreshCw,
  Square,
  Terminal,
  Trash2,
  Upload,
  XCircle,
} from 'lucide-vue-next';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import { UiBadge, UiButton, UiCard } from '@/components/ui';
import ActionConfirmDialog from '@/components/deployments/ActionConfirmDialog.vue';
import DeployGuidePanel from '@/components/deployments/DeployGuidePanel.vue';
import DeploymentStatusBadge from '@/components/deployments/DeploymentStatusBadge.vue';
import EnvironmentVarsPanel from '@/components/deployments/EnvironmentVarsPanel.vue';
import UploadVersionDrawer from '@/components/deployments/UploadVersionDrawer.vue';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { useDeploymentsStore } from '@/stores/deployments';
import { useToastStore } from '@/stores/toast';
import { useWizardStore } from '@/stores/wizard';
import { canStopDeployment, formatWibTimestamp } from '@/utils/deploymentHelpers';
import { formatLaravelViews, formatValidationSummary } from '@/utils/submissionHelpers';

const route = useRoute();
const router = useRouter();
const deploymentsStore = useDeploymentsStore();
const wizardStore = useWizardStore();
const toastStore = useToastStore();

const appId = computed(() => Number(route.params.id));

const application = ref(null);
const versions = ref([]);
const deploymentHistory = ref([]);
const latestLogs = ref([]);
const selectedLogDate = ref('all');
const loading = ref(true);
const loadError = ref('');
const refreshKey = ref(0);

const uploadOpen = ref(false);
const copiedLogs = ref(false);
const expandedVersionId = ref(null);
const validationCache = ref({});
const loadingValidationId = ref(null);
const confirmState = ref({
  open: false,
  action: null,
});

const busy = computed(() =>
  Boolean(application.value && deploymentsStore.actionLoadingId === application.value.id),
);
const activeArchive = computed(() => versions.value[0] || application.value?.current_version || null);
const hasValidatedVersion = computed(() =>
  versions.value.some((ver) => ver.status === 'validated'),
);
const stoppable = computed(() =>
  application.value ? canStopDeployment(application.value.status) : false,
);

const confirmMeta = computed(() => {
  const { action } = confirmState.value;
  const appName = application.value?.name || 'aplikasi ini';
  if (action === 'delete') {
    return {
      title: `Hapus aplikasi ${appName}?`,
      description: `Aplikasi ${appName} beserta arsip, database terisolasi, dan environment variables terkait akan dihapus permanen.`,
      confirmLabel: 'Ya, hapus aplikasi',
      confirmVariant: 'danger',
    };
  }
  return {
    title: `Hentikan ${appName}?`,
    description: `Layanan ${appName} akan ditandai berhenti sampai Anda menjalankan deploy ulang.`,
    confirmLabel: 'Ya, hentikan layanan',
    confirmVariant: 'danger',
  };
});

async function fetchAll() {
  if (!appId.value) return;
  loading.value = true;
  loadError.value = '';
  try {
    const [appData, versionList, deployHistory] = await Promise.all([
      applicationApi.get(appId.value),
      applicationApi.listVersions(appId.value),
      applicationApi.listDeployments(appId.value),
    ]);
    application.value = appData;
    versions.value = versionList;
    deploymentHistory.value = deployHistory.items ?? [];
    latestLogs.value = deployHistory.latest_logs ?? [];
  } catch (err) {
    loadError.value = extractApiError(err, 'Gagal memuat halaman detail aplikasi.');
  } finally {
    loading.value = false;
  }
}

onMounted(fetchAll);
watch(appId, () => {
  expandedVersionId.value = null;
  validationCache.value = {};
  fetchAll();
});

function handleContinueDraft() {
  if (!application.value) return;
  wizardStore.loadDraftApplication(application.value);
  router.push({ path: '/app', query: { tab: 'submission' } });
}

async function handleDeploy() {
  if (!application.value) return;
  const res = await deploymentsStore.deployApplication(application.value.id, { target: 'docker' });
  if (res.ok) {
    await fetchAll();
    refreshKey.value += 1;
    toastStore.push({
      title: `${application.value.name} aktif di Docker Server`,
      description: 'Container Docker berhasil dibangun & dijalankan di server DemoInd.',
      variant: 'success',
    });
  } else {
    await fetchAll();
    refreshKey.value += 1;
    toastStore.push({
      title: 'Gagal menjalankan deployment Docker',
      description: res.message || 'Pastikan Docker Engine server aktif dan arsip ZIP valid.',
      variant: 'error',
    });
  }
}

async function handleUploadVersion({ id, file, note, onProgress }) {
  const res = await deploymentsStore.uploadNewVersion(
    id,
    { file, version: 'latest', notes: note },
    (evt) => {
      if (evt.total && onProgress) {
        onProgress(Math.round((evt.loaded * 100) / evt.total));
      }
    },
  );
  if (res.ok) {
    uploadOpen.value = false;
    validationCache.value = {};
    await fetchAll();
    refreshKey.value += 1;
    const passed = Boolean(res.validation?.passed);
    const summaryText = res.validation?.summary
      ? formatValidationSummary(res.validation.summary)
      : '';
    toastStore.push({
      title: passed
        ? 'Arsip terbaru tervalidasi dan menggantikan file lama'
        : 'Arsip diunggah, validasi gagal',
      description: summaryText,
      variant: passed ? 'success' : 'warning',
    });
  } else {
    toastStore.push({
      title: 'Gagal mengunggah ulang arsip',
      description: res.message || 'Periksa kembali arsip .zip Anda.',
      variant: 'error',
    });
  }
}

async function toggleValidation(versionId) {
  if (expandedVersionId.value === versionId) {
    expandedVersionId.value = null;
    return;
  }
  expandedVersionId.value = versionId;
  if (validationCache.value[versionId]) return;

  loadingValidationId.value = versionId;
  try {
    const result = await applicationApi.getValidations(versionId);
    validationCache.value = { ...validationCache.value, [versionId]: result };
  } catch (err) {
    toastStore.push({
      title: 'Gagal memuat hasil validasi',
      description: extractApiError(err, 'Coba ulangi beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    loadingValidationId.value = null;
  }
}

async function handleRevalidate(versionId) {
  loadingValidationId.value = versionId;
  expandedVersionId.value = versionId;
  try {
    const result = await applicationApi.runValidation(versionId);
    validationCache.value = { ...validationCache.value, [versionId]: result };
    await fetchAll();
    toastStore.push({
      title: result.passed ? 'Validasi ulang lulus' : 'Validasi ulang gagal',
      description: formatValidationSummary(result.summary),
      variant: result.passed ? 'success' : 'warning',
    });
  } catch (err) {
    toastStore.push({
      title: 'Gagal memvalidasi ulang arsip',
      description: extractApiError(err, 'Coba beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    loadingValidationId.value = null;
  }
}

function requestConfirm(action) {
  confirmState.value = { open: true, action };
}

function closeConfirm() {
  confirmState.value = { open: false, action: null };
}

async function handleConfirmAction() {
  if (!application.value) return;
  const { action } = confirmState.value;

  if (action === 'delete') {
    const res = await deploymentsStore.deleteApplication(application.value.id);
    closeConfirm();
    if (res.ok) {
      toastStore.push({
        title: `Aplikasi ${application.value.name} dihapus`,
        variant: 'info',
      });
      router.push('/app');
    } else {
      toastStore.push({
        title: 'Gagal menghapus aplikasi',
        description: res.message || 'Coba beberapa saat lagi.',
        variant: 'error',
      });
    }
    return;
  }

  if (action === 'stop') {
    const res = await deploymentsStore.stopDeployment(application.value.id);
    closeConfirm();
    if (res.ok) {
      await fetchAll();
      refreshKey.value += 1;
      toastStore.push({
        title: `${application.value.name} dihentikan`,
        description: 'Status layanan diperbarui menjadi stopped.',
        variant: 'info',
      });
    } else {
      toastStore.push({
        title: 'Gagal menghentikan aplikasi',
        description: res.message || 'Coba beberapa saat lagi.',
        variant: 'error',
      });
    }
  }
}

function formatVersionTime(raw) {
  return raw ? formatWibTimestamp(new Date(raw)) : '—';
}

function isFailedItem(status) {
  return status === 'failed' || status === 'error';
}

function isNumericLimitRule(item) {
  return item?.rule_type === 'max_image_size_kb' || item?.rule_type === 'max_size_mb';
}

function formatLogDateLabel(isoDate) {
  if (!isoDate) return 'Tanpa tanggal';
  const [y, m, d] = String(isoDate).split('-').map(Number);
  if (!y || !m || !d) return isoDate;
  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(new Date(y, m - 1, d));
}

function formatRunTime(raw) {
  if (!raw) return '—';
  const dt = new Date(raw);
  if (Number.isNaN(dt.getTime())) return '—';
  return `${new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Asia/Jakarta',
  }).format(dt)} WIB`;
}

const availableLogDates = computed(() => {
  const seen = [];
  for (const item of deploymentHistory.value) {
    const d = item.date || (item.started_at || item.created_at || '').slice(0, 10);
    if (d && !seen.includes(d)) seen.push(d);
  }
  return seen;
});

const groupedDeployLogs = computed(() => {
  const groups = new Map();
  for (const item of deploymentHistory.value) {
    const date = item.date || (item.started_at || item.created_at || '').slice(0, 10) || 'lainnya';
    if (selectedLogDate.value !== 'all' && date !== selectedLogDate.value) continue;

    const logs = Array.isArray(item.logs) ? item.logs : [];
    if (!groups.has(date)) {
      groups.set(date, {
        date,
        label: formatLogDateLabel(date),
        runs: [],
      });
    }
    groups.get(date).runs.push({
      id: item.id,
      timeLabel: formatRunTime(item.started_at || item.created_at),
      status: item.status,
      logs,
    });
  }
  return Array.from(groups.values());
});

const totalVisibleLogLines = computed(() => {
  if (groupedDeployLogs.value.length > 0) {
    return groupedDeployLogs.value.reduce(
      (sum, g) => sum + g.runs.reduce((rs, r) => rs + r.logs.length, 0),
      0,
    );
  }
  return latestLogs.value.length;
});

function lineClass(line) {
  const text = String(line ?? '');
  if (text.includes('ERROR:') || text.includes('Gagal')) return 'text-[#ffb4ab]';
  if (text.includes('Peringatan:') || text.includes('Catatan:') || text.includes('dihentikan')) return 'text-(--yellow-300)';
  if (text.includes('200 OK') || text.includes('berhasil') || text.includes('aktif:') || text.includes('selesai')) return 'text-(--green-300)';
  return 'text-(--terminal-text)';
}

async function copyLogs() {
  let payload = '';
  if (groupedDeployLogs.value.length > 0) {
    payload = groupedDeployLogs.value
      .map((g) => {
        const runText = g.runs
          .map((r) => `--- ${r.timeLabel} (${r.status}) ---\n${r.logs.join('\n')}`)
          .join('\n');
        return `=== ${g.label} ===\n${runText}`;
      })
      .join('\n\n');
  } else {
    payload = latestLogs.value.join('\n');
  }
  if (!payload) return;
  try {
    await navigator.clipboard?.writeText(payload);
    copiedLogs.value = true;
    setTimeout(() => {
      copiedLogs.value = false;
    }, 1800);
  } catch {
    copiedLogs.value = false;
  }
}
</script>

<template>
  <DashboardLayout :show-tabs="false">
    <div class="space-y-6">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <RouterLink
          to="/app"
          class="inline-flex items-center gap-1.5 text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:underline underline-offset-4"
        >
          <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Kembali ke Daftar Deployment</span>
        </RouterLink>
      </div>

      <div
        v-if="loadError"
        role="alert"
        class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="flex items-start gap-2.5 text-sm text-(--status-error-text)">
          <AlertCircle class="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" />
          <span>{{ loadError }}</span>
        </div>
        <UiButton variant="outline" size="sm" @click="fetchAll">
          <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Muat ulang</span>
        </UiButton>
      </div>

      <div v-else-if="loading && !application" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="h-72 rounded-md border border-(--border) bg-(--card) animate-pulse" />
        <div class="h-72 rounded-md border border-(--border) bg-(--card) animate-pulse" />
      </div>

      <template v-else-if="application">
        <!-- Header detail aplikasi -->
        <div class="rounded-md border border-(--border) bg-(--card) p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div class="space-y-1.5 min-w-0">
            <div class="flex flex-wrap items-center gap-2.5">
              <h1 class="text-xl font-semibold tracking-tight text-(--ink-900) truncate">
                {{ application.name }}
              </h1>
              <DeploymentStatusBadge :status="application.status" />
              <UiBadge variant="neutral" mono>
                {{ application.stack }}
              </UiBadge>
              <UiBadge
                v-if="application.stack_slug === 'laravel'"
                variant="info"
                mono
              >
                View: {{ formatLaravelViews(application.laravel_views) }}
              </UiBadge>
            </div>
            <p class="text-sm text-(--ink-700)">
              {{ application.description || 'Belum ada deskripsi aplikasi.' }}
            </p>
            <div class="flex flex-wrap items-center gap-3 text-xs text-(--ink-500) font-mono pt-1">
              <a
                v-if="application.status === 'success'"
                :href="application.url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 text-(--ink-900) underline underline-offset-2"
              >
                <span>{{ application.url.replace(/^https?:\/\//, '') }}</span>
                <ExternalLink class="h-3 w-3" aria-hidden="true" />
              </a>
              <span v-else>{{ application.url.replace(/^https?:\/\//, '') }}</span>
              <span>·</span>
              <span>Arsip: {{ activeArchive?.original_name || 'Belum ada' }}</span>
              <span>·</span>
              <span>Update: {{ application.last_deployed_at }}</span>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <UiButton
              v-if="application.status === 'draft'"
              variant="secondary"
              size="sm"
              @click="handleContinueDraft"
            >
              <Play class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Lanjutkan Draft</span>
            </UiButton>

            <UiButton
              variant="primary"
              size="sm"
              :disabled="busy"
              @click="uploadOpen = true"
            >
              <Upload class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Upload ulang arsip</span>
            </UiButton>

            <UiButton
              variant="danger"
              size="sm"
              :disabled="!stoppable || busy"
              @click="requestConfirm('stop')"
            >
              <Square class="h-3 w-3" aria-hidden="true" />
              <span>Hentikan</span>
            </UiButton>

            <UiButton
              variant="danger"
              size="sm"
              :disabled="busy"
              @click="requestConfirm('delete')"
            >
              <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Hapus</span>
            </UiButton>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[1.05fr_0.95fr] gap-6 items-start">
          <!-- Kolom kiri: Env & Arsip Aktif -->
          <div class="space-y-6">
            <UiCard padding="lg">
              <EnvironmentVarsPanel
                :application-id="application.id"
                @changed="refreshKey += 1"
              />
            </UiCard>

            <UiCard padding="lg" class="space-y-4">
              <div class="flex items-center justify-between gap-2">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
                  Arsip Aktif &amp; Validasi Struktur
                </h2>
                <UiBadge variant="neutral" mono>
                  Single-Archive (Timpa Langsung)
                </UiBadge>
              </div>

              <div
                v-if="!activeArchive"
                class="rounded-md border border-dashed border-(--border) bg-(--card) p-4 text-center text-xs text-(--ink-500)"
              >
                Belum ada arsip ZIP yang diunggah untuk aplikasi ini.
              </div>

              <div v-else class="border border-(--border) rounded-md bg-(--card) p-3.5 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                  <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="font-mono text-sm font-semibold text-(--ink-900) truncate">
                        {{ activeArchive.original_name }}
                      </span>
                      <UiBadge variant="info" mono>
                        aktif
                      </UiBadge>
                      <DeploymentStatusBadge :status="activeArchive.status" />
                    </div>
                    <p class="font-mono text-xs text-(--ink-700)">
                      {{ activeArchive.size_kb }} KB · Diperbarui {{ formatVersionTime(activeArchive.created_at) }}
                    </p>
                    <p v-if="activeArchive.notes" class="text-xs text-(--ink-700)">
                      {{ activeArchive.notes }}
                    </p>
                  </div>

                  <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                    <UiButton
                      variant="subtle"
                      size="sm"
                      @click="toggleValidation(activeArchive.id)"
                    >
                      <component
                        :is="expandedVersionId === activeArchive.id ? ChevronUp : ChevronDown"
                        class="h-3.5 w-3.5"
                        aria-hidden="true"
                      />
                      <span>{{ expandedVersionId === activeArchive.id ? 'Tutup detail' : 'Lihat validasi' }}</span>
                    </UiButton>

                    <UiButton
                      variant="outline"
                      size="sm"
                      :loading="loadingValidationId === activeArchive.id"
                      @click="handleRevalidate(activeArchive.id)"
                    >
                      <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Validasi ulang</span>
                    </UiButton>
                  </div>
                </div>

                <div
                  v-if="expandedVersionId === activeArchive.id"
                  class="rounded-md border border-(--border) bg-[#fafbf5] overflow-hidden"
                >
                  <div
                    v-if="loadingValidationId === activeArchive.id && !validationCache[activeArchive.id]"
                    class="p-3 text-xs text-(--ink-500)"
                  >
                    Memuat checklist hasil validasi...
                  </div>

                  <template v-else-if="validationCache[activeArchive.id]">
                    <div class="px-3 py-2 border-b border-(--border) flex items-center justify-between gap-2 text-xs">
                      <span class="font-semibold text-(--ink-900)">
                        {{ validationCache[activeArchive.id].passed ? 'Lolos validasi' : 'Ada aturan gagal' }}
                      </span>
                      <span class="font-mono text-(--ink-700) tabular-nums">
                        {{ formatValidationSummary(validationCache[activeArchive.id].summary) }}
                      </span>
                    </div>

                    <ul class="divide-y divide-(--border) bg-(--card)">
                      <li
                        v-for="ruleRes in validationCache[activeArchive.id].items"
                        :key="ruleRes.id"
                        class="px-3 py-2 flex items-start justify-between gap-2 text-xs"
                      >
                        <div class="flex items-start gap-2 min-w-0">
                          <CheckCircle2
                            v-if="ruleRes.status === 'passed'"
                            class="h-3.5 w-3.5 text-(--status-success-text) shrink-0 mt-0.5"
                            aria-hidden="true"
                          />
                          <XCircle
                            v-else-if="isFailedItem(ruleRes.status)"
                            class="h-3.5 w-3.5 text-(--status-error-text) shrink-0 mt-0.5"
                            aria-hidden="true"
                          />
                          <AlertTriangle
                            v-else
                            class="h-3.5 w-3.5 text-(--status-warning-text) shrink-0 mt-0.5"
                            aria-hidden="true"
                          />
                          <div class="min-w-0">
                            <p v-if="isNumericLimitRule(ruleRes)" class="font-medium text-(--ink-900)">
                              {{ ruleRes.message }}
                            </p>
                            <template v-else>
                              <p class="font-mono font-semibold text-(--ink-900) wrap-break-word">
                                {{ ruleRes.target }}
                              </p>
                              <p class="text-(--ink-700)">{{ ruleRes.message }}</p>
                            </template>
                          </div>
                        </div>

                        <UiBadge
                          :variant="
                            ruleRes.status === 'passed'
                              ? 'success'
                              : isFailedItem(ruleRes.status)
                                ? 'error'
                                : 'warning'
                          "
                          class="shrink-0"
                        >
                          {{
                            ruleRes.status === 'passed'
                              ? 'Lulus'
                              : isFailedItem(ruleRes.status)
                                ? 'Gagal'
                                : 'Peringatan'
                          }}
                        </UiBadge>
                      </li>
                    </ul>
                  </template>
                </div>
              </div>
            </UiCard>
          </div>

          <!-- Kolom kanan: Panduan Deploy & Log -->
          <div class="space-y-6">
            <UiCard padding="lg">
              <DeployGuidePanel
                :application-id="application.id"
                :has-validated-version="hasValidatedVersion"
                :refresh-key="refreshKey"
                :deploying="busy"
                @deploy="handleDeploy"
              />
            </UiCard>

            <UiCard padding="lg" class="space-y-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-(--ink-500) inline-flex items-center gap-1.5">
                  <Terminal class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
                  <span>Log Deployment</span>
                </h2>

                <div class="flex items-center gap-2">
                  <select
                    v-if="availableLogDates.length > 0"
                    v-model="selectedLogDate"
                    aria-label="Filter tanggal log deployment"
                    class="h-7 rounded-md border border-(--border) bg-(--card) px-2 text-xs text-(--ink-900) focus:border-(--ink-900) focus:outline-none cursor-pointer"
                  >
                    <option value="all">Semua tanggal ({{ availableLogDates.length }})</option>
                    <option v-for="d in availableLogDates" :key="d" :value="d">
                      {{ formatLogDateLabel(d) }}
                    </option>
                  </select>

                  <button
                    type="button"
                    :disabled="totalVisibleLogLines === 0"
                    class="h-7 px-2 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) transition-colors cursor-pointer disabled:opacity-45"
                    @click="copyLogs"
                  >
                    <Check v-if="copiedLogs" class="h-3.5 w-3.5 text-(--status-success-text)" aria-hidden="true" />
                    <Copy v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ copiedLogs ? 'Tersalin' : 'Salin log' }}</span>
                  </button>
                </div>
              </div>

              <div class="rounded-md border border-(--ink-900) bg-(--terminal-bg) overflow-hidden">
                <div class="flex items-center justify-between px-3.5 py-2 border-b border-white/10 text-[11px] font-mono text-(--terminal-muted)">
                  <span>{{ application.name }} · {{ activeArchive?.original_name || '—' }}</span>
                  <span class="tabular-nums">{{ totalVisibleLogLines }} baris</span>
                </div>

                <div
                  v-if="totalVisibleLogLines === 0 && groupedDeployLogs.length === 0"
                  class="p-4 text-center font-mono text-xs text-(--terminal-muted)"
                >
                  Belum ada log deployment. Klik Generate &amp; Deploy setelah mengunggah arsip valid.
                </div>

                <div
                  v-else-if="groupedDeployLogs.length > 0"
                  role="log"
                  aria-label="Log proses deployment per tanggal"
                  class="max-h-80 overflow-y-auto divide-y divide-white/10 font-mono text-xs"
                >
                  <div v-for="group in groupedDeployLogs" :key="group.date" class="p-3.5 space-y-3">
                    <div class="flex items-center justify-between text-[11px] text-(--yellow-300)">
                      <span class="font-semibold">{{ group.label }}</span>
                      <span class="text-(--terminal-muted) tabular-nums">{{ group.runs.length }} deploy</span>
                    </div>

                    <div v-for="run in group.runs" :key="run.id" class="space-y-1">
                      <div class="flex items-center gap-2 text-[11px] text-(--terminal-muted) pb-0.5">
                        <span>{{ run.timeLabel }}</span>
                        <span>·</span>
                        <span :class="run.status === 'success' ? 'text-(--green-300)' : run.status === 'failed' ? 'text-[#ffb4ab]' : 'text-(--yellow-300)'">
                          {{ run.status }}
                        </span>
                      </div>

                      <p
                        v-for="(line, index) in run.logs"
                        :key="index"
                        :class="['wrap-break-word leading-6', lineClass(line)]"
                      >
                        <span class="select-none text-(--terminal-muted) mr-2 tabular-nums">
                          {{ String(index + 1).padStart(2, '0') }}
                        </span>
                        <span>{{ line }}</span>
                      </p>
                    </div>
                  </div>
                </div>

                <div
                  v-else
                  role="log"
                  aria-label="Log proses deployment"
                  class="p-3.5 max-h-72 overflow-y-auto font-mono text-xs leading-6 space-y-1"
                >
                  <p
                    v-for="(line, index) in latestLogs"
                    :key="index"
                    :class="['wrap-break-word', lineClass(line)]"
                  >
                    <span class="select-none text-(--terminal-muted) mr-2 tabular-nums">
                      {{ String(index + 1).padStart(2, '0') }}
                    </span>
                    <span>{{ line }}</span>
                  </p>
                </div>
              </div>
            </UiCard>
          </div>
        </div>
      </template>

      <UploadVersionDrawer
        :open="uploadOpen"
        :deployment="application"
        :submitting="busy"
        @close="uploadOpen = false"
        @submit="handleUploadVersion"
      />

      <ActionConfirmDialog
        :open="confirmState.open"
        :title="confirmMeta.title"
        :description="confirmMeta.description"
        :confirm-label="confirmMeta.confirmLabel"
        :confirm-variant="confirmMeta.confirmVariant"
        :loading="busy"
        @confirm="handleConfirmAction"
        @cancel="closeConfirm"
      />
    </div>
  </DashboardLayout>
</template>
