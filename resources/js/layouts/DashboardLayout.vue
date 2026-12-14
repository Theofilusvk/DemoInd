<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { BookOpen, LogOut, SlidersHorizontal } from 'lucide-vue-next';
import { useAuthStore } from '@/stores/auth';
import { useDeploymentsStore } from '@/stores/deployments';
import { useToastStore } from '@/stores/toast';
import { useWizardStore } from '@/stores/wizard';
import { UiTabs } from '@/components/ui';

const props = defineProps({
  activeTab: {
    type: String,
    default: 'deployment',
  },
  deploymentCount: {
    type: Number,
    default: undefined,
  },
  showTabs: {
    type: Boolean,
    default: true,
  },
});

const emit = defineEmits(['update:activeTab']);

const router = useRouter();
const authStore = useAuthStore();
const deploymentsStore = useDeploymentsStore();
const wizardStore = useWizardStore();
const toastStore = useToastStore();

const tabs = computed(() => [
  {
    value: 'deployment',
    label: 'Deployment',
    count: props.deploymentCount,
  },
  {
    value: 'submission',
    label: 'Submission',
  },
]);

function handleTabChange(nextTab) {
  emit('update:activeTab', nextTab);
}

async function handleLogout() {
  const wasAdmin = authStore.isAdmin;
  await authStore.logout();
  deploymentsStore.resetState();
  wizardStore.reset();
  toastStore.push({
    title: 'Berhasil keluar',
    description: 'Sesi Anda telah diakhiri. Silakan masuk kembali untuk mengelola aplikasi.',
    variant: 'info',
  });
  router.push(wasAdmin ? '/admin/login' : '/login');
}
</script>
<template>
  <div class="min-h-screen flex flex-col bg-(--bg) text-(--ink-900)">
    <a
      href="#main-content"
      class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-(--ink-900) focus:px-3.5 focus:py-2 focus:text-xs focus:font-medium focus:text-white"
    >
      Lewati ke konten utama
    </a>

    <header class="border-b border-(--border) bg-(--card)">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 h-14 flex items-center justify-between gap-4">
        <RouterLink
          to="/app"
          class="text-base font-semibold tracking-tight text-(--ink-900) whitespace-nowrap shrink-0 flex items-center gap-2"
        >
          <span
            aria-hidden="true"
            class="h-4 w-4 rounded-sm bg-(--ink-900) inline-flex items-center justify-center"
          >
            <span class="h-1.5 w-1.5 bg-(--yellow-300)" />
          </span>
          <span>DemoInd</span>
        </RouterLink>

        <div class="flex items-center gap-3 sm:gap-4 shrink-0 min-w-0">
          <RouterLink
            to="/panduan"
            class="inline-flex items-center gap-1.5 rounded-lg border border-transparent px-2 py-1 text-xs font-medium text-(--ink-700) hover:text-(--ink-900) hover:bg-(--bg) whitespace-nowrap shrink-0 transition-colors"
          >
            <BookOpen class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Panduan</span>
          </RouterLink>
          <RouterLink
            v-if="authStore.isAdmin"
            to="/admin"
            class="inline-flex items-center gap-1.5 rounded-md border border-(--border) bg-(--bg) px-2.5 py-1 text-xs font-medium text-(--ink-900) hover:border-(--ink-500) whitespace-nowrap shrink-0 transition-colors"
          >
            <SlidersHorizontal class="h-3.5 w-3.5" aria-hidden="true" />
            <span>Admin Panel</span>
          </RouterLink>
          <span class="text-sm font-medium text-(--ink-900) truncate max-w-32.5 sm:max-w-none">
            {{ authStore.user?.name || 'Pengguna Demo' }}
          </span>
          <span aria-hidden="true" class="h-4 w-px bg-(--border) shrink-0" />
          <button
            type="button"
            class="inline-flex items-center gap-1.5 text-sm font-medium text-(--ink-700) hover:text-(--ink-900) whitespace-nowrap shrink-0 cursor-pointer transition-colors"
            @click="handleLogout"
          >
            <LogOut class="h-4 w-4" aria-hidden="true" />
            <span>Keluar</span>
          </button>
        </div>
      </div>

      <div v-if="showTabs" class="mx-auto max-w-7xl px-4 sm:px-6 border-t border-(--border)/60">
        <UiTabs
          :model-value="activeTab"
          :tabs="tabs"
          :borderless="true"
          aria-label="Tab dashboard DemoInd"
          @update:model-value="handleTabChange"
        />
      </div>
    </header>

    <main id="main-content" tabindex="-1" class="flex-1 mx-auto w-full max-w-7xl px-4 sm:px-6 py-8 focus:outline-none">
      <slot />
    </main>
  </div>
</template>
