<script setup>
import { computed, ref } from 'vue';
import {
  ArrowLeft,
  Check,
  CheckCircle2,
  Clock,
  Copy,
  Database,
  Eye,
  EyeOff,
  Loader2,
  Plus,
  Rocket,
  Save,
  ShieldCheck,
  Sparkles,
  Trash2,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiCard, UiInput } from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import {
  APPROVED_DB_ENGINES,
  buildIsolatedDbPreview,
  DEPLOY_PIPELINE_STEPS,
  formatLaravelViews,
  slugifyAppName,
  validateEnvValues,
} from '@/utils/submissionHelpers';

const props = defineProps({
  applicationId: {
    type: [Number, String, null],
    default: null,
  },
  appName: {
    type: String,
    default: '',
  },
  stackName: {
    type: String,
    default: '',
  },
  stackSlug: {
    type: String,
    default: '',
  },
  laravelViews: {
    type: Array,
    default: () => ['blade'],
  },
  uploadedFileName: {
    type: String,
    default: '',
  },
  uploadedVersionTag: {
    type: String,
    default: '',
  },
  useDatabase: {
    type: Boolean,
    default: true,
  },
  dbEngine: {
    type: String,
    default: 'mysql',
  },
  provisionedDb: {
    type: Object,
    default: null,
  },
  detectedEnvSource: {
    type: String,
    default: null,
  },
  deployTarget: {
    type: String,
    default: 'docker',
  },
  envKeys: {
    type: Array,
    default: () => [],
  },
  envValues: {
    type: Object,
    default: () => ({}),
  },
  customEnvVars: {
    type: Array,
    default: () => [],
  },
  deploying: {
    type: Boolean,
    default: false,
  },
  provisioningDb: {
    type: Boolean,
    default: false,
  },
  savingDraft: {
    type: Boolean,
    default: false,
  },
  deployStageIndex: {
    type: Number,
    default: -1,
  },
});

const emit = defineEmits([
  'update:useDatabase',
  'update:dbEngine',
  'update:deployTarget',
  'update-env',
  'add-custom-env',
  'update-custom-env',
  'remove-custom-env',
  'provision-db',
  'save-draft',
  'prev',
  'deploy',
]);

const authStore = useAuthStore();
const submittedAttempt = ref(false);
const showProvisionedPassword = ref(false);
const copiedField = ref('');

const hasDatabasePreset = computed(() =>
  props.envKeys.some((item) => item.category === 'database'),
);

const visibleEnvKeys = computed(() =>
  props.envKeys.filter((item) => props.useDatabase || item.category !== 'database'),
);

const validation = computed(() =>
  validateEnvValues(props.envKeys, props.envValues, {
    useDatabase: props.useDatabase,
    customEnvVars: props.customEnvVars,
  }),
);

const appSlug = computed(() => slugifyAppName(props.appName) || 'aplikasi-baru');
const targetDomain = computed(() => `${appSlug.value}.domain.com`);
const dbPreview = computed(() =>
  buildIsolatedDbPreview(authStore.user, props.appName, props.applicationId),
);
const laravelViewsLabel = computed(() =>
  props.stackSlug === 'laravel' ? formatLaravelViews(props.laravelViews) : '',
);

function handleSubmit() {
  submittedAttempt.value = true;
  if (!validation.value.valid) return;
  emit('deploy');
}

function stepStatus(index) {
  if (props.deployStageIndex > index) return 'done';
  if (props.deployStageIndex === index) return 'running';
  return 'pending';
}

async function copyCredential(key, value) {
  if (!value) return;
  try {
    await navigator.clipboard?.writeText(String(value));
    copiedField.value = key;
    setTimeout(() => {
      copiedField.value = '';
    }, 1500);
  } catch {
    copiedField.value = '';
  }
}
</script>

<template>
  <UiCard v-if="!deploying" padding="lg" class="space-y-6">
    <div class="space-y-1 border-b border-(--border) pb-4">
      <h2 class="text-base font-semibold text-(--ink-900)">
        Langkah 5: Database, environment, dan deploy
      </h2>
      <p class="text-sm text-(--ink-500)">
        Tinjau ringkasan submission, buat user &amp; database terisolasi otomatis (MySQL / PostgreSQL), lalu lengkapi variabel environment untuk <code class="font-mono text-xs text-(--ink-900)">{{ targetDomain }}</code>.
      </p>
    </div>

    <!-- Ringkasan Submission sebelum simpan akhir -->
    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-px bg-(--border) border border-(--border) rounded-md overflow-hidden">
      <div class="bg-[#fafbf5] p-3.5">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Aplikasi</dt>
        <dd class="mt-0.5 text-xs font-semibold text-(--ink-900) truncate">
          {{ appName || '—' }}
        </dd>
        <dd class="font-mono text-[11px] text-(--ink-500) truncate">
          {{ targetDomain }}
        </dd>
      </div>
      <div class="bg-[#fafbf5] p-3.5">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Stack</dt>
        <dd class="mt-0.5 text-xs font-semibold text-(--ink-900)">
          {{ stackName || stackSlug || '—' }}
        </dd>
        <dd v-if="laravelViewsLabel" class="font-mono text-[11px] text-(--ink-500) truncate">
          View: {{ laravelViewsLabel }}
        </dd>
      </div>
      <div class="bg-[#fafbf5] p-3.5">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Arsip tervalidasi</dt>
        <dd class="mt-0.5 font-mono text-xs font-semibold text-(--ink-900) truncate">
          {{ uploadedFileName || 'Belum ada arsip' }}
        </dd>
      </div>
      <div class="bg-[#fafbf5] p-3.5">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Mode database</dt>
        <dd class="mt-0.5 text-xs font-semibold text-(--ink-900)">
          {{ useDatabase ? (dbEngine === 'pgsql' ? 'PostgreSQL' : 'MySQL') : 'Tanpa database' }}
        </dd>
      </div>
    </dl>

    <!-- Toggle & Provisioning Database Terisolasi (MySQL / PostgreSQL) -->
    <div class="rounded-md border border-(--border) bg-(--card) p-5 space-y-5">
      <div class="flex items-start gap-3">
        <input
          id="use-database-toggle"
          :checked="useDatabase"
          type="checkbox"
          class="mt-0.5 h-4 w-4 rounded-sm border-(--border) accent-(--ink-900) cursor-pointer"
          @change="emit('update:useDatabase', $event.target.checked)"
        />
        <label for="use-database-toggle" class="space-y-0.5 text-xs cursor-pointer">
          <span class="font-semibold text-(--ink-900) inline-flex items-center gap-1.5">
            <Database class="h-3.5 w-3.5 text-(--ink-700)" aria-hidden="true" />
            <span>Aplikasi ini menggunakan database</span>
          </span>
          <p class="text-(--ink-500) leading-relaxed">
            Matikan jika proyek Anda tidak memakai database agar kolom <code class="font-mono">DB_*</code> dilewati.
          </p>
        </label>
      </div>

      <div v-if="useDatabase && hasDatabasePreset" class="border-t border-(--border) pt-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="text-xs font-semibold text-(--ink-900)">
            Pilih tipe database (MySQL / PostgreSQL)
          </p>
          <span class="text-[11px] text-(--ink-500)">
            Nama DB otomatis dibuat dari ID aplikasi &amp; slug
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <button
            v-for="engine in APPROVED_DB_ENGINES"
            :key="engine.value"
            type="button"
            :aria-pressed="dbEngine === engine.value ? 'true' : 'false'"
            :class="[
              'rounded-md border px-4 py-3 text-left transition-colors cursor-pointer flex items-center justify-between',
              dbEngine === engine.value
                ? 'border-(--ink-900) bg-[#fafcf2]'
                : 'border-(--border) bg-(--card) hover:border-(--ink-500)',
            ]"
            @click="emit('update:dbEngine', engine.value)"
          >
            <span class="text-xs font-semibold text-(--ink-900)">{{ engine.label }}</span>
            <Check
              v-if="dbEngine === engine.value"
              class="h-4 w-4 text-(--ink-900)"
              aria-hidden="true"
            />
          </button>
        </div>

        <div class="rounded-md border border-(--border) bg-[#fafbf5] p-4 space-y-3">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
              <p class="text-xs font-semibold text-(--ink-900)">
                Identitas Database Otomatis
              </p>
              <p class="font-mono text-xs text-(--ink-700)">
                User: <strong class="text-(--ink-900)">{{ dbPreview.dbUsername }}</strong> · DB: <strong class="text-(--ink-900)">{{ dbPreview.dbName }}</strong>
              </p>
            </div>

            <UiButton
              variant="outline"
              size="md"
              class="shrink-0"
              :loading="provisioningDb"
              @click="emit('provision-db')"
            >
              <Sparkles class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Buat User &amp; DB {{ dbEngine === 'pgsql' ? 'PostgreSQL' : 'MySQL' }}</span>
            </UiButton>
          </div>

          <div class="flex flex-wrap items-center gap-2 text-[11px] text-(--ink-700) pt-1 border-t border-(--border)/60">
            <ShieldCheck class="h-3.5 w-3.5 text-(--status-success-text) shrink-0" aria-hidden="true" />
            <span>
              Isolasi multi-tenant: User <code class="font-mono font-semibold text-(--ink-900)">{{ dbPreview.dbUsername }}</code> hanya dapat mengakses database milik aplikasi Anda dan siap dibuka di MySQL Workbench / pgAdmin.
            </span>
          </div>
        </div>

        <!-- Panel kredensial DB yang berhasil di-provision (Workbench / pgAdmin ready) -->
        <div
          v-if="provisionedDb"
          class="rounded-md border border-(--status-success-text)/35 bg-(--status-success-bg)/55 p-4 space-y-3"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs font-semibold text-(--ink-900) inline-flex items-center gap-1.5">
              <CheckCircle2 class="h-4 w-4 text-(--status-success-text)" aria-hidden="true" />
              <span>Database Siap · Kredensial {{ provisionedDb.engine === 'pgsql' ? 'PostgreSQL (pgAdmin)' : 'MySQL (Workbench)' }}</span>
            </p>
            <UiBadge variant="success" mono>
              Terisolasi
            </UiBadge>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs font-mono">
            <div class="rounded border border-(--border) bg-(--card) px-2.5 py-2">
              <p class="text-[10px] text-(--ink-500) uppercase">Host : Port</p>
              <p class="font-semibold text-(--ink-900) truncate">{{ provisionedDb.host }}:{{ provisionedDb.port }}</p>
            </div>
            <div class="rounded border border-(--border) bg-(--card) px-2.5 py-2 flex items-center justify-between gap-1">
              <div class="min-w-0">
                <p class="text-[10px] text-(--ink-500) uppercase">Database</p>
                <p class="font-semibold text-(--ink-900) truncate">{{ provisionedDb.database }}</p>
              </div>
              <button
                type="button"
                aria-label="Salin nama database"
                class="p-1 text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
                @click="copyCredential('db', provisionedDb.database)"
              >
                <Check v-if="copiedField === 'db'" class="h-3.5 w-3.5 text-(--status-success-text)" />
                <Copy v-else class="h-3.5 w-3.5" />
              </button>
            </div>
            <div class="rounded border border-(--border) bg-(--card) px-2.5 py-2 flex items-center justify-between gap-1">
              <div class="min-w-0">
                <p class="text-[10px] text-(--ink-500) uppercase">Username</p>
                <p class="font-semibold text-(--ink-900) truncate">{{ provisionedDb.username }}</p>
              </div>
              <button
                type="button"
                aria-label="Salin username database"
                class="p-1 text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
                @click="copyCredential('user', provisionedDb.username)"
              >
                <Check v-if="copiedField === 'user'" class="h-3.5 w-3.5 text-(--status-success-text)" />
                <Copy v-else class="h-3.5 w-3.5" />
              </button>
            </div>
            <div class="rounded border border-(--border) bg-(--card) px-2.5 py-2 flex items-center justify-between gap-1">
              <div class="min-w-0">
                <p class="text-[10px] text-(--ink-500) uppercase">Password</p>
                <p class="font-semibold text-(--ink-900) truncate">
                  {{ showProvisionedPassword ? provisionedDb.password : '••••••••••••' }}
                </p>
              </div>
              <div class="flex items-center gap-0.5 shrink-0">
                <button
                  type="button"
                  aria-label="Tampilkan atau sembunyikan password database"
                  class="p-1 text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
                  @click="showProvisionedPassword = !showProvisionedPassword"
                >
                  <EyeOff v-if="showProvisionedPassword" class="h-3.5 w-3.5" />
                  <Eye v-else class="h-3.5 w-3.5" />
                </button>
                <button
                  type="button"
                  aria-label="Salin password database"
                  class="p-1 text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
                  @click="copyCredential('pass', provisionedDb.password)"
                >
                  <Check v-if="copiedField === 'pass'" class="h-3.5 w-3.5 text-(--status-success-text)" />
                  <Copy v-else class="h-3.5 w-3.5" />
                </button>
              </div>
            </div>
          </div>

          <p v-if="provisionedDb.isolation_note" class="text-[11px] text-(--ink-700)">
            {{ provisionedDb.isolation_note }}
          </p>
        </div>
      </div>
    </div>

    <form id="submission-env-form" class="space-y-6 pt-2" novalidate @submit.prevent="handleSubmit">
      <!-- Target server deploy (Docker Engine Lokal vs VPS Docker + Nginx) -->
      <fieldset class="space-y-2.5">
        <legend class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
          Target Panduan &amp; Skrip Deploy
        </legend>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <button
            type="button"
            :aria-pressed="deployTarget === 'docker' ? 'true' : 'false'"
            :class="[
              'rounded-md border p-3.5 text-left transition-colors cursor-pointer',
              deployTarget === 'docker'
                ? 'border-(--ink-900) bg-[#fafcf2]'
                : 'border-(--border) bg-(--card) hover:border-(--ink-500)',
            ]"
            @click="emit('update:deployTarget', 'docker')"
          >
            <p class="text-xs font-semibold text-(--ink-900)">Docker Engine (Lokal)</p>
            <p class="mt-1 text-xs text-(--ink-500) leading-relaxed">
              Container lokal otomatis via Docker Engine (Dockerfile + batas CPU/RAM + .env).
            </p>
          </button>

          <button
            type="button"
            :aria-pressed="deployTarget === 'vps' ? 'true' : 'false'"
            :class="[
              'rounded-md border p-3.5 text-left transition-colors cursor-pointer',
              deployTarget === 'vps'
                ? 'border-(--ink-900) bg-[#fafcf2]'
                : 'border-(--border) bg-(--card) hover:border-(--ink-500)',
            ]"
            @click="emit('update:deployTarget', 'vps')"
          >
            <p class="text-xs font-semibold text-(--ink-900)">VPS Server (Docker + Nginx)</p>
            <p class="mt-1 text-xs text-(--ink-500) leading-relaxed">
              Deploy container Docker ke server Linux/VPS dengan reverse proxy Nginx &amp; HTTPS.
            </p>
          </button>
        </div>
      </fieldset>

      <div class="divide-y divide-(--border) border border-(--border) rounded-md">
        <div v-if="visibleEnvKeys.length === 0" class="p-6 text-center bg-(--card) space-y-1">
          <p class="text-sm font-semibold text-(--ink-900)">
            Tidak ada variabel bawaan yang perlu diisi
          </p>
          <p class="text-xs text-(--ink-500)">
            Anda dapat menambahkan variabel custom di bawah atau langsung melanjutkan ke proses simpan &amp; deploy.
          </p>
        </div>

        <div
          v-for="item in visibleEnvKeys"
          :key="item.key"
          class="p-4 grid grid-cols-1 md:grid-cols-[240px_1fr] gap-3 md:gap-6 items-start bg-(--card)"
        >
          <div class="space-y-1 pt-0.5">
            <div class="flex items-center gap-2 flex-wrap">
              <label :for="`env-${item.key}`" class="font-mono text-xs font-semibold text-(--ink-900)">
                {{ item.key }}
              </label>
              <UiBadge :variant="item.required ? 'success' : 'neutral'">
                {{ item.required ? 'Wajib' : 'Opsional' }}
              </UiBadge>
            </div>
            <p class="text-xs text-(--ink-500) leading-relaxed">
              {{ item.hint }}
            </p>
          </div>

          <UiInput
            :id="`env-${item.key}`"
            :name="`env_${item.key}`"
            :type="item.isSecret ? 'password' : 'text'"
            :password-toggle="Boolean(item.isSecret)"
            mono
            :model-value="envValues[item.key] ?? ''"
            :placeholder="item.placeholder"
            :required="item.required"
            :error="submittedAttempt ? validation.errors[item.key] || '' : ''"
            autocomplete="off"
            @update:model-value="emit('update-env', { key: item.key, value: $event })"
          />
        </div>
      </div>

      <!-- Variabel tambahan (Custom) -->
      <section aria-label="Variabel environment tambahan" class="space-y-3 border-t border-(--border) pt-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
          <div class="space-y-0.5">
            <h3 class="text-sm font-semibold text-(--ink-900)">
              Variabel tambahan (Custom)
            </h3>
            <p class="text-xs text-(--ink-500)">
              Tambahkan atau tinjau variabel tambahan dari file <code class="font-mono">.env</code> Anda.
            </p>
          </div>

          <UiButton variant="outline" size="sm" @click="emit('add-custom-env')">
            <Plus class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Tambah variabel</span>
          </UiButton>
        </div>

        <div
          v-if="customEnvVars.length === 0"
          class="rounded-md border border-dashed border-(--border) bg-(--card) p-4 text-center text-xs text-(--ink-500)"
        >
          Belum ada variabel tambahan. Klik <strong>Tambah variabel</strong> bila perlu menambah key baru.
        </div>

        <div v-else class="divide-y divide-(--border) border border-(--border) rounded-md bg-(--card)">
          <div
            v-for="row in customEnvVars"
            :key="row.id"
            class="p-3.5 space-y-2.5"
          >
            <div class="grid grid-cols-1 md:grid-cols-[200px_1fr_auto_auto] gap-3 items-end">
              <UiInput
                :model-value="row.key"
                label="Key"
                :name="`custom_key_${row.id}`"
                mono
                placeholder="CONTOH_KEY"
                @update:model-value="emit('update-custom-env', row.id, { key: $event })"
              />

              <UiInput
                :model-value="row.value"
                label="Value"
                :name="`custom_val_${row.id}`"
                :type="row.is_secret ? 'password' : 'text'"
                :password-toggle="Boolean(row.is_secret)"
                mono
                placeholder="Nilai variabel"
                @update:model-value="emit('update-custom-env', row.id, { value: $event })"
              />

              <label class="h-10 inline-flex items-center gap-2 text-xs text-(--ink-900) cursor-pointer px-1">
                <input
                  :checked="row.is_secret"
                  type="checkbox"
                  class="h-4 w-4 rounded-sm border-(--border) accent-(--ink-900)"
                  @change="emit('update-custom-env', row.id, { is_secret: $event.target.checked })"
                />
                <span>Secret</span>
              </label>

              <button
                type="button"
                aria-label="Hapus variabel tambahan"
                class="h-10 w-10 inline-flex items-center justify-center rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) text-(--status-error-text) hover:bg-[#f6d3d0] transition-colors cursor-pointer"
                @click="emit('remove-custom-env', row.id)"
              >
                <Trash2 class="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <p
              v-if="submittedAttempt && validation.customErrors[row.id]"
              role="alert"
              class="text-xs font-medium text-(--status-error-text)"
            >
              {{ validation.customErrors[row.id] }}
            </p>
          </div>
        </div>
      </section>
    </form>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-(--border) pt-4">
      <UiButton variant="subtle" size="md" :disabled="deploying || provisioningDb || savingDraft" @click="emit('prev')">
        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
        <span>Kembali</span>
      </UiButton>

      <div class="flex flex-wrap items-center gap-2.5">
        <UiButton
          type="button"
          variant="outline"
          size="md"
          :loading="savingDraft"
          :disabled="deploying || provisioningDb || savingDraft"
          @click="emit('save-draft')"
        >
          <Save class="h-4 w-4" aria-hidden="true" />
          <span>Simpan draft</span>
        </UiButton>

        <UiButton
          type="submit"
          form="submission-env-form"
          variant="primary"
          size="md"
          :loading="deploying"
          :disabled="deploying || provisioningDb || savingDraft"
        >
          <Rocket class="h-4 w-4" aria-hidden="true" />
          <span>Simpan dan deploy</span>
        </UiButton>
      </div>
    </div>
  </UiCard>

  <!-- Panel progres langkah deployment (Real-time loading state) -->
  <UiCard v-else padding="lg" class="space-y-5">
    <div class="rounded-md border border-(--status-info-text)/25 bg-(--status-info-bg)/70 px-4 py-3 flex items-center gap-3">
      <Loader2 class="h-5 w-5 text-(--status-info-text) animate-spin shrink-0" aria-hidden="true" />
      <div class="space-y-0.5">
        <p class="text-sm font-semibold text-(--ink-900)">
          Sedang memproses submission &amp; menyiapkan paket Docker...
        </p>
        <p class="text-xs text-(--ink-700)">
          Mohon tunggu hingga proses selesai. Jangan tutup atau refresh halaman ini.
        </p>
      </div>
    </div>

    <div class="space-y-1 border-b border-(--border) pb-4">
      <h2 class="text-base font-semibold text-(--ink-900)">
        Menyimpan konfigurasi {{ targetDomain }}
      </h2>
      <p class="text-sm text-(--ink-500)">
        Anda akan diarahkan ke halaman detail aplikasi setelah seluruh tahapan selesai.
      </p>
    </div>

    <ol aria-label="Progres tahapan deployment" class="divide-y divide-(--border) border border-(--border) rounded-md bg-(--card)">
      <li
        v-for="(stage, idx) in DEPLOY_PIPELINE_STEPS"
        :key="stage.key"
        :class="[
          'px-4 py-3.5 flex items-start justify-between gap-4 transition-colors',
          stepStatus(idx) === 'running' ? 'bg-[#fafcf2]' : '',
        ]"
      >
        <div class="flex items-start gap-3 min-w-0">
          <span class="mt-0.5 shrink-0">
            <CheckCircle2
              v-if="stepStatus(idx) === 'done'"
              class="h-4 w-4 text-(--status-success-text)"
              aria-hidden="true"
            />
            <Loader2
              v-else-if="stepStatus(idx) === 'running'"
              class="h-4 w-4 text-(--ink-900) animate-spin"
              aria-hidden="true"
            />
            <Clock
              v-else
              class="h-4 w-4 text-(--ink-300)"
              aria-hidden="true"
            />
          </span>

          <div class="min-w-0">
            <p
              :class="[
                'text-sm',
                stepStatus(idx) === 'pending'
                  ? 'text-(--ink-500)'
                  : 'font-semibold text-(--ink-900)',
              ]"
            >
              {{ idx + 1 }}. {{ stage.label }}
            </p>
            <p class="text-xs text-(--ink-500) mt-0.5">
              {{ stage.detail }}
            </p>
          </div>
        </div>

        <UiBadge
          :variant="stepStatus(idx) === 'done' ? 'success' : stepStatus(idx) === 'running' ? 'info' : 'neutral'"
          mono
        >
          {{ stepStatus(idx) === 'done' ? 'selesai' : stepStatus(idx) === 'running' ? 'proses' : 'antre' }}
        </UiBadge>
      </li>
    </ol>
  </UiCard>
</template>
