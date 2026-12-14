<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ShieldCheck, XCircle } from 'lucide-vue-next';
import AuthLayout from '@/layouts/AuthLayout.vue';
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

function validateField(field) {
  touched[field] = true;
  const { errors } = validateLoginForm(form);
  fieldErrors[field] = errors[field];
}

function handleFieldUpdate(field, value) {
  form[field] = value;
  serverError.value = '';
  if (touched[field]) {
    const { errors } = validateLoginForm(form);
    fieldErrors[field] = errors[field];
  }
}

async function handleSubmit() {
  serverError.value = '';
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
    const result = await authStore.adminLogin({
      email: form.email,
      password: form.password,
    });

    if (!result.ok) {
      serverError.value = result.message;
      return;
    }

    toastStore.push({
      title: `Selamat datang, ${result.user.name}`,
      description: 'Anda berhasil masuk ke portal administrator DemoInd.',
      variant: 'success',
    });

    const requestedRedirect = typeof route.query.redirect === 'string' ? route.query.redirect : '';
    const redirectPath =
      requestedRedirect.startsWith('/admin') && requestedRedirect !== '/admin/login'
        ? requestedRedirect
        : '/admin';

    router.push(redirectPath);
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <AuthLayout>
    <form class="space-y-6" novalidate @submit.prevent="handleSubmit">
      <div class="space-y-2">
        <span
          class="inline-flex items-center gap-1.5 rounded-full border border-(--border) bg-(--bg) px-2.5 py-1 text-xs font-medium text-(--ink-900)"
        >
          <ShieldCheck class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Portal Administrator</span>
        </span>
        <div class="space-y-1">
          <h1 class="text-2xl font-semibold text-(--ink-900)">
            Masuk Administrator
          </h1>
          <p class="text-sm text-(--ink-700)">
            Akses khusus pengelola sistem DemoInd.
          </p>
        </div>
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
          :model-value="form.email"
          label="Email Admin"
          name="email"
          type="email"
          autocomplete="email"
          placeholder="admin@demoind.test"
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
          placeholder="Masukkan kata sandi admin"
          :password-toggle="true"
          :error="fieldErrors.password"
          required
          @update:model-value="handleFieldUpdate('password', $event)"
          @blur="validateField('password')"
        />
      </div>

      <UiButton
        type="submit"
        variant="primary"
        size="lg"
        :loading="submitting"
        class="w-full"
      >
        Masuk sebagai Admin
      </UiButton>

      <p class="text-sm text-(--ink-700) text-center">
        Bukan administrator?
        <RouterLink
          to="/login"
          class="font-semibold text-(--ink-900) underline underline-offset-4 hover:text-(--ink-700)"
        >
          Masuk sebagai pengguna
        </RouterLink>
      </p>
    </form>
  </AuthLayout>
</template>
