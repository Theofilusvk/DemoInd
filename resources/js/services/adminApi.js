import { http } from '@/services/http';

export const adminApi = {
  async getAnalytics() {
    const { data } = await http.get('/admin/analytics');
    return data.data;
  },

  async listUsers(params = {}) {
    const { data } = await http.get('/admin/users', { params });
    return data.data ?? [];
  },

  async createUser(payload) {
    const { data } = await http.post('/admin/users', payload);
    return data.data;
  },

  async updateUser(id, payload) {
    const { data } = await http.put(`/admin/users/${id}`, payload);
    return data.data;
  },

  async deleteUser(id) {
    await http.delete(`/admin/users/${id}`);
  },
};
