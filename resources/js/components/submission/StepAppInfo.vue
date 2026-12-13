<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { ArrowRight, CheckCircle2, Globe, Info, Loader2, XCircle } from 'lucide-vue-next';
import { UiBadge, UiButton, UiCard, UiInput } from '@/components/ui';
import { applicationApi } from '@/services/applicationApi';
import { slugifyAppName, validateStepOne } from '@/utils/submissionHelpers';

const props = defineProps({
  appName: {
    type: String,
    default: '',
  },
  appDescription: {
    type: String,
    default: '',
  },
  draftApplicationId: {
    type: [Number, String, null],
    default: null,
  },
});

const emit = defineEmits(['update:appName', 'update:appDescription', 'next']);

const touched = reactive({
  appName: false,
  appDescription: false,
});

const checkingAvailability = ref(false);
const availabilityError = ref('');
const availabilityOk = ref(false);
const checkedSlug = ref('');
let debounceTimer = null;
let latestRequestSeq = 0;

const validation = computed(() =>
  validateStepOne({
    appName: props.appName,
    appDescription: props.appDescription,
  }),
);

const previewSlug = computed(() => slugifyAppName(props.appName) || 'nama-aplikasi');

const displayedNameError = computed(() => {
  if (touched.appName && validation.value.errors.appName) {
    return validation.value.errors.appName;
  }
  return availabilityError.value;
});

async function runAvailabilityCheck(rawName) {
  const slug = slugifyAppName(rawName);
  if (slug.length < 3) {
    checkingAvailability.value = false;
    availabilityError.value = '';
    availabilityOk.value = false;
    checkedSlug.value = '';
    return { available: false };
  }

  const seq = ++latestRequestSeq;
  checkingAvailability.value = true;
  try {
    const res = await applicationApi.checkAvailability(rawName, props.draftApplicationId);
    if (seq !== latestRequestSeq) {
      return null;
    }
    checkedSlug.value = res.slug || slug;
    if (res.available) {
      availabilityError.value = '';
      availabilityOk.value = true;
    } else {
      availabilityError.value = res.message || 'Nama aplikasi tidak tersedia.';
      availabilityOk.value = false;
    }
    return res;
  } catch {
    if (seq === latestRequestSeq) {
      availabilityError.value = '';
      availabilityOk.value = false;
    }
    return { available: true };
  } finally {
    if (seq === latestRequestSeq) {
      checkingAvailability.value = false;
    }
  }
}

watch(
  () => [props.appName, props.draftApplicationId],
  ([nextName]) => {
    availabilityError.value = '';
    availabilityOk.value = false;
    if (debounceTimer) {
      clearTimeout(debounceTimer);
      debounceTimer = null;
    }
    const slug = slugifyAppName(nextName);
    if (slug.length < 3) {
      checkingAvailability.value = false;
      checkedSlug.value = '';
      return;
    }
    debounceTimer = setTimeout(() => {
      runAvailabilityCheck(nextName);
    }, 350);
  },
);

onBeforeUnmount(() => {
  if (debounceTimer) {
    clearTimeout(debounceTimer);
  }
});

async function handleSubmit() {
  touched.appName = true;
  touched.appDescription = true;
  if (!validation.value.valid) return;

  if (debounceTimer) {
    clearTimeout(debounceTimer);
    debounceTimer = null;
  }

  const currentSlug = slugifyAppName(props.appName);
  if (checkedSlug.value !== currentSlug || !availabilityOk.value) {
    const res = await runAvailabilityCheck(props.appName);
    if (res && !res.available) {
      return;
    }
  }

  if (availabilityError.value) return;
  emit('next');
}
</script>

<template>
  <form class="grid grid-cols-1 lg:grid-cols-[1fr_340px] gap-6 items-start" novalidate @submit.prevent="handleSubmit">
    <UiCard padding="lg" class="space-y-5">
      <div class="space-y-1 border-b border-(--border) pb-4">
        <h2 class="text-base font-semibold text-(--ink-900)">
          Langkah 1: Data aplikasi
        </h2>
        <p class="text-sm text-(--ink-500)">
          Tentukan nama proyek dan deskripsi singkat agar aplikasi mudah dikenali di daftar deployment Anda.
        </p>
      </div>

      <UiInput
        :model-value="appName"
        label="Nama aplikasi"
        name="app_name"
        placeholder="Contoh: kasir-warung atau Portal Skripsi"
        hint="Huruf, angka, dan tanda hubung akan otomatis dirapikan menjadi alamat subdomain dan dicek ketersediaannya."
        :error="displayedNameError"
        required
        @update:model-value="emit('update:appName', $event)"
        @blur="touched.appName = true"
      />

      <div class="flex flex-col gap-1.5">
        <label
          for="submission-app-description"
          class="text-sm font-medium text-(--ink-900) flex items-center gap-1"
        >
          <span>Deskripsi singkat</span>
          <span class="text-(--status-error-text)" aria-hidden="true">*</span>
        </label>

        <textarea
          id="submission-app-description"
          name="app_description"
          rows="4"
          :value="appDescription"
          placeholder="Contoh: Aplikasi pencatatan transaksi harian, stok barang, dan laporan kas untuk warung kelontong."
          :aria-invalid="touched.appDescription && validation.errors.appDescription ? 'true' : undefined"
          :class="[
            'w-full rounded-md bg-(--card) px-3 py-2.5 text-sm text-(--ink-900) placeholder:text-(--ink-300) border transition-colors duration-150 resize-y',
            touched.appDescription && validation.errors.appDescription
              ? 'border-(--status-error-text)'
              : 'border-(--border) hover:border-(--ink-500) focus:border-(--ink-900)',
          ]"
          @input="emit('update:appDescription', $event.target.value)"
          @blur="touched.appDescription = true"
        />

        <p
          v-if="touched.appDescription && validation.errors.appDescription"
          role="alert"
          class="text-xs text-(--status-error-text) font-medium"
        >
          {{ validation.errors.appDescription }}
        </p>
        <p v-else class="text-xs text-(--ink-500)">
          Minimal 10 karakter. Deskripsi ini akan tampil pada daftar deployment dan panel detail.
        </p>
      </div>

      <div class="flex items-center justify-end border-t border-(--border) pt-4">
        <UiButton
          type="submit"
          variant="primary"
          size="md"
          :loading="checkingAvailability"
          :disabled="Boolean(availabilityError)"
        >
          <span>Lanjut pilih stack</span>
          <ArrowRight class="h-4 w-4" aria-hidden="true" />
        </UiButton>
      </div>
    </UiCard>

    <aside class="rounded-md border border-(--border) bg-[#f7f9ef] p-5 space-y-4">
      <div class="flex items-center justify-between gap-2 text-xs font-semibold uppercase tracking-wide text-(--ink-700)">
        <span class="inline-flex items-center gap-2">
          <Globe class="h-4 w-4 text-(--ink-900)" aria-hidden="true" />
          <span>Pratinjau alamat URL</span>
        </span>
        <UiBadge v-if="checkingAvailability" variant="neutral" mono>
          <Loader2 class="h-3 w-3 animate-spin mr-1" aria-hidden="true" />
          Cek...
        </UiBadge>
        <UiBadge v-else-if="availabilityError" variant="error">
          <XCircle class="h-3 w-3 mr-1" aria-hidden="true" />
          Dipakai
        </UiBadge>
        <UiBadge v-else-if="availabilityOk" variant="success">
          <CheckCircle2 class="h-3 w-3 mr-1" aria-hidden="true" />
          Tersedia
        </UiBadge>
      </div>

      <div class="rounded-md border border-(--border) bg-(--card) p-3.5 space-y-1">
        <p class="text-xs text-(--ink-500)">Subdomain yang akan didaftarkan</p>
        <p class="font-mono text-sm font-semibold text-(--ink-900) break-all">
          https://{{ previewSlug }}.domain.com
        </p>
      </div>

      <div class="space-y-2 border-t border-(--border) pt-4 text-xs text-(--ink-700) leading-relaxed">
        <p class="font-semibold text-(--ink-900) inline-flex items-center gap-1.5">
          <Info class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
          <span>Tips penamaan proyek</span>
        </p>
        <ul class="space-y-1.5 list-disc pl-4">
          <li>Gunakan nama singkat yang menggambarkan fungsi aplikasi, misalnya <code class="font-mono text-(--ink-900)">kasir-warung</code>.</li>
          <li>Nama/subdomain langsung divalidasi di sini agar tidak bertabrakan saat upload atau deploy.</li>
        </ul>
      </div>
    </aside>
  </form>
</template>
