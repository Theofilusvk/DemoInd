<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { AlertTriangle, XCircle, Mail } from 'lucide-vue-next';
import { UiButton, UiInput } from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { validateLoginForm } from '@/utils/authValidation';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const toastStore = useToastStore();

const form = reactive({
  email: typeof route.query.email === 'string' ? route.query.email : '',
  password: '',
});

const fieldErrors = reactive({
  email: '',
  password: '',
});

const touched = reactive({
  email: false,
  password: false,
});

const submitting = ref(false);
const serverError = ref('');
const adminLoginRequired = ref(false);
const unverifiedEmail = ref('');
const resending = ref(false);
const resendSuccessMessage = ref('');

onMounted(() => {
  if (typeof route.query.oauth_error === 'string' && route.query.oauth_error) {
    serverError.value = route.query.oauth_error;
  }
  if (route.query.verified === '1') {
    toastStore.push({
      title: 'Email berhasil diverifikasi',
      description: 'Silakan masuk menggunakan akun Anda.',
      variant: 'success',
    });
  }
});

function validateField(field) {
  touched[field] = true;
  const { errors } = validateLoginForm(form);
  fieldErrors[field] = errors[field];
}

function handleFieldUpdate(field, value) {
  form[field] = value;
  serverError.value = '';
  adminLoginRequired.value = false;
  if (field === 'email') {
    unverifiedEmail.value = '';
    resendSuccessMessage.value = '';
  }
  if (touched[field]) {
    const { errors } = validateLoginForm(form);
    fieldErrors[field] = errors[field];
  }
}

async function handleSubmit() {
  serverError.value = '';
  adminLoginRequired.value = false;
  unverifiedEmail.value = '';
  resendSuccessMessage.value = '';
  touched.email = true;
  touched.password = true;

  const validation = validateLoginForm(form);
  fieldErrors.email = validation.errors.email;
  fieldErrors.password = validation.errors.password;

  if (!validation.valid) {
    return;
  }

  submitting.value = true;
  try {
    const result = await authStore.login({
      email: form.email,
      password: form.password,
    });

    if (!result.ok) {
      if (result.code === 'EMAIL_NOT_VERIFIED') {
        unverifiedEmail.value = result.email || form.email.trim();
        return;
      }
      if (result.code === 'ADMIN_LOGIN_REQUIRED') {
        adminLoginRequired.value = true;
      }
      serverError.value = result.message;
      return;
    }

    toastStore.push({
      title: `Selamat datang, ${result.user.name}`,
      description: 'Anda berhasil masuk ke dashboard DemoInd.',
      variant: 'success',
    });

    const redirectPath =
      typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
        ? route.query.redirect
        : '/app';

    router.push(redirectPath);
  } finally {
    submitting.value = false;
  }
}

async function handleResendVerification() {
  if (!unverifiedEmail.value || resending.value) return;
  resending.value = true;
  resendSuccessMessage.value = '';
  try {
    const result = await authStore.resendVerificationEmail(unverifiedEmail.value);
    if (result.ok) {
      resendSuccessMessage.value = result.message;
      toastStore.push({
        title: 'Email verifikasi dikirim ulang',
        description: result.message,
        variant: 'info',
      });
    } else {
      serverError.value = result.message;
    }
  } finally {
    resending.value = false;
  }
}

function handleGoogleLogin() {
  window.location.href = '/api/auth/google/redirect';
}
</script>

<template>
  <form class="space-y-6" novalidate @submit.prevent="handleSubmit">
    <div class="space-y-1.5">
      <h1 class="text-2xl font-semibold text-(--ink-900)">
        Masuk ke akun Anda
      </h1>
      <p class="text-sm text-(--ink-700)">
        Lanjutkan pengelolaan deployment dan riwayat rilis aplikasi Anda.
      </p>
    </div>

    <!-- Peringatan email belum diverifikasi + tombol Kirim ulang email -->
    <div
      v-if="unverifiedEmail"
      role="alert"
      class="rounded-md border border-(--status-warning-text)/35 bg-(--status-warning-bg) p-4 space-y-3"
    >
      <div class="flex items-start gap-2.5">
        <AlertTriangle class="h-4 w-4 text-(--status-warning-text) shrink-0 mt-0.5" aria-hidden="true" />
        <div class="space-y-1 text-sm">
          <p class="font-semibold text-(--status-warning-text)">
            Email belum diverifikasi
          </p>
          <p class="text-xs text-(--ink-900) leading-relaxed">
            Akun <code class="font-mono font-medium">{{ unverifiedEmail }}</code> belum aktif.
            Cek kotak masuk Anda lalu klik tautan verifikasi sebelum masuk.
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2.5 pl-6">
        <UiButton
          variant="outline"
          size="sm"
          :loading="resending"
          @click="handleResendVerification"
        >
          <Mail class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Kirim ulang email</span>
        </UiButton>
        <RouterLink
          to="/verify-email"
          class="text-xs font-medium text-(--ink-900) underline underline-offset-4 hover:text-(--ink-700)"
        >
          Buka halaman verifikasi
        </RouterLink>
      </div>

      <p
        v-if="resendSuccessMessage"
        class="pl-6 text-xs font-medium text-(--status-success-text)"
      >
        {{ resendSuccessMessage }}
      </p>
    </div>

    <!-- Pesan error kredensial / OAuth -->
    <div
      v-else-if="serverError"
      role="alert"
      class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) p-3.5 flex items-start gap-2.5 text-sm"
    >
      <XCircle class="h-4 w-4 text-(--status-error-text) shrink-0 mt-0.5" aria-hidden="true" />
      <div class="space-y-1.5">
        <p class="text-xs font-medium text-(--status-error-text) leading-relaxed">
          {{ serverError }}
        </p>
        <RouterLink
          v-if="adminLoginRequired"
          to="/admin/login"
          class="inline-block text-xs font-semibold text-(--ink-900) underline underline-offset-4 hover:text-(--ink-700)"
        >
          Buka halaman login admin →
        </RouterLink>
      </div>
    </div>

    <div class="space-y-4">
      <UiInput
        :model-value="form.email"
        label="Email"
        name="email"
        type="email"
        autocomplete="email"
        placeholder="nama@contoh.id"
        :error="fieldErrors.email"
        required
        @update:model-value="handleFieldUpdate('email', $event)"
        @blur="validateField('email')"
      />

      <UiInput
        :model-value="form.password"
        label="Kata sandi"
        name="password"
        type="password"
        autocomplete="current-password"
        placeholder="Masukkan kata sandi"
        :password-toggle="true"
        :error="fieldErrors.password"
        required
        @update:model-value="handleFieldUpdate('password', $event)"
        @blur="validateField('password')"
      />
    </div>

    <div class="space-y-3">
      <UiButton
        type="submit"
        variant="primary"
        size="lg"
        :loading="submitting"
        class="w-full"
      >
        Masuk
      </UiButton>

      <div class="relative flex items-center py-1">
        <div class="grow border-t border-(--border)" />
        <span class="mx-3 shrink text-xs uppercase tracking-wide text-(--ink-500)">atau</span>
        <div class="grow border-t border-(--border)" />
      </div>

      <UiButton
        type="button"
        variant="outline"
        size="lg"
        class="w-full bg-(--card)"
        @click="handleGoogleLogin"
      >
        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
          <path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.09.73-2.48 1.16-4.22 1.16-3.24 0-5.99-2.19-6.97-5.13H1.02v3.14C3.03 21.15 7.21 24 12 24Z" />
          <path fill="#FBBC05" d="M5.03 14.02A7.2 7.2 0 0 1 4.65 12c0-.7.13-1.38.38-2.02V6.84H1.02A11.98 11.98 0 0 0 0 12c0 1.94.46 3.77 1.02 5.16l4.01-3.14Z" />
          <path fill="#EA4335" d="M12 4.75c1.79 0 3.4.62 4.67 1.82l3.5-3.5C18.07 1.19 15.3 0 12 0 7.21 0 3.03 2.85 1.02 6.84l4.01 3.14c.98-2.94 3.73-5.23 6.97-5.23Z" />
        </svg>
        <span>Masuk dengan Google</span>
      </UiButton>
    </div>

    <p class="text-sm text-(--ink-700) text-center">
      Belum punya akun?
      <RouterLink
        to="/register"
        class="font-semibold text-(--ink-900) underline underline-offset-4 hover:text-(--ink-700)"
      >
        Daftar sekarang
      </RouterLink>
    </p>
  </form>
</template>
