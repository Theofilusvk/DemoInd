import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { useAuthStore } from '@/stores/auth';
import { filterDeployments } from '@/utils/deploymentHelpers';

export const useDeploymentsStore = defineStore('deployments', () => {
  const items = ref([]);
  const loading = ref(false);
  const error = ref('');
  const actionLoadingId = ref(null);
  const searchQuery = ref('');
  const statusFilter = ref('all');
  const loadedForUserId = ref(null);

  const authStore = useAuthStore();

  const filteredItems = computed(() =>
    filterDeployments(items.value, {
      query: searchQuery.value,
      status: statusFilter.value,
    }),
  );

  const statusCounts = computed(() => {
    const counts = {
      all: items.value.length,
      draft: 0,
      success: 0,
      running: 0,
      queued: 0,
      failed: 0,
      stopped: 0,
    };
    for (const item of items.value) {
      if (item.status in counts) {
        counts[item.status] += 1;
      }
    }
    return counts;
  });

  function currentUserId() {
    return authStore.user?.id ?? null;
  }

  function replaceItem(updated) {
    items.value = items.value.map((item) => (item.id === updated.id ? updated : item));
  }

  async function fetchDeployments(force = false) {
    const uid = currentUserId();
    if (!uid) return;
    if (!force && loadedForUserId.value === uid) {
      return;
    }

    loading.value = true;
    error.value = '';
    try {
      items.value = await applicationApi.list();
      loadedForUserId.value = uid;
    } catch (err) {
      error.value = extractApiError(err, 'Gagal memuat daftar aplikasi. Coba muat ulang beberapa saat lagi.');
    } finally {
      loading.value = false;
    }
  }

  async function createApplication(payload) {
    try {
      const application = await applicationApi.create(payload);
      items.value = [application, ...items.value];
      loadedForUserId.value = currentUserId();
      return { ok: true, application };
    } catch (err) {
      return {
        ok: false,
        message: extractApiError(err, 'Gagal menyimpan aplikasi baru.'),
      };
    }
  }

  async function updateApplication(id, payload) {
    actionLoadingId.value = id;
    try {
      const application = await applicationApi.update(id, payload);
      replaceItem(application);
      return { ok: true, application };
    } catch (err) {
      return {
        ok: false,
        message: extractApiError(err, 'Gagal memperbarui informasi aplikasi.'),
      };
    } finally {
      actionLoadingId.value = null;
    }
  }

  async function deleteApplication(id) {
    actionLoadingId.value = id;
    try {
      await applicationApi.remove(id);
      items.value = items.value.filter((item) => item.id !== id);
      return { ok: true };
    } catch (err) {
      return {
        ok: false,
        message: extractApiError(err, 'Gagal menghapus aplikasi.'),
      };
    } finally {
      actionLoadingId.value = null;
    }
  }

  async function deployApplication(
    appId,
    { target = 'docker', app_version_id = null, use_database = undefined, db_engine = undefined } = {},
  ) {
    actionLoadingId.value = appId;
    try {
      const payload = { target: 'docker' };
      if (app_version_id) {
        payload.app_version_id = app_version_id;
      }
      if (typeof use_database === 'boolean') {
        payload.use_database = use_database;
      }
      if (db_engine) {
        payload.db_engine = db_engine;
      }
      const res = await applicationApi.triggerDeploy(appId, payload);
      const updatedApp = await applicationApi.get(appId);
      replaceItem(updatedApp);
      return {
        ok: true,
        deployment: updatedApp,
        record: res.deployment,
        logs: res.logs ?? [],
      };
    } catch (err) {
      try {
        const refreshed = await applicationApi.get(appId);
        replaceItem(refreshed);
      } catch {
        // Ignore refresh error when app itself failed to load.
      }
      return {
        ok: false,
        message: extractApiError(err, 'Gagal menjalankan container Docker aplikasi.'),
      };
    } finally {
      actionLoadingId.value = null;
    }
  }

  async function stopDeployment(appId) {
    actionLoadingId.value = appId;
    try {
      const res = await applicationApi.stopDeployment(appId);
      const updatedApp = await applicationApi.get(appId);
      replaceItem(updatedApp);
      return {
        ok: true,
        deployment: updatedApp,
        logs: res.logs ?? [],
      };
    } catch (err) {
      return {
        ok: false,
        message: extractApiError(err, 'Gagal menghentikan layanan aplikasi.'),
      };
    } finally {
      actionLoadingId.value = null;
    }
  }

  async function uploadNewVersion(appId, { file, version = 'latest', notes }, onUploadProgress) {
    actionLoadingId.value = appId;
    try {
      const createdVersion = await applicationApi.uploadVersion(
        appId,
        { file, version, notes },
        onUploadProgress,
      );
      const [validation, updatedApp] = await Promise.all([
        applicationApi.getValidations(createdVersion.id),
        applicationApi.get(appId),
      ]);
      replaceItem(updatedApp);
      return {
        ok: true,
        deployment: updatedApp,
        version: createdVersion,
        validation,
      };
    } catch (err) {
      return {
        ok: false,
        message: extractApiError(err, 'Gagal mengunggah versi baru.'),
      };
    } finally {
      actionLoadingId.value = null;
    }
  }

  function resetFilters() {
    searchQuery.value = '';
    statusFilter.value = 'all';
  }

  function resetState() {
    items.value = [];
    loadedForUserId.value = null;
    error.value = '';
    resetFilters();
  }

  return {
    items,
    loading,
    error,
    actionLoadingId,
    searchQuery,
    statusFilter,
    filteredItems,
    statusCounts,
    fetchDeployments,
    createApplication,
    updateApplication,
    deleteApplication,
    deployApplication,
    stopDeployment,
    uploadNewVersion,
    resetFilters,
    resetState,
  };
});
