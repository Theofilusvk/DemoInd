<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Mail, CheckCircle2, Loader2, XCircle } from 'lucide-vue-next';
import { UiButton, UiInput } from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { validateEmail } from '@/utils/authValidation';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const toastStore = useToastStore();

const manualEmail = ref(authStore.pendingVerificationEmail || '');
const manualEmailError = ref('');
const resending = ref(false);
const verifying = ref(false);
const verifyError = ref('');
const verifySuccess = ref(false);
const resendStatus = ref('');

const targetEmail = computed(() =>
  (authStore.pendingVerificationEmail || manualEmail.value).trim(),
);

onMounted(async () => {
  const id = typeof route.query.id === 'string' ? route.query.id : '';
  const hash = typeof route.query.hash === 'string' ? route.query.hash : '';
  const expires = typeof route.query.expires === 'string' ? route.query.expires : '';
  const signature = typeof route.query.signature === 'string' ? route.query.signature : '';

  if (!id || !hash || !expires || !signature) {
    return;
  }

  verifying.value = true;
  verifyError.value = '';
  try {
    const result = await authStore.verifyEmailLink({ id, hash, expires, signature });
    if (!result.ok) {
      verifyError.value = result.message;
      return;
    }

    verifySuccess.value = true;
    toastStore.push({
      title: 'Email berhasil diverifikasi',
      description: `Selamat datang, ${result.user.name}. Akun Anda kini aktif.`,
      variant: 'success',
    });

    setTimeout(() => {
      router.replace('/app');
    }, 900);
  } finally {
    verifying.value = false;
  }
});

async function handleResend() {
  manualEmailError.value = '';
  resendStatus.value = '';
  verifyError.value = '';

  const emailErr = validateEmail(targetEmail.value);
  if (emailErr) {
    manualEmailError.value = emailErr;
    return;
  }

  resending.value = true;
  try {
    const result = await authStore.resendVerificationEmail(targetEmail.value);
    if (result.ok) {
      resendStatus.value = result.message;
      toastStore.push({
        title: 'Email verifikasi dikirim ulang',
        description: result.message,
        variant: 'info',
      });
    } else {
      manualEmailError.value = result.message;
    }
  } finally {
    resending.value = false;
  }
}
</script>

<template>
  <div class="space-y-6">
    <!-- Status saat memverifikasi tautan dari email -->
    <div v-if="verifying" class="rounded-md border border-(--border) bg-(--card) p-6 text-center space-y-3">
      <Loader2 class="h-7 w-7 mx-auto animate-spin text-(--ink-900)" aria-hidden="true" />
      <p class="text-sm font-semibold text-(--ink-900)">Memverifikasi tautan email Anda...</p>
      <p class="text-xs text-(--ink-500)">Mohon tunggu sebentar.</p>
    </div>

    <div v-else-if="verifySuccess" class="rounded-md border border-(--status-success-text)/35 bg-(--status-success-bg) p-6 text-center space-y-2">
      <CheckCircle2 class="h-8 w-8 mx-auto text-(--status-success-text)" aria-hidden="true" />
      <p class="text-base font-semibold text-(--ink-900)">Email berhasil diverifikasi!</p>
      <p class="text-xs text-(--ink-700)">Mengarahkan Anda ke Dashboard DemoInd...</p>
    </div>

    <template v-else>
      <div class="space-y-2">
        <div class="h-10 w-10 rounded-md border border-(--border) bg-(--card) inline-flex items-center justify-center text-(--ink-900)">
          <Mail class="h-5 w-5" aria-hidden="true" />
        </div>

        <h1 class="text-2xl font-semibold text-(--ink-900)">
          Cek email Anda untuk verifikasi
        </h1>

        <p class="text-sm text-(--ink-700) leading-relaxed">
          <template v-if="authStore.pendingVerificationEmail">
            Kami telah mengirimkan tautan aktivasi ke
            <code class="font-mono text-[13px] font-semibold text-(--ink-900)">{{ authStore.pendingVerificationEmail }}</code>.
            Buka tautan tersebut agar akun Anda bisa digunakan untuk deployment.
          </template>
          <template v-else>
            Masukkan alamat email yang baru saja Anda daftarkan untuk mengirim ulang tautan verifikasi.
          </template>
        </p>
      </div>

      <div
        v-if="verifyError"
        role="alert"
        class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) p-3.5 flex items-start gap-2.5 text-xs font-medium text-(--status-error-text)"
      >
        <XCircle class="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" />
        <span>{{ verifyError }}</span>
      </div>

      <div v-if="!authStore.pendingVerificationEmail">
        <UiInput
          v-model="manualEmail"
          label="Email terdaftar"
          name="email"
          type="email"
          placeholder="nama@contoh.id"
          :error="manualEmailError"
          required
        />
      </div>

      <div class="rounded-md border border-(--border) bg-(--card) p-4 space-y-2.5 text-xs text-(--ink-700)">
        <p class="font-semibold text-(--ink-900)">Belum melihat email masuk?</p>
        <ul class="space-y-1.5 list-disc pl-4">
          <li>Periksa folder Spam atau Promosi pada layanan email Anda.</li>
          <li>Pastikan alamat email yang didaftarkan tidak salah ketik.</li>
          <li>Klik tombol di bawah untuk meminta tautan verifikasi baru melalui SMTP.</li>
        </ul>
      </div>

      <div
        v-if="resendStatus"
        role="status"
        class="rounded-md border border-(--status-success-text)/35 bg-(--status-success-bg) p-3.5 flex items-start gap-2.5 text-xs font-medium text-(--status-success-text)"
      >
        <CheckCircle2 class="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" />
        <span>{{ resendStatus }}</span>
      </div>

      <div class="flex flex-col sm:flex-row gap-3">
        <UiButton
          variant="primary"
          :loading="resending"
          @click="handleResend"
        >
          Kirim ulang email verifikasi
        </UiButton>
      </div>

      <p v-if="manualEmailError && authStore.pendingVerificationEmail" role="alert" class="text-xs font-medium text-(--status-error-text)">
        {{ manualEmailError }}
      </p>

      <div class="border-t border-(--border) pt-4 text-sm text-(--ink-700)">
        Sudah menyelesaikan verifikasi?
        <RouterLink
          :to="targetEmail ? { name: 'login', query: { email: targetEmail } } : '/login'"
          class="font-semibold text-(--ink-900) underline underline-offset-4 hover:text-(--ink-700)"
        >
          Lanjut ke halaman Masuk
        </RouterLink>
      </div>
    </template>
  </div>
</template>
