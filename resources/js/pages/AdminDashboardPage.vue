<script setup>
import { computed, onMounted, ref } from 'vue';
import {
  Activity,
  BarChart3,
  CheckCircle2,
  Database,
  Layers,
  RefreshCw,
  Rocket,
  Users,
} from 'lucide-vue-next';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import DeploymentStatusBadge from '@/components/deployments/DeploymentStatusBadge.vue';
import { UiBadge, UiButton, UiCard } from '@/components/ui';
import { adminApi } from '@/services/adminApi';
import { extractApiError } from '@/services/applicationApi';
import { formatWibTimestamp } from '@/utils/deploymentHelpers';

const analytics = ref(null);
const loading = ref(false);
const loadError = ref('');

const summary = computed(() => analytics.value?.summary ?? {});
const stackBreakdown = computed(() => analytics.value?.stack_breakdown ?? []);
const databaseBreakdown = computed(() => analytics.value?.database_breakdown ?? { mysql: 0, pgsql: 0, none: 0 });
const recentDeployments = computed(() => analytics.value?.recent_deployments ?? []);

const maxStackCount = computed(() =>
  Math.max(1, ...stackBreakdown.value.map((item) => Number(item.applications_count || 0))),
);

const totalDbCount = computed(() =>
  Math.max(
    1,
    Number(databaseBreakdown.value.mysql || 0)
      + Number(databaseBreakdown.value.pgsql || 0)
      + Number(databaseBreakdown.value.none || 0),
  ),
);

async function fetchAnalytics() {
  loading.value = true;
  loadError.value = '';
  try {
    analytics.value = await adminApi.getAnalytics();
  } catch (err) {
    loadError.value = extractApiError(err, 'Gagal memuat data analitik sistem.');
  } finally {
    loading.value = false;
  }
}

onMounted(fetchAnalytics);

function percent(value, total) {
  return Math.round((Number(value || 0) / Math.max(1, total)) * 100);
}

function formatTime(raw) {
  return raw ? formatWibTimestamp(new Date(raw)) : '—';
}
</script>

<template>
  <DashboardLayout :show-tabs="false">
    <section aria-label="Dashboard Analitik Admin" class="space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div class="space-y-1">
          <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-(--ink-900)">
            Panel Administrator
          </h1>
          <p class="text-sm text-(--ink-500)">
            Pantau statistik pengguna, penggunaan stack &amp; database, serta aktivitas deployment Docker server.
          </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <div class="inline-flex rounded-md border border-(--border) bg-(--card) p-1 gap-1">
            <RouterLink
              to="/admin"
              class="h-7 px-3 inline-flex items-center gap-1.5 rounded-sm text-xs font-medium bg-(--ink-900) text-white"
            >
              <BarChart3 class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Dashboard Analitik</span>
            </RouterLink>
            <RouterLink
              to="/admin/users"
              class="h-7 px-3 inline-flex items-center gap-1.5 rounded-sm text-xs font-medium text-(--ink-700) hover:text-(--ink-900)"
            >
              <Users class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Kelola Akun</span>
            </RouterLink>
          </div>

          <UiButton variant="outline" size="sm" :loading="loading" @click="fetchAnalytics">
            <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Segarkan</span>
          </UiButton>
        </div>
      </div>

      <div
        v-if="loadError"
        role="alert"
        class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-4 py-3 text-xs font-medium text-(--status-error-text)"
      >
        {{ loadError }}
      </div>

      <div v-else-if="loading && !analytics" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div v-for="n in 4" :key="n" class="h-28 rounded-md border border-(--border) bg-(--card) animate-pulse" />
      </div>

      <template v-else-if="analytics">
        <!-- KPI Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <UiCard padding="md" class="space-y-2">
            <div class="flex items-center justify-between text-xs text-(--ink-500)">
              <span class="font-medium">Total Pengguna</span>
              <Users class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
            </div>
            <p class="text-2xl font-semibold text-(--ink-900) tabular-nums">
              {{ summary.total_users ?? 0 }}
            </p>
            <p class="text-xs text-(--ink-500)">
              {{ summary.verified_users ?? 0 }} terverifikasi · {{ summary.unverified_users ?? 0 }} pending · {{ summary.admin_users ?? 0 }} admin
            </p>
          </UiCard>

          <UiCard padding="md" class="space-y-2">
            <div class="flex items-center justify-between text-xs text-(--ink-500)">
              <span class="font-medium">Total Aplikasi</span>
              <Layers class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
            </div>
            <p class="text-2xl font-semibold text-(--ink-900) tabular-nums">
              {{ summary.total_applications ?? 0 }}
            </p>
            <p class="text-xs text-(--ink-500)">
              {{ summary.active_applications ?? 0 }} aktif · {{ summary.draft_applications ?? 0 }} draft · {{ summary.stopped_applications ?? 0 }} berhenti
            </p>
          </UiCard>

          <UiCard padding="md" class="space-y-2">
            <div class="flex items-center justify-between text-xs text-(--ink-500)">
              <span class="font-medium">Deployment Docker</span>
              <Rocket class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
            </div>
            <p class="text-2xl font-semibold text-(--ink-900) tabular-nums">
              {{ summary.total_deployments ?? 0 }}
            </p>
            <p class="text-xs text-(--ink-500)">
              {{ summary.successful_deployments ?? 0 }} berhasil · {{ summary.failed_deployments ?? 0 }} gagal
            </p>
          </UiCard>

          <UiCard padding="md" class="space-y-2">
            <div class="flex items-center justify-between text-xs text-(--ink-500)">
              <span class="font-medium">Database Terisolasi</span>
              <Database class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
            </div>
            <p class="text-2xl font-semibold text-(--ink-900) tabular-nums">
              {{ summary.total_databases ?? 0 }}
            </p>
            <p class="text-xs text-(--ink-500)">
              {{ databaseBreakdown.mysql }} MySQL · {{ databaseBreakdown.pgsql }} PostgreSQL
            </p>
          </UiCard>
        </div>

        <!-- Breakdown Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <UiCard padding="lg" class="space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-(--border) pb-3">
              <h2 class="text-sm font-semibold text-(--ink-900)">
                Distribusi Stack Aplikasi
              </h2>
              <UiBadge variant="neutral" mono>
                {{ stackBreakdown.length }} stack
              </UiBadge>
            </div>

            <div class="space-y-3.5">
              <div v-for="stack in stackBreakdown" :key="stack.id" class="space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <div class="flex items-center gap-2">
                    <span class="font-semibold text-(--ink-900)">{{ stack.name }}</span>
                    <code class="font-mono text-[11px] text-(--ink-500)">{{ stack.slug }}</code>
                  </div>
                  <span class="font-mono font-semibold text-(--ink-900) tabular-nums">
                    {{ stack.applications_count }} app
                  </span>
                </div>
                <div class="h-2 w-full rounded-full bg-(--bg) overflow-hidden border border-(--border)/60">
                  <div
                    class="h-full bg-(--ink-900) transition-all duration-300"
                    :style="{ width: `${percent(stack.applications_count, maxStackCount)}%` }"
                  />
                </div>
              </div>
            </div>
          </UiCard>

          <UiCard padding="lg" class="space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-(--border) pb-3">
              <h2 class="text-sm font-semibold text-(--ink-900)">
                Distribusi Engine Database
              </h2>
              <UiBadge variant="info" mono>
                Auto-provision
              </UiBadge>
            </div>

            <div class="space-y-3.5">
              <div class="space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-(--ink-900)">MySQL</span>
                  <span class="font-mono text-(--ink-700) tabular-nums">
                    {{ databaseBreakdown.mysql }} ({{ percent(databaseBreakdown.mysql, totalDbCount) }}%)
                  </span>
                </div>
                <div class="h-2 w-full rounded-full bg-(--bg) overflow-hidden border border-(--border)/60">
                  <div
                    class="h-full bg-(--ink-900)"
                    :style="{ width: `${percent(databaseBreakdown.mysql, totalDbCount)}%` }"
                  />
                </div>
              </div>

              <div class="space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-(--ink-900)">PostgreSQL</span>
                  <span class="font-mono text-(--ink-700) tabular-nums">
                    {{ databaseBreakdown.pgsql }} ({{ percent(databaseBreakdown.pgsql, totalDbCount) }}%)
                  </span>
                </div>
                <div class="h-2 w-full rounded-full bg-(--bg) overflow-hidden border border-(--border)/60">
                  <div
                    class="h-full bg-(--ink-700)"
                    :style="{ width: `${percent(databaseBreakdown.pgsql, totalDbCount)}%` }"
                  />
                </div>
              </div>

              <div class="space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-(--ink-900)">Tanpa Database</span>
                  <span class="font-mono text-(--ink-700) tabular-nums">
                    {{ databaseBreakdown.none }} ({{ percent(databaseBreakdown.none, totalDbCount) }}%)
                  </span>
                </div>
                <div class="h-2 w-full rounded-full bg-(--bg) overflow-hidden border border-(--border)/60">
                  <div
                    class="h-full bg-(--ink-300)"
                    :style="{ width: `${percent(databaseBreakdown.none, totalDbCount)}%` }"
                  />
                </div>
              </div>
            </div>

            <div class="rounded-md border border-(--border) bg-[#fafbf5] px-3.5 py-2.5 flex items-center gap-2 text-xs text-(--ink-700)">
              <CheckCircle2 class="h-4 w-4 text-(--status-success-text) shrink-0" aria-hidden="true" />
              <span>User &amp; database dibuat otomatis oleh backend saat deploy agar bebas duplikasi/spam.</span>
            </div>
          </UiCard>
        </div>

        <!-- Recent Deployments -->
        <UiCard padding="none" class="overflow-hidden">
          <div class="px-5 py-4 border-b border-(--border) flex items-center justify-between gap-2 bg-[#fafbf5]">
            <div class="flex items-center gap-2">
              <Activity class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
              <h2 class="text-sm font-semibold text-(--ink-900)">
                Aktivitas Deployment Terbaru
              </h2>
            </div>
            <UiBadge variant="neutral" mono>
              {{ recentDeployments.length }} terakhir
            </UiBadge>
          </div>

          <div
            v-if="recentDeployments.length === 0"
            class="p-8 text-center text-xs text-(--ink-500)"
          >
            Belum ada aktivitas deployment tercatat.
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="border-b border-(--border) bg-(--card) text-(--ink-500) uppercase tracking-wide text-[11px]">
                <tr>
                  <th class="px-5 py-3 font-semibold">Aplikasi</th>
                  <th class="px-4 py-3 font-semibold">Pemilik</th>
                  <th class="px-4 py-3 font-semibold">Stack</th>
                  <th class="px-4 py-3 font-semibold">Status</th>
                  <th class="px-4 py-3 font-semibold">Container &amp; URL</th>
                  <th class="px-5 py-3 font-semibold text-right">Waktu</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-(--border) bg-(--card)">
                <tr v-for="dep in recentDeployments" :key="dep.id" class="hover:bg-[#fafbf5]/70">
                  <td class="px-5 py-3 font-semibold text-(--ink-900)">
                    {{ dep.application_name }}
                  </td>
                  <td class="px-4 py-3 text-(--ink-700)">
                    <div>{{ dep.owner_name }}</div>
                    <div class="font-mono text-[11px] text-(--ink-500)">{{ dep.owner_email }}</div>
                  </td>
                  <td class="px-4 py-3 text-(--ink-700)">
                    {{ dep.stack_name }}
                  </td>
                  <td class="px-4 py-3">
                    <DeploymentStatusBadge :status="dep.status" />
                  </td>
                  <td class="px-4 py-3 font-mono text-[11px] text-(--ink-700)">
                    <div>{{ dep.container_name || '—' }}</div>
                    <div class="text-(--ink-500)">{{ dep.url || '—' }}</div>
                  </td>
                  <td class="px-5 py-3 font-mono text-[11px] text-(--ink-500) text-right whitespace-nowrap">
                    {{ formatTime(dep.started_at) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </UiCard>
      </template>
    </section>
  </DashboardLayout>
</template>
