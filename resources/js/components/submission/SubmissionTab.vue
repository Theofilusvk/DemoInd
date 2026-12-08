<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { AlertCircle, RefreshCw, RotateCcw } from 'lucide-vue-next';
import { UiButton, UiStepper } from '@/components/ui';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { stackApi } from '@/services/stackApi';
import { useDeploymentsStore } from '@/stores/deployments';
import { useToastStore } from '@/stores/toast';
import { useWizardStore } from '@/stores/wizard';
import {
  DEPLOY_PIPELINE_STEPS,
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

const chosenStack = computed(
  () => stacks.value.find((s) => s.slug === wizardStore.selectedStackSlug) || null,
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

onMounted(() => {
  loadReferenceData();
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
    name: appName,
    description: wizardStore.appDescription.trim() || null,
    subdomain: slugifyAppName(appName) || null,
  };

  if (wizardStore.draftApplicationId) {
    const updated = await deploymentsStore.updateApplication(wizardStore.draftApplicationId, payload);
    return updated;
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

async function handleRevalidate() {
  if (!wizardStore.uploadedVersionId || uploadingVersion.value) return;
  uploadingVersion.value = true;
  uploadError.value = '';
  try {
    const validation = await applicationApi.runValidation(wizardStore.uploadedVersionId);
    wizardStore.setValidationResult(validation);
    await deploymentsStore.fetchDeployments(true);
    toastStore.push({
      title: validation.passed ? 'Validasi ulang lulus' : 'Validasi ulang menemukan kegagalan',
      variant: validation.passed ? 'success' : 'warning',
    });
  } catch (err) {
    toastStore.push({
      title: 'Gagal menjalankan validasi ulang',
      description: extractApiError(err, 'Coba beberapa saat lagi.'),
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

function handleTemplateDownloaded(fileName) {
  toastStore.push({
    title: 'Template folder berhasil diunduh',
    description: `Berkas ${fileName} siap diekstrak sebagai panduan struktur proyek Anda.`,
    variant: 'success',
  });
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

async function handleDeploy() {
  if (wizardStore.deploying) return;

  wizardStore.deploying = true;
  wizardStore.deployStageIndex = 0;

  try {
    for (let i = 0; i < DEPLOY_PIPELINE_STEPS.length; i += 1) {
      wizardStore.deployStageIndex = i;
      await new Promise((resolve) => setTimeout(resolve, 160));
      await new Promise((resolve) => setTimeout(resolve, 140));
    }

    wizardStore.deployStageIndex = DEPLOY_PIPELINE_STEPS.length;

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

    const allEntries = [...presetEntries, ...customEntries];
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

    await deploymentsStore.fetchDeployments(true);

    let finalApp = app;
    const deployedRes = await deploymentsStore.deployApplication(app.id, {
      target: wizardStore.deployTarget,
      app_version_id: wizardStore.uploadedVersionId,
    });
    if (deployedRes.ok && deployedRes.deployment) {
      finalApp = deployedRes.deployment;
    }

    const versionNote = wizardStore.uploadedVersionTag ? ` (${wizardStore.uploadedVersionTag})` : '';
    const stackName = chosenStack.value?.name || wizardStore.selectedStackSlug;

    wizardStore.reset();
    if (chosenStack.value) {
      wizardStore.syncEnvPresetForStack(chosenStack.value.slug);
    }

    toastStore.push({
      title: deployedRes.ok
        ? `${finalApp.name}${versionNote} siap di-deploy`
        : `${finalApp.name}${versionNote} disimpan (deploy tertunda)`,
      description:
        failedEnvCount > 0
          ? `${savedEnvCount} env var tersimpan, ${failedEnvCount} gagal.`
          : deployedRes.ok
            ? `Stack ${stackName} · ${savedEnvCount} env var tersimpan. Skrip & panduan deploy siap di panel Detail.`
            : deployedRes.message || `Aplikasi tersimpan sebagai draft.`,
            ? `Stack ${stackName} · ${savedEnvCount} env var tersimpan. Skrip & panduan deploy siap di halaman Detail.`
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
</script>

<template>
  <section aria-label="Tab Submission" class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div class="space-y-1">
        <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-(--ink-900)">
          Submission Aplikasi Baru
        </h1>
        <p class="text-sm text-(--ink-500)">
          Ikuti 5 langkah terpandu dari penyiapan struktur folder, upload ZIP nyata, hingga konfigurasi environment aplikasi Anda.
          Ikuti 5 langkah terpandu dari pengenalan arsip ZIP hingga konfigurasi database dan rilis aplikasi Anda.
        </p>
      </div>

      <button
        v-if="hasDraftData && !wizardStore.deploying && !uploadingVersion"
        type="button"
        class="h-8 px-2.5 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) whitespace-nowrap shrink-0 cursor-pointer transition-colors"
        @click="handleResetDraft"
      >
        <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Reset draft</span>
      </button>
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
      @update:app-name="(val) => (wizardStore.appName = val)"
      @update:app-description="(val) => (wizardStore.appDescription = val)"
      @next="wizardStore.setStep(2)"
    />

    <StepSelectStack
      v-else-if="wizardStore.currentStep === 2"
      :stacks="stacks"
      :loading="loadingReference"
      :selected-slug="wizardStore.selectedStackSlug"
      @update:selected-slug="(slug) => (wizardStore.selectedStackSlug = slug)"
      @prev="wizardStore.setStep(1)"
      @next="wizardStore.setStep(3)"
    />

    <StepFolderGuide
      v-else-if="wizardStore.currentStep === 3"
      :app-name="wizardStore.appName"
      :stack-id="chosenStack?.id ?? null"
      :stack-slug="wizardStore.selectedStackSlug"
      :stack-name="chosenStack?.name || ''"
      :folder-guides="folderGuides"
      :validation-rules="validationRules"
      :loading="loadingReference"
      @downloaded="handleTemplateDownloaded"
      @prev="wizardStore.setStep(2)"
      @next="wizardStore.setStep(4)"
    />

    <StepUploadValidate
      v-else-if="wizardStore.currentStep === 4"
      :app-name="wizardStore.appName"
      :stack-slug="wizardStore.selectedStackSlug"
      :uploaded-file="wizardStore.uploadedFile"
      :validation-result="wizardStore.validationResult"
      :uploaded-version-id="wizardStore.uploadedVersionId"
      :uploaded-version-tag="wizardStore.uploadedVersionTag"
      :uploading="uploadingVersion"
      :progress="uploadProgress"
      :upload-error="uploadError"
      @upload-file="handleUploadFile"
      @revalidate="handleRevalidate"
      @reset-upload="wizardStore.clearValidation()"
      @prev="wizardStore.setStep(3)"
      @next="wizardStore.setStep(5)"
    />

    <StepEnvDeploy
      v-else
      :app-name="wizardStore.appName"
      :stack-name="chosenStack?.name || ''"
      :stack-slug="wizardStore.selectedStackSlug"
      :uploaded-file-name="wizardStore.uploadedFile?.name || ''"
      :uploaded-version-tag="wizardStore.uploadedVersionTag"
      :use-database="wizardStore.useDatabase"
      :db-engine="wizardStore.dbEngine"
      :detected-env-source="wizardStore.detectedEnvSource"
      :deploy-target="wizardStore.deployTarget"
      :env-keys="wizardStore.envKeys"
      :env-values="wizardStore.envValues"
      :custom-env-vars="wizardStore.customEnvVars"
      :deploying="wizardStore.deploying"
      :deploy-stage-index="wizardStore.deployStageIndex"
      @update:use-database="(val) => (wizardStore.useDatabase = val)"
      @update:db-engine="(val) => wizardStore.setDbEngine(val)"
      @update:deploy-target="(val) => (wizardStore.deployTarget = val)"
      @update-env="({ key, value }) => wizardStore.setEnvValue(key, value)"
      @add-custom-env="wizardStore.addCustomEnvVar()"
      @update-custom-env="(id, patch) => wizardStore.updateCustomEnvVar(id, patch)"
      @remove-custom-env="(id) => wizardStore.removeCustomEnvVar(id)"
      @prev="wizardStore.setStep(4)"
      @deploy="handleDeploy"
    />
  </section>
</template>
