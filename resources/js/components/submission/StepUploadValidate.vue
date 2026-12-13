<script setup>
import { computed, ref } from 'vue';
import {
  AlertTriangle,
  ArrowLeft,
  ArrowRight,
  CheckCircle2,
  RefreshCw,
  Wrench,
  XCircle,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiCard, UiDropzone } from '@/components/ui';
import { formatValidationSummary } from '@/utils/submissionHelpers';

const props = defineProps({
  appName: {
    type: String,
    default: '',
  },
  stackSlug: {
    type: String,
    default: 'laravel',
  },
  laravelViews: {
    type: Array,
    default: () => ['blade'],
  },
  uploadedFile: {
    type: Object,
    default: null,
  },
  validationResult: {
    type: Object,
    default: null,
  },
  uploadedVersionTag: {
    type: String,
    default: '',
  },
  uploading: {
    type: Boolean,
    default: false,
  },
  progress: {
    type: Number,
    default: 0,
  },
  uploadError: {
    type: String,
    default: '',
  },
});

const emit = defineEmits([
  'upload-file',
  'reset-upload',
  'prev',
  'next',
]);

const localError = ref('');

const dropzoneError = computed(() => localError.value || props.uploadError);
const summaryText = computed(() =>
  props.validationResult ? formatValidationSummary(props.validationResult.summary) : '',
);
const detectedEnv = computed(() => props.validationResult?.detected_env ?? null);

const uploadInstruction = computed(() => {
  const slug = String(props.stackSlug || '').toLowerCase();
  if (slug === 'static-html') {
    return 'Unggah file .zip berisi file HTML, CSS, JS, dan aset statis proyek Anda (tanpa perlu .env atau node_modules).';
  }
  if (slug === 'php-native') {
    return 'Unggah file .zip proyek PHP Native Anda (file .env bersifat opsional jika memakai database).';
  }
  if (slug === 'nodejs') {
    return 'Unggah file .zip proyek Node.js Anda (sertakan .env dan package-lock.json; kecualikan node_modules/).';
  }
  const usesJs = Array.isArray(props.laravelViews)
    && (props.laravelViews.includes('vue') || props.laravelViews.includes('react'));
  return usesJs
    ? 'Unggah file .zip proyek Laravel Anda (boleh menyertakan .env, composer.lock, dan package-lock.json; kecualikan vendor/ & node_modules/).'
    : 'Unggah file .zip proyek Laravel Anda (boleh menyertakan .env dan composer.lock; kecualikan vendor/).';
});

function isFailedItem(status) {
  return status === 'failed' || status === 'error';
}

function isNumericLimitRule(item) {
  return item?.rule_type === 'max_image_size_kb' || item?.rule_type === 'max_size_mb';
}

function handleFileSelect(file) {
  localError.value = '';
  emit('upload-file', file);
}

function handleReupload() {
  localError.value = '';
  emit('reset-upload');
}
</script>

<template>
  <UiCard padding="lg" class="space-y-5">
    <div class="space-y-1 border-b border-(--border) pb-4">
      <h2 class="text-base font-semibold text-(--ink-900)">
        Langkah 4: Upload dan validasi arsip .zip
      </h2>
      <p class="text-sm text-(--ink-500)">
        Unggah arsip proyek Anda ke server DemoInd untuk diekstrak dan diperiksa terhadap seluruh aturan stack.
      </p>
    </div>

    <div class="space-y-3">
      <p class="text-xs font-medium text-(--ink-700)">
        {{ uploadInstruction }}
      </p>

      <UiDropzone
        :selected-file="uploadedFile"
        :uploading="uploading"
        :progress="progress"
        :error-message="dropzoneError"
        @select="handleFileSelect"
        @clear="handleReupload"
        @error="(msg) => (localError = msg)"
      />
    </div>

    <!-- Panel hasil validasi -->
    <section
      v-if="validationResult && !uploading"
      aria-label="Hasil validasi arsip"
      class="rounded-md border border-(--border) overflow-hidden"
    >
      <div
        :class="[
          'px-4 py-3 border-b border-(--border) flex flex-col sm:flex-row sm:items-center justify-between gap-2',
          validationResult.passed ? 'bg-(--status-success-bg)/55' : 'bg-(--status-error-bg)/65',
        ]"
      >
        <div class="flex items-center gap-2.5 flex-wrap">
          <CheckCircle2
            v-if="validationResult.passed"
            class="h-4 w-4 text-(--status-success-text) shrink-0"
            aria-hidden="true"
          />
          <XCircle
            v-else
            class="h-4 w-4 text-(--status-error-text) shrink-0"
            aria-hidden="true"
          />
          <p class="text-sm font-semibold text-(--ink-900)">
            {{ validationResult.passed ? 'Validasi struktur lulus' : 'Validasi menemukan masalah yang wajib diperbaiki' }}
          </p>
          <UiBadge v-if="uploadedVersionTag" variant="neutral" mono>
            {{ uploadedVersionTag }}
          </UiBadge>
        </div>

        <span class="font-mono text-xs font-semibold text-(--ink-900) tabular-nums">
          {{ summaryText }}
        </span>
      </div>

      <ul class="divide-y divide-(--border) bg-(--card)">
        <li
          v-for="(item, index) in validationResult.items"
          :key="`${item.rule_type}-${index}`"
          class="p-4 space-y-2"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-2.5 min-w-0">
              <CheckCircle2
                v-if="item.status === 'passed'"
                class="h-4 w-4 text-(--status-success-text) shrink-0 mt-0.5"
                aria-hidden="true"
              />
              <XCircle
                v-else-if="isFailedItem(item.status)"
                class="h-4 w-4 text-(--status-error-text) shrink-0 mt-0.5"
                aria-hidden="true"
              />
              <AlertTriangle
                v-else
                class="h-4 w-4 text-(--status-warning-text) shrink-0 mt-0.5"
                aria-hidden="true"
              />

              <div class="min-w-0 space-y-0.5">
                <p
                  v-if="isNumericLimitRule(item)"
                  class="text-sm font-medium text-(--ink-900) leading-relaxed"
                >
                  {{ item.message }}
                </p>
                <template v-else>
                  <p class="font-mono text-xs font-semibold text-(--ink-900) wrap-break-word">
                    {{ item.target }}
                  </p>
                  <p class="text-sm text-(--ink-700) leading-relaxed">
                    {{ item.message }}
                  </p>
                </template>
              </div>
            </div>

            <UiBadge
              :variant="item.status === 'passed' ? 'success' : isFailedItem(item.status) ? 'error' : 'warning'"
              class="shrink-0"
            >
              {{ item.status === 'passed' ? 'Lulus' : isFailedItem(item.status) ? 'Gagal' : 'Peringatan' }}
            </UiBadge>
          </div>

          <div
            v-if="item.suggestion"
            class="ml-6 rounded-md border border-(--border) bg-[#fafbf5] px-3 py-2 text-xs text-(--ink-700) flex items-start gap-2"
          >
            <Wrench class="h-3.5 w-3.5 text-(--ink-700) shrink-0 mt-0.5" aria-hidden="true" />
            <span>
              <strong class="font-semibold text-(--ink-900)">Saran perbaikan:</strong>
              {{ item.suggestion }}
            </span>
          </div>
        </li>
      </ul>
    </section>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-(--border) pt-4">
      <UiButton variant="subtle" size="md" :disabled="uploading" @click="emit('prev')">
        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
        <span>Kembali</span>
      </UiButton>

      <div class="flex flex-wrap items-center gap-2.5">
        <UiButton
          v-if="validationResult"
          :variant="validationResult.passed ? 'subtle' : 'outline'"
          size="md"
          :disabled="uploading"
          @click="handleReupload"
        >
          <RefreshCw class="h-4 w-4" aria-hidden="true" />
          <span>Upload ulang</span>
        </UiButton>

        <UiButton
          variant="primary"
          size="md"
          :disabled="!validationResult?.passed || uploading"
          @click="emit('next')"
        >
          <span>Lanjut</span>
          <ArrowRight class="h-4 w-4" aria-hidden="true" />
        </UiButton>
      </div>
    </div>
  </UiCard>
</template>
