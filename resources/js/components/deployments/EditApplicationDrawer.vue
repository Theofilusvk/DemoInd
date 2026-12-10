<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { UiButton, UiDrawer, UiInput } from '@/components/ui';
import { useDeploymentsStore } from '@/stores/deployments';
import { LARAVEL_VIEW_OPTIONS } from '@/utils/submissionHelpers';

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
  laravel_views: ['blade'],
  subdomain: '',
  description: '',
});
const error = ref('');
const saving = ref(false);

const visibleStacks = computed(() =>
  props.stacks.filter((s) => s.is_active || !['vue', 'react'].includes(s.slug) || s.id === Number(form.stack_id)),
);

const isLaravelStack = computed(() => {
  const chosen = props.stacks.find((s) => Number(s.id) === Number(form.stack_id));
  return chosen?.slug === 'laravel';
});

function toggleView(value, checked) {
  const next = new Set(form.laravel_views);
  if (checked) next.add(value);
  else next.delete(value);
  form.laravel_views = Array.from(next);
}

watch(
  () => [props.open, props.application],
  ([isOpen]) => {
    if (!isOpen || !props.application) return;
    error.value = '';
    form.name = props.application.name ?? '';
    form.stack_id = props.application.stack_id ?? '';
    form.laravel_views = Array.isArray(props.application.laravel_views) && props.application.laravel_views.length > 0
      ? [...props.application.laravel_views]
      : ['blade'];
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
  if (isLaravelStack.value && form.laravel_views.length === 0) {
    error.value = 'Pilih minimal 1 view Laravel (Blade, Vue, atau React).';
    return;
  }

  saving.value = true;
  try {
    const payload = {
      name: form.name.trim(),
      stack_id: Number(form.stack_id),
      laravel_views: isLaravelStack.value ? form.laravel_views : null,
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
            v-for="stack in visibleStacks"
            :key="stack.id"
            :value="stack.id"
          >
            {{ stack.name }} ({{ stack.slug }})
          </option>
        </select>
      </div>

      <div v-if="isLaravelStack" class="rounded-md border border-(--border) bg-[#fafbf5] p-3 space-y-2">
        <p class="text-xs font-semibold text-(--ink-900)">View Laravel</p>
        <div class="flex flex-wrap gap-3">
          <label
            v-for="opt in LARAVEL_VIEW_OPTIONS"
            :key="opt.value"
            class="inline-flex items-center gap-1.5 text-xs text-(--ink-900) cursor-pointer"
          >
            <input
              type="checkbox"
              :checked="form.laravel_views.includes(opt.value)"
              class="h-3.5 w-3.5 accent-(--ink-900)"
              @change="toggleView(opt.value, $event.target.checked)"
            />
            <span>{{ opt.label }}</span>
          </label>
        </div>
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
