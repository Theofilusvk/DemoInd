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
    try {
      if (email) {
        sessionStorage.setItem(PENDING_EMAIL_KEY, email);
      } else {
        sessionStorage.removeItem(PENDING_EMAIL_KEY);
      }
    } catch {
      // Abaikan jika sessionStorage tidak tersedia
    }
  }

  async function login(credentials) {
    const result = await authApi.login(credentials);
    if (result.ok) {
      setToken(result.token);
      setUser(result.user);
      setPendingVerificationEmail('');
    }
    return result;
  }

  async function register(payload) {
    return authApi.register(payload);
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
  user, token, pendingVerificationEmail, isAuthenticated,
  setUser, setToken, setPendingVerificationEmail,
  login, register, fetchMe, logout,
};
});
