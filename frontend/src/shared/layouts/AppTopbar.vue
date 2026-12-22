<script setup lang="ts">
/**
 * Topbar (Laporan Redesign §4, Gambar 12): judul sistem di kiri, lonceng notifikasi di kanan.
 * CR-196 (V5): pill kaca putih (glass-regular, radius penuh) dengan teks gelap; tombol ikon bulat bercincin fokus biru.
 * Angka hitung (CR-212, `UiCountBadge`, > 99 → "99+") pada lonceng hanya muncul bila `unread > 0`. Angkanya dari Pusat Notifikasi F-08 (MAKE-085,
 * `useRingkasanNotifikasi`, dipasang RedesignShell); klik lonceng memancarkan `open-notifikasi`.
 * Di layar < lg tersedia tombol hamburger untuk membuka sidebar.
 * CR-242 (aditif): bila slot `panel` diisi (panel lonceng pegawai), lonceng menjadi pemicu popover (radix Popover:
 * Esc/klik luar menutup, fokus kembali ke lonceng, `aria-expanded`); buka/tutup lewat `v-model:panel-open`. Tanpa slot,
 * perilaku lama (emit `open-notifikasi`).
 */
import { Bell, Menu } from 'lucide-vue-next'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'radix-vue'

import { UiCountBadge } from '@/shared/ui'

withDefaults(defineProps<{ title?: string; unread?: number; panelOpen?: boolean; /** CR-356 (K-16): false = role tanpa tujuan notifikasi. */ lonceng?: boolean }>(), {
  title: 'Sistem Informasi Kepegawaian',
  unread: 0,
  panelOpen: false,
  lonceng: true,
})

defineEmits<{ 'open-menu': []; 'open-notifikasi': []; 'update:panelOpen': [value: boolean] }>()

const KELAS_LONCENG =
  'relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-v5-text-secondary transition hover:bg-[rgb(29_29_31/0.05)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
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
      <p class="truncate text-[0.875rem] font-medium">{{ title }}</p>
    </div>

    <PopoverRoot v-if="lonceng && $slots.panel" :open="panelOpen" @update:open="$emit('update:panelOpen', $event)">
      <PopoverTrigger as-child>
        <button
          type="button"
          :class="KELAS_LONCENG"
          :aria-label="unread > 0 ? `Notifikasi, ${unread} perlu perhatian` : 'Notifikasi'"
          aria-haspopup="dialog"
          data-testid="topbar-bell"
        >
          <Bell class="h-5 w-5" aria-hidden="true" />
          <UiCountBadge :count="unread" overlay class="left-1/2 top-0.5 ml-0.5" testid="topbar-bell-badge" />
        </button>
      </PopoverTrigger>
      <PopoverPortal>
        <PopoverContent
          align="end"
          :side-offset="10"
          :collision-padding="16"
          class="z-50 flex max-h-[min(var(--radix-popover-content-available-height),36rem)] w-[min(26.25rem,calc(100vw-2rem))] flex-col rounded-v5-xl border border-white/75 bg-white p-5 shadow-v5-glass-thick focus:outline-none"
          aria-labelledby="lonceng-panel-judul"
          data-testid="topbar-bell-panel"
        >
          <slot name="panel" />
        </PopoverContent>
      </PopoverPortal>
    </PopoverRoot>
    <button
      v-else-if="lonceng"
      type="button"
      :class="KELAS_LONCENG"
      :aria-label="unread > 0 ? `Notifikasi, ${unread} perlu perhatian` : 'Notifikasi'"
      data-testid="topbar-bell"
      @click="$emit('open-notifikasi')"
    >
      <Bell class="h-5 w-5" aria-hidden="true" />
      <UiCountBadge :count="unread" overlay class="left-1/2 top-0.5 ml-0.5" testid="topbar-bell-badge" />
    </button>
  </header>
</template>
