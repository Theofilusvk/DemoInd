<script setup>
import { reactive, ref, watch } from 'vue';
import {
  AlertCircle,
  CheckCircle2,
  Database,
  KeyRound,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
  X,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiInput } from '@/components/ui';
import { applicationApi, extractApiError } from '@/services/applicationApi';
import { useToastStore } from '@/stores/toast';

const props = defineProps({
  applicationId: {
    type: Number,
    required: true,
  },
});

const emit = defineEmits(['changed']);
const toastStore = useToastStore();

const items = ref([]);
const loading = ref(false);
const loadError = ref('');

const showForm = ref(false);
const editingId = ref(null);
const editingWasSecret = ref(false);
const saving = ref(false);
const provisioningDb = ref(false);
const deletingId = ref(null);
const formError = ref('');

const dbEngine = ref('mysql');
const dbNameInput = ref('');
const provisionedBanner = ref(null);

const form = reactive({
  key: '',
  value: '',
  is_secret: false,
});

async function fetchEnvVars() {
  if (!props.applicationId) return;
  loading.value = true;
  loadError.value = '';
  try {
    items.value = await applicationApi.listEnvVars(props.applicationId);
  } catch (err) {
    loadError.value = extractApiError(err, 'Gagal memuat daftar environment variables.');
  } finally {
    loading.value = false;
  }
}

watch(
  () => props.applicationId,
  () => {
    showForm.value = false;
    editingId.value = null;
    editingWasSecret.value = false;
    formError.value = '';
    provisionedBanner.value = null;
    fetchEnvVars();
  },
  { immediate: true },
);

function openAdd() {
  editingId.value = null;
  editingWasSecret.value = false;
  form.key = '';
  form.value = '';
  form.is_secret = false;
  formError.value = '';
  showForm.value = true;
}

function openEdit(item) {
  editingId.value = item.id;
  editingWasSecret.value = Boolean(item.is_secret);
  form.key = item.key;
  form.value = item.is_secret ? '' : (item.value ?? '');
  form.is_secret = Boolean(item.is_secret);
  formError.value = '';
  showForm.value = true;
}

function closeForm() {
  showForm.value = false;
  formError.value = '';
}

async function handleSubmit() {
  const normalizedKey = form.key.trim().toUpperCase();
  if (!normalizedKey) {
    formError.value = 'Nama key wajib diisi.';
    return;
  }

  saving.value = true;
  formError.value = '';
  try {
    const payload = {
      key: normalizedKey,
      value: form.value === '' ? null : form.value,
      is_secret: Boolean(form.is_secret),
    };

    if (editingId.value) {
      await applicationApi.updateEnvVar(editingId.value, payload);
      toastStore.push({ title: `Variabel ${normalizedKey} diperbarui`, variant: 'success' });
    } else {
      await applicationApi.createEnvVar(props.applicationId, payload);
      toastStore.push({ title: `Variabel ${normalizedKey} ditambahkan`, variant: 'success' });
    }

    showForm.value = false;
    await fetchEnvVars();
    emit('changed');
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal menyimpan environment variable.');
  } finally {
    saving.value = false;
  }
}

async function handleProvisionDb() {
  if (provisioningDb.value) return;
  provisioningDb.value = true;
  try {
    const res = await applicationApi.provisionDatabase(
      props.applicationId,
      dbEngine.value,
      dbNameInput.value,
    );
    provisionedBanner.value = res;
    await fetchEnvVars();
    emit('changed');
    toastStore.push({
      title: `Database ${res.database} siap digunakan`,
      description: `User ${res.username} (${res.engine === 'pgsql' ? 'PostgreSQL' : 'MySQL'}) dibuat terisolasi untuk aplikasi ini.`,
      variant: 'success',
    });
  } catch (err) {
    const label = dbEngine.value === 'pgsql' ? 'PostgreSQL' : 'MySQL';
    toastStore.push({
      title: `Gagal membuat database ${label}`,
      description: extractApiError(err, `Pastikan server ${label} lokal aktif.`),
      variant: 'error',
    });
  } finally {
    provisioningDb.value = false;
  }
}

async function handleDelete(item) {
  deletingId.value = item.id;
  try {
    await applicationApi.deleteEnvVar(item.id);
    toastStore.push({ title: `Variabel ${item.key} dihapus`, variant: 'info' });
    await fetchEnvVars();
    emit('changed');
  } catch (err) {
    toastStore.push({
      title: 'Gagal menghapus variabel',
      description: extractApiError(err, 'Coba ulangi beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    deletingId.value = null;
  }
}
</script>

<template>
  <section aria-labelledby="detail-env-heading" class="space-y-3 border-t border-(--border) pt-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2">
        <h3
          id="detail-env-heading"
          class="text-xs font-semibold uppercase tracking-wide text-(--ink-500) inline-flex items-center gap-1.5"
        >
          <KeyRound class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
          <span>Environment Variables</span>
        </h3>
        <UiBadge variant="neutral" mono>
          {{ items.length }}
        </UiBadge>
      </div>

      <div v-if="!showForm" class="flex flex-wrap items-center gap-1.5">
        <UiButton variant="outline" size="sm" @click="openAdd">
          <Plus class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Tambah variabel</span>
        </UiButton>
      </div>
    </div>

    <!-- Bar Provisioning Database Terisolasi (MySQL / PostgreSQL) -->
    <div class="rounded-md border border-(--border) bg-[#fafbf5] p-3 space-y-2.5">
      <div class="flex flex-wrap items-center gap-2">
        <select
          v-model="dbEngine"
          aria-label="Pilih tipe database"
          class="h-8 rounded-md border border-(--border) bg-(--card) px-2.5 text-xs font-medium text-(--ink-900)"
        >
          <option value="mysql">MySQL (3306)</option>
          <option value="pgsql">PostgreSQL (5432)</option>
        </select>

        <input
          v-model="dbNameInput"
          type="text"
          aria-label="Nama database opsional"
          placeholder="Nama DB (opsional)"
          class="h-8 flex-1 min-w-[140px] rounded-md border border-(--border) bg-(--card) px-2.5 font-mono text-xs text-(--ink-900) placeholder:text-(--ink-300)"
        />

        <UiButton
          variant="outline"
          size="sm"
          :loading="provisioningDb"
          @click="handleProvisionDb"
        >
          <Database class="h-3.5 w-3.5" aria-hidden="true" />
          <span>Buat User &amp; DB Terisolasi</span>
        </UiButton>
      </div>

      <div
        v-if="provisionedBanner"
        class="rounded border border-(--status-success-text)/35 bg-(--status-success-bg)/60 px-3 py-2 text-xs space-y-1"
      >
        <p class="font-semibold text-(--ink-900) inline-flex items-center gap-1.5">
          <CheckCircle2 class="h-3.5 w-3.5 text-(--status-success-text)" aria-hidden="true" />
          <span>Kredensial {{ provisionedBanner.engine === 'pgsql' ? 'PostgreSQL (pgAdmin)' : 'MySQL (Workbench)' }} siap</span>
        </p>
        <p class="font-mono text-[11px] text-(--ink-900) break-all">
          Host: {{ provisionedBanner.host }}:{{ provisionedBanner.port }} · DB: {{ provisionedBanner.database }} · User: {{ provisionedBanner.username }} · Pass: {{ provisionedBanner.password }}
        </p>
      </div>
    </div>

    <form
      v-if="showForm"
      class="rounded-md border border-(--border) bg-[#fafbf5] p-3.5 space-y-3"
      @submit.prevent="handleSubmit"
    >
      <div class="flex items-center justify-between">
        <p class="text-xs font-semibold text-(--ink-900)">
          {{ editingId ? 'Edit environment variable' : 'Tambah environment variable' }}
        </p>
        <button
          type="button"
          aria-label="Tutup form variabel"
          class="text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
          @click="closeForm"
        >
          <X class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <p
        v-if="formError"
        role="alert"
        class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3 py-2 text-xs font-medium text-(--status-error-text)"
      >
        {{ formError }}
      </p>

      <UiInput
        v-model="form.key"
        label="Key"
        name="env_key"
        mono
        placeholder="CONTOH_KEY"
        hint="Huruf kapital, angka, dan underscore; diawali huruf."
        required
      />

      <UiInput
        v-model="form.value"
        label="Value"
        name="env_value"
        mono
        :type="form.is_secret ? 'password' : 'text'"
        :password-toggle="form.is_secret"
        :placeholder="
          editingId && editingWasSecret
            ? 'Masukkan nilai baru (nilai lama disembunyikan)'
            : 'Nilai konfigurasi (opsional)'
        "
      />

      <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
        <label class="inline-flex items-center gap-2 text-xs text-(--ink-900) cursor-pointer">
          <input
            v-model="form.is_secret"
            type="checkbox"
            class="h-4 w-4 rounded-sm border-(--border) accent-(--ink-900)"
          />
          <span>Tandai sebagai secret (nilai disembunyikan)</span>
        </label>

        <div class="flex items-center gap-2">
          <UiButton variant="subtle" size="sm" :disabled="saving" @click="closeForm">
            Batal
          </UiButton>
          <UiButton type="submit" variant="primary" size="sm" :loading="saving">
            {{ editingId ? 'Simpan perubahan' : 'Tambah' }}
          </UiButton>
        </div>
      </div>
    </form>

    <div
      v-if="loadError"
      role="alert"
      class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3.5 py-2.5 flex items-center justify-between gap-3 text-xs text-(--status-error-text)"
    >
      <div class="flex items-center gap-2 min-w-0">
        <AlertCircle class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span class="truncate">{{ loadError }}</span>
      </div>
      <UiButton variant="outline" size="sm" @click="fetchEnvVars">
        <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Muat ulang</span>
      </UiButton>
    </div>

    <div
      v-else-if="loading"
      class="rounded-md border border-(--border) bg-(--card) p-4 text-xs text-(--ink-500)"
    >
      Memuat daftar environment variables...
    </div>

    <div
      v-else-if="items.length === 0"
      class="rounded-md border border-dashed border-(--border) bg-(--card) p-4 text-center text-xs text-(--ink-500)"
    >
      Belum ada environment variable tersimpan untuk aplikasi ini.
    </div>

    <ul v-else class="divide-y divide-(--border) border border-(--border) rounded-md bg-(--card)">
      <li
        v-for="item in items"
        :key="item.id"
        class="px-3.5 py-2.5 flex items-start justify-between gap-3"
      >
        <div class="min-w-0 space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="font-mono text-xs font-semibold text-(--ink-900) break-all">
              {{ item.key }}
            </span>
            <UiBadge :variant="item.is_secret ? 'warning' : 'neutral'" mono>
              {{ item.is_secret ? 'secret' : 'plain' }}
            </UiBadge>
          </div>
          <p class="font-mono text-xs text-(--ink-500) break-all">
            {{ item.value ?? '(kosong)' }}
          </p>
        </div>

        <div class="flex items-center gap-1 shrink-0">
          <button
            type="button"
            :aria-label="`Edit ${item.key}`"
            class="h-7 w-7 inline-flex items-center justify-center rounded-md border border-(--border) bg-(--card) text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-900) transition-colors cursor-pointer"
            @click="openEdit(item)"
          >
            <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
          </button>
          <button
            type="button"
            :aria-label="`Hapus ${item.key}`"
            :disabled="deletingId === item.id"
            class="h-7 w-7 inline-flex items-center justify-center rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) text-(--status-error-text) hover:bg-[#f6d3d0] transition-colors cursor-pointer disabled:opacity-45"
            @click="handleDelete(item)"
          >
            <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      </li>
    </ul>
  </section>
</template>
