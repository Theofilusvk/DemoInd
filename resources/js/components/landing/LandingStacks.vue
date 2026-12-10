<script setup>
import { computed, onMounted, ref } from 'vue';
import { ArrowRight, BookOpen, Layers } from 'lucide-vue-next';
import { GrainGradient, UiBadge, UiButton } from '@/components/ui';
import { stackApi } from '@/services/stackApi';

const stacks = ref([]);

const activeStacks = computed(() =>
  stacks.value.filter((item) => item.is_active && !['vue', 'react'].includes(item.slug)),
);
const upcomingStacks = computed(() =>
  stacks.value.filter((item) => !item.is_active && !['vue', 'react'].includes(item.slug)),
);

onMounted(async () => {
  try {
    stacks.value = await stackApi.list();
  } catch {
    stacks.value = [];
  }
});
</script>

<template>
  <section id="stack" aria-labelledby="heading-stack" class="scroll-mt-16 bg-(--bg)">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 py-16 lg:py-20 space-y-12">
      <div class="max-w-2xl space-y-2.5">
        <p class="font-mono text-xs text-(--ink-500)">Dukungan Stack</p>
        <h2 id="heading-stack" class="text-2xl sm:text-3xl font-semibold text-(--ink-900)">
          Panduan struktur &amp; validator siap pakai untuk {{ activeStacks.length || 4 }} stack populer
        </h2>
        <p class="text-sm sm:text-base text-(--ink-700) leading-relaxed">
          Setiap stack memiliki aturan validasi struktur fleksibel, optimasi aset gambar, generator skrip VPS / Shared Hosting, dan Dockerfile tersendiri.
        </p>
      </div>

      <div v-if="activeStacks.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <article
          v-for="stack in activeStacks"
          :key="stack.id"
          class="rounded-xl border border-(--border) bg-(--card) p-6 flex flex-col justify-between gap-5 shadow-[0_1px_2px_rgba(28,36,23,0.03)]"
        >
          <div class="space-y-3">
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-center gap-2.5 min-w-0">
                <span class="h-8 w-8 shrink-0 rounded-md border border-(--border) bg-(--bg) flex items-center justify-center text-(--ink-700)">
                  <Layers class="h-4 w-4" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                  <h3 class="text-base font-semibold text-(--ink-900) truncate">
                    {{ stack.name }}
                  </h3>
                  <p class="font-mono text-xs text-(--ink-500) truncate">
                    {{ stack.version }}
                  </p>
                </div>
              </div>
              <UiBadge variant="success" class="shrink-0">Aktif</UiBadge>
            </div>

            <p class="text-sm text-(--ink-700) leading-relaxed">
              {{ stack.description }}
            </p>
          </div>

          <div class="pt-2 border-t border-(--border) flex items-center gap-2">
            <UiButton
              :to="{ name: 'guides', query: { stack: stack.slug } }"
              variant="subtle"
              size="sm"
              class="flex-1"
            >
              <BookOpen class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Panduan</span>
            </UiButton>
            <UiButton to="/register" variant="outline" size="sm" class="flex-1 justify-between">
              <span>Mulai</span>
              <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
            </UiButton>
          </div>
        </article>
      </div>

      <div
        v-if="upcomingStacks.length > 0"
        class="rounded-md border border-(--border) bg-(--card) divide-y divide-(--border)"
      >
        <div class="px-6 py-4 bg-[#f7f9ef] flex items-center justify-between gap-3">
          <h3 class="text-sm font-semibold text-(--ink-900)">
            Stack dalam persiapan
          </h3>
          <span class="font-mono text-xs text-(--ink-500) tabular-nums">
            {{ upcomingStacks.length }} stack
          </span>
        </div>

        <ul class="divide-y divide-(--border)">
          <li
            v-for="stack in upcomingStacks"
            :key="stack.id"
            class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
          >
            <div class="space-y-0.5 min-w-0">
              <p class="text-sm font-semibold text-(--ink-700)">
                {{ stack.name }}
              </p>
              <p class="text-xs text-(--ink-500)">
                {{ stack.description }}
              </p>
            </div>
            <UiBadge variant="neutral" class="self-start">Segera</UiBadge>
          </li>
        </ul>
      </div>

      <!-- Strip konversi akhir dengan latar grain gradient halus -->
      <div class="relative overflow-hidden rounded-xl border border-(--border) bg-(--card) p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center justify-between gap-6">
        <GrainGradient
          class="absolute inset-0 h-full w-full opacity-55"
          :grain="0.14"
          :speed="0.25"
        />
        <div class="relative z-10 space-y-1.5 max-w-xl">
          <h3 class="text-lg font-semibold text-(--ink-900)">
            Siap mencoba deployment pertama Anda?
          </h3>
          <p class="text-sm text-(--ink-700)">
            Baca panduan lengkap terlebih dahulu atau langsung buat akun untuk memvalidasi arsip .zip dan men-deploy hingga 3 aplikasi gratis.
          </p>
        </div>

        <div class="relative z-10 flex flex-wrap items-center gap-3 shrink-0">
          <UiButton to="/panduan" variant="subtle" class="bg-(--card)/90">
            <BookOpen class="h-4 w-4" aria-hidden="true" />
            <span>Buka Panduan</span>
          </UiButton>
          <UiButton to="/register" variant="primary">
            Daftar sekarang
          </UiButton>
        </div>
      </div>
    </div>
  </section>
</template>
