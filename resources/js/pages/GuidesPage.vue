<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import {
  ArrowRight,
  ChevronDown,
  Container,
  Database,
  FileArchive,
  FolderTree,
  Rocket,
  Search,
  Server,
  ShieldCheck,
  Terminal,
  X,
} from 'lucide-vue-next';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { GrainGradient, UiBadge, UiButton, UiCard, UiFileTree } from '@/components/ui';
import { stackApi } from '@/services/stackApi';
import { useAuthStore } from '@/stores/auth';
import { filterByLaravelViews, formatRuleGuideText, groupValidationRules, LARAVEL_VIEW_OPTIONS } from '@/utils/submissionHelpers';

const route = useRoute();
const authStore = useAuthStore();

const searchQuery = ref('');
const activeCategory = ref('memulai');

const stacks = ref([]);
const selectedStackSlug = ref('laravel');
const selectedLaravelViews = ref(['blade']);
const folderGuides = ref([]);
const stackRules = ref([]);
const loadingStack = ref(false);
const openFaqIndex = ref(0);

const CATEGORIES = [
  {
    id: 'memulai',
    label: 'Memulai Cepat',
    icon: Rocket,
    keywords: 'mulai cepat registrasi login wizard langkah awal deploy aplikasi baru',
  },
  {
    id: 'struktur',
    label: 'Struktur & Aturan Stack',
    icon: FolderTree,
    keywords: 'laravel blade vue react php native static html nodejs struktur folder wajib terlarang composer lock package',
  },
  {
    id: 'upload',
    label: 'Upload ZIP & Optimasi Gambar',
    icon: FileArchive,
    keywords: 'upload zip 50mb max_image_size_kb resize gambar gd storage vendor node_modules env zip slip',
  },
  {
    id: 'database',
    label: 'Database MySQL & .env',
    icon: Database,
    keywords: 'mysql postgresql db_password auto generate database env terenkripsi otomatis phpmyadmin',
  },
  {
    id: 'deploy',
    label: 'Deploy Docker Engine & VPS',
    icon: Server,
    keywords: 'docker engine lokal vps ubuntu nginx reverse proxy skrip bash dockerfile docker desktop wsl2',
  },
  {
    id: 'keamanan',
    label: 'Kuota, Keamanan & FAQ',
    icon: ShieldCheck,
    keywords: 'kuota maksimal 3 aplikasi hapus draft enkripsi admin faq tanya jawab',
  },
];

const QUICK_STEPS = [
  {
    step: '01',
    title: 'Daftar akun & isi info aplikasi',
    desc: 'Buat akun DemoInd (verifikasi email atau Google), klik + Deploy aplikasi baru, lalu pilih salah satu dari 4 stack aktif (Laravel mendukung Blade/Vue/React).',
  },
  {
    step: '02',
    title: 'Kompres folder proyek ke .zip',
    desc: 'Langsung zip folder proyek Anda (maksimal 50 MB). Stack statis tidak memerlukan .env maupun node_modules.',
  },
  {
    step: '03',
    title: 'Upload, auto-optimasi & validasi',
    desc: 'DemoInd otomatis mengecilkan aset gambar besar (>1920px / >500 KB), membaca file .env jika ada, dan memeriksa struktur folder.',
  },
  {
    step: '04',
    title: 'Siapkan DB terisolasi & unduh paket deploy',
    desc: 'Buat user & database MySQL/PostgreSQL terisolasi per akun, lalu unduh skrip .sh, panduan .md, atau Dockerfile.',
  },
];

const FAQS = [
  {
    q: 'Apakah file index harus bernama index.html atau index.php?',
    a: 'Tidak wajib. Validator DemoInd untuk Static HTML (*.html) dan PHP Native (*.php) mendukung nama file fleksibel di root proyek, seperti home.html atau home.php.',
  },
  {
    q: 'Bolehkah file .env ikut dimasukkan ke dalam arsip ZIP?',
    a: 'Boleh. DemoInd akan membaca pasangan kunci-nilai dari .env atau .env.example saat upload untuk mengisi formulir Langkah 5 secara otomatis. Nilai sensitif langsung dienkripsi di database DemoInd.',
  },
  {
    q: 'Bagaimana jika kuota 3 aplikasi sudah penuh?',
    a: 'Setiap akun dibatasi maksimal 3 aplikasi aktif/draft (bebas memilih stack apa saja). Anda dapat menghapus draft atau aplikasi lama langsung dari tombol Hapus pada tabel Deployment.',
  },
  {
    q: 'Apakah harus menyewa VPS berbayar untuk menguji skrip deploy?',
    a: 'Tidak wajib. Anda bisa memakai Docker Desktop dengan Dockerfile / docker-compose.yml bawaan, WSL 2 Ubuntu di Windows, atau VM VirtualBox untuk simulasi VPS secara lokal.',
  },
];

const normalizedQuery = computed(() => searchQuery.value.trim().toLowerCase());

const matchingCategories = computed(() => {
  if (!normalizedQuery.value) return CATEGORIES;
  return CATEGORIES.filter(
    (cat) =>
      cat.label.toLowerCase().includes(normalizedQuery.value)
      || cat.keywords.includes(normalizedQuery.value),
  );
});

const matchingCategoryIds = computed(() => new Set(matchingCategories.value.map((c) => c.id)));

const filteredFaqs = computed(() => {
  if (!normalizedQuery.value) return FAQS;
  const hit = FAQS.filter(
    (item) =>
      item.q.toLowerCase().includes(normalizedQuery.value)
      || item.a.toLowerCase().includes(normalizedQuery.value),
  );
  return hit.length > 0 ? hit : FAQS;
});

const activeStacks = computed(() =>
  stacks.value.filter((item) => item.is_active && !['vue', 'react'].includes(item.slug)),
);
const selectedStack = computed(
  () => activeStacks.value.find((s) => s.slug === selectedStackSlug.value) || activeStacks.value[0] || null,
);
const filteredGuides = computed(() =>
  filterByLaravelViews(folderGuides.value, selectedStack.value?.slug, selectedLaravelViews.value),
);
const filteredRules = computed(() =>
  filterByLaravelViews(stackRules.value, selectedStack.value?.slug, selectedLaravelViews.value),
);
const groupedRules = computed(() => groupValidationRules(filteredRules.value));

function toggleGuideLaravelView(value, checked) {
  const next = new Set(selectedLaravelViews.value);
  if (checked) next.add(value);
  else if (next.size > 1) next.delete(value);
  selectedLaravelViews.value = Array.from(next);
}

async function loadStackReference(stack) {
  if (!stack) return;
  loadingStack.value = true;
  try {
    const [guides, rules] = await Promise.all([
      stackApi.getFolderGuides(stack.id),
      stackApi.getRules(stack.id),
    ]);
    folderGuides.value = guides;
    stackRules.value = rules;
  } catch {
    folderGuides.value = [];
    stackRules.value = [];
  } finally {
    loadingStack.value = false;
  }
}

function selectStack(slug) {
  selectedStackSlug.value = slug;
  const target = activeStacks.value.find((s) => s.slug === slug);
  if (target) loadStackReference(target);
}

let scrollRafId = null;
let manualScrollLockUntil = 0;

function updateActiveSectionFromScroll() {
  if (Date.now() < manualScrollLockUntil) return;

  const visibleCats = matchingCategories.value;
  if (visibleCats.length === 0) return;

  const scrollBottom = window.innerHeight + window.scrollY;
  const docHeight = document.documentElement.scrollHeight;
  if (scrollBottom >= docHeight - 40) {
    activeCategory.value = visibleCats[visibleCats.length - 1].id;
    return;
  }

  let current = visibleCats[0].id;
  for (const cat of visibleCats) {
    const el = document.getElementById(`panduan-${cat.id}`);
    if (!el) continue;
    const rect = el.getBoundingClientRect();
    if (rect.height > 0 && rect.top <= 160) {
      current = cat.id;
    }
  }
  activeCategory.value = current;
}

function handleScroll() {
  if (scrollRafId) return;
  scrollRafId = window.requestAnimationFrame(() => {
    scrollRafId = null;
    updateActiveSectionFromScroll();
  });
}

function scrollToSection(id) {
  activeCategory.value = id;
  manualScrollLockUntil = Date.now() + 550;
  const el = document.getElementById(`panduan-${id}`);
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}

watch(
  () => route.query.stack,
  (slug) => {
    if (typeof slug === 'string' && slug && activeStacks.value.some((s) => s.slug === slug)) {
      selectStack(slug);
    }
  },
);

onMounted(async () => {
  window.addEventListener('scroll', handleScroll, { passive: true });
  updateActiveSectionFromScroll();

  try {
    stacks.value = await stackApi.list();
    const fromQuery = typeof route.query.stack === 'string' ? route.query.stack : '';
    const initial = activeStacks.value.find((s) => s.slug === fromQuery) || activeStacks.value[0];
    if (initial) {
      selectedStackSlug.value = initial.slug;
      await loadStackReference(initial);
      if (fromQuery) {
        setTimeout(() => scrollToSection('struktur'), 120);
      }
    }
  } catch {
    stacks.value = [];
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleScroll);
  if (scrollRafId) {
    window.cancelAnimationFrame(scrollRafId);
    scrollRafId = null;
  }
});
</script>

<template>
  <PublicLayout>
    <!-- Hero Pusat Panduan dengan Grain Gradient -->
    <section class="relative overflow-hidden border-b border-(--border) bg-(--bg)">
      <div class="relative z-10 demoind-hero-ribbon h-1.5 w-full" aria-hidden="true" />
      <GrainGradient
        class="absolute inset-0 h-full w-full opacity-70"
        :grain="0.15"
        :speed="0.28"
      />
      <div
        class="pointer-events-none absolute inset-x-0 bottom-0 h-20 bg-gradient-to-b from-transparent to-(--bg)"
        aria-hidden="true"
      />

      <div class="relative z-10 mx-auto max-w-6xl px-4 sm:px-6 py-12 sm:py-16 space-y-6">
        <div class="max-w-2xl space-y-3">
          <UiBadge variant="neutral" class="bg-(--card)/85 backdrop-blur-sm">
            Dokumentasi &amp; Panduan Penggunaan
          </UiBadge>
          <h1 class="text-3xl sm:text-4xl font-semibold tracking-tight text-(--ink-900)">
            Pusat Panduan DemoInd
          </h1>
          <p class="text-sm sm:text-base text-(--ink-700) leading-relaxed">
            Pelajari alur submission arsip <code class="font-mono text-xs text-(--ink-900)">.zip</code>, syarat tiap stack, optimasi aset gambar otomatis, pembuatan database MySQL, hingga cara deploy di VPS maupun Docker lokal.
          </p>
        </div>

        <div class="max-w-xl relative">
          <Search
            class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-(--ink-500)"
            aria-hidden="true"
          />
          <input
            v-model="searchQuery"
            type="search"
            aria-label="Cari topik panduan DemoInd"
            placeholder="Cari panduan: misal Laravel, PHP Native, .env, MySQL, atau Docker..."
            class="w-full h-11 rounded-xl border border-(--border) bg-(--card)/90 backdrop-blur-sm pl-10 pr-10 text-sm text-(--ink-900) placeholder:text-(--ink-300) shadow-[0_1px_3px_rgba(28,36,23,0.05)] focus:outline-none focus:border-(--ink-900) focus:ring-2 focus:ring-(--ink-900)/10 transition-all"
          />
          <button
            v-if="searchQuery"
            type="button"
            aria-label="Hapus kata kunci pencarian"
            class="absolute right-2.5 top-1/2 -translate-y-1/2 h-7 w-7 inline-flex items-center justify-center rounded-md text-(--ink-500) hover:text-(--ink-900) cursor-pointer"
            @click="searchQuery = ''"
          >
            <X class="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        <!-- Navigasi cepat mobile & kategori populer -->
        <div class="flex flex-wrap items-center gap-2">
          <button
            v-for="cat in matchingCategories"
            :key="cat.id"
            type="button"
            :class="[
              'h-8 px-3 rounded-full border text-xs font-medium inline-flex items-center gap-1.5 transition-all cursor-pointer',
              activeCategory === cat.id
                ? 'bg-(--ink-900) text-white border-(--ink-900)'
                : 'bg-(--card)/85 backdrop-blur-sm text-(--ink-700) border-(--border) hover:border-(--ink-500) hover:text-(--ink-900)',
            ]"
            @click="scrollToSection(cat.id)"
          >
            <component :is="cat.icon" class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ cat.label }}</span>
          </button>
        </div>
      </div>
    </section>

    <!-- Konten Panduan 2 Kolom (Sidebar + Artikel) -->
    <div class="mx-auto max-w-6xl px-4 sm:px-6 py-10 lg:py-12">
      <div class="grid grid-cols-1 lg:grid-cols-[240px_1fr] gap-8 lg:gap-10 items-start">
        <!-- Sidebar daftar isi sticky -->
        <aside class="hidden lg:block sticky top-24 space-y-3">
          <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-(--ink-500)">
            Daftar Panduan
          </p>
          <nav aria-label="Navigasi bagian panduan" class="space-y-1">
            <button
              v-for="cat in CATEGORIES"
              :key="cat.id"
              type="button"
              :class="[
                'w-full px-3 py-2 rounded-lg text-left text-xs font-medium inline-flex items-center gap-2.5 transition-colors cursor-pointer',
                activeCategory === cat.id
                  ? 'bg-(--card) text-(--ink-900) border border-(--border) shadow-[0_1px_2px_rgba(28,36,23,0.04)]'
                  : 'text-(--ink-700) hover:text-(--ink-900) hover:bg-(--card)/60',
              ]"
              @click="scrollToSection(cat.id)"
            >
              <component :is="cat.icon" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
              <span class="truncate">{{ cat.label }}</span>
            </button>
          </nav>

          <div class="mt-4 rounded-xl border border-(--border) bg-(--card) p-4 space-y-2.5">
            <p class="text-xs font-semibold text-(--ink-900)">
              Siap mencoba langsung?
            </p>
            <p class="text-xs text-(--ink-500) leading-relaxed">
              Setiap akun dapat men-deploy hingga 3 aplikasi gratis di berbagai stack.
            </p>
            <UiButton
              :to="authStore.isAuthenticated ? '/app' : '/register'"
              variant="primary"
              size="sm"
              class="w-full"
            >
              <span>{{ authStore.isAuthenticated ? 'Buka Dashboard' : 'Daftar Gratis' }}</span>
              <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
            </UiButton>
          </div>
        </aside>

        <!-- Artikel panduan utama -->
        <div class="space-y-8 min-w-0">
          <div
            v-if="normalizedQuery && matchingCategories.length === 0"
            class="rounded-xl border border-(--border) bg-(--card) p-6 text-center space-y-2"
          >
            <p class="text-sm font-semibold text-(--ink-900)">
              Topik "{{ searchQuery }}" tidak ditemukan di ringkasan kategori.
            </p>
            <p class="text-xs text-(--ink-500)">
              Coba kata kunci lain seperti <strong>Laravel</strong>, <strong>PHP Native</strong>, <strong>MySQL</strong>, atau <strong>Docker</strong>.
            </p>
          </div>

          <!-- 1. Memulai Cepat -->
          <section
            v-show="!normalizedQuery || matchingCategoryIds.has('memulai')"
            id="panduan-memulai"
            class="scroll-mt-24 space-y-4"
          >
            <div class="space-y-1">
              <p class="font-mono text-xs text-(--ink-500)">01 · Memulai Cepat</p>
              <h2 class="text-xl font-semibold text-(--ink-900)">
                Alur Deploy dari Nol Sampai Siap Online
              </h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div
                v-for="item in QUICK_STEPS"
                :key="item.step"
                class="rounded-xl border border-(--border) bg-(--card) p-4 space-y-2 shadow-[0_1px_2px_rgba(28,36,23,0.03)]"
              >
                <span class="inline-block font-mono text-xs font-semibold text-(--ink-900) border-b-2 border-(--yellow-300) pb-0.5">
                  Langkah {{ item.step }}
                </span>
                <h3 class="text-sm font-semibold text-(--ink-900)">{{ item.title }}</h3>
                <p class="text-xs text-(--ink-700) leading-relaxed">{{ item.desc }}</p>
              </div>
            </div>
          </section>

          <!-- 2. Struktur & Aturan Stack (Interaktif Langsung dari API Publik) -->
          <section
            v-show="!normalizedQuery || matchingCategoryIds.has('struktur')"
            id="panduan-struktur"
            class="scroll-mt-24 space-y-4 border-t border-(--border) pt-8"
          >
            <div class="space-y-1">
              <p class="font-mono text-xs text-(--ink-500)">02 · Referensi Stack Aktif</p>
              <h2 class="text-xl font-semibold text-(--ink-900)">
                Struktur Folder &amp; Aturan Validasi per Stack
              </h2>
              <p class="text-sm text-(--ink-700)">
                Pilih stack di bawah untuk melihat direktori acuan serta aturan validasi yang diterapkan DemoInd sebelum build.
              </p>
            </div>

            <div v-if="activeStacks.length > 0" class="flex flex-wrap gap-2">
              <button
                v-for="stack in activeStacks"
                :key="stack.id"
                type="button"
                :class="[
                  'h-8 px-3 rounded-lg border text-xs font-medium transition-colors cursor-pointer',
                  selectedStack?.slug === stack.slug
                    ? 'bg-(--ink-900) text-white border-(--ink-900)'
                    : 'bg-(--card) text-(--ink-700) border-(--border) hover:border-(--ink-500) hover:text-(--ink-900)',
                ]"
                @click="selectStack(stack.slug)"
              >
                {{ stack.name }}
              </button>
            </div>

            <UiCard v-if="selectedStack" padding="md" class="space-y-4">
              <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--border) pb-3">
                <div>
                  <h3 class="text-sm font-semibold text-(--ink-900)">{{ selectedStack.name }}</h3>
                  <p class="text-xs text-(--ink-500)">{{ selectedStack.description }}</p>
                </div>
                <UiBadge variant="success">Aktif</UiBadge>
              </div>

              <div v-if="selectedStack.slug === 'laravel'" class="rounded-lg border border-(--border) bg-(--bg) p-3 flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold text-(--ink-900)">Simulasi View Laravel:</span>
                <div class="flex flex-wrap items-center gap-3">
                  <label
                    v-for="opt in LARAVEL_VIEW_OPTIONS"
                    :key="opt.value"
                    class="inline-flex items-center gap-1.5 text-xs text-(--ink-900) cursor-pointer"
                  >
                    <input
                      type="checkbox"
                      :checked="selectedLaravelViews.includes(opt.value)"
                      class="h-3.5 w-3.5 accent-(--ink-900)"
                      @change="toggleGuideLaravelView(opt.value, $event.target.checked)"
                    />
                    <span>{{ opt.label }}</span>
                  </label>
                </div>
              </div>

              <div v-if="loadingStack" class="h-44 rounded-lg border border-(--border) bg-[#f7f9ef] animate-pulse" />

              <div v-else class="grid grid-cols-1 xl:grid-cols-[1.15fr_0.85fr] gap-5 items-start">
                <UiFileTree
                  :root-label="`proyek-${selectedStack.slug}/`"
                  :items="filteredGuides"
                  variant="light"
                  :show-requirement="true"
                />

                <div class="space-y-3 text-xs">
                  <div class="rounded-lg border border-(--border) bg-(--bg) p-3.5 space-y-2">
                    <p class="font-semibold text-(--ink-900)">Syarat File &amp; Folder Wajib</p>
                    <ul class="space-y-1.5 text-(--ink-700)">
                      <li
                        v-for="rule in [...groupedRules.requiredFiles, ...groupedRules.requiredDirs]"
                        :key="rule.id"
                        class="flex items-start gap-2"
                      >
                        <span class="h-1.5 w-1.5 rounded-full bg-(--ink-500) mt-1.5 shrink-0" />
                        <span>
                          <code class="font-mono font-semibold text-(--ink-900)">{{ rule.value }}</code>
                          — {{ formatRuleGuideText(rule) }}
                        </span>
                      </li>
                    </ul>
                  </div>

                  <div
                    v-if="groupedRules.forbiddenPaths.length > 0"
                    class="rounded-lg border border-(--border) bg-(--bg) p-3.5 space-y-2"
                  >
                    <p class="font-semibold text-(--ink-900)">Dikecualikan / Peringatan</p>
                    <ul class="space-y-1.5 text-(--ink-700)">
                      <li
                        v-for="rule in groupedRules.forbiddenPaths"
                        :key="rule.id"
                        class="flex items-start justify-between gap-2"
                      >
                        <span>
                          <code class="font-mono font-semibold text-(--ink-900)">{{ rule.value }}</code>
                          — {{ formatRuleGuideText(rule) }}
                        </span>
                        <UiBadge :variant="rule.severity === 'error' ? 'error' : 'warning'">
                          {{ rule.severity === 'error' ? 'Dilarang' : 'Saran' }}
                        </UiBadge>
                      </li>
                    </ul>
                  </div>
                </div>
              </div>
            </UiCard>
          </section>

          <!-- 3. Upload ZIP & Optimasi Gambar -->
          <section
            v-show="!normalizedQuery || matchingCategoryIds.has('upload')"
            id="panduan-upload"
            class="scroll-mt-24 space-y-4 border-t border-(--border) pt-8"
          >
            <div class="space-y-1">
              <p class="font-mono text-xs text-(--ink-500)">03 · Arsip &amp; Aset</p>
              <h2 class="text-xl font-semibold text-(--ink-900)">
                Aturan Upload ZIP &amp; Optimasi Gambar Otomatis
              </h2>
            </div>

            <UiCard padding="md" class="space-y-3 text-xs sm:text-sm text-(--ink-700) leading-relaxed">
              <ul class="space-y-2 list-disc pl-5">
                <li><strong>Batas ukuran arsip:</strong> maksimal <code class="font-mono text-xs">50 MB</code> per unggahan (.zip) dan maksimal <code class="font-mono text-xs">150 MB</code> setelah diekstrak.</li>
                <li><strong>Lockfile dependensi:</strong> sertakan <code class="font-mono text-xs">composer.lock</code> atau <code class="font-mono text-xs">package-lock.json</code> (dan kecualikan <code class="font-mono text-xs">vendor/</code> serta <code class="font-mono text-xs">node_modules/</code>) agar instalasi di container konsisten dan ringan.</li>
                <li><strong>Optimasi gambar otomatis:</strong> aset gambar (<code class="font-mono text-xs">.jpg</code>, <code class="font-mono text-xs">.jpeg</code>, <code class="font-mono text-xs">.png</code>, <code class="font-mono text-xs">.webp</code>) yang melebihi lebar <code class="font-mono text-xs">1920px</code> atau <code class="font-mono text-xs">500 KB</code> otomatis di-resize &amp; dikompres sebelum validasi (melewati folder <code class="font-mono text-xs">storage/</code>, <code class="font-mono text-xs">vendor/</code>, dan <code class="font-mono text-xs">node_modules/</code>).</li>
              </ul>
            </UiCard>
          </section>

          <!-- 4. Database MySQL & .env -->
          <section
            v-show="!normalizedQuery || matchingCategoryIds.has('database')"
            id="panduan-database"
            class="scroll-mt-24 space-y-4 border-t border-(--border) pt-8"
          >
            <div class="space-y-1">
              <p class="font-mono text-xs text-(--ink-500)">04 · Database &amp; Environment</p>
              <h2 class="text-xl font-semibold text-(--ink-900)">
                Database yang Disetujui &amp; Generator MySQL Otomatis
              </h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
              <UiCard padding="md" class="space-y-2">
                <p class="font-semibold text-(--ink-900) text-sm">User &amp; DB Terisolasi per Akun</p>
                <p class="text-(--ink-700) leading-relaxed">
                  Pada Langkah 5 (atau tab Environment di halaman Detail), pilih tipe <strong>MySQL</strong> atau <strong>PostgreSQL</strong> lalu klik <strong>Buat User &amp; DB</strong>. Sistem otomatis membuat user khusus akun Anda (<code class="font-mono">u&lt;id&gt;_&lt;nama&gt;</code>) dan database terisolasi yang siap dibuka di Workbench/pgAdmin.
                </p>
              </UiCard>

              <UiCard padding="md" class="space-y-2">
                <p class="font-semibold text-(--ink-900) text-sm">Akses Ketat &amp; Enkripsi</p>
                <p class="text-(--ink-700) leading-relaxed">
                  Setiap user DB hanya diberikan hak akses ke database milik aplikasinya sendiri sehingga user lain tidak dapat mengakses DB Anda. Seluruh nilai rahasia dienkripsi saat disimpan.
                </p>
              </UiCard>
            </div>
          </section>

          <!-- 5. Deploy VPS, cPanel & Docker -->
          <section
            v-show="!normalizedQuery || matchingCategoryIds.has('deploy')"
            id="panduan-deploy"
            class="scroll-mt-24 space-y-4 border-t border-(--border) pt-8"
          >
            <div class="space-y-1">
              <p class="font-mono text-xs text-(--ink-500)">05 · Eksekusi Rilis</p>
              <h2 class="text-xl font-semibold text-(--ink-900)">
                Deploy via Docker Engine Lokal atau VPS (Docker + Nginx)
              </h2>
            </div>

            <UiCard padding="md" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="space-y-1.5">
                  <p class="font-semibold text-(--ink-900) inline-flex items-center gap-1.5 text-sm">
                    <Terminal class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
                    <span>Skrip .sh &amp; Panduan .md</span>
                  </p>
                  <p class="text-(--ink-700) leading-relaxed">
                    Setelah langkah 5 selesai, buka halaman <strong>Detail Aplikasi</strong> untuk menyalin atau mengunduh <code class="font-mono">deploy-&lt;app&gt;.sh</code> yang sudah terisi seluruh variabel <code class="font-mono">.env</code> Anda.
                  </p>
                </div>
                <div class="space-y-1.5">
                  <p class="font-semibold text-(--ink-900) inline-flex items-center gap-1.5 text-sm">
                    <Container class="h-4 w-4 text-(--ink-700)" aria-hidden="true" />
                    <span>Simulasi VPS via Docker Desktop</span>
                  </p>
                  <p class="text-(--ink-700) leading-relaxed">
                    Belum punya VPS? Unduh <code class="font-mono">Dockerfile</code> khusus stack dari panel panduan lalu jalankan container Linux lokal memakai perintah di bawah:
                  </p>
                </div>
              </div>

              <pre class="rounded-lg border border-(--terminal-border) bg-(--terminal-bg) text-(--terminal-text) p-3.5 font-mono text-[11px] leading-5 overflow-x-auto">docker build -t aplikasi-saya:v1 .
docker run -d --name aplikasi-saya --cpus=0.5 --memory=512m -p 8080:80 --env-file .env aplikasi-saya:v1</pre>
            </UiCard>
          </section>

          <!-- 6. Kuota, Keamanan & FAQ -->
          <section
            v-show="!normalizedQuery || matchingCategoryIds.has('keamanan')"
            id="panduan-keamanan"
            class="scroll-mt-24 space-y-4 border-t border-(--border) pt-8"
          >
            <div class="space-y-1">
              <p class="font-mono text-xs text-(--ink-500)">06 · Kuota &amp; Tanya Jawab</p>
              <h2 class="text-xl font-semibold text-(--ink-900)">
                Batasan Akun &amp; Pertanyaan yang Sering Diajukan
              </h2>
            </div>

            <div class="divide-y divide-(--border) border border-(--border) rounded-xl bg-(--card) overflow-hidden">
              <div v-for="(faq, idx) in filteredFaqs" :key="faq.q">
                <button
                  type="button"
                  :aria-expanded="openFaqIndex === idx ? 'true' : 'false'"
                  class="w-full px-5 py-3.5 flex items-center justify-between gap-4 text-left text-sm font-medium text-(--ink-900) hover:bg-(--bg)/60 transition-colors cursor-pointer"
                  @click="openFaqIndex = openFaqIndex === idx ? -1 : idx"
                >
                  <span>{{ faq.q }}</span>
                  <ChevronDown
                    :class="[
                      'h-4 w-4 shrink-0 text-(--ink-500) transition-transform duration-200',
                      openFaqIndex === idx ? 'rotate-180' : '',
                    ]"
                    aria-hidden="true"
                  />
                </button>
                <div
                  v-if="openFaqIndex === idx"
                  class="px-5 pb-4 text-xs sm:text-sm text-(--ink-700) leading-relaxed"
                >
                  {{ faq.a }}
                </div>
              </div>
            </div>
          </section>
        </div>
      </div>
    </div>
  </PublicLayout>
</template>
