<script setup>
import { UiBadge } from '@/components/ui';
</script>

<template>
  <section id="fitur" aria-labelledby="heading-fitur" class="scroll-mt-16 border-b border-(--border) bg-(--card)">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 py-16 lg:py-20">
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-start">
        <!-- Intro kiri -->
        <div class="lg:col-span-4 space-y-3 lg:sticky lg:top-24">
          <p class="font-mono text-xs text-(--ink-500)">Fitur Utama</p>
          <h2 id="heading-fitur" class="text-2xl sm:text-3xl font-semibold text-(--ink-900) leading-tight">
            Dirancang untuk mencegah kesalahan deploy yang paling sering terjadi
          </h2>
          <p class="text-sm text-(--ink-700) leading-relaxed">
            Tidak ada panel konfigurasi server yang membingungkan. DemoInd berfokus pada empat hal yang benar-benar dibutuhkan pemula saat merilis proyek pertama.
          </p>
        </div>

        <!-- 4 blok fitur terstruktur -->
        <div class="lg:col-span-8 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <!-- Fitur 1: Panduan & auto-baca .env -->
          <article class="rounded-xl border border-(--border) bg-(--bg)/55 p-6 flex flex-col justify-between gap-5">
            <div class="space-y-2">
              <p class="font-mono text-xs text-(--ink-500)">01 · Struktur &amp; .env</p>
              <h3 class="text-base font-semibold text-(--ink-900)">
                Aturan jelas &amp; auto-baca .env
              </h3>
              <p class="text-sm text-(--ink-700) leading-relaxed">
                Sertakan <code class="font-mono text-xs">.env</code> serta lockfile langsung di dalam ZIP agar konfigurasi terbaca otomatis dan proses instalasi dependensi jauh lebih cepat.
              </p>
            </div>
            <div class="rounded-lg border border-(--border) bg-(--card) px-3.5 py-2.5 font-mono text-xs text-(--ink-700) space-y-1">
              <div class="flex items-center justify-between gap-2">
                <span>*.php / *.html / index.php</span>
                <span class="text-(--status-success-text)">fleksibel</span>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span>.env &amp; lockfile</span>
                <span class="text-(--status-success-text)">otomatis</span>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span>Gambar &gt;500 KB</span>
                <span class="text-(--status-success-text)">auto-resize</span>
              </div>
            </div>
          </article>

          <!-- Fitur 2: Validasi otomatis dengan saran perbaikan -->
          <article class="rounded-xl border border-(--border) bg-(--bg)/55 p-6 flex flex-col justify-between gap-5">
            <div class="space-y-2">
              <p class="font-mono text-xs text-(--ink-500)">02 · Pemeriksaan</p>
              <h3 class="text-base font-semibold text-(--ink-900)">
                Validasi otomatis dengan saran perbaikan
              </h3>
              <p class="text-sm text-(--ink-700) leading-relaxed">
                Sebelum deploy, DemoInd memeriksa file wajib, folder terlarang, proteksi Zip Slip, serta batas ukuran aset gambar dan langsung memberi saran perbaikan.
              </p>
            </div>
            <div class="rounded-lg border border-(--status-error-text)/25 bg-(--status-error-bg)/50 px-3.5 py-2.5 space-y-1 text-xs">
              <div class="flex items-center justify-between gap-2">
                <code class="font-mono font-semibold text-(--status-error-text)">composer.json belum ada</code>
                <UiBadge variant="error">gagal</UiBadge>
              </div>
              <p class="text-(--ink-900) leading-relaxed">
                Saran: Pastikan composer.json tersedia di root arsip .zip.
              </p>
            </div>
          </article>

          <!-- Fitur 3: User & Database Terisolasi -->
          <article class="rounded-xl border border-(--border) bg-(--bg)/55 p-6 flex flex-col justify-between gap-5">
            <div class="space-y-2">
              <p class="font-mono text-xs text-(--ink-500)">03 · Database &amp; Keamanan</p>
              <h3 class="text-base font-semibold text-(--ink-900)">
                User DB &amp; isolasi MySQL / PostgreSQL
              </h3>
              <p class="text-sm text-(--ink-700) leading-relaxed">
                Buat user &amp; database terisolasi per akun dalam 1 klik (kompatibel MySQL Workbench &amp; pgAdmin). Seluruh variabel sensitif (seperti <code class="font-mono text-xs">DB_PASSWORD</code>) terenkripsi aman.
              </p>
            </div>
            <pre class="rounded-lg border border-(--terminal-border) bg-(--terminal-bg) text-(--terminal-text) px-3.5 py-2.5 font-mono text-[11px] leading-5 overflow-x-auto">DB_CONNECTION=mysql|pgsql
DB_USERNAME=u12_nama_user
DB_DATABASE=u12_kasir_warung</pre>
          </article>

          <!-- Fitur 4: Auto-Dockerfile & Update Cepat -->
          <article class="rounded-xl border border-(--border) bg-(--bg)/55 p-6 flex flex-col justify-between gap-5">
            <div class="space-y-2">
              <p class="font-mono text-xs text-(--ink-500)">04 · Portabilitas Docker</p>
              <h3 class="text-base font-semibold text-(--ink-900)">
                Auto-Dockerfile, skrip deploy, &amp; update cepat
              </h3>
              <p class="text-sm text-(--ink-700) leading-relaxed">
                DemoInd otomatis menghasilkan <code class="font-mono text-xs">Dockerfile</code> siap pakai, skrip <code class="font-mono text-xs">.sh</code>, serta mendukung timpa ulang arsip <code class="font-mono text-xs">.zip</code> kapan saja.
              </p>
            </div>
            <div class="rounded-lg border border-(--border) bg-(--card) divide-y divide-(--border) text-xs font-mono">
              <div class="px-3.5 py-2 flex items-center justify-between gap-2">
                <span class="text-(--ink-900) font-medium">Dockerfile + .env</span>
                <span class="text-(--status-success-text)">otomatis</span>
              </div>
              <div class="px-3.5 py-2 flex items-center justify-between gap-2">
                <span class="text-(--ink-700)">docker run --cpus=0.5</span>
                <span class="text-(--ink-500)">siap lokal / VPS</span>
              </div>
            </div>
          </article>
        </div>
      </div>
    </div>
  </section>
</template>
