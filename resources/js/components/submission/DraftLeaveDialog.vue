<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { AlertTriangle, X } from 'lucide-vue-next';
import { UiButton } from '@/components/ui';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  appName: {
    type: String,
    default: '',
  },
  canSaveDraft: {
    type: Boolean,
    default: false,
  },
  saving: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['save-and-leave', 'discard-and-leave', 'cancel']);
const cancelBtnRef = ref(null);
let previouslyFocused = null;

function onKeydown(event) {
  if (event.key === 'Escape' && props.open && !props.saving) {
    emit('cancel');
  }
}

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen) {
      previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      window.addEventListener('keydown', onKeydown);
      await nextTick();
      cancelBtnRef.value?.focus();
    } else {
      window.removeEventListener('keydown', onKeydown);
      await nextTick();
      previouslyFocused?.focus?.();
      previouslyFocused = null;
    }
  },
);

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-center justify-center p-4"
    >
      <div
        aria-hidden="true"
        class="fixed inset-0 bg-[#1C2417]/40 backdrop-blur-[1px]"
        @click="!saving && emit('cancel')"
      />

      <div
        role="dialog"
        aria-modal="true"
        aria-label="Konfirmasi keluar dari Submission"
        class="relative z-10 w-full max-w-md rounded-xl border border-(--border) bg-(--card) shadow-xl overflow-hidden"
      >
        <div class="flex items-start justify-between gap-3 border-b border-(--border) px-5 py-4 bg-[#fafbf5]">
          <div class="flex items-center gap-2.5">
            <AlertTriangle class="h-4 w-4 shrink-0 text-(--status-warning-text)" aria-hidden="true" />
            <h2 class="text-sm font-semibold text-(--ink-900)">
              Simpan draft sebelum keluar?
            </h2>
          </div>

          <button
            type="button"
            aria-label="Tutup dialog"
            :disabled="saving"
            class="h-7 w-7 inline-flex items-center justify-center rounded-md text-(--ink-500) hover:text-(--ink-900) cursor-pointer disabled:opacity-50"
            @click="emit('cancel')"
          >
            <X class="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        <div class="px-5 py-4 space-y-2.5">
          <p class="text-sm text-(--ink-700) leading-relaxed">
            Anda sedang dalam proses submission
            <strong v-if="appName.trim()" class="text-(--ink-900)">{{ appName.trim() }}</strong>.
            Apakah Anda ingin menyimpan progres sebagai draft terlebih dahulu sebelum berpindah halaman?
          </p>
          <p v-if="!canSaveDraft" class="text-xs text-(--ink-500)">
            Isi nama aplikasi minimal 3 karakter agar draft dapat disimpan ke server.
          </p>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-(--border) bg-[#fafbf5] px-5 py-3">
          <button
            ref="cancelBtnRef"
            type="button"
            :disabled="saving"
            class="h-9 px-3 rounded-lg border border-(--border) bg-(--card) text-xs font-medium text-(--ink-900) hover:border-(--ink-500) transition-colors cursor-pointer disabled:opacity-50"
            @click="emit('cancel')"
          >
            Batal
          </button>

          <UiButton
            variant="danger"
            size="sm"
            :disabled="saving"
            @click="emit('discard-and-leave')"
          >
            Keluar tanpa simpan
          </UiButton>

          <UiButton
            variant="primary"
            size="sm"
            :disabled="!canSaveDraft"
            :loading="saving"
            @click="emit('save-and-leave')"
          >
            Simpan draft &amp; keluar
          </UiButton>
        </div>
      </div>
    </div>
  </Teleport>
</template>
