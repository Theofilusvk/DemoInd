<script setup>
const steps = [
  {
    number: '01',
    title: 'Pilih stack & view',
    description:
      'Tentukan runtime proyek Anda: Laravel (Blade / Vue / React), PHP Native, Static HTML, atau Node.js.',
    detail: '4 Stack Aktif · PHP 8.3 · Node 20',
  },
  {
    number: '02',
    title: 'Cek aturan & struktur',
    description:
      'Cocokkan folder proyek dengan aturan spesifik stack. Stack statis tidak diminta .env atau node_modules.',
    detail: 'Aturan presisi + auto-baca .env',
  },
  {
    number: '03',
    title: 'Upload zip',
    description:
      'Unggah arsip .zip maksimal 50 MB. Aset gambar besar (>1920px / >500 KB) otomatis dioptimasi sebelum validasi.',
    detail: 'Arsip .zip · Maks. 50 MB · Auto-resize',
  },
  {
    number: '04',
    title: 'DB terisolasi & Docker siap jalan',
    description:
      'Buat user & database MySQL/PostgreSQL terisolasi per akun, lalu jalankan via Docker Engine lokal atau VPS dengan Dockerfile otomatis.',
    detail: 'Siap Workbench, Docker Engine, & VPS',
  },
];
</script>

<template>
  <section id="cara-kerja" aria-labelledby="heading-cara-kerja" class="scroll-mt-16 border-b border-(--border) bg-(--bg)">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 py-16 lg:py-20 space-y-10">
      <div class="max-w-2xl space-y-2.5">
        <p class="font-mono text-xs text-(--ink-500)">Cara Kerja</p>
        <h2 id="heading-cara-kerja" class="text-2xl sm:text-3xl font-semibold text-(--ink-900)">
          Empat langkah terukur dari folder lokal sampai aplikasi bisa diakses
        </h2>
        <p class="text-sm sm:text-base text-(--ink-700) leading-relaxed">
          Setiap tahap memiliki pemeriksaan yang jelas sehingga Anda tahu persis bagian mana yang perlu diperbaiki sebelum server membangun proyek.
        </p>
      </div>

      <ol class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <li
          v-for="step in steps"
          :key="step.number"
          class="rounded-xl border border-(--border) bg-(--card) p-6 flex flex-col justify-between gap-6 shadow-[0_1px_2px_rgba(28,36,23,0.03)]"
        >
          <div class="space-y-3">
            <span class="inline-block font-mono text-sm font-semibold text-(--ink-900) tabular-nums border-b-2 border-(--yellow-300) pb-0.5">
              {{ step.number }}
            </span>
            <h3 class="text-base font-semibold text-(--ink-900)">
              {{ step.title }}
            </h3>
            <p class="text-sm text-(--ink-700) leading-relaxed">
              {{ step.description }}
            </p>
          </div>

          <p class="pt-3 border-t border-(--border) font-mono text-xs text-(--ink-500)">
            {{ step.detail }}
          </p>
        </li>
      </ol>
    </div>
  </section>
</template>
