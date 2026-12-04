<script setup>
import { computed, ref, watch } from 'vue';
import { ArrowRight, FileArchive, Upload } from 'lucide-vue-next';
import { UiButton, UiDrawer, UiDropzone, UiInput } from '@/components/ui';
import { bumpMinorVersion } from '@/utils/deploymentHelpers';
import { buildStackTemplateZip } from '@/utils/zipTemplateBuilder';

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
const versionTag = ref('');
const note = ref('');
const errorMessage = ref('');
const progress = ref(0);

const nextVersion = computed(() =>
  props.deployment ? bumpMinorVersion(props.deployment.active_version) : 'v1.0.0',
);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      rawFile.value = null;
      selectedFile.value = null;
      versionTag.value = nextVersion.value;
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

function handleUseSampleArchive() {
  if (!props.deployment) return;
  errorMessage.value = '';
  const targetVer = versionTag.value.trim() || nextVersion.value;
  const archive = buildStackTemplateZip(
    props.deployment.stack_slug || 'laravel',
    props.deployment.name,
  );
  const file = new File([archive.bytes], archive.fileName, { type: 'application/zip' });
  rawFile.value = file;
  selectedFile.value = {
    name: file.name,
    size: file.size,
  };
  if (!note.value.trim()) {
    note.value = `Pembaruan rilis ${targetVer}`;
  }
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
  const normalizedVersion = versionTag.value.trim();
  if (!normalizedVersion) {
    errorMessage.value = 'Label versi rilis wajib diisi (contoh: v1.0.0).';
    return;
  }

  errorMessage.value = '';
  progress.value = 10;

  emit('submit', {
    id: props.deployment.id,
    file: rawFile.value,
    version: normalizedVersion,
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
    title="Upload Versi Baru"
    :subtitle="deployment ? `${deployment.name} · ${deployment.stack}` : ''"
    @close="emit('close')"
  >
    <form v-if="deployment" id="upload-version-form" class="space-y-5" @submit.prevent="handleSubmit">
      <div class="rounded-md border border-(--border) bg-[#f7f9ef] p-3.5 flex items-center justify-between gap-3">
        <div>
          <p class="text-xs text-(--ink-500)">Target kenaikan versi</p>
          <p class="mt-0.5 font-mono text-sm font-semibold text-(--ink-900) inline-flex items-center gap-2 tabular-nums">
            <span>{{ deployment.active_version }}</span>
            <ArrowRight class="h-3.5 w-3.5 text-(--ink-500)" aria-hidden="true" />
            <span>{{ versionTag || nextVersion }}</span>
          </p>
        </div>
        <span class="font-mono text-xs text-(--ink-500)">
          {{ deployment.stack }}
        </span>
      </div>

      <UiInput
        v-model="versionTag"
        label="Label versi rilis"
        name="release_version"
        mono
        placeholder="Contoh: v1.0.0"
        hint="Harus unik per aplikasi (misal v1.0.0, v1.1.0)."
        :disabled="submitting"
        required
      />

      <div class="space-y-2">
        <div class="flex items-center justify-between gap-2">
          <p class="text-sm font-medium text-(--ink-900)">
            Arsip proyek (<span class="font-mono text-xs">.zip</span>)
          </p>
          <button
            v-if="!selectedFile"
            type="button"
            class="inline-flex items-center gap-1 text-xs font-medium text-(--ink-700) underline decoration-(--ink-300) underline-offset-2 hover:text-(--ink-900) cursor-pointer"
            @click="handleUseSampleArchive"
          >
            <FileArchive class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Pakai template ZIP contoh</span>
          </button>
        </div>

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
        label="Catatan rilis (opsional)"
        name="release_note"
        placeholder="Contoh: Perbaikan halaman cetak struk harian"
        hint="Catatan singkat ini akan tampil di riwayat versi untuk memudahkan pelacakan."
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
        <span>Unggah &amp; validasi {{ versionTag || nextVersion }}</span>
      </UiButton>
    </template>
  </UiDrawer>
</template>
