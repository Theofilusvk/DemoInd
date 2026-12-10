<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import DeploymentTab from '@/components/deployments/DeploymentTab.vue';
import DraftLeaveDialog from '@/components/submission/DraftLeaveDialog.vue';
import SubmissionTab from '@/components/submission/SubmissionTab.vue';
import { useAuthStore } from '@/stores/auth';
import { useDeploymentsStore } from '@/stores/deployments';
import { useToastStore } from '@/stores/toast';
import { useWizardStore } from '@/stores/wizard';
import { slugifyAppName } from '@/utils/submissionHelpers';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const deploymentsStore = useDeploymentsStore();
const toastStore = useToastStore();
const wizardStore = useWizardStore();

function resolveTab(rawTab) {
  return rawTab === 'submission' ? 'submission' : 'deployment';
}

const activeTab = ref(resolveTab(route.query.tab));
const submissionRef = ref(null);

const leaveDialogOpen = ref(false);
const savingDraft = ref(false);
const pendingAction = ref(null);
const bypassLeaveGuard = ref(false);

const hasUnsavedSubmission = computed(
  () =>
    activeTab.value === 'submission' &&
    !wizardStore.deploying &&
    (Boolean(wizardStore.appName.trim()) ||
      Boolean(wizardStore.appDescription.trim()) ||
      Boolean(wizardStore.uploadedFile) ||
      Boolean(wizardStore.draftApplicationId) ||
      wizardStore.currentStep > 1),
);

const canSaveDraft = computed(
  () => slugifyAppName(wizardStore.appName.trim()).length >= 3,
);

function executePendingLeave(action) {
  if (!action) return;
  if (action.type === 'tab') {
    activeTab.value = action.tab;
  } else if (action.type === 'route') {
    bypassLeaveGuard.value = true;
    router.push(action.fullPath);
  }
}

function handleTabRequest(nextTab) {
  if (nextTab === activeTab.value) return;
  if (hasUnsavedSubmission.value && nextTab !== 'submission') {
    pendingAction.value = { type: 'tab', tab: nextTab };
    leaveDialogOpen.value = true;
    return;
  }
  activeTab.value = nextTab;
}

async function handleSaveAndLeave() {
  if (!submissionRef.value) return;
  savingDraft.value = true;
  try {
    const res = await submissionRef.value.saveDraftNow();
    if (!res?.ok) {
      toastStore.push({
        title: 'Gagal menyimpan draft',
        description: res?.message || 'Periksa kembali data atau kuota akun Anda.',
        variant: 'error',
      });
      return;
    }

    const action = pendingAction.value;
    leaveDialogOpen.value = false;
    pendingAction.value = null;
    wizardStore.reset();
    toastStore.push({
      title: 'Draft tersimpan',
      description: 'Aplikasi tersimpan sebagai draft di daftar Deployment.',
      variant: 'success',
    });
    executePendingLeave(action);
  } finally {
    savingDraft.value = false;
  }
}

function handleDiscardAndLeave() {
  const action = pendingAction.value;
  leaveDialogOpen.value = false;
  pendingAction.value = null;
  wizardStore.reset();
  executePendingLeave(action);
}

function handleCancelLeave() {
  leaveDialogOpen.value = false;
  pendingAction.value = null;
}

function handleDeployed(app) {
  bypassLeaveGuard.value = true;
  if (app?.id) {
    router.push({ name: 'application-detail', params: { id: app.id } });
    return;
  }
  activeTab.value = 'deployment';
}

function handleBeforeUnload(event) {
  if (!hasUnsavedSubmission.value || bypassLeaveGuard.value) return;
  event.preventDefault();
  event.returnValue = '';
}

onBeforeRouteLeave((to) => {
  if (bypassLeaveGuard.value) {
    bypassLeaveGuard.value = false;
    return true;
  }
  if (hasUnsavedSubmission.value) {
    pendingAction.value = { type: 'route', fullPath: to.fullPath };
    leaveDialogOpen.value = true;
    return false;
  }
  return true;
});

watch(
  () => route.query.tab,
  (nextTab) => {
    const resolved = resolveTab(nextTab);
    if (resolved !== activeTab.value) {
      activeTab.value = resolved;
    }
  },
);

watch(activeTab, (nextTab) => {
  if (route.query.tab !== nextTab) {
    router.replace({ query: { ...route.query, tab: nextTab } });
  }
});

onMounted(() => {
  deploymentsStore.fetchDeployments();
  window.addEventListener('beforeunload', handleBeforeUnload);
});

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', handleBeforeUnload);
});

watch(
  () => authStore.user?.id,
  (nextId, prevId) => {
    if (nextId && nextId !== prevId) {
      deploymentsStore.fetchDeployments(true);
    }
  },
);
</script>

<template>
  <DashboardLayout
    :active-tab="activeTab"
    :deployment-count="deploymentsStore.items.length"
    @update:active-tab="handleTabRequest"
  >
    <DeploymentTab
      v-if="activeTab === 'deployment'"
      @go-submission="activeTab = 'submission'"
    />

    <SubmissionTab
      v-else
      ref="submissionRef"
      @deployed="handleDeployed"
    />

    <DraftLeaveDialog
      :open="leaveDialogOpen"
      :app-name="wizardStore.appName"
      :can-save-draft="canSaveDraft"
      :saving="savingDraft"
      @save-and-leave="handleSaveAndLeave"
      @discard-and-leave="handleDiscardAndLeave"
      @cancel="handleCancelLeave"
    />
  </DashboardLayout>
</template>
