<script setup>
import { reactive, ref, watch } from 'vue';
import { UiButton, UiDrawer, UiInput } from '@/components/ui';
import { stackApi } from '@/services/stackApi';

const props = defineProps({
  open: { type: Boolean, default: false },
  stack: { type: Object, default: null },
});

const emit = defineEmits(['close', 'saved']);

const form = reactive({
  name: '',
  slug: '',
  description: '',
  is_active: true,
});
const error = ref('');
const saving = ref(false);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return;
    error.value = '';
    form.name = props.stack?.name ?? '';
    form.slug = props.stack?.slug ?? '';
    form.description = props.stack?.description ?? '';
    form.is_active = props.stack ? Boolean(props.stack.is_active) : true;
  },
);

async function handleSubmit() {
  error.value = '';
  if (!form.name.trim()) {
    error.value = 'Nama stack wajib diisi.';
    return;
  }

  saving.value = true;
  try {
    const payload = {
      name: form.name.trim(),
      ...(form.slug.trim() ? { slug: form.slug.trim() } : {}),
      description: form.description.trim() || null,
      is_active: form.is_active,
    };
    const saved = props.stack
      ? await stackApi.update(props.stack.id, payload)
      : await stackApi.create(payload);
    emit('saved', saved);
  } catch (err) {
    const data = err.response?.data;
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    error.value = first || data?.message || 'Gagal menyimpan stack.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <UiDrawer
    :open="open"
    :title="stack ? `Edit Stack: ${stack.name}` : 'Tambah Stack Baru'"
    subtitle="Atur nama, slug template deploy, dan status aktif"
    @close="emit('close')"
  >
    <form id="admin-stack-form" class="space-y-4" @submit.prevent="handleSubmit">
      <p
        v-if="error"
        role="alert"
        class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3 py-2 text-xs font-medium text-(--status-error-text)"
      >
        {{ error }}
      </p>

      <UiInput
        v-model="form.name"
        label="Nama stack"
        name="stack_name"
        placeholder="Contoh: React Vite"
        required
      />

      <UiInput
        v-model="form.slug"
        label="Slug (opsional)"
        name="stack_slug"
        mono
        placeholder="Otomatis dari nama jika dikosongkan"
        hint="Cocokkan dengan nama file .stub di resources/deploy-templates/"
      />

      <div class="flex flex-col gap-1.5">
        <label for="stack-desc" class="text-sm font-medium text-(--ink-900)">
          Deskripsi
        </label>
        <textarea
          id="stack-desc"
          v-model="form.description"
          rows="3"
          placeholder="Deskripsi singkat teknologi stack"
          class="w-full rounded-md border border-(--border) bg-(--card) px-3 py-2 text-sm text-(--ink-900) placeholder:text-(--ink-300) hover:border-(--ink-500) focus:border-(--ink-900)"
        />
      </div>

      <label class="inline-flex items-center gap-2 text-sm text-(--ink-900) cursor-pointer">
        <input
          v-model="form.is_active"
          type="checkbox"
          class="h-4 w-4 rounded-sm border-(--border) accent-(--ink-900)"
        />
        <span>Aktifkan stack agar bisa dipilih user saat Submission</span>
      </label>
    </form>

    <template #footer>
      <UiButton variant="subtle" size="sm" :disabled="saving" @click="emit('close')">
        Batal
      </UiButton>
      <UiButton type="submit" form="admin-stack-form" variant="primary" size="sm" :loading="saving">
        {{ stack ? 'Simpan perubahan' : 'Tambah stack' }}
      </UiButton>
    </template>
  </UiDrawer>
</template>
