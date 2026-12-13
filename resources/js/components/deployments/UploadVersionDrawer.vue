<script setup>
import { computed, ref, watch } from 'vue';
import { Lock, RefreshCw, Upload } from 'lucide-vue-next';
import { UiBadge, UiButton, UiDrawer, UiDropzone, UiInput } from '@/components/ui';
import { formatLaravelViews } from '@/utils/submissionHelpers';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  deployment: {
    type: Object,
    default: null,
  },
  submitting: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['close', 'submit']);

const rawFile = ref(null);
const selectedFile = ref(null);
const note = ref('');
const errorMessage = ref('');
const progress = ref(0);

const stackBadge = computed(() => {
  if (!props.deployment) return '';
  if (props.deployment.stack_slug === 'laravel') {
    return `${props.deployment.stack} (${formatLaravelViews(props.deployment.laravel_views)})`;
  }
  return props.deployment.stack;
});

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      rawFile.value = null;
      selectedFile.value = null;
      note.value = '';
      errorMessage.value = '';
      progress.value = 0;
    }
  },
);

function handleSelect(file) {
  errorMessage.value = '';
  rawFile.value = file;
  selectedFile.value = {
    name: file.name,
    size: file.size,
  };
}

function handleClear() {
  rawFile.value = null;
  selectedFile.value = null;
  errorMessage.value = '';
  progress.value = 0;
}

function handleSubmit() {
  if (!rawFile.value) {
    errorMessage.value = 'Pilih file arsip .zip terlebih dahulu sebelum mengunggah.';
    return;
  }

  errorMessage.value = '';
  progress.value = 10;

  emit('submit', {
    id: props.deployment.id,
    file: rawFile.value,
    note: note.value.trim(),
    onProgress: (pct) => {
      progress.value = pct;
    },
  });
}
</script>

<template>
  <UiDrawer
    :open="open && Boolean(deployment)"
    title="Upload Ulang Arsip (.zip)"
    :subtitle="deployment ? `${deployment.name} · ${stackBadge}` : ''"
    @close="emit('close')"
  >
    <form v-if="deployment" id="upload-version-form" class="space-y-5" @submit.prevent="handleSubmit">
      <div class="rounded-md border border-(--border) bg-[#f7f9ef] p-3.5 space-y-2 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="font-semibold text-(--ink-900) inline-flex items-center gap-1.5">
            <Lock class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
            <span>Stack Terkunci: {{ stackBadge }}</span>
          </span>
          <UiBadge variant="info" mono>
            Timpa langsung
          </UiBadge>
        </div>
        <p class="text-(--ink-700) leading-relaxed inline-flex items-start gap-1.5">
          <RefreshCw class="h-3.5 w-3.5 shrink-0 mt-0.5 text-(--ink-700)" aria-hidden="true" />
          <span>Arsip baru harus memakai stack yang sama dan akan langsung menimpa struktur file proyek sebelumnya (tanpa menyimpan riwayat versi lama).</span>
        </p>
      </div>

      <div class="space-y-2">
        <p class="text-sm font-medium text-(--ink-900)">
          Arsip proyek terbaru (<span class="font-mono text-xs">.zip</span>)
        </p>

        <UiDropzone
          :selected-file="selectedFile"
          :uploading="submitting"
          :progress="progress"
          :error-message="errorMessage"
          @select="handleSelect"
          @clear="handleClear"
          @error="(msg) => (errorMessage = msg)"
        />
      </div>

      <UiInput
        v-model="note"
        label="Catatan pembaruan (opsional)"
        name="release_note"
        placeholder="Contoh: Perbaikan halaman cetak struk harian"
        hint="Catatan singkat ini akan tampil pada ringkasan arsip aktif."
        :disabled="submitting"
      />
    </form>

    <template #footer>
      <UiButton
        variant="subtle"
        size="sm"
        :disabled="submitting"
        @click="emit('close')"
      >
        Batal
      </UiButton>
      <UiButton
        type="submit"
        form="upload-version-form"
        variant="primary"
        size="sm"
        :loading="submitting"
        :disabled="!selectedFile"
      >
        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Timpa &amp; validasi arsip</span>
      </UiButton>
    </template>
  </UiDrawer>
</template>
