<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { ArrowLeft, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import AdminFolderGuidesPanel from '@/components/admin/AdminFolderGuidesPanel.vue';
import AdminRulesPanel from '@/components/admin/AdminRulesPanel.vue';
import AdminStackForm from '@/components/admin/AdminStackForm.vue';
import { UiBadge, UiButton, UiCard, UiTabs } from '@/components/ui';
import { stackApi } from '@/services/stackApi';
import { useToastStore } from '@/stores/toast';

const toastStore = useToastStore();

const stacks = ref([]);
const selectedId = ref(null);
const guides = ref([]);
const rules = ref([]);
const loadingStacks = ref(false);
const loadingDetail = ref(false);
const activePanel = ref('guides');

const drawerOpen = ref(false);
const editingStack = ref(null);

const selectedStack = computed(() => stacks.value.find((s) => s.id === selectedId.value) || null);

const detailTabs = computed(() => [
  { value: 'guides', label: 'Panduan Folder', count: guides.value.length },
  { value: 'rules', label: 'Aturan Validasi', count: rules.value.length },
]);

async function loadStacks(keepSelected = true) {
  loadingStacks.value = true;
  try {
    stacks.value = await stackApi.list();
    if (!keepSelected || !stacks.value.some((s) => s.id === selectedId.value)) {
      selectedId.value = stacks.value[0]?.id ?? null;
    }
  } catch {
    toastStore.push({ title: 'Gagal memuat daftar stack', variant: 'error' });
  } finally {
    loadingStacks.value = false;
  }
}

async function loadSelectedDetails() {
  if (!selectedId.value) {
    guides.value = [];
    rules.value = [];
    return;
  }
  loadingDetail.value = true;
  try {
    const [g, r] = await Promise.all([
      stackApi.getFolderGuides(selectedId.value),
      stackApi.getRules(selectedId.value),
    ]);
    guides.value = g;
    rules.value = r;
  } finally {
    loadingDetail.value = false;
  }
}

watch(selectedId, () => loadSelectedDetails());
onMounted(() => loadStacks(false));

function openCreateStack() {
  editingStack.value = null;
  drawerOpen.value = true;
}

function openEditStack(stack) {
  editingStack.value = stack;
  drawerOpen.value = true;
}

async function handleStackSaved(saved) {
  drawerOpen.value = false;
  toastStore.push({
    title: editingStack.value ? `Stack ${saved.name} diperbarui` : `Stack ${saved.name} ditambahkan`,
    variant: 'success',
  });
  await loadStacks(true);
  selectedId.value = saved.id;
}

async function handleDeleteStack(stack) {
  try {
    await stackApi.remove(stack.id);
    toastStore.push({ title: `Stack ${stack.name} dihapus`, variant: 'info' });
    await loadStacks(false);
  } catch (err) {
    toastStore.push({
      title: 'Gagal menghapus stack',
      description: err.response?.data?.message || 'Stack mungkin masih dipakai oleh aplikasi.',
      variant: 'error',
    });
  }
}

async function handleDetailChanged() {
  await Promise.all([loadSelectedDetails(), loadStacks(true)]);
}
</script>

<template>
  <DashboardLayout :show-tabs="false">
    <section aria-label="Kelola Master Stack" class="space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
          <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-(--ink-900)">
            Kelola Master Stack
          </h1>
          <p class="text-sm text-(--ink-500)">
            Tambah teknologi stack baru beserta panduan struktur folder dan aturan validasi ZIP.
          </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0">
          <UiButton to="/app" variant="subtle" size="sm">
            <ArrowLeft class="h-4 w-4" aria-hidden="true" />
            <span>Dashboard</span>
          </UiButton>
          <UiButton variant="primary" size="sm" @click="openCreateStack">
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>Tambah Stack</span>
          </UiButton>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-[320px_1fr] gap-6 items-start">
        <UiCard padding="md" class="space-y-3">
          <p class="text-xs font-semibold uppercase tracking-wide text-(--ink-500)">
            Daftar Stack ({{ stacks.length }})
          </p>

          <div v-if="loadingStacks && stacks.length === 0" class="h-32 rounded-md bg-[#f7f9ef] animate-pulse" />

          <ul v-else class="space-y-2">
            <li
              v-for="stack in stacks"
              :key="stack.id"
              :class="[
                'rounded-md border p-3 transition-colors cursor-pointer space-y-2',
                selectedId === stack.id
                  ? 'border-(--ink-900) bg-[#fafcf2]'
                  : 'border-(--border) bg-(--card) hover:border-(--ink-500)',
              ]"
              @click="selectedId = stack.id"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="text-sm font-semibold text-(--ink-900) truncate">{{ stack.name }}</p>
                  <p class="font-mono text-xs text-(--ink-500) truncate">{{ stack.slug }}</p>
                </div>
                <UiBadge :variant="stack.is_active ? 'success' : 'neutral'">
                  {{ stack.is_active ? 'Aktif' : 'Nonaktif' }}
                </UiBadge>
              </div>

              <div class="flex items-center justify-between gap-2 pt-1 border-t border-(--border)/60">
                <span class="font-mono text-[11px] text-(--ink-500)">
                  {{ stack.version }}
                </span>
                <div class="flex items-center gap-1" @click.stop>
                  <UiButton variant="ghost" size="sm" aria-label="Edit stack" @click="openEditStack(stack)">
                    <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
                  </UiButton>
                  <UiButton variant="ghost" size="sm" aria-label="Hapus stack" @click="handleDeleteStack(stack)">
                    <Trash2 class="h-3.5 w-3.5 text-(--status-error-text)" aria-hidden="true" />
                  </UiButton>
                </div>
              </div>
            </li>
          </ul>
        </UiCard>

        <UiCard v-if="selectedStack" padding="lg" class="space-y-5">
          <div class="border-b border-(--border) pb-4">
            <div class="flex items-center gap-2.5 flex-wrap">
              <h2 class="text-lg font-semibold text-(--ink-900)">{{ selectedStack.name }}</h2>
              <code class="font-mono text-xs text-(--ink-500)">{{ selectedStack.slug }}</code>
            </div>
            <p v-if="selectedStack.description" class="mt-1 text-sm text-(--ink-700)">
              {{ selectedStack.description }}
            </p>
          </div>

          <UiTabs v-model="activePanel" :tabs="detailTabs" aria-label="Detail konfigurasi stack">
            <AdminFolderGuidesPanel
              v-if="activePanel === 'guides'"
              :stack-id="selectedStack.id"
              :guides="guides"
              :loading="loadingDetail"
              @changed="handleDetailChanged"
            />
            <AdminRulesPanel
              v-else
              :stack-id="selectedStack.id"
              :rules="rules"
              :loading="loadingDetail"
              @changed="handleDetailChanged"
            />
          </UiTabs>
        </UiCard>

        <UiCard v-else padding="lg" class="text-center text-sm text-(--ink-500)">
          Pilih atau tambahkan stack untuk mengelola panduan folder dan aturan validasinya.
        </UiCard>
      </div>
    </section>

    <AdminStackForm
      :open="drawerOpen"
      :stack="editingStack"
      @close="drawerOpen = false"
      @saved="handleStackSaved"
    />
  </DashboardLayout>
</template>
