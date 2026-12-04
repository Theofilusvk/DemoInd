import { defineStore } from 'pinia';
import { ref } from 'vue';
import {
  getDefaultEnvKeysForStack,
  isDatabaseStackByDefault,
} from '@/utils/submissionHelpers';

export const useWizardStore = defineStore('wizard', () => {
  const currentStep = ref(1);
  const maxReachedStep = ref(1);
  const appName = ref('');
  const appDescription = ref('');
  const selectedStackSlug = ref('laravel');
  const draftApplicationId = ref(null);
  const uploadedFile = ref(null); // { name: string, size: number } | null
  const uploadedVersionId = ref(null);
  const uploadedVersionTag = ref('');
  const uploadAttemptCount = ref(0);
  const validationResult = ref(null);
  const useDatabase = ref(true);
  const envKeys = ref([]);
  const envValues = ref({});
  const customEnvVars = ref([]);
  const deployTarget = ref('vps');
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
    draftApplicationId.value = null;
    uploadedFile.value = null;
    uploadedVersionId.value = null;
    uploadedVersionTag.value = '';
    uploadAttemptCount.value = 0;
    validationResult.value = null;
    useDatabase.value = true;
    envKeys.value = [];
    envValues.value = {};
    customEnvVars.value = [];
    deployTarget.value = 'vps';
    deploying.value = false;
    deployStageIndex.value = -1;
  }

  return {
    currentStep,
    maxReachedStep,
    appName,
    appDescription,
    selectedStackSlug,
    draftApplicationId,
    uploadedFile,
    uploadedVersionId,
    uploadedVersionTag,
    uploadAttemptCount,
    validationResult,
    useDatabase,
    envKeys,
    envValues,
    customEnvVars,
    deployTarget,
    deploying,
    deployStageIndex,
    setStep,
    syncEnvPresetForStack,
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
