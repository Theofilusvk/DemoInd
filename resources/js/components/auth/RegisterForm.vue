<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { XCircle } from 'lucide-vue-next';
import { UiButton, UiInput } from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { validateRegisterForm } from '@/utils/authValidation';

const router = useRouter();
const authStore = useAuthStore();
const toastStore = useToastStore();

const form = reactive({
  name: '',
  email: '',
  password: '',
  passwordConfirmation: '',
});

const fieldErrors = reactive({
  name: '',
  email: '',
  password: '',
  passwordConfirmation: '',
});

const touched = reactive({
  name: false,
  email: false,
  password: false,
  passwordConfirmation: false,
});

const submitting = ref(false);
const serverError = ref('');

function syncErrors(fieldsToSync) {
  const { errors } = validateRegisterForm(form);
  for (const key of fieldsToSync) {
    fieldErrors[key] = errors[key];
  }
}

function handleBlur(field) {
  touched[field] = true;
  syncErrors([field]);
}

function handleUpdate(field, value) {
  form[field] = value;
  serverError.value = '';

  const fields = [];
  if (touched[field]) fields.push(field);
  if (field === 'password' && touched.passwordConfirmation) {
    fields.push('passwordConfirmation');
  }
  if (fields.length) {
    syncErrors(fields);
  }
}

async function handleSubmit() {
  serverError.value = '';
  touched.name = true;
  touched.email = true;
  touched.password = true;
  touched.passwordConfirmation = true;

  const validation = validateRegisterForm(form);
  fieldErrors.name = validation.errors.name;
  fieldErrors.email = validation.errors.email;
  fieldErrors.password = validation.errors.password;
  fieldErrors.passwordConfirmation = validation.errors.passwordConfirmation;

  if (!validation.valid) {
    return;
  }

  submitting.value = true;
  try {
    const result = await authStore.register({
      name: form.name,
      email: form.email,
      password: form.password,
      password_confirmation: form.passwordConfirmation,
    });

    if (!result.ok) {
      serverError.value = result.message;
      return;
    }

    if (result.requires_verification) {
      authStore.setPendingVerificationEmail(form.email.trim());
      toastStore.push({
        title: 'Registrasi berhasil',
        description: result.mail_sent
          ? `Tautan verifikasi telah dikirim ke ${form.email.trim()}.`
          : 'Silakan verifikasi email Anda sebelum masuk.',
        variant: 'success',
      });
      router.push('/verify-email');
      return;
    }

    toastStore.push({
      title: 'Akun berhasil dibuat',
      description: 'Silakan masuk menggunakan email dan kata sandi Anda.',
      variant: 'success',
    });

    router.push({ path: '/login', query: { email: form.email } });
  } finally {
    submitting.value = false;
  }
}

function handleGoogleRegister() {
  window.location.href = '/api/auth/google/redirect';
}
</script>

<template>
  <form class="space-y-6" novalidate @submit.prevent="handleSubmit">
    <div class="space-y-1.5">
      <h1 class="text-2xl font-semibold text-(--ink-900)">
        Buat akun DemoInd
      </h1>
      <p class="text-sm text-(--ink-700)">
        Mulai siapkan folder proyek dan jalankan deployment pertama Anda secara terpandu.
      </p>
    </div>

    <div
      v-if="serverError"
      role="alert"
      class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) p-3.5 flex items-start gap-2.5 text-sm"
    >
      <XCircle class="h-4 w-4 text-(--status-error-text) shrink-0 mt-0.5" aria-hidden="true" />
      <p class="text-xs font-medium text-(--status-error-text) leading-relaxed">
        {{ serverError }}
      </p>
    </div>

    <div class="space-y-4">
      <UiInput
        :model-value="form.name"
        label="Nama lengkap"
        name="name"
        type="text"
        autocomplete="name"
        placeholder="Contoh: Nadia Kusuma"
        :error="fieldErrors.name"
        required
        @update:model-value="handleUpdate('name', $event)"
        @blur="handleBlur('name')"
      />

      <UiInput
        :model-value="form.email"
        label="Email"
        name="email"
        type="email"
        autocomplete="email"
        placeholder="nama@contoh.id"
        :error="fieldErrors.email"
        required
        @update:model-value="handleUpdate('email', $event)"
        @blur="handleBlur('email')"
      />

      <UiInput
        :model-value="form.password"
        label="Kata sandi"
        name="password"
        type="password"
        autocomplete="new-password"
        placeholder="Minimal 8 karakter"
        hint="Gunakan minimal 8 karakter agar akun tetap aman."
        :password-toggle="true"
        :error="fieldErrors.password"
        required
        @update:model-value="handleUpdate('password', $event)"
        @blur="handleBlur('password')"
      />

      <UiInput
        :model-value="form.passwordConfirmation"
        label="Konfirmasi kata sandi"
        name="password_confirmation"
        type="password"
        autocomplete="new-password"
        placeholder="Ulangi kata sandi di atas"
        :password-toggle="true"
        :error="fieldErrors.passwordConfirmation"
        required
        @update:model-value="handleUpdate('passwordConfirmation', $event)"
        @blur="handleBlur('passwordConfirmation')"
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
        Daftar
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
        @click="handleGoogleRegister"
      >
        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
          <path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.09.73-2.48 1.16-4.22 1.16-3.24 0-5.99-2.19-6.97-5.13H1.02v3.14C3.03 21.15 7.21 24 12 24Z" />
          <path fill="#FBBC05" d="M5.03 14.02A7.2 7.2 0 0 1 4.65 12c0-.7.13-1.38.38-2.02V6.84H1.02A11.98 11.98 0 0 0 0 12c0 1.94.46 3.77 1.02 5.16l4.01-3.14Z" />
          <path fill="#EA4335" d="M12 4.75c1.79 0 3.4.62 4.67 1.82l3.5-3.5C18.07 1.19 15.3 0 12 0 7.21 0 3.03 2.85 1.02 6.84l4.01 3.14c.98-2.94 3.73-5.23 6.97-5.23Z" />
        </svg>
        <span>Daftar dengan Google</span>
      </UiButton>
    </div>

    <p class="text-sm text-(--ink-700) text-center">
      Sudah punya akun?
      <RouterLink
        to="/login"
        class="font-semibold text-(--ink-900) underline underline-offset-4 hover:text-(--ink-700)"
      >
        Masuk di sini
      </RouterLink>
    </p>
  </form>
</template>
