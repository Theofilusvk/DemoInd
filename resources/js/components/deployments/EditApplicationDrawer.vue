<script setup>
import { reactive, ref, watch } from 'vue';
import { UiButton, UiDrawer, UiInput } from '@/components/ui';
import { useDeploymentsStore } from '@/stores/deployments';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  application: {
    type: Object,
    default: null,
  },
  stacks: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['close', 'saved']);

const deploymentsStore = useDeploymentsStore();

const form = reactive({
  name: '',
  stack_id: '',
  subdomain: '',
  description: '',
});
const error = ref('');
const saving = ref(false);

watch(
  () => [props.open, props.application],
  ([isOpen]) => {
    if (!isOpen || !props.application) return;
    error.value = '';
    form.name = props.application.name ?? '';
    form.stack_id = props.application.stack_id ?? '';
    form.subdomain = props.application.subdomain ?? '';
    form.description = props.application.description ?? '';
  },
);

async function handleSubmit() {
  if (!props.application) return;
  error.value = '';

  if (!form.name.trim()) {
    error.value = 'Nama aplikasi wajib diisi.';
    return;
  }
  if (!form.stack_id) {
    error.value = 'Stack aplikasi wajib dipilih.';
    return;
  }

  saving.value = true;
  try {
    const payload = {
      name: form.name.trim(),
      stack_id: Number(form.stack_id),
      subdomain: form.subdomain.trim() || null,
      description: form.description.trim() || null,
    };

    const res = await deploymentsStore.updateApplication(props.application.id, payload);
    if (res.ok && res.application) {
      emit('saved', res.application);
    } else {
      error.value = res.message || 'Gagal memperbarui aplikasi.';
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <UiDrawer
    :open="open && Boolean(application)"
    :title="application ? `Edit Aplikasi: ${application.name}` : 'Edit Aplikasi'"
    subtitle="Perbarui nama, stack runtime, subdomain, atau deskripsi aplikasi"
    @close="emit('close')"
  >
    <form v-if="application" id="edit-application-form" class="space-y-4" @submit.prevent="handleSubmit">
      <p
        v-if="error"
        role="alert"
        class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3 py-2 text-xs font-medium text-(--status-error-text)"
      >
        {{ error }}
      </p>

      <UiInput
        v-model="form.name"
        label="Nama aplikasi"
        name="edit_app_name"
        placeholder="Contoh: kasir-warung"
        required
      />

      <div class="flex flex-col gap-1.5">
        <label for="edit-app-stack" class="text-sm font-medium text-(--ink-900)">
          Stack runtime <span class="text-(--status-error-text)" aria-hidden="true">*</span>
        </label>
        <select
          id="edit-app-stack"
          v-model="form.stack_id"
          name="edit_app_stack_id"
          required
          class="w-full h-9 rounded-md border border-(--border) bg-(--card) px-3 text-sm text-(--ink-900) hover:border-(--ink-500) focus:border-(--ink-900) transition-colors"
        >
          <option value="" disabled>Pilih stack...</option>
          <option
            v-for="stack in stacks"
            :key="stack.id"
            :value="stack.id"
          >
            {{ stack.name }} ({{ stack.slug }})
          </option>
        </select>
      </div>

      <UiInput
        v-model="form.subdomain"
        label="Subdomain (opsional)"
        name="edit_app_subdomain"
        mono
        placeholder="contoh: kasir-warung"
        hint="Hanya huruf, angka, tanda hubung (-), dan underscore (_)."
      />

      <div class="flex flex-col gap-1.5">
        <label for="edit-app-desc" class="text-sm font-medium text-(--ink-900)">
          Deskripsi
        </label>
        <textarea
          id="edit-app-desc"
          v-model="form.description"
          name="edit_app_description"
          rows="4"
          placeholder="Deskripsi singkat aplikasi Anda"
          class="w-full rounded-md border border-(--border) bg-(--card) px-3 py-2 text-sm text-(--ink-900) placeholder:text-(--ink-300) hover:border-(--ink-500) focus:border-(--ink-900) transition-colors"
        />
      </div>
    </form>

    <template #footer>
      <UiButton variant="subtle" size="sm" :disabled="saving" @click="emit('close')">
        Batal
      </UiButton>
      <UiButton
        type="submit"
        form="edit-application-form"
        variant="primary"
        size="sm"
        :loading="saving"
      >
        Simpan perubahan
      </UiButton>
    </template>
  </UiDrawer>
</template>
