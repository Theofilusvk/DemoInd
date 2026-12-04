<script setup>
import { reactive, ref } from 'vue';
import { Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import { UiBadge, UiButton, UiInput } from '@/components/ui';
import { stackApi } from '@/services/stackApi';
import { useToastStore } from '@/stores/toast';

const props = defineProps({
  stackId: { type: Number, required: true },
  guides: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
});

const emit = defineEmits(['changed']);
const toastStore = useToastStore();

const showForm = ref(false);
const editingId = ref(null);
const saving = ref(false);
const form = reactive({
  step_order: 1,
  path: '',
  description: '',
  is_required: true,
});

function openAdd() {
  editingId.value = null;
  form.step_order = props.guides.length + 1;
  form.path = '';
  form.description = '';
  form.is_required = true;
  showForm.value = true;
}

function openEdit(guide) {
  editingId.value = guide.id;
  form.step_order = guide.step_order;
  form.path = guide.path;
  form.description = guide.description ?? '';
  form.is_required = Boolean(guide.is_required);
  showForm.value = true;
}

async function handleSubmit() {
  if (!form.path.trim()) return;
  saving.value = true;
  try {
    const payload = {
      step_order: Number(form.step_order) || 1,
      path: form.path.trim(),
      description: form.description.trim() || null,
      is_required: form.is_required,
    };
    if (editingId.value) {
      await stackApi.updateFolderGuide(editingId.value, payload);
      toastStore.push({ title: 'Panduan folder diperbarui', variant: 'success' });
    } else {
      await stackApi.createFolderGuide(props.stackId, payload);
      toastStore.push({ title: 'Panduan folder ditambahkan', variant: 'success' });
    }
    showForm.value = false;
    emit('changed');
  } catch (err) {
    toastStore.push({
      title: 'Gagal menyimpan panduan',
      description: err.response?.data?.message || 'Periksa kembali isian Anda.',
      variant: 'error',
    });
  } finally {
    saving.value = false;
  }
}

async function handleDelete(guide) {
  try {
    await stackApi.deleteFolderGuide(guide.id);
    toastStore.push({ title: `Panduan ${guide.path} dihapus`, variant: 'info' });
    emit('changed');
  } catch {
    toastStore.push({ title: 'Gagal menghapus panduan', variant: 'error' });
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex items-center justify-between gap-3">
      <p class="text-xs text-(--ink-500)">
        Urutan struktur folder yang ditampilkan kepada user sebelum upload ZIP.
      </p>
      <UiButton v-if="!showForm" variant="primary" size="sm" @click="openAdd">
        <Plus class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Tambah panduan</span>
      </UiButton>
    </div>

    <form
      v-if="showForm"
      class="rounded-md border border-(--border) bg-[#fafbf5] p-4 space-y-3"
      @submit.prevent="handleSubmit"
    >
      <div class="flex items-center justify-between">
        <p class="text-xs font-semibold text-(--ink-900)">
          {{ editingId ? 'Edit panduan folder' : 'Tambah panduan folder' }}
        </p>
        <button type="button" class="text-(--ink-500) hover:text-(--ink-900) cursor-pointer" @click="showForm = false">
          <X class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-[90px_1fr] gap-3">
        <UiInput v-model="form.step_order" label="Urutan" type="number" required />
        <UiInput v-model="form.path" label="Path file / folder" mono placeholder="Contoh: src/ atau package.json" required />
      </div>

      <UiInput v-model="form.description" label="Keterangan" placeholder="Penjelasan singkat fungsi file/folder ini" />

      <div class="flex items-center justify-between gap-3 pt-1">
        <label class="inline-flex items-center gap-2 text-xs text-(--ink-900) cursor-pointer">
          <input v-model="form.is_required" type="checkbox" class="h-4 w-4 accent-(--ink-900)" />
          <span>Wajib ada</span>
        </label>
        <UiButton type="submit" variant="primary" size="sm" :loading="saving">
          {{ editingId ? 'Simpan' : 'Tambahkan' }}
        </UiButton>
      </div>
    </form>

    <div v-if="loading" class="h-40 rounded-md border border-(--border) bg-[#f7f9ef] animate-pulse" />

    <div v-else-if="guides.length === 0" class="rounded-md border border-(--border) bg-(--card) p-6 text-center text-xs text-(--ink-500)">
      Belum ada panduan folder untuk stack ini.
    </div>

    <ul v-else class="divide-y divide-(--border) rounded-md border border-(--border) bg-(--card)">
      <li
        v-for="guide in guides"
        :key="guide.id"
        class="px-4 py-3 flex items-start justify-between gap-3"
      >
        <div class="min-w-0 space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="font-mono text-xs text-(--ink-500) tabular-nums">#{{ guide.step_order }}</span>
            <code class="font-mono text-xs font-semibold text-(--ink-900)">{{ guide.path }}</code>
            <UiBadge :variant="guide.is_required ? 'success' : 'neutral'">
              {{ guide.is_required ? 'Wajib' : 'Opsional' }}
            </UiBadge>
          </div>
          <p v-if="guide.description" class="text-xs text-(--ink-700)">
            {{ guide.description }}
          </p>
        </div>

        <div class="flex items-center gap-1 shrink-0">
          <UiButton variant="ghost" size="sm" aria-label="Edit panduan" @click="openEdit(guide)">
            <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
          </UiButton>
          <UiButton variant="ghost" size="sm" aria-label="Hapus panduan" @click="handleDelete(guide)">
            <Trash2 class="h-3.5 w-3.5 text-(--status-error-text)" aria-hidden="true" />
          </UiButton>
        </div>
      </li>
    </ul>
  </div>
</template>
