<script setup lang="ts">
/**
 * Topbar (Laporan Redesign §4, Gambar 12): judul sistem di kiri, lonceng notifikasi di kanan.
 * CR-196 (V5): pill kaca putih (glass-regular, radius penuh) dengan teks gelap; tombol ikon bulat bercincin fokus biru.
 * Titik merah pada lonceng hanya muncul bila `unread > 0`. Angkanya dari Pusat Notifikasi F-08 (MAKE-085,
 * `useRingkasanNotifikasi`, dipasang RedesignShell); klik lonceng memancarkan `open-notifikasi`.
 * Di layar < lg tersedia tombol hamburger untuk membuka sidebar.
 */
import { Bell, Menu } from 'lucide-vue-next'

withDefaults(defineProps<{ title?: string; unread?: number }>(), {
  title: 'Sistem Informasi Kepegawaian',
  unread: 0,
})

defineEmits<{ 'open-menu': []; 'open-notifikasi': [] }>()
</script>

<template>
  <header
    class="glass-regular flex h-14 items-center justify-between gap-3 rounded-full px-3 text-v5-text sm:px-5"
    data-testid="app-topbar"
  >
    <div class="flex min-w-0 items-center gap-3">
      <button
        type="button"
        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-v5-text-secondary transition hover:bg-[rgb(29_29_31/0.05)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary lg:hidden"
        aria-label="Buka menu"
        data-testid="topbar-open-menu"
        @click="$emit('open-menu')"
      >
        <Menu class="h-5 w-5" aria-hidden="true" />
      </button>
      <p class="truncate text-[14px] font-medium">{{ title }}</p>
    </div>

    <button
      type="button"
      class="relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-v5-text-secondary transition hover:bg-[rgb(29_29_31/0.05)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
      :aria-label="unread > 0 ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'"
      data-testid="topbar-bell"
      @click="$emit('open-notifikasi')"
    >
      <Bell class="h-5 w-5" aria-hidden="true" />
      <span
        v-if="unread > 0"
        class="absolute right-1.5 top-1.5 h-2.5 w-2.5 rounded-full bg-danger ring-2 ring-white"
        aria-hidden="true"
      />
    </button>
  </header>
</template>
