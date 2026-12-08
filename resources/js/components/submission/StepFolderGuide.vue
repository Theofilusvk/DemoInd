<script setup>
import { computed } from 'vue';
import {
  AlertTriangle,
  ArrowLeft,
  ArrowRight,
  Ban,
  FileCode2,
  FolderCheck,
  HardDrive,
  Image,
  Info,
} from 'lucide-vue-next';
import { UiBadge, UiButton, UiCard, UiFileTree } from '@/components/ui';
import {
  formatRuleGuideText,
  groupValidationRules,
  slugifyAppName,
} from '@/utils/submissionHelpers';

const props = defineProps({
  appName: {
    type: String,
    default: '',
  },
  stackSlug: {
    type: String,
    default: 'laravel',
  },
  stackName: {
    type: String,
    default: '',
  },
  folderGuides: {
    type: Array,
    default: () => [],
  },
  validationRules: {
    type: Array,
    default: () => [],
  },
  loading: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['prev', 'next']);

const rootLabel = computed(() => `${slugifyAppName(props.appName) || `proyek-${props.stackSlug || 'app'}`}/`);
const groupedRules = computed(() => groupValidationRules(props.validationRules));
</script>

<template>
  <div class="space-y-5">
    <UiCard padding="lg" class="space-y-5">
      <div class="space-y-1 border-b border-(--border) pb-4">
        <h2 class="text-base font-semibold text-(--ink-900)">
          Langkah 3: Aturan susunan arsip {{ stackName || stackSlug || 'Proyek' }}
        </h2>
        <p class="text-sm text-(--ink-500)">
          Kompres langsung folder proyek lokal Anda menjadi arsip <code class="font-mono text-xs text-(--ink-900)">.zip</code> dengan mengacu pada panduan berikut.
        </p>
      </div>

      <div class="rounded-md border border-(--status-info-text)/30 bg-(--status-info-bg)/60 px-4 py-3 flex items-start gap-2.5 text-xs text-(--ink-900)">
        <Info class="h-4 w-4 text-(--status-info-text) shrink-0 mt-0.5" aria-hidden="true" />
        <p class="leading-relaxed">
          Anda dapat langsung menyertakan file <code class="font-mono font-semibold">.env</code> dan lockfile dependensi (<code class="font-mono">composer.lock</code> / <code class="font-mono">package-lock.json</code>) agar konfigurasi terbaca otomatis pada langkah berikutnya tanpa perlu menyusun folder manual dari nol.
        </p>
      </div>

      <div v-if="loading" class="grid grid-cols-1 lg:grid-cols-[1.15fr_0.85fr] gap-6">
        <div class="h-80 rounded-md border border-(--border) bg-[#f7f9ef] animate-pulse" />
        <div class="h-80 rounded-md border border-(--border) bg-[#f7f9ef] animate-pulse" />
      </div>

      <div v-else class="grid grid-cols-1 lg:grid-cols-[1.15fr_0.85fr] gap-6 items-start">
        <div class="space-y-2.5">
          <p class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
            Struktur direktori acuan
          </p>
          <UiFileTree
            :root-label="rootLabel"
            :items="folderGuides"
            variant="light"
            :show-requirement="true"
          />
        </div>

        <aside class="space-y-4">
          <p class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
            Panduan aturan arsip
          </p>

          <!-- Syarat file -->
          <div class="rounded-md border border-(--border) bg-(--card) p-4 space-y-2.5">
            <div class="flex items-center gap-2 text-xs font-semibold text-(--ink-900)">
              <FileCode2 class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
              <span>Syarat file utama ({{ groupedRules.requiredFiles.length }})</span>
            </div>
            <ul class="space-y-2">
              <li
                v-for="rule in groupedRules.requiredFiles"
                :key="rule.id"
                class="flex items-start gap-2.5 text-xs text-(--ink-700)"
              >
                <span class="h-1.5 w-1.5 rounded-full bg-(--ink-500) mt-1.5 shrink-0" aria-hidden="true" />
                <span>
                  <code class="font-mono font-semibold text-(--ink-900)">{{ rule.value }}</code>
                  — {{ formatRuleGuideText(rule) }}
                </span>
              </li>
            </ul>
          </div>

          <!-- Syarat folder/entry -->
          <div
            v-if="groupedRules.requiredDirs.length > 0"
            class="rounded-md border border-(--border) bg-(--card) p-4 space-y-2.5"
          >
            <div class="flex items-center gap-2 text-xs font-semibold text-(--ink-900)">
              <FolderCheck class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
              <span>Folder / entry wajib ({{ groupedRules.requiredDirs.length }})</span>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <code
                v-for="rule in groupedRules.requiredDirs"
                :key="rule.id"
                class="rounded-md border border-(--border) bg-[#f7f9ef] px-2 py-0.5 font-mono text-xs text-(--ink-900)"
              >
                {{ rule.value }}
              </code>
            </div>
          </div>

          <!-- Pengecualian -->
          <div class="rounded-md border border-(--border) bg-(--card) p-4 space-y-2.5">
            <div class="flex items-center gap-2 text-xs font-semibold text-(--ink-900)">
              <Ban class="h-4 w-4 text-(--status-error-text)" aria-hidden="true" />
              <span>Folder &amp; berkas yang dikecualikan</span>
            </div>
            <ul class="space-y-2">
              <li
                v-for="rule in groupedRules.forbiddenPaths"
                :key="rule.id"
                class="flex items-start justify-between gap-2 text-xs"
              >
                <span class="inline-flex items-start gap-2 text-(--ink-700)">
                  <AlertTriangle
                    class="h-3.5 w-3.5 shrink-0 mt-0.5"
                    :class="rule.severity === 'error' ? 'text-(--status-error-text)' : 'text-(--status-warning-text)'"
                    aria-hidden="true"
                  />
                  <span>
                    <code class="font-mono font-semibold text-(--ink-900)">{{ rule.value }}</code>
                    — {{ formatRuleGuideText(rule) }}
                  </span>
                </span>
                <UiBadge :variant="rule.severity === 'error' ? 'error' : 'warning'" class="shrink-0">
                  {{ rule.severity === 'error' ? 'Dilarang' : 'Saran' }}
                </UiBadge>
              </li>
            </ul>
          </div>

          <!-- Ukuran maksimal -->
          <div
            v-if="groupedRules.maxSizeRule"
            class="rounded-md border border-(--border) bg-[#f7f9ef] px-4 py-3 flex items-center justify-between gap-3 text-xs"
          >
            <span class="inline-flex items-center gap-2 font-medium text-(--ink-900)">
              <HardDrive class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
              <span>{{ formatRuleGuideText(groupedRules.maxSizeRule) }}</span>
            </span>
            <span class="font-mono font-semibold text-(--ink-900) tabular-nums shrink-0">
              &lt;= {{ groupedRules.maxSizeRule.value }} MB
            </span>
          </div>

          <!-- Batas aset gambar + optimasi otomatis -->
          <div
            v-if="groupedRules.maxImageRule"
            class="rounded-md border border-(--border) bg-[#f7f9ef] px-4 py-3 flex items-center justify-between gap-3 text-xs"
          >
            <span class="inline-flex items-center gap-2 font-medium text-(--ink-900)">
              <Image class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
              <span>{{ formatRuleGuideText(groupedRules.maxImageRule) }}</span>
            </span>
            <span class="font-mono font-semibold text-(--ink-900) tabular-nums shrink-0">
              &lt;= {{ groupedRules.maxImageRule.value }} KB
            </span>
          </div>
        </aside>
      </div>

      <div class="flex items-center justify-between gap-3 border-t border-(--border) pt-4">
        <UiButton variant="subtle" size="md" @click="emit('prev')">
          <ArrowLeft class="h-4 w-4" aria-hidden="true" />
          <span>Kembali</span>
        </UiButton>

        <UiButton variant="primary" size="md" @click="emit('next')">
          <span>Lanjut ke upload &amp; validasi</span>
          <ArrowRight class="h-4 w-4" aria-hidden="true" />
        </UiButton>
      </div>
    </UiCard>
  </div>
</template>
