import { http } from '@/services/http';
import { formatWibTimestamp } from '@/utils/deploymentHelpers';

export function extractApiError(err, fallback = 'Terjadi kesalahan saat memproses permintaan.') {
  const data = err?.response?.data;
  const firstField = data?.errors ? Object.values(data.errors)[0] : null;
  const firstError = Array.isArray(firstField) ? firstField[0] : firstField;
  return firstError || data?.message || fallback;
}

const mapApplication = (app) => {
  const timestamp = app.current_version?.created_at || app.created_at;
  return {
    ...app,
    stack: app.stack?.name ?? 'Unknown',
    stack_slug: app.stack?.slug ?? '',
    url: `https://${app.subdomain || app.slug}.domain.com`,
    active_version: app.current_version?.version ?? app.active_version ?? '—',
    last_deployed_at: timestamp ? formatWibTimestamp(new Date(timestamp)) : '—',
    versions: Array.isArray(app.versions) ? app.versions : [],
    logs: Array.isArray(app.logs) ? app.logs : [],
  };
};

export const applicationApi = {
  async list() {
    const { data } = await http.get('/applications');
    return (data.data ?? []).map(mapApplication);
  },

  async get(id) {
    const { data } = await http.get(`/applications/${id}`);
    return mapApplication(data.data);
  },

  async create(payload) {
    const { data } = await http.post('/applications', payload);
    return mapApplication(data.data);
  },

  async update(id, payload) {
    const { data } = await http.put(`/applications/${id}`, payload);
    return mapApplication(data.data);
  },

  async remove(id) {
    await http.delete(`/applications/${id}`);
  },

  async listEnvVars(appId) {
    const { data } = await http.get(`/applications/${appId}/env-vars`);
    return data.data ?? [];
  },

  async createEnvVar(appId, payload) {
    const { data } = await http.post(`/applications/${appId}/env-vars`, payload);
    return data.data;
  },

  async updateEnvVar(envVarId, payload) {
    const { data } = await http.put(`/env-vars/${envVarId}`, payload);
    return data.data;
  },

  async deleteEnvVar(envVarId) {
    await http.delete(`/env-vars/${envVarId}`);
  },

  async listVersions(appId) {
    const { data } = await http.get(`/applications/${appId}/versions`);
    return data.data ?? [];
  },

  async uploadVersion(appId, { file, version, notes }, onUploadProgress) {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('version', version);
    if (notes && String(notes).trim()) {
      formData.append('notes', String(notes).trim());
    }

    const { data } = await http.post(`/applications/${appId}/versions`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress,
    });
    return data.data;
  },

  async getVersion(versionId) {
    const { data } = await http.get(`/versions/${versionId}`);
    return data.data;
  },

  async getValidations(versionId) {
    const { data } = await http.get(`/versions/${versionId}/validations`);
    return data.data;
  },

  async runValidation(versionId) {
    const { data } = await http.post(`/versions/${versionId}/validate`);
    return data.data;
  },
};
