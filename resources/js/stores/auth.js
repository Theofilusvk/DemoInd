import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { authApi } from '@/services/authApi';
import { TOKEN_KEY } from '@/services/http';

const SESSION_USER_KEY = 'demoind_auth_user';
const PENDING_EMAIL_KEY = 'demoind_pending_verify_email';

function readStoredUser() {
  try {
    const raw = sessionStorage.getItem(SESSION_USER_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref(readStoredUser());
  const token = ref(sessionStorage.getItem(TOKEN_KEY) || '');
  const pendingVerificationEmail = ref(sessionStorage.getItem(PENDING_EMAIL_KEY) || '');

  const isAuthenticated = computed(() => Boolean(user.value && token.value));
  const isAdmin = computed(() => user.value?.role === 'admin');

  function setToken(nextToken) {
    token.value = nextToken || '';
    if (nextToken) sessionStorage.setItem(TOKEN_KEY, nextToken);
    else sessionStorage.removeItem(TOKEN_KEY);
  }

  function setUser(nextUser) {
    user.value = nextUser;
    if (nextUser) sessionStorage.setItem(SESSION_USER_KEY, JSON.stringify(nextUser));
    else sessionStorage.removeItem(SESSION_USER_KEY);
  }

  function setPendingVerificationEmail(email) {
    pendingVerificationEmail.value = email || '';
    if (email) sessionStorage.setItem(PENDING_EMAIL_KEY, email);
    else sessionStorage.removeItem(PENDING_EMAIL_KEY);
  }

  async function login(credentials) {
    const result = await authApi.login(credentials);
    if (result.ok) {
      setToken(result.token);
      setUser(result.user);
      setPendingVerificationEmail('');
    } else if (result.code === 'EMAIL_NOT_VERIFIED') {
      setPendingVerificationEmail(result.email || credentials.email);
    }
    return result;
  }

  async function adminLogin(credentials) {
    const result = await authApi.adminLogin(credentials);
    if (result.ok) {
      setToken(result.token);
      setUser(result.user);
      setPendingVerificationEmail('');
    }
    return result;
  }

  async function register(payload) {
    const result = await authApi.register(payload);
    if (result.ok && result.requires_verification) {
      setPendingVerificationEmail(result.user?.email || payload.email);
    }
    return result;
  }

  async function resendVerificationEmail(email) {
    return authApi.resendVerification(email);
  }

  async function verifyEmailLink(params) {
    const result = await authApi.verifyEmail(params);
    if (result.ok) {
      setToken(result.token);
      setUser(result.user);
      setPendingVerificationEmail('');
    }
    return result;
  }

  async function exchangeGoogleCode(code) {
    const result = await authApi.exchangeGoogleCode(code);
    if (result.ok) {
      setToken(result.token);
      setUser(result.user);
      setPendingVerificationEmail('');
    }
    return result;
  }

  async function fetchMe() {
    if (!token.value) return;
    try {
      setUser(await authApi.me());
    } catch {
      setToken('');
      setUser(null);
    }
  }

  async function logout() {
    try {
      if (token.value) await authApi.logout();
    } finally {
      setToken('');
      setUser(null);
    }
  }

  return {
    user,
    token,
    pendingVerificationEmail,
    isAuthenticated,
    isAdmin,
    setUser,
    setToken,
    setPendingVerificationEmail,
    login,
    adminLogin,
    register,
    resendVerificationEmail,
    verifyEmailLink,
    exchangeGoogleCode,
    fetchMe,
    logout,
  };
});
