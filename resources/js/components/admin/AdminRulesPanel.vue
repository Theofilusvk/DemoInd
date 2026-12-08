<script setup>
import { reactive, ref } from 'vue';
import { Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import { UiBadge, UiButton, UiInput } from '@/components/ui';
import { stackApi } from '@/services/stackApi';
import { useToastStore } from '@/stores/toast';

const props = defineProps({
  stackId: { type: Number, required: true },
  rules: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
});

const emit = defineEmits(['changed']);
const toastStore = useToastStore();

const RULE_TYPES = ['required_file', 'required_dir', 'forbidden_path', 'max_size_mb', 'max_image_size_kb', 'allowed_ext'];

const showForm = ref(false);
const editingId = ref(null);
const saving = ref(false);
const form = reactive({
  rule_type: 'required_file',
  value: '',
  severity: 'error',
  message: '',
});

function openAdd() {
  editingId.value = null;
  form.rule_type = 'required_file';
  form.value = '';
  form.severity = 'error';
  form.message = '';
  showForm.value = true;
}

function openEdit(rule) {
  editingId.value = rule.id;
  form.rule_type = rule.rule_type;
  form.value = rule.value;
  form.severity = rule.severity;
  form.message = rule.message ?? '';
  showForm.value = true;
}

async function handleSubmit() {
  if (!form.value.trim()) return;
  saving.value = true;
  try {
    const payload = {
      rule_type: form.rule_type,
      value: form.value.trim(),
      severity: form.severity,
      message: form.message.trim() || null,
    };
    if (editingId.value) {
      await stackApi.updateRule(editingId.value, payload);
      toastStore.push({ title: 'Aturan validasi diperbarui', variant: 'success' });
    } else {
      await stackApi.createRule(props.stackId, payload);
      toastStore.push({ title: 'Aturan validasi ditambahkan', variant: 'success' });
    }
    showForm.value = false;
    emit('changed');
  } catch (err) {
    toastStore.push({
      title: 'Gagal menyimpan aturan',
      description: err.response?.data?.message || 'Periksa kembali isian Anda.',
      variant: 'error',
    });
  } finally {
    saving.value = false;
  }
}

async function handleDelete(rule) {
  try {
    await stackApi.deleteRule(rule.id);
    toastStore.push({ title: `Aturan ${rule.value} dihapus`, variant: 'info' });
    emit('changed');
  } catch {
    toastStore.push({ title: 'Gagal menghapus aturan', variant: 'error' });
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex items-center justify-between gap-3">
      <p class="text-xs text-(--ink-500)">
        Aturan teknis yang dipakai FolderValidator saat memeriksa arsip ZIP user.
      </p>
      <UiButton v-if="!showForm" variant="primary" size="sm" @click="openAdd">
        <Plus class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Tambah aturan</span>
      </UiButton>
    </div>

    <form
      v-if="showForm"
      class="rounded-md border border-(--border) bg-[#fafbf5] p-4 space-y-3"
      @submit.prevent="handleSubmit"
    >
      <div class="flex items-center justify-between">
        <p class="text-xs font-semibold text-(--ink-900)">
          {{ editingId ? 'Edit aturan validasi' : 'Tambah aturan validasi' }}
        </p>
        <button type="button" class="text-(--ink-500) hover:text-(--ink-900) cursor-pointer" @click="showForm = false">
          <X class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="flex flex-col gap-1.5">
          <label for="rule-type" class="text-sm font-medium text-(--ink-900)">Tipe aturan</label>
          <select
            id="rule-type"
            v-model="form.rule_type"
            class="h-10 rounded-md border border-(--border) bg-(--card) px-3 font-mono text-xs text-(--ink-900)"
          >
            <option v-for="t in RULE_TYPES" :key="t" :value="t">{{ t }}</option>
          </select>
        </div>

        <UiInput v-model="form.value" label="Nilai / Target" mono placeholder="Contoh: package.json atau 50" required />

        <div class="flex flex-col gap-1.5">
          <label for="rule-severity" class="text-sm font-medium text-(--ink-900)">Severity</label>
          <select
            id="rule-severity"
            v-model="form.severity"
            class="h-10 rounded-md border border-(--border) bg-(--card) px-3 font-mono text-xs text-(--ink-900)"
          >
            <option value="error">error</option>
            <option value="warning">warning</option>
          </select>
        </div>
      </div>

      <UiInput v-model="form.message" label="Pesan & saran saat melanggar" placeholder="Contoh: File package.json tidak ditemukan di root." />

      <div class="flex justify-end pt-1">
        <UiButton type="submit" variant="primary" size="sm" :loading="saving">
          {{ editingId ? 'Simpan' : 'Tambahkan' }}
        </UiButton>
      </div>
    </form>

    <div v-if="loading" class="h-40 rounded-md border border-(--border) bg-[#f7f9ef] animate-pulse" />

    <div v-else-if="rules.length === 0" class="rounded-md border border-(--border) bg-(--card) p-6 text-center text-xs text-(--ink-500)">
      Belum ada aturan validasi untuk stack ini.
    </div>

    <ul v-else class="divide-y divide-(--border) rounded-md border border-(--border) bg-(--card)">
      <li
        v-for="rule in rules"
        :key="rule.id"
        class="px-4 py-3 flex items-start justify-between gap-3"
      >
        <div class="min-w-0 space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <UiBadge :variant="rule.severity === 'error' ? 'error' : 'warning'" mono>
              {{ rule.severity }}
            </UiBadge>
            <span class="font-mono text-xs text-(--ink-500)">{{ rule.rule_type }}</span>
            <code class="font-mono text-xs font-semibold text-(--ink-900)">{{ rule.value }}</code>
          </div>
          <p v-if="rule.message" class="text-xs text-(--ink-700)">
            {{ rule.message }}
          </p>
        </div>

        <div class="flex items-center gap-1 shrink-0">
          <UiButton variant="ghost" size="sm" aria-label="Edit aturan" @click="openEdit(rule)">
            <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
          </UiButton>
          <UiButton variant="ghost" size="sm" aria-label="Hapus aturan" @click="handleDelete(rule)">
            <Trash2 class="h-3.5 w-3.5 text-(--status-error-text)" aria-hidden="true" />
          </UiButton>
        </div>
      </li>
    </ul>
  </div>
</template>
