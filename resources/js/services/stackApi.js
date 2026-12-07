import { http } from '@/services/http';

const mapStack = (s) => ({
  ...s,
  version: `${s.folder_guides_count ?? 0} panduan · ${s.rules_count ?? 0} aturan`,
});

const mapRule = (r) => ({
  ...r,
  label: r.message || r.value,
});

export const stackApi = {
  async list() {
    const { data } = await http.get('/stacks');
    return data.data.map(mapStack);
  },

  async create(payload) {
    const { data } = await http.post('/stacks', payload);
    return mapStack(data.data);
  },

  async update(id, payload) {
    const { data } = await http.put(`/stacks/${id}`, payload);
    return mapStack(data.data);
  },

  async remove(id) {
    await http.delete(`/stacks/${id}`);
  },

  async getFolderGuides(stackId) {
    const { data } = await http.get(`/stacks/${stackId}/folder-guides`);
    return data.data;
  },

  async createFolderGuide(stackId, payload) {
    const { data } = await http.post(`/stacks/${stackId}/folder-guides`, payload);
    return data.data;
  },

  async updateFolderGuide(id, payload) {
    const { data } = await http.put(`/folder-guides/${id}`, payload);
    return data.data;
  },

  async deleteFolderGuide(id) {
    await http.delete(`/folder-guides/${id}`);
  },

  async getRules(stackId) {
    const { data } = await http.get(`/stacks/${stackId}/rules`);
    return data.data.map(mapRule);
  },

  async createRule(stackId, payload) {
    const { data } = await http.post(`/stacks/${stackId}/rules`, payload);
    return mapRule(data.data);
  },

  async updateRule(id, payload) {
    const { data } = await http.put(`/rules/${id}`, payload);
    return mapRule(data.data);
  },

  async deleteRule(id) {
    await http.delete(`/rules/${id}`);
  },

  async downloadTemplate(stackId, appName = '') {
    const params = appName && String(appName).trim()
      ? { app_name: String(appName).trim() }
      : {};
    const response = await http.get(`/stacks/${stackId}/template`, {
      params,
      responseType: 'blob',
    });
    const disposition = response.headers?.['content-disposition'];
    const match = /filename\*?=(?:UTF-8'')?["']?([^"';]+)["']?/i.exec(String(disposition ?? ''));
    return {
      blob: response.data,
      filename: match?.[1] ? decodeURIComponent(match[1]) : `template-stack-${stackId}.zip`,
    };
  },
};
