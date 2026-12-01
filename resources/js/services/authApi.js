import { http } from '@/services/http';

function extractError(error, fallback) {
    const data = error.response?.data;
    const firstField = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    return firstField || data?.message || fallback;
}

export const authApi = {
    async login(credentials) {
        try {
            const { data } = await http.post('/auth/login', credentials);
            return { ok: true, user: data.data.user, token: data.data.token };
        } catch (error) {
            return { ok: false, message: extractError(error, 'Email atau kata sandi salah.') };
        }
    },

    async register(payload) {
        try {
            const { data } = await http.post('/auth/register', payload);
            return { ok: true, user: data.data };
        } catch (error) {
            return { ok: false, message: extractError(error, 'Registrasi gagal.') };
        }
    },

    async me() {
        const { data } = await http.get('/auth/me');
        return data.data;
    },

    async logout() {
        await http.post('/auth/logout');
    },
};