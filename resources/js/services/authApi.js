import { http } from '@/services/http';

function extractError(error, fallback) {
  const data = error.response?.data;
  const firstField = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
  return firstField || data?.message || fallback;
}

export const authApi = {
  async getProviders() {
    try {
      const { data } = await http.get('/auth/providers');
      return data.data;
    } catch {
      return { google_enabled: true, email_verification_required: true };
    }
  },

  async login(credentials) {
    try {
      const { data } = await http.post('/auth/login', credentials);
      return { ok: true, user: data.data.user, token: data.data.token };
    } catch (error) {
      const status = error.response?.status;
      const data = error.response?.data;
      if (status === 403 && data?.code === 'EMAIL_NOT_VERIFIED') {
        return {
          ok: false,
          code: 'EMAIL_NOT_VERIFIED',
          email: data.email || credentials.email,
          message: data.message || 'Email Anda belum diverifikasi.',
        };
      }
      if (status === 403 && data?.code === 'ADMIN_LOGIN_REQUIRED') {
        return {
          ok: false,
          code: 'ADMIN_LOGIN_REQUIRED',
          message: data.message || 'Akun administrator hanya dapat masuk melalui halaman login admin.',
        };
      }
      return { ok: false, message: extractError(error, 'Email atau kata sandi salah.') };
    }
  },

  async adminLogin(credentials) {
    try {
      const { data } = await http.post('/auth/admin/login', credentials);
      return { ok: true, user: data.data.user, token: data.data.token };
    } catch (error) {
      const data = error.response?.data;
      return {
        ok: false,
        code: data?.code || null,
        message: extractError(error, 'Email atau kata sandi admin salah.'),
      };
    }
  },

  async register(payload) {
    try {
      const { data } = await http.post('/auth/register', payload);
      return {
        ok: true,
        user: data.data.user,
        requires_verification: Boolean(data.data.requires_verification),
        mail_sent: Boolean(data.data.mail_sent),
        message: data.message,
      };
    } catch (error) {
      return { ok: false, message: extractError(error, 'Registrasi gagal.') };
    }
  },

  async resendVerification(email) {
    try {
      const { data } = await http.post('/auth/email/resend', { email });
      return {
        ok: true,
        mail_sent: Boolean(data.data?.mail_sent),
        message: data.message,
      };
    } catch (error) {
      return { ok: false, message: extractError(error, 'Gagal mengirim ulang email verifikasi.') };
    }
  },

  async verifyEmail({ id, hash, expires, signature }) {
    try {
      const { data } = await http.get(`/auth/email/verify/${id}/${hash}`, {
        params: { expires, signature },
      });
      return {
        ok: true,
        user: data.data.user,
        token: data.data.token,
        message: data.message,
      };
    } catch (error) {
      return { ok: false, message: extractError(error, 'Tautan verifikasi tidak valid atau kedaluwarsa.') };
    }
  },

  async exchangeGoogleCode(code) {
    try {
      const { data } = await http.post('/auth/google/exchange', { code });
      return {
        ok: true,
        user: data.data.user,
        token: data.data.token,
      };
    } catch (error) {
      return { ok: false, message: extractError(error, 'Sesi login Google tidak valid atau kedaluwarsa.') };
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
