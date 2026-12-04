<script setup>
import { computed, ref, watch } from 'vue';
import {
  AlertTriangle,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Copy,
  ExternalLink,
  Pencil,
  RefreshCw,
  RotateCcw,
  Square,
  Terminal,
  Trash2,
  Upload,
  XCircle,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiDrawer } from '@/components/ui';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { useToastStore } from '@/stores/toast';
import {
  canStopDeployment,
  formatWibTimestamp,
} from '@/utils/deploymentHelpers';
import { formatValidationSummary } from '@/utils/submissionHelpers';
import DeployGuidePanel from './DeployGuidePanel.vue';
import DeploymentStatusBadge from './DeploymentStatusBadge.vue';
import EnvironmentVarsPanel from './EnvironmentVarsPanel.vue';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  deployment: {
    type: Object,
    default: null,
  },
  busy: {
    type: Boolean,
    default: false,
  },
  versionsRefreshKey: {
    type: Number,
    default: 0,
  },
});

const emit = defineEmits([
  'close',
  'upload',
  'deploy',
  'rollback',
  'stop',
  'edit',
  'delete',
  'versions-changed',
]);

const toastStore = useToastStore();

const copied = ref(false);
const versions = ref([]);
const latestLogs = ref([]);
const versionsLoading = ref(false);
const versionsError = ref('');
const expandedVersionId = ref(null);
const validationCache = ref({});
const loadingValidationId = ref(null);
const localGuideRefreshKey = ref(0);

const hasValidatedVersion = computed(() =>
  versions.value.some((ver) => ver.status === 'validated'),
);

const rollbackTarget = computed(() =>
  versions.value.find((ver) => ver.status === 'validated' && !ver.is_current) || null,
);

const stoppable = computed(() =>
  props.deployment ? canStopDeployment(props.deployment.status) : false,
);

const combinedRefreshKey = computed(
  () => props.versionsRefreshKey + localGuideRefreshKey.value,
);

async function fetchDetails() {
  if (!props.open || !props.deployment?.id) return;
  versionsLoading.value = true;
  versionsError.value = '';
  try {
    const [versionList, deployHistory] = await Promise.all([
      applicationApi.listVersions(props.deployment.id),
      applicationApi.listDeployments(props.deployment.id),
    ]);
    versions.value = versionList;
    latestLogs.value = deployHistory.latest_logs ?? [];
  } catch (err) {
    versionsError.value = extractApiError(err, 'Gagal memuat riwayat versi dan log deployment.');
  } finally {
    versionsLoading.value = false;
  }
}

watch(
  () => [props.open, props.deployment?.id, props.versionsRefreshKey],
  ([isOpen, appId]) => {
    if (!isOpen || !appId) {
      expandedVersionId.value = null;
      latestLogs.value = [];
      return;
    }
    fetchDetails();
  },
  { immediate: true },
);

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
    await fetchDetails();
    emit('versions-changed');
    toastStore.push({
      title: result.passed ? 'Validasi ulang lulus' : 'Validasi ulang gagal',
      description: formatValidationSummary(result.summary),
      variant: result.passed ? 'success' : 'warning',
    });
  } catch (err) {
    toastStore.push({
      title: 'Gagal memvalidasi ulang versi',
      description: extractApiError(err, 'Coba beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    loadingValidationId.value = null;
  }
}

function formatVersionTime(raw) {
  return raw ? formatWibTimestamp(new Date(raw)) : '—';
}

function isFailedItem(status) {
  return status === 'failed' || status === 'error';
}

function lineClass(line) {
  const text = String(line ?? '');
  if (text.includes('ERROR:') || text.includes('Gagal')) {
    return 'text-[#ffb4ab]';
  }
  if (text.includes('Saran:') || text.includes('Catatan:') || text.includes('dihentikan')) {
    return 'text-(--yellow-300)';
  }
  if (text.includes('200 OK') || text.includes('selesai dan aktif') || text.includes('Mengaktifkan versi')) {
    return 'text-(--green-300)';
  }
  return 'text-(--terminal-text)';
}

async function copyLogs() {
  if (!latestLogs.value.length) return;
  const content = latestLogs.value.join('\n');
  try {
    await navigator.clipboard?.writeText(content);
    copied.value = true;
    setTimeout(() => {
      copied.value = false;
    }, 1800);
  } catch {
    copied.value = false;
  }
}
</script>

<template>
  <UiDrawer
    :open="open && Boolean(deployment)"
    :title="deployment?.name || ''"
    :subtitle="deployment?.url || ''"
    @close="emit('close')"
  >
    <div v-if="deployment" class="space-y-6">
      <!-- Ringkasan aplikasi -->
      <section aria-labelledby="detail-info-heading" class="space-y-3">
        <div class="flex items-center justify-between gap-3">
          <h3 id="detail-info-heading" class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
            Informasi Aplikasi
          </h3>
          <DeploymentStatusBadge :status="deployment.status" />
        </div>

        <p class="text-sm text-(--ink-700) leading-relaxed">
          {{ deployment.description || 'Belum ada deskripsi.' }}
        </p>

        <dl class="grid grid-cols-2 gap-px bg-(--border) border border-(--border) rounded-md overflow-hidden">
          <div class="bg-(--card) p-3">
            <dt class="text-xs text-(--ink-500)">Stack</dt>
            <dd class="mt-0.5 text-sm font-medium text-(--ink-900)">
              {{ deployment.stack }}
            </dd>
          </div>
          <div class="bg-(--card) p-3">
            <dt class="text-xs text-(--ink-500)">Versi aktif</dt>
            <dd class="mt-0.5 font-mono text-sm font-semibold text-(--ink-900) tabular-nums">
              {{ deployment.active_version }}
            </dd>
          </div>
          <div class="bg-(--card) p-3">
            <dt class="text-xs text-(--ink-500)">Update terakhir</dt>
            <dd class="mt-0.5 font-mono text-xs text-(--ink-900) tabular-nums">
              {{ deployment.last_deployed_at }}
            </dd>
          </div>
          <div class="bg-(--card) p-3">
            <dt class="text-xs text-(--ink-500)">Alamat URL</dt>
            <dd class="mt-0.5 truncate">
              <a
                v-if="deployment.status === 'success'"
                :href="deployment.url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 font-mono text-xs text-(--ink-900) underline underline-offset-2"
              >
                <span class="truncate">{{ deployment.url.replace(/^https?:\/\//, '') }}</span>
                <ExternalLink class="h-3 w-3 shrink-0" aria-hidden="true" />
              </a>
              <span v-else class="font-mono text-xs text-(--ink-500)">
                {{ deployment.url.replace(/^https?:\/\//, '') }}
              </span>
            </dd>
          </div>
        </dl>

        <div class="flex flex-wrap items-center gap-2 pt-1">
          <UiButton
            variant="primary"
            size="sm"
            :disabled="busy"
            @click="emit('upload', deployment)"
          >
            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Upload versi baru</span>
          </UiButton>

          <UiButton
            variant="outline"
            size="sm"
            :disabled="!rollbackTarget || busy"
            @click="emit('rollback', { deployment, version: rollbackTarget?.version, versionId: rollbackTarget?.id })"
          >
            <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ rollbackTarget ? `Rollback ke ${rollbackTarget.version}` : 'Rollback' }}</span>
          </UiButton>

          <UiButton
            variant="danger"
            size="sm"
            :disabled="!stoppable || busy"
            @click="emit('stop', deployment)"
          >
            <Square class="h-3 w-3" aria-hidden="true" />
            <span>Hentikan</span>
          </UiButton>

          <UiButton
            variant="outline"
            size="sm"
            :disabled="busy"
            @click="emit('edit', deployment)"
          >
            <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Edit info</span>
          </UiButton>

          <UiButton
            variant="danger"
            size="sm"
            :disabled="busy"
            @click="emit('delete', deployment)"
          >
            <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Hapus</span>
          </UiButton>
        </div>
      </section>

      <!-- Environment variables -->
      <EnvironmentVarsPanel
        :application-id="deployment.id"
        @changed="localGuideRefreshKey += 1"
      />

      <!-- Panduan & Skrip Deploy Generator -->
      <DeployGuidePanel
        :application-id="deployment.id"
        :has-validated-version="hasValidatedVersion"
        :refresh-key="combinedRefreshKey"
        :deploying="busy"
        @deploy="({ target }) => emit('deploy', { deployment, target })"
      />

      <!-- Riwayat versi & hasil validasi ZIP -->
      <section aria-labelledby="detail-versions-heading" class="space-y-3 border-t border-(--border) pt-5">
        <div class="flex items-center justify-between gap-2">
          <h3 id="detail-versions-heading" class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
            Riwayat Versi &amp; Validasi Arsip
          </h3>
          <span class="font-mono text-xs text-(--ink-500) tabular-nums">
            {{ versions.length }} versi
          </span>
        </div>

        <div
          v-if="versionsError"
          role="alert"
          class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3.5 py-2.5 flex items-center justify-between gap-3 text-xs text-(--status-error-text)"
        >
          <span>{{ versionsError }}</span>
          <UiButton variant="outline" size="sm" @click="fetchDetails">
            Muat ulang
          </UiButton>
        </div>

        <div
          v-else-if="versionsLoading"
          class="rounded-md border border-(--border) bg-(--card) p-4 text-xs text-(--ink-500)"
        >
          Memuat riwayat versi arsip...
        </div>

        <div
          v-else-if="versions.length === 0"
          class="rounded-md border border-dashed border-(--border) bg-(--card) p-4 text-center text-xs text-(--ink-500)"
        >
          Belum ada arsip ZIP yang diunggah untuk aplikasi ini.
        </div>

        <ul v-else class="divide-y divide-(--border) border border-(--border) rounded-md bg-(--card)">
          <li
            v-for="ver in versions"
            :key="ver.id"
            class="p-3.5 space-y-3"
          >
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
              <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-mono text-sm font-semibold text-(--ink-900) tabular-nums">
                    {{ ver.version }}
                  </span>
                  <UiBadge v-if="ver.is_current" variant="info" mono>
                    aktif
                  </UiBadge>
                  <DeploymentStatusBadge :status="ver.status" />
                </div>
                <p class="font-mono text-xs text-(--ink-700) truncate">
                  {{ ver.original_name }} · {{ ver.size_kb }} KB
                </p>
                <p v-if="ver.notes" class="text-xs text-(--ink-700)">
                  {{ ver.notes }}
                </p>
                <p class="font-mono text-[11px] text-(--ink-500) tabular-nums">
                  {{ formatVersionTime(ver.created_at) }}
                </p>
              </div>

              <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                <UiButton
                  v-if="ver.status === 'validated' && !ver.is_current"
                  variant="primary"
                  size="sm"
                  :disabled="busy"
                  @click="emit('rollback', { deployment, version: ver.version, versionId: ver.id })"
                >
                  <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Rollback</span>
                </UiButton>

                <UiButton
                  variant="subtle"
                  size="sm"
                  @click="toggleValidation(ver.id)"
                >
                  <component
                    :is="expandedVersionId === ver.id ? ChevronUp : ChevronDown"
                    class="h-3.5 w-3.5"
                    aria-hidden="true"
                  />
                  <span>{{ expandedVersionId === ver.id ? 'Tutup detail' : 'Lihat validasi' }}</span>
                </UiButton>

                <UiButton
                  variant="outline"
                  size="sm"
                  :loading="loadingValidationId === ver.id"
                  @click="handleRevalidate(ver.id)"
                >
                  <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Validasi ulang</span>
                </UiButton>
              </div>
            </div>

            <!-- Detail hasil validasi per rule -->
            <div
              v-if="expandedVersionId === ver.id"
              class="rounded-md border border-(--border) bg-[#fafbf5] overflow-hidden"
            >
              <div
                v-if="loadingValidationId === ver.id && !validationCache[ver.id]"
                class="p-3 text-xs text-(--ink-500)"
              >
                Memuat checklist hasil validasi...
              </div>

              <template v-else-if="validationCache[ver.id]">
                <div class="px-3 py-2 border-b border-(--border) flex items-center justify-between gap-2 text-xs">
                  <span class="font-semibold text-(--ink-900)">
                    {{ validationCache[ver.id].passed ? 'Lolos validasi' : 'Ada aturan gagal' }}
                  </span>
                  <span class="font-mono text-(--ink-700) tabular-nums">
                    {{ formatValidationSummary(validationCache[ver.id].summary) }}
                  </span>
                </div>

                <ul class="divide-y divide-(--border) bg-(--card)">
                  <li
                    v-for="ruleRes in validationCache[ver.id].items"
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
                        <p class="font-mono font-semibold text-(--ink-900) wrap-break-word">
                          {{ ruleRes.target }}
                        </p>
                        <p class="text-(--ink-700)">{{ ruleRes.message }}</p>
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
          </li>
        </ul>
      </section>

      <!-- Log deployment -->
      <section aria-labelledby="detail-logs-heading" class="space-y-2.5 border-t border-(--border) pt-5">
        <div class="flex items-center justify-between gap-2">
          <h3
            id="detail-logs-heading"
            class="text-xs font-semibold uppercase tracking-wide text-(--ink-500) inline-flex items-center gap-1.5"
          >
            <Terminal class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
            <span>Log Deployment</span>
          </h3>

          <button
            type="button"
            :disabled="latestLogs.length === 0"
            class="h-7 px-2 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) transition-colors cursor-pointer disabled:opacity-45"
            @click="copyLogs"
          >
            <Check v-if="copied" class="h-3.5 w-3.5 text-(--status-success-text)" aria-hidden="true" />
            <Copy v-else class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ copied ? 'Tersalin' : 'Salin log' }}</span>
          </button>
        </div>

        <div class="rounded-md border border-(--ink-900) bg-(--terminal-bg) overflow-hidden">
          <div class="flex items-center justify-between px-3.5 py-2 border-b border-white/10 text-[11px] font-mono text-(--terminal-muted)">
            <span>{{ deployment.name }} · {{ deployment.active_version }}</span>
            <span class="tabular-nums">{{ latestLogs.length }} baris</span>
          </div>

          <div
            v-if="latestLogs.length === 0"
            class="p-4 text-center font-mono text-xs text-(--terminal-muted)"
          >
            Belum ada log deployment. Klik Generate &amp; Deploy di atas setelah mengunggah arsip valid.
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
      </section>
    </div>

    <template #footer>
      <UiButton variant="subtle" size="sm" @click="emit('close')">
        Tutup panel
      </UiButton>
    </template>
  </UiDrawer>
</template>
