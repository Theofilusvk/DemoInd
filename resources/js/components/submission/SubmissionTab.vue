<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { AlertCircle, AlertTriangle, Info, RefreshCw, RotateCcw, Save, X } from 'lucide-vue-next';
import { UiButton, UiStepper } from '@/components/ui';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { stackApi } from '@/services/stackApi';
import { useDeploymentsStore } from '@/stores/deployments';
import { useToastStore } from '@/stores/toast';
import { useWizardStore } from '@/stores/wizard';
import {
  DEPLOY_PIPELINE_STEPS,
  filterByLaravelViews,
  slugifyAppName,
  SUBMISSION_STEPS,
} from '@/utils/submissionHelpers';
import StepAppInfo from './StepAppInfo.vue';
import StepEnvDeploy from './StepEnvDeploy.vue';
import StepFolderGuide from './StepFolderGuide.vue';
import StepSelectStack from './StepSelectStack.vue';
import StepUploadValidate from './StepUploadValidate.vue';

const emit = defineEmits(['deployed']);

const wizardStore = useWizardStore();
const deploymentsStore = useDeploymentsStore();
const toastStore = useToastStore();

const stacks = ref([]);
const folderGuides = ref([]);
const validationRules = ref([]);
const loadingReference = ref(false);
const referenceError = ref('');

const uploadingVersion = ref(false);
const uploadProgress = ref(0);
const uploadError = ref('');
const provisioningDb = ref(false);
const savingDraft = ref(false);
const noticeOpen = ref(false);
const noticeUnread = ref(true);
const noticeContainerRef = ref(null);

const quotaReached = computed(
  () => !wizardStore.draftApplicationId && deploymentsStore.items.length >= 3,
);
const canSaveDraft = computed(
  () => slugifyAppName(wizardStore.appName.trim()).length >= 3 && !quotaReached.value,
);

const stepNotice = computed(() => {
  if (quotaReached.value) {
    return {
      variant: 'warning',
      badge: `Kuota penuh (${deploymentsStore.items.length}/3)`,
      title: 'Batas Kuota Akun Tercapai',
      body: `Akun Anda sudah memiliki ${deploymentsStore.items.length}/3 aplikasi. Hapus salah satu draft atau aplikasi pada tab Deployment sebelum membuat aplikasi baru.`,
    };
  }

  const step = wizardStore.currentStep;
  if (step === 1) {
    return {
      variant: 'subtle',
      badge: 'Tips Langkah 1',
      title: 'Nama & Subdomain Default',
      body: 'Nama aplikasi otomatis membentuk subdomain (<slug>.domain.com) dan masih bisa disesuaikan sebelum deploy.',
    };
  }
  if (step === 2) {
    return {
      variant: 'subtle',
      badge: 'Tips Langkah 2',
      title: 'Pilih Stack & View Laravel',
      body: 'DemoInd mendukung 4 stack aktif (Laravel dengan pilihan view Blade/Vue/React, PHP Native, Static HTML, dan Node.js).',
    };
  }
  if (step === 3) {
    if (wizardStore.selectedStackSlug === 'static-html') {
      return {
        variant: 'info',
        badge: 'Tips Static HTML',
        title: 'Tanpa .env atau node_modules',
        body: 'Untuk website statis, cukup sertakan file *.html di root beserta folder CSS/JS/aset yang dipakai.',
      };
    }
    if (wizardStore.selectedStackSlug === 'php-native') {
      return {
        variant: 'info',
        badge: 'Tips PHP Native',
        title: 'Struktur Ringkas & Fleksibel',
        body: 'Minimal 1 file *.php di root proyek. File .env bersifat opsional jika memakai database.',
      };
    }
    return {
      variant: 'info',
      badge: 'Tips Arsip .zip',
      title: 'Sertakan .env & Lockfile',
      body: 'Anda dapat langsung menyertakan .env dan lockfile (composer.lock / package-lock.json) agar konfigurasi terbaca otomatis di langkah berikutnya.',
    };
  }
  if (step === 4) {
    if (wizardStore.detectedEnvSource) {
      const count = wizardStore.validationResult?.detected_env?.vars?.length || 0;
      return {
        variant: 'info',
        badge: '.env Terbaca',
        title: `Konfigurasi ${wizardStore.detectedEnvSource} Siap`,
        body: `Konfigurasi dari ${wizardStore.detectedEnvSource} (${count} variabel) dibaca otomatis & disiapkan untuk Langkah 5.`,
      };
    }
    return {
      variant: 'subtle',
      badge: 'Tips Upload .zip',
      title: 'Auto-Resize Gambar & Batas 50 MB',
      body: 'Aset gambar besar (>1920px atau >500 KB) otomatis dikecilkan sebelum validasi struktur dijalankan.',
    };
  }

  return {
    variant: 'info',
    badge: wizardStore.detectedEnvSource ? 'Env Otomatis' : 'Keamanan Env',
    title: 'Enkripsi Variabel & DB Otomatis',
    body: wizardStore.detectedEnvSource
      ? `Nilai awal diisi otomatis dari ${wizardStore.detectedEnvSource}. Variabel rahasia (termasuk DB_PASSWORD) terenkripsi aman di server.`
      : 'Variabel rahasia (termasuk DB_PASSWORD) terenkripsi aman di database & disembunyikan setelah disimpan.',
  };
});

const chosenStack = computed(
  () => stacks.value.find((s) => s.slug === wizardStore.selectedStackSlug) || null,
);

const filteredFolderGuides = computed(() =>
  filterByLaravelViews(folderGuides.value, wizardStore.selectedStackSlug, wizardStore.laravelViews),
);

const filteredValidationRules = computed(() =>
  filterByLaravelViews(validationRules.value, wizardStore.selectedStackSlug, wizardStore.laravelViews),
);

const hasDraftData = computed(
  () =>
    Boolean(wizardStore.appName.trim()) ||
    Boolean(wizardStore.appDescription.trim()) ||
    Boolean(wizardStore.uploadedFile) ||
    Boolean(wizardStore.draftApplicationId) ||
    wizardStore.currentStep > 1,
);

async function loadStackDetails(stack) {
  if (!stack) return;
  const [guideList, ruleList] = await Promise.all([
    stackApi.getFolderGuides(stack.id),
    stackApi.getRules(stack.id),
  ]);
  folderGuides.value = guideList;
  validationRules.value = ruleList;
}

async function loadReferenceData() {
  loadingReference.value = true;
  referenceError.value = '';
  try {
    const stackList = await stackApi.list();
    stacks.value = stackList;

    const chosen = stackList.find((s) => s.slug === wizardStore.selectedStackSlug)
      || stackList.find((s) => s.is_active)
      || stackList[0];

    if (chosen) {
      wizardStore.selectedStackSlug = chosen.slug;
      wizardStore.syncEnvPresetForStack(chosen.slug);
      await loadStackDetails(chosen);
    }
  } catch {
    referenceError.value = 'Gagal memuat data panduan stack dan aturan validasi. Coba muat ulang.';
  } finally {
    loadingReference.value = false;
  }
}

watch(
  () => wizardStore.selectedStackSlug,
  (slug) => {
    wizardStore.syncEnvPresetForStack(slug);
    const chosen = stacks.value.find((s) => s.slug === slug);
    if (chosen) loadStackDetails(chosen);
  },
);

watch(
  () => wizardStore.appName,
  (name) => {
    if (!wizardStore.envValues.APP_NAME && name?.trim()) {
      wizardStore.setEnvValue('APP_NAME', name.trim());
    }
  },
);

watch(
  () => [wizardStore.currentStep, wizardStore.detectedEnvSource, quotaReached.value],
  () => {
    noticeUnread.value = true;
  },
);

function handleNoticeEscape(event) {
  if (event.key === 'Escape' && noticeOpen.value) {
    noticeOpen.value = false;
  }
}

function handleNoticeOutsideClick(event) {
  if (noticeOpen.value && noticeContainerRef.value && !noticeContainerRef.value.contains(event.target)) {
    noticeOpen.value = false;
  }
}

function toggleNotice() {
  noticeOpen.value = !noticeOpen.value;
  if (noticeOpen.value) {
    noticeUnread.value = false;
  }
}

onMounted(() => {
  loadReferenceData();
  window.addEventListener('keydown', handleNoticeEscape);
  document.addEventListener('mousedown', handleNoticeOutsideClick);
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleNoticeEscape);
  document.removeEventListener('mousedown', handleNoticeOutsideClick);
});

async function ensureDraftApplication() {
  if (!chosenStack.value) {
    return {
      ok: false,
      message: 'Pilih ulang stack runtime pada Langkah 2 sebelum melanjutkan.',
    };
  }

  const appName = wizardStore.appName.trim();
  const payload = {
    stack_id: chosenStack.value.id,
    laravel_views: chosenStack.value.slug === 'laravel' ? wizardStore.laravelViews : null,
    name: appName,
    description: wizardStore.appDescription.trim() || null,
    subdomain: slugifyAppName(appName) || null,
  };

  if (wizardStore.draftApplicationId) {
    return deploymentsStore.updateApplication(wizardStore.draftApplicationId, payload);
  }

  const created = await deploymentsStore.createApplication(payload);
  if (created.ok && created.application) {
    wizardStore.setDraftApplication(created.application.id);
  }
  return created;
}

async function handleUploadFile(rawFile) {
  uploadError.value = '';
  uploadProgress.value = 10;
  uploadingVersion.value = true;
  wizardStore.setUploadedFile(rawFile);

  try {
    const draft = await ensureDraftApplication();
    if (!draft.ok || !draft.application) {
      uploadError.value = draft.message || 'Gagal menyiapkan draft aplikasi sebelum upload.';
      toastStore.push({
        title: 'Gagal menyimpan draft aplikasi',
        description: uploadError.value,
        variant: 'error',
      });
      wizardStore.clearValidation();
      uploadProgress.value = 0;
      return;
    }

    const version = wizardStore.nextDraftVersionTag();
    const uploaded = await applicationApi.uploadVersion(
      draft.application.id,
      {
        file: rawFile,
        version,
        notes: 'Upload awal dari Submission Wizard',
      },
      (evt) => {
        if (evt.total) {
          uploadProgress.value = Math.min(95, Math.round((evt.loaded * 100) / evt.total));
        }
      },
    );

    const validation = await applicationApi.getValidations(uploaded.id);
    wizardStore.setUploadedVersion(uploaded);
    wizardStore.setValidationResult(validation);
    wizardStore.applyDetectedEnv(validation?.detected_env);
    uploadProgress.value = 100;
    await deploymentsStore.fetchDeployments(true);
  } catch (err) {
    uploadProgress.value = 0;
    uploadError.value = extractApiError(err, 'Gagal mengunggah atau memvalidasi arsip .zip.');
    toastStore.push({
      title: 'Upload & validasi gagal',
      description: uploadError.value,
      variant: 'error',
    });
  } finally {
    uploadingVersion.value = false;
  }
}

function handleStepperSelect(stepNumber) {
  if (wizardStore.deploying || uploadingVersion.value) return;
  if (stepNumber <= wizardStore.maxReachedStep) {
    wizardStore.setStep(stepNumber);
  }
}

function handleResetDraft() {
  uploadError.value = '';
  uploadProgress.value = 0;
  wizardStore.reset();
  if (chosenStack.value) {
    wizardStore.syncEnvPresetForStack(chosenStack.value.slug);
  }
  toastStore.push({
    title: 'Draft wizard direset',
    description: 'Formulir submission dikembalikan ke Langkah 1.',
    variant: 'info',
  });
}

async function handleProvisionDatabase() {
  if (provisioningDb.value) return;
  provisioningDb.value = true;
  try {
    const draft = await ensureDraftApplication();
    if (!draft.ok || !draft.application) {
      toastStore.push({
        title: 'Gagal menyiapkan aplikasi untuk generate DB',
        description: draft.message || 'Periksa kuota atau data aplikasi Anda.',
        variant: 'error',
      });
      return;
    }

    const engine = wizardStore.dbEngine || 'mysql';
    const res = await applicationApi.provisionDatabase(
      draft.application.id,
      engine,
    );
    wizardStore.setDbEngine(engine);
    wizardStore.useDatabase = true;
    wizardStore.setProvisionedDb(res);
    wizardStore.setEnvValue('DB_CONNECTION', engine);
    wizardStore.setEnvValue('DB_HOST', res.host);
    wizardStore.setEnvValue('DB_PORT', res.port);
    wizardStore.setEnvValue('DB_DATABASE', res.database);
    wizardStore.setEnvValue('DB_USERNAME', res.username);
    wizardStore.setEnvValue('DB_PASSWORD', res.password);

    await deploymentsStore.fetchDeployments(true);
    toastStore.push({
      title: `Database ${res.database} siap digunakan`,
      description: `User ${res.username} (${engine === 'pgsql' ? 'PostgreSQL' : 'MySQL'}) dibuat khusus & hanya dapat mengakses DB milik Anda.`,
      variant: 'success',
    });
  } catch (err) {
    const engineLabel = wizardStore.dbEngine === 'pgsql' ? 'PostgreSQL' : 'MySQL';
    toastStore.push({
      title: `Gagal membuat database ${engineLabel}`,
      description: extractApiError(err, `Pastikan server ${engineLabel} lokal aktif.`),
      variant: 'error',
    });
  } finally {
    provisioningDb.value = false;
  }
}

async function handleDeploy() {
  if (wizardStore.deploying) return;

  wizardStore.deploying = true;
  wizardStore.deployStageIndex = 0;

  try {
    // Stage 0: Simpan / pastikan draft aplikasi
    const draft = await ensureDraftApplication();
    if (!draft.ok || !draft.application) {
      toastStore.push({
        title: 'Gagal menyimpan aplikasi',
        description: draft.message || 'Periksa kembali nama atau subdomain aplikasi Anda.',
        variant: 'error',
      });
      return;
    }

    const app = draft.application;

    // Stage 1: Auto-provision DB terisolasi jika aktif & belum terisi
    wizardStore.deployStageIndex = 1;
    if (
      wizardStore.useDatabase
      && !String(wizardStore.envValues.DB_USERNAME ?? '').trim()
      && !String(wizardStore.envValues.DB_PASSWORD ?? '').trim()
    ) {
      try {
        const engine = wizardStore.dbEngine || 'mysql';
        const res = await applicationApi.provisionDatabase(app.id, engine);
        wizardStore.setProvisionedDb(res);
        wizardStore.setEnvValue('DB_CONNECTION', engine);
        wizardStore.setEnvValue('DB_HOST', res.host);
        wizardStore.setEnvValue('DB_PORT', res.port);
        wizardStore.setEnvValue('DB_DATABASE', res.database);
        wizardStore.setEnvValue('DB_USERNAME', res.username);
        wizardStore.setEnvValue('DB_PASSWORD', res.password);
      } catch (dbErr) {
        toastStore.push({
          title: 'Gagal menyiapkan user & database otomatis',
          description: extractApiError(dbErr, 'Pastikan server database lokal aktif.'),
          variant: 'error',
        });
        return;
      }
    }

    // Stage 2: Enkripsi dan simpan seluruh environment variables
    wizardStore.deployStageIndex = 2;
    const { savedEnvCount, failedEnvCount } = await saveEnvVarsForApplication(app);

    // Stage 3: Generate Dockerfile + skrip deploy + aktivasi rilis
    wizardStore.deployStageIndex = 3;
    let finalApp = app;
    const deployedRes = await deploymentsStore.deployApplication(app.id, {
      target: wizardStore.deployTarget,
      app_version_id: wizardStore.uploadedVersionId,
    });
    if (deployedRes.ok && deployedRes.deployment) {
      finalApp = deployedRes.deployment;
    }

    // Stage 4: Segarkan daftar deployment
    wizardStore.deployStageIndex = 4;
    await deploymentsStore.fetchDeployments(true);

    // Stage 5: Selesai
    wizardStore.deployStageIndex = 5;
    await new Promise((resolve) => setTimeout(resolve, 250));
    wizardStore.deployStageIndex = DEPLOY_PIPELINE_STEPS.length;

    const stackName = chosenStack.value?.name || wizardStore.selectedStackSlug;

    wizardStore.reset();
    if (chosenStack.value) {
      wizardStore.syncEnvPresetForStack(chosenStack.value.slug);
    }

    toastStore.push({
      title: deployedRes.ok
        ? `${finalApp.name} siap di-deploy`
        : `${finalApp.name} disimpan (deploy tertunda)`,
      description:
        failedEnvCount > 0
          ? `${savedEnvCount} env var tersimpan, ${failedEnvCount} gagal.`
          : deployedRes.ok
            ? `Stack ${stackName} · ${savedEnvCount} env var tersimpan. Dockerfile & skrip deploy siap di halaman Detail.`
            : deployedRes.message || 'Aplikasi tersimpan sebagai draft.',
      variant: !deployedRes.ok || failedEnvCount > 0 ? 'warning' : 'success',
    });
    emit('deployed', finalApp);
  } catch (err) {
    toastStore.push({
      title: 'Terjadi gangguan saat menyimpan',
      description: extractApiError(err, 'Coba tekan Simpan dan deploy kembali.'),
      variant: 'error',
    });
  } finally {
    wizardStore.deploying = false;
    wizardStore.deployStageIndex = -1;
  }
}

async function saveEnvVarsForApplication(app) {
  const presetEntries = wizardStore.envKeys
    .filter((item) => wizardStore.useDatabase || item.category !== 'database')
    .map((item) => ({
      key: item.key.toUpperCase(),
      value: String(wizardStore.envValues[item.key] ?? '').trim(),
      is_secret: Boolean(item.isSecret),
    }))
    .filter((entry) => entry.value !== '');

  const dbConnectionEntries = wizardStore.useDatabase
    ? [{ key: 'DB_CONNECTION', value: wizardStore.dbEngine, is_secret: false }]
    : [];

  const customEntries = wizardStore.customEnvVars
    .map((row) => ({
      key: String(row.key ?? '').trim().toUpperCase(),
      value: String(row.value ?? ''),
      is_secret: Boolean(row.is_secret),
    }))
    .filter((entry) => /^[A-Z][A-Z0-9_]*$/.test(entry.key));

  const mergedMap = new Map();
  for (const entry of [...presetEntries, ...dbConnectionEntries, ...customEntries]) {
    mergedMap.set(entry.key, entry);
  }
  const allEntries = Array.from(mergedMap.values());

  let savedEnvCount = 0;
  let failedEnvCount = 0;
  if (allEntries.length > 0) {
    const existing = await applicationApi.listEnvVars(app.id);
    const existingMap = new Map(existing.map((item) => [item.key.toUpperCase(), item.id]));

    const results = await Promise.allSettled(
      allEntries.map((entry) => {
        const existingId = existingMap.get(entry.key);
        const payload = {
          key: entry.key,
          value: entry.value === '' ? null : entry.value,
          is_secret: entry.is_secret,
        };
        return existingId
          ? applicationApi.updateEnvVar(existingId, payload)
          : applicationApi.createEnvVar(app.id, payload);
      }),
    );
    savedEnvCount = results.filter((r) => r.status === 'fulfilled').length;
    failedEnvCount = results.length - savedEnvCount;
  }

  return { savedEnvCount, failedEnvCount };
}

async function saveDraftNow() {
  const res = await ensureDraftApplication();
  if (res.ok && res.application) {
    if (wizardStore.currentStep === 5) {
      await saveEnvVarsForApplication(res.application).catch(() => null);
    }
    await deploymentsStore.fetchDeployments(true);
  }
  return res;
}

async function handleSaveDraftClick() {
  if (savingDraft.value || !canSaveDraft.value) return;
  savingDraft.value = true;
  try {
    const res = await saveDraftNow();
    if (res.ok && res.application) {
      toastStore.push({
        title: `Draft ${res.application.name} disimpan`,
        description: 'Anda dapat melanjutkannya kapan saja dari tab Deployment.',
        variant: 'success',
      });
    } else {
      toastStore.push({
        title: 'Gagal menyimpan draft',
        description: res.message || 'Periksa kembali nama atau kuota akun Anda.',
        variant: 'error',
      });
    }
  } finally {
    savingDraft.value = false;
  }
}

defineExpose({
  saveDraftNow,
  hasDraftData,
});
</script>

<template>
  <section aria-label="Tab Submission" class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div class="space-y-1">
        <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-(--ink-900)">
          Submission Aplikasi Baru
        </h1>
        <p class="text-sm text-(--ink-500)">
          Ikuti 5 langkah terpandu dari pengenalan arsip ZIP hingga konfigurasi database dan rilis aplikasi Anda.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <!-- Pop-up notifikasi kontekstual per tahap submission -->
        <div ref="noticeContainerRef" class="relative">
          <button
            type="button"
            :aria-expanded="noticeOpen ? 'true' : 'false'"
            :class="[
              'h-8 px-2.5 inline-flex items-center gap-1.5 rounded-full border text-xs font-medium whitespace-nowrap transition-colors cursor-pointer',
              stepNotice.variant === 'warning'
                ? 'border-(--status-warning-text)/35 bg-(--status-warning-bg)/70 text-(--status-warning-text) hover:bg-(--status-warning-bg)'
                : stepNotice.variant === 'info'
                  ? 'border-(--status-info-text)/30 bg-(--status-info-bg)/60 text-(--status-info-text) hover:bg-(--status-info-bg)'
                  : 'border-(--border) bg-(--card) text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500)',
            ]"
            @click="toggleNotice"
          >
            <AlertTriangle v-if="stepNotice.variant === 'warning'" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            <Info v-else class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            <span>{{ stepNotice.badge }}</span>
            <span
              v-if="noticeUnread"
              aria-hidden="true"
              :class="[
                'h-1.5 w-1.5 rounded-full',
                stepNotice.variant === 'warning'
                  ? 'bg-(--status-warning-text)'
                  : stepNotice.variant === 'info'
                    ? 'bg-(--status-info-text)'
                    : 'bg-(--ink-700)',
              ]"
            />
          </button>

          <Transition
            enter-active-class="transition-all duration-150 ease-out"
            enter-from-class="opacity-0 -translate-y-1 scale-95"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition-all duration-100 ease-in"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 -translate-y-1 scale-95"
          >
            <div
              v-if="noticeOpen"
              role="dialog"
              aria-label="Info tahap submission"
              class="absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] z-30 rounded-xl border border-(--border) bg-(--card) p-3.5 shadow-[0_8px_24px_rgba(28,36,23,0.10)] space-y-2"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="space-y-0.5 min-w-0">
                  <p class="font-mono text-[10px] uppercase tracking-wide text-(--ink-500)">
                    Langkah {{ wizardStore.currentStep }} / 5
                  </p>
                  <p class="text-xs font-semibold text-(--ink-900)">
                    {{ stepNotice.title }}
                  </p>
                </div>
                <button
                  type="button"
                  aria-label="Tutup pemberitahuan"
                  class="h-6 w-6 shrink-0 inline-flex items-center justify-center rounded-md text-(--ink-500) hover:text-(--ink-900) hover:bg-(--bg) cursor-pointer"
                  @click="noticeOpen = false"
                >
                  <X class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
              </div>
              <p class="text-xs text-(--ink-700) leading-relaxed">
                {{ stepNotice.body }}
              </p>
            </div>
          </Transition>
        </div>

        <UiButton
          v-if="hasDraftData && !wizardStore.deploying && !uploadingVersion"
          variant="outline"
          size="sm"
          :loading="savingDraft"
          :disabled="!canSaveDraft || savingDraft"
          @click="handleSaveDraftClick"
        >
          <Save class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Simpan draft</span>
        </UiButton>

        <button
          v-if="hasDraftData && !wizardStore.deploying && !uploadingVersion"
          type="button"
          class="h-8 px-2.5 inline-flex items-center gap-1.5 rounded-full border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) whitespace-nowrap shrink-0 cursor-pointer transition-colors"
          @click="handleResetDraft"
        >
          <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Reset draft</span>
        </button>
      </div>
    </div>

    <div
      v-if="referenceError"
      role="alert"
      class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
      <div class="flex items-start gap-2.5 text-sm text-(--status-error-text)">
        <AlertCircle class="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" />
        <span>{{ referenceError }}</span>
      </div>
      <UiButton variant="outline" size="sm" @click="loadReferenceData">
        <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Muat ulang panduan</span>
      </UiButton>
    </div>

    <UiStepper
      :steps="SUBMISSION_STEPS"
      :current-step="wizardStore.currentStep"
      :interactive="!wizardStore.deploying && !uploadingVersion"
      @select="handleStepperSelect"
    />

    <StepAppInfo
      v-if="wizardStore.currentStep === 1"
      :app-name="wizardStore.appName"
      :app-description="wizardStore.appDescription"
      :draft-application-id="wizardStore.draftApplicationId"
      @update:app-name="(val) => (wizardStore.appName = val)"
      @update:app-description="(val) => (wizardStore.appDescription = val)"
      @next="wizardStore.setStep(2)"
    />

    <StepSelectStack
      v-else-if="wizardStore.currentStep === 2"
      :stacks="stacks"
      :loading="loadingReference"
      :selected-slug="wizardStore.selectedStackSlug"
      :laravel-views="wizardStore.laravelViews"
      @update:selected-slug="(slug) => (wizardStore.selectedStackSlug = slug)"
      @update:laravel-views="(views) => wizardStore.setLaravelViews(views)"
      @prev="wizardStore.setStep(1)"
      @next="wizardStore.setStep(3)"
    />

    <StepFolderGuide
      v-else-if="wizardStore.currentStep === 3"
      :app-name="wizardStore.appName"
      :stack-slug="wizardStore.selectedStackSlug"
      :stack-name="chosenStack?.name || ''"
      :laravel-views="wizardStore.laravelViews"
      :folder-guides="filteredFolderGuides"
      :validation-rules="filteredValidationRules"
      :loading="loadingReference"
      @prev="wizardStore.setStep(2)"
      @next="wizardStore.setStep(4)"
    />

    <StepUploadValidate
      v-else-if="wizardStore.currentStep === 4"
      :app-name="wizardStore.appName"
      :stack-slug="wizardStore.selectedStackSlug"
      :laravel-views="wizardStore.laravelViews"
      :uploaded-file="wizardStore.uploadedFile"
      :validation-result="wizardStore.validationResult"
      :uploaded-version-tag="wizardStore.uploadedVersionTag"
      :uploading="uploadingVersion"
      :progress="uploadProgress"
      :upload-error="uploadError"
      @upload-file="handleUploadFile"
      @reset-upload="wizardStore.clearValidation()"
      @prev="wizardStore.setStep(3)"
      @next="wizardStore.setStep(5)"
    />

    <StepEnvDeploy
      v-else
      :application-id="wizardStore.draftApplicationId"
      :app-name="wizardStore.appName"
      :stack-name="chosenStack?.name || ''"
      :stack-slug="wizardStore.selectedStackSlug"
      :laravel-views="wizardStore.laravelViews"
      :uploaded-file-name="wizardStore.uploadedFile?.name || ''"
      :uploaded-version-tag="wizardStore.uploadedVersionTag"
      :use-database="wizardStore.useDatabase"
      :db-engine="wizardStore.dbEngine"
      :provisioned-db="wizardStore.provisionedDb"
      :detected-env-source="wizardStore.detectedEnvSource"
      :deploy-target="wizardStore.deployTarget"
      :env-keys="wizardStore.envKeys"
      :env-values="wizardStore.envValues"
      :custom-env-vars="wizardStore.customEnvVars"
      :deploying="wizardStore.deploying"
      :provisioning-db="provisioningDb"
      :saving-draft="savingDraft"
      :deploy-stage-index="wizardStore.deployStageIndex"
      @update:use-database="(val) => (wizardStore.useDatabase = val)"
      @update:db-engine="(val) => wizardStore.setDbEngine(val)"
      @update:deploy-target="(val) => (wizardStore.deployTarget = val)"
      @update-env="({ key, value }) => wizardStore.setEnvValue(key, value)"
      @add-custom-env="wizardStore.addCustomEnvVar()"
      @update-custom-env="(id, patch) => wizardStore.updateCustomEnvVar(id, patch)"
      @remove-custom-env="(id) => wizardStore.removeCustomEnvVar(id)"
      @provision-db="handleProvisionDatabase"
      @save-draft="handleSaveDraftClick"
      @prev="wizardStore.setStep(4)"
      @deploy="handleDeploy"
    />
  </section>
</template>
