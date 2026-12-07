<template>
  <div class="min-h-screen bg-(--bg) text-(--ink-900) flex flex-col justify-between px-4 sm:px-6 py-8">
    <a
      href="#main-content"
      class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-(--ink-900) focus:px-3.5 focus:py-2 focus:text-xs focus:font-medium focus:text-white"
    >
      Lewati ke konten utama
    </a>

    <header class="w-full max-w-5xl mx-auto flex items-center justify-between gap-4">
      <RouterLink
        to="/"
        class="text-lg font-semibold tracking-tight text-(--ink-900) whitespace-nowrap shrink-0 flex items-center gap-2"
      >
        <span
          aria-hidden="true"
          class="h-4 w-4 rounded-sm bg-(--ink-900) inline-flex items-center justify-center"
        >
          <span class="h-1.5 w-1.5 bg-(--yellow-300)" />
        </span>
        <span>DemoInd</span>
      </RouterLink>

      <RouterLink
        to="/"
        class="text-xs font-medium text-(--ink-500) hover:text-(--ink-900) hover:underline underline-offset-4 whitespace-nowrap"
      >
        Kembali ke beranda
      </RouterLink>
    </header>

    <main
      id="main-content"
      tabindex="-1"
      class="w-full max-w-md mx-auto my-10 rounded-md border border-(--border) bg-(--card) p-6 sm:p-8 focus:outline-none"
    >
      <slot />
    </main>

    <footer class="w-full max-w-5xl mx-auto text-center text-xs text-(--ink-500)">
      DemoInd · Panduan deployment terstruktur untuk developer pemula.
    </footer>
  </div>
</template>
