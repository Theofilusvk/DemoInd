import { http } from '@/services/http';
import { formatWibTimestamp } from '@/utils/deploymentHelpers';

export function extractApiError(err, fallback = 'Terjadi kesalahan saat memproses permintaan.') {
  const data = err?.response?.data;
  const firstField = data?.errors ? Object.values(data.errors)[0] : null;
  const firstError = Array.isArray(firstField) ? firstField[0] : firstField;
  return firstError || data?.message || fallback;
}

const mapApplication = (app) => ({
  ...app,
  stack: app.stack?.name ?? 'Unknown',
  stack_slug: app.stack?.slug ?? '',
  url: `https://${app.subdomain || app.slug}.domain.com`,
  active_version: app.active_version ?? '—',
  last_deployed_at: app.created_at ? formatWibTimestamp(new Date(app.created_at)) : '—',
  versions: Array.isArray(app.versions) ? app.versions : [],
  logs: Array.isArray(app.logs) ? app.logs : [],
});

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
};
