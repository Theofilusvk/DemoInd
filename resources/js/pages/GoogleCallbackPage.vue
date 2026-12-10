<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Loader2, XCircle } from 'lucide-vue-next';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { UiButton } from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const toastStore = useToastStore();

const error = ref('');

onMounted(async () => {
  const code = typeof route.query.code === 'string' ? route.query.code : '';
  if (!code) {
    error.value = 'Kode autentikasi Google tidak ditemukan.';
    return;
  }

  const result = await authStore.exchangeGoogleCode(code);
  if (!result.ok) {
    error.value = result.message;
    toastStore.push({
      title: 'Login Google gagal',
      description: result.message,
      variant: 'error',
    });
    return;
  }

  toastStore.push({
    title: `Selamat datang, ${result.user.name}`,
    description: 'Anda berhasil masuk menggunakan akun Google.',
    variant: 'success',
  });
  router.replace('/app');
});
</script>

<template>
  <AuthLayout>
    <div class="space-y-5 text-center py-6">
      <template v-if="!error">
        <Loader2 class="h-8 w-8 mx-auto animate-spin text-(--ink-900)" aria-hidden="true" />
        <div class="space-y-1">
          <h1 class="text-xl font-semibold text-(--ink-900)">Menyelesaikan login Google...</h1>
          <p class="text-sm text-(--ink-500)">Mohon tunggu sebentar, kami sedang menyiapkan sesi Anda.</p>
        </div>
      </template>

      <template v-else>
        <XCircle class="h-9 w-9 mx-auto text-(--status-error-text)" aria-hidden="true" />
        <div class="space-y-1">
          <h1 class="text-xl font-semibold text-(--ink-900)">Login Google Gagal</h1>
          <p class="text-sm text-(--status-error-text)">{{ error }}</p>
        </div>
        <UiButton to="/login" variant="primary" size="md">
          Kembali ke halaman Masuk
        </UiButton>
      </template>
    </div>
  </AuthLayout>
</template>
