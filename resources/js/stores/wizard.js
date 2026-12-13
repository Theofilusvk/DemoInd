import { defineStore } from 'pinia';
import { ref } from 'vue';
import {
  APPROVED_DB_ENGINES,
  getDefaultEnvKeysForStack,
  isDatabaseStackByDefault,
} from '@/utils/submissionHelpers';

export const useWizardStore = defineStore('wizard', () => {
  const currentStep = ref(1);
  const maxReachedStep = ref(1);
  const appName = ref('');
  const appDescription = ref('');
  const selectedStackSlug = ref('laravel');
  const laravelViews = ref(['blade']);
  const draftApplicationId = ref(null);
  const uploadedFile = ref(null);
  const uploadedVersionId = ref(null);
  const uploadedVersionTag = ref('');
  const uploadAttemptCount = ref(0);
  const validationResult = ref(null);
  const useDatabase = ref(true);
  const dbEngine = ref('mysql');
  const requestedDbName = ref('');
  const provisionedDb = ref(null);
  const detectedEnvSource = ref(null);
  const envKeys = ref([]);
  const envValues = ref({});
  const customEnvVars = ref([]);
  const deployTarget = ref('docker');
  const deploying = ref(false);
  const deployStageIndex = ref(-1);

  function setStep(step) {
    if (step >= 1 && step <= 5) {
      currentStep.value = step;
      if (step > maxReachedStep.value) {
        maxReachedStep.value = step;
      }
    }
  }

  function setLaravelViews(views) {
    const allowed = new Set(['blade', 'vue', 'react']);
    const normalized = Array.from(
      new Set((Array.isArray(views) ? views : []).map((v) => String(v).toLowerCase()).filter((v) => allowed.has(v))),
    );
    laravelViews.value = normalized;
  }

  function setRequestedDbName(name) {
    requestedDbName.value = String(name ?? '');
  }

  function setProvisionedDb(info) {
    provisionedDb.value = info || null;
  }

  function syncEnvPresetForStack(stackSlug) {
    useDatabase.value = isDatabaseStackByDefault(stackSlug);
    const preset = getDefaultEnvKeysForStack(stackSlug);
    envKeys.value = preset;

    const nextValues = { ...envValues.value };
    for (const item of preset) {
      if (nextValues[item.key] === undefined) {
        nextValues[item.key] = item.defaultValue ?? '';
      }
    }
    envValues.value = nextValues;
  }

  function setDbEngine(engine) {
    const chosen = APPROVED_DB_ENGINES.find((item) => item.value === engine) || APPROVED_DB_ENGINES[0];
    dbEngine.value = chosen.value;
    envValues.value = {
      ...envValues.value,
      DB_CONNECTION: chosen.value,
      DB_PORT: chosen.defaultPort,
    };
  }

  function applyDetectedEnv(detectedEnv) {
    detectedEnvSource.value = detectedEnv?.source ?? null;
    const vars = Array.isArray(detectedEnv?.vars) ? detectedEnv.vars : [];
    if (vars.length === 0) return;

    const presetKeySet = new Set(envKeys.value.map((item) => item.key.toUpperCase()));
    const nextValues = { ...envValues.value };
    const nextCustom = [...customEnvVars.value];
    const customMap = new Map(
      nextCustom.map((row, idx) => [String(row.key ?? '').trim().toUpperCase(), idx]),
    );

    for (const item of vars) {
      const key = String(item.key ?? '').trim().toUpperCase();
      const val = String(item.value ?? '');
      if (!key) continue;

      if (key === 'DB_CONNECTION') {
        dbEngine.value = /pgsql|postgres/i.test(val) ? 'pgsql' : 'mysql';
        nextValues.DB_CONNECTION = dbEngine.value;
        continue;
      }

      if (key === 'DB_DATABASE' && val.trim() !== '') {
        useDatabase.value = true;
      }

      if (presetKeySet.has(key)) {
        nextValues[key] = val;
      } else if (customMap.has(key)) {
        const idx = customMap.get(key);
        nextCustom[idx] = { ...nextCustom[idx], value: val, is_secret: Boolean(item.is_secret) };
      } else {
        customMap.set(key, nextCustom.length);
        nextCustom.push({
          id: `env-${key}-${Math.random().toString(36).slice(2, 6)}`,
          key,
          value: val,
          is_secret: Boolean(item.is_secret),
        });
      }
    }

    envValues.value = nextValues;
    customEnvVars.value = nextCustom;
  }

  function loadDraftApplication(app) {
    reset();
    if (!app) return;
    draftApplicationId.value = app.id;
    appName.value = app.name ?? '';
    appDescription.value = app.description ?? '';
    selectedStackSlug.value = app.stack_slug || 'laravel';
    setLaravelViews(Array.isArray(app.laravel_views) && app.laravel_views.length > 0 ? app.laravel_views : ['blade']);
    syncEnvPresetForStack(selectedStackSlug.value);
    if (app.active_version && app.active_version !== '—') {
      uploadedVersionTag.value = app.active_version;
      uploadAttemptCount.value = Array.isArray(app.versions) ? app.versions.length : 1;
    }
    const targetStep = app.versions?.some((v) => v.status === 'validated') ? 5 : 4;
    maxReachedStep.value = targetStep;
    currentStep.value = targetStep;
  }

  function setDraftApplication(id) {
    draftApplicationId.value = id;
  }

  function setUploadedFile(file) {
    uploadedFile.value = file ? { name: file.name, size: file.size } : null;
  }

  function setUploadedVersion(versionObj) {
    uploadedVersionId.value = versionObj?.id ?? null;
    uploadedVersionTag.value = versionObj?.version ?? '';
  }

  function nextDraftVersionTag() {
    const tag = `v1.0.${uploadAttemptCount.value}`;
    uploadAttemptCount.value += 1;
    return tag;
  }

  function setValidationResult(result) {
    validationResult.value = result;
  }

  function clearValidation() {
    uploadedFile.value = null;
    uploadedVersionId.value = null;
    uploadedVersionTag.value = '';
    validationResult.value = null;
    detectedEnvSource.value = null;
  }

  function setEnvValue(key, value) {
    envValues.value = {
      ...envValues.value,
      [key]: value,
    };
  }

  function addCustomEnvVar() {
    customEnvVars.value = [
      ...customEnvVars.value,
      {
        id: `custom-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        key: '',
        value: '',
        is_secret: false,
      },
    ];
  }

  function updateCustomEnvVar(id, patch) {
    customEnvVars.value = customEnvVars.value.map((row) =>
      row.id === id ? { ...row, ...patch } : row,
    );
  }

  function removeCustomEnvVar(id) {
    customEnvVars.value = customEnvVars.value.filter((row) => row.id !== id);
  }

  function reset() {
    currentStep.value = 1;
    maxReachedStep.value = 1;
    appName.value = '';
    appDescription.value = '';
    selectedStackSlug.value = 'laravel';
    laravelViews.value = ['blade'];
    draftApplicationId.value = null;
    uploadedFile.value = null;
    uploadedVersionId.value = null;
    uploadedVersionTag.value = '';
    uploadAttemptCount.value = 0;
    validationResult.value = null;
    useDatabase.value = true;
    dbEngine.value = 'mysql';
    requestedDbName.value = '';
    provisionedDb.value = null;
    detectedEnvSource.value = null;
    envKeys.value = [];
    envValues.value = {};
    customEnvVars.value = [];
    deployTarget.value = 'docker';
    deploying.value = false;
    deployStageIndex.value = -1;
  }

  return {
    currentStep,
    maxReachedStep,
    appName,
    appDescription,
    selectedStackSlug,
    laravelViews,
    draftApplicationId,
    uploadedFile,
    uploadedVersionId,
    uploadedVersionTag,
    uploadAttemptCount,
    validationResult,
    useDatabase,
    dbEngine,
    requestedDbName,
    provisionedDb,
    detectedEnvSource,
    envKeys,
    envValues,
    customEnvVars,
    deployTarget,
    deploying,
    deployStageIndex,
    setStep,
    setLaravelViews,
    setRequestedDbName,
    setProvisionedDb,
    syncEnvPresetForStack,
    setDbEngine,
    applyDetectedEnv,
    loadDraftApplication,
    setDraftApplication,
    setUploadedFile,
    setUploadedVersion,
    nextDraftVersionTag,
    setValidationResult,
    clearValidation,
    setEnvValue,
    addCustomEnvVar,
    updateCustomEnvVar,
    removeCustomEnvVar,
    reset,
  };
});
