<script setup>
import { computed, ref } from 'vue';
import {
  ArrowLeft,
  CheckCircle2,
  Clock,
  Database,
  Loader2,
  Lock,
  Plus,
  Rocket,
  Sparkles,
  Trash2,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiCard, UiInput } from '@/components/ui';
import {
  DEPLOY_PIPELINE_STEPS,
  slugifyAppName,
  validateEnvValues,
} from '@/utils/submissionHelpers';

const props = defineProps({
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
  deployTarget: {
    type: String,
    default: 'vps',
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
  deployStageIndex: {
    type: Number,
    default: -1,
  },
});

const emit = defineEmits([
  'update:useDatabase',
  'update:deployTarget',
  'update-env',
  'add-custom-env',
  'update-custom-env',
  'remove-custom-env',
  'prev',
  'deploy',
]);

const submittedAttempt = ref(false);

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

const targetDomain = computed(() => `${slugifyAppName(props.appName) || 'aplikasi-baru'}.domain.com`);

function fillDemoDbValues() {
  const slug = slugifyAppName(props.appName) || 'aplikasi_proyek';
  const dbSlug = slug.replace(/-/g, '_');
  if (!props.envValues.APP_NAME) {
    emit('update-env', { key: 'APP_NAME', value: props.appName || 'DemoInd App' });
  }
  if (!props.envValues.DB_DATABASE) {
    emit('update-env', { key: 'DB_DATABASE', value: `db_${dbSlug}` });
  }
  if (!props.envValues.DB_USERNAME) {
    emit('update-env', { key: 'DB_USERNAME', value: `usr_${dbSlug}` });
  }
}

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
</script>

<template>
  <UiCard v-if="!deploying" padding="lg" class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-(--border) pb-4">
      <div class="space-y-1">
        <h2 class="text-base font-semibold text-(--ink-900)">
          Langkah 5: Environment dan konfirmasi akhir
        </h2>
        <p class="text-sm text-(--ink-500)">
          Tinjau ringkasan submission lalu lengkapi variabel environment untuk <code class="font-mono text-xs text-(--ink-900)">{{ targetDomain }}</code>.
        </p>
      </div>

      <button
        v-if="useDatabase && hasDatabasePreset"
        type="button"
        class="h-8 px-2.5 inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--card) text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:border-(--ink-500) whitespace-nowrap shrink-0 cursor-pointer transition-colors"
        @click="fillDemoDbValues"
      >
        <Sparkles class="h-3.5 w-3.5" aria-hidden="true" />
        <span>Isi contoh nilai database</span>
      </button>
    </div>

    <!-- Ringkasan Submission sebelum simpan akhir -->
    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-px bg-(--border) border border-(--border) rounded-md overflow-hidden">
      <div class="bg-[#fafbf5] p-3">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Aplikasi</dt>
        <dd class="mt-0.5 text-xs font-semibold text-(--ink-900) truncate">
          {{ appName || '—' }}
        </dd>
        <dd class="font-mono text-[11px] text-(--ink-500) truncate">
          {{ targetDomain }}
        </dd>
      </div>
      <div class="bg-[#fafbf5] p-3">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Stack</dt>
        <dd class="mt-0.5 text-xs font-semibold text-(--ink-900)">
          {{ stackName || stackSlug || '—' }}
        </dd>
      </div>
      <div class="bg-[#fafbf5] p-3">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Arsip tervalidasi</dt>
        <dd class="mt-0.5 font-mono text-xs font-semibold text-(--ink-900) truncate">
          {{ uploadedVersionTag || '—' }}
        </dd>
        <dd class="font-mono text-[11px] text-(--ink-500) truncate">
          {{ uploadedFileName || 'Belum ada arsip' }}
        </dd>
      </div>
      <div class="bg-[#fafbf5] p-3">
        <dt class="text-[11px] uppercase tracking-wide text-(--ink-500)">Mode database</dt>
        <dd class="mt-0.5 text-xs font-semibold text-(--ink-900)">
          {{ useDatabase ? 'Pakai database' : 'Tanpa database' }}
        </dd>
      </div>
    </dl>

    <!-- Toggle kebutuhan database -->
    <div class="rounded-md border border-(--border) bg-(--card) px-4 py-3 flex items-start gap-3">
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
          Matikan jika proyek Anda tidak memakai database (misal landing page, portofolio, atau aplikasi frontend/statis) agar kolom <code class="font-mono">DB_*</code> dilewati.
        </p>
      </label>
    </div>

    <!-- Catatan keamanan enkripsi -->
    <div class="rounded-md border border-(--status-info-text)/30 bg-(--status-info-bg)/60 px-4 py-3 flex items-start gap-2.5 text-xs text-(--ink-900)">
      <Lock class="h-4 w-4 text-(--status-info-text) shrink-0 mt-0.5" aria-hidden="true" />
      <p class="leading-relaxed">
        <strong class="font-semibold">Keamanan variabel environment:</strong>
        nilai bertipe rahasia disimpan terenkripsi dan disembunyikan kembali setelah Anda menekan <em>Simpan dan deploy</em>.
      </p>
    </div>

    <form id="submission-env-form" class="space-y-5" novalidate @submit.prevent="handleSubmit">
      <!-- Target server deploy -->
      <fieldset class="space-y-2">
        <legend class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
          Target Panduan &amp; Skrip Deploy
        </legend>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <button
            type="button"
            :aria-pressed="deployTarget === 'vps' ? 'true' : 'false'"
            :class="[
              'rounded-md border p-3 text-left transition-colors cursor-pointer',
              deployTarget === 'vps'
                ? 'border-(--ink-900) bg-[#fafcf2]'
                : 'border-(--border) bg-(--card) hover:border-(--ink-500)',
            ]"
            @click="emit('update:deployTarget', 'vps')"
          >
            <p class="text-xs font-semibold text-(--ink-900)">VPS (Ubuntu / Nginx)</p>
            <p class="mt-0.5 text-xs text-(--ink-500)">Skrip bash .sh otomatis + Nginx + SSL Certbot.</p>
          </button>

          <button
            type="button"
            :aria-pressed="deployTarget === 'shared_hosting' ? 'true' : 'false'"
            :class="[
              'rounded-md border p-3 text-left transition-colors cursor-pointer',
              deployTarget === 'shared_hosting'
                ? 'border-(--ink-900) bg-[#fafcf2]'
                : 'border-(--border) bg-(--card) hover:border-(--ink-500)',
            ]"
            @click="emit('update:deployTarget', 'shared_hosting')"
          >
            <p class="text-xs font-semibold text-(--ink-900)">Shared Hosting (cPanel)</p>
            <p class="mt-0.5 text-xs text-(--ink-500)">Panduan File Manager, Document Root &amp; MySQL Wizard.</p>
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
              Tambahkan key lain sesuai kebutuhan aplikasi Anda, misalnya <code class="font-mono">MIDTRANS_SERVER_KEY</code> atau <code class="font-mono">VITE_API_URL</code>.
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

    <div class="flex items-center justify-between gap-3 border-t border-(--border) pt-4">
      <UiButton variant="subtle" size="md" @click="emit('prev')">
        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
        <span>Kembali</span>
      </UiButton>

      <UiButton type="submit" form="submission-env-form" variant="primary" size="md">
        <Rocket class="h-4 w-4" aria-hidden="true" />
        <span>Simpan dan deploy</span>
      </UiButton>
    </div>
  </UiCard>

  <!-- Panel progres langkah deployment -->
  <UiCard v-else padding="lg" class="space-y-5">
    <div class="space-y-1 border-b border-(--border) pb-4">
      <h2 class="text-base font-semibold text-(--ink-900)">
        Menyimpan konfigurasi {{ targetDomain }}
      </h2>
      <p class="text-sm text-(--ink-500)">
        Mohon tunggu sebentar. Anda akan diarahkan ke tab Deployment setelah selesai.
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
