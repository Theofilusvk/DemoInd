import { createRouter, createWebHistory } from 'vue-router';
import LandingPage from '@/pages/LandingPage.vue';
import GuidesPage from '@/pages/GuidesPage.vue';
import LoginPage from '@/pages/LoginPage.vue';
import RegisterPage from '@/pages/RegisterPage.vue';
import VerifyEmailPage from '@/pages/VerifyEmailPage.vue';
import GoogleCallbackPage from '@/pages/GoogleCallbackPage.vue';
import DashboardPage from '@/pages/DashboardPage.vue';
import ApplicationDetailPage from '@/pages/ApplicationDetailPage.vue';
import AdminLoginPage from '@/pages/AdminLoginPage.vue';
import AdminDashboardPage from '@/pages/AdminDashboardPage.vue';
import AdminUsersPage from '@/pages/AdminUsersPage.vue';
import { useAuthStore } from '@/stores/auth';

export const routes = [
  {
    path: '/',
    name: 'landing',
    component: LandingPage,
    meta: {
      title: 'DemoInd — Dari folder proyek sampai online, dipandu langkah demi langkah',
      layout: 'public',
    },
  },
  {
    path: '/panduan',
    name: 'guides',
    component: GuidesPage,
    meta: {
      title: 'Panduan — DemoInd',
      layout: 'public',
    },
  },
  {
    path: '/login',
    name: 'login',
    component: LoginPage,
    meta: {
      title: 'Masuk — DemoInd',
      layout: 'auth',
      guestOnly: true,
    },
  },
  {
    path: '/register',
    name: 'register',
    component: RegisterPage,
    meta: {
      title: 'Daftar — DemoInd',
      layout: 'auth',
      guestOnly: true,
    },
  },
  {
    path: '/verify-email',
    name: 'verify-email',
    component: VerifyEmailPage,
    meta: {
      title: 'Verifikasi Email — DemoInd',
      layout: 'auth',
    },
  },
  {
    path: '/auth/google/callback',
    name: 'google-callback',
    component: GoogleCallbackPage,
    meta: {
      title: 'Masuk dengan Google — DemoInd',
      layout: 'auth',
    },
  },
  {
    path: '/app',
    name: 'dashboard',
    component: DashboardPage,
    meta: {
      title: 'Dashboard — DemoInd',
      layout: 'dashboard',
      requiresAuth: true,
    },
  },
  {
    path: '/app/applications/:id',
    name: 'application-detail',
    component: ApplicationDetailPage,
    meta: {
      title: 'Detail Aplikasi — DemoInd',
      layout: 'dashboard',
      requiresAuth: true,
    },
  },
  {
    path: '/admin/login',
    name: 'admin-login',
    component: AdminLoginPage,
    meta: {
      title: 'Masuk Admin — DemoInd',
      layout: 'auth',
      guestOnly: true,
    },
  },
  {
    path: '/admin',
    name: 'admin-dashboard',
    component: AdminDashboardPage,
    meta: {
      title: 'Dashboard Admin — DemoInd',
      layout: 'dashboard',
      requiresAuth: true,
      requiresAdmin: true,
    },
  },
  {
    path: '/admin/users',
    name: 'admin-users',
    component: AdminUsersPage,
    meta: {
      title: 'Kelola Akun — DemoInd',
      layout: 'dashboard',
      requiresAuth: true,
      requiresAdmin: true,
    },
  },
  {
    path: '/admin/stacks',
    redirect: '/admin',
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to, _from, savedPosition) {
    if (savedPosition) {
      return savedPosition;
    }
    if (to.hash) {
      return { el: to.hash, behavior: 'smooth' };
    }
    return { top: 0 };
  },
});

router.beforeEach((to) => {
  const authStore = useAuthStore();

  if (to.meta?.requiresAuth && !authStore.isAuthenticated) {
    return {
      name: to.meta?.requiresAdmin ? 'admin-login' : 'login',
      query: { redirect: to.fullPath },
    };
  }

  if (to.meta?.requiresAdmin && !authStore.isAdmin) {
    return { name: 'dashboard' };
  }

  if (to.meta?.guestOnly && authStore.isAuthenticated) {
    return { name: authStore.isAdmin ? 'admin-dashboard' : 'dashboard' };
  }

  return true;
});

router.afterEach((to) => {
  if (to.meta?.title) {
    document.title = String(to.meta.title);
  }
});

export default router;
