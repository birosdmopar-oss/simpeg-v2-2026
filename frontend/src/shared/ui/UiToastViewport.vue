<script setup lang="ts">
/**
 * Wadah toast V5 (CR-195; dipasang SEKALI di App.vue oleh CR-196). Halaman memanggil `useToast()`.
 *
 * - Posisi kanan atas DI BAWAH top navbar (`--sticky-top` dari main.css + offset) agar tidak menutupi lonceng dan CTA
 *   kartu; maksimal 3 (lihat useToast).
 * - Pengumuman: dua live region tersembunyi yang SELALU ada di DOM — success/info di region sopan (`role="status"`,
 *   polite), error/warning di region tegas (`role="alert"`, assertive). Kartu yang terlihat berada DI LUAR live region
 *   (teksnya `aria-hidden`, tombol × berlabel pesan) sehingga × tidak ikut dibacakan (CR-196).
 * - Hitung mundur success/info/warning berhenti selama kartu di-hover/difokus (CR-196). Error tidak hilang sendiri.
 * - Tutup lewat × (aria-label "Tutup notifikasi: <pesan>") atau Esc saat fokus di kartu; fokus kembali ke elemen yang
 *   difokus sebelum masuk toast, cadangannya `#main-content` (CR-196).
 * - Saat dialog radix modal terbuka: wadah ber-`aria-live="off"` sehingga tidak ikut di-`aria-hidden` (pustaka aria-hidden
 *   melewati elemen aria-live), dan `pointerdown` dihentikan di kartu supaya klik × tidak dianggap klik di luar dialog
 *   (dialog tidak ikut tertutup). Fokus keyboard tetap terkunci di dialog (perilaku radix FocusScope).
 *
 * Catatan: tidak memakai radix-vue Toast karena radix-vue 1.9.17 mengumumkan isi toast sebagai larik mentah
 * (`Notifikasi [ "…" ]`) ke pembaca layar; perilaku lain (batas, durasi, Esc, ×) dipenuhi di sini dan di useToast.
 */
import { CircleAlert, CircleCheck, Info, TriangleAlert, X } from 'lucide-vue-next'
import { computed } from 'vue'

import { type ToastItem, type ToastType, useToast } from './useToast'

const toast = useToast()

const NADA: Record<ToastType, { icon: typeof Info; ikon: string }> = {
  success: { icon: CircleCheck, ikon: 'text-success' },
  info: { icon: Info, ikon: 'text-info' },
  warning: { icon: TriangleAlert, ikon: 'text-warning-strong' },
  error: { icon: CircleAlert, ikon: 'text-danger' },
}

const tegas = (t: ToastItem): boolean => t.type === 'error' || t.type === 'warning'
const sopan = computed(() => toast.items.value.filter((t) => !tegas(t)))
const penting = computed(() => toast.items.value.filter(tegas))
/** Urutan tampil: penting (error/warning) di atas, lalu success/info. */
const terlihat = computed(() => [...penting.value, ...sopan.value])

/** Elemen yang difokus sebelum fokus masuk ke toast — tujuan fokus kembali setelah toast ditutup. */
let fokusSebelum: HTMLElement | null = null

function onFocusIn(event: FocusEvent): void {
  const asal = event.relatedTarget as HTMLElement | null
  if (asal && !(event.currentTarget as HTMLElement).contains(asal)) fokusSebelum = asal
}

function tutup(t: ToastItem, event?: Event): void {
  const wadah = (event?.currentTarget as HTMLElement | null)?.closest('[data-ui="toast-viewport"]')
  const fokusDiToast = wadah?.contains(document.activeElement) ?? false
  toast.dismiss(t.id)
  if (!fokusDiToast) return
  const tujuan = fokusSebelum && document.contains(fokusSebelum) ? fokusSebelum : document.getElementById('main-content')
  tujuan?.focus()
}

const KARTU =
  'glass-regular pointer-events-auto flex w-full items-start gap-3 rounded-v5-lg px-4 py-3 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
const TUTUP =
  '-mr-1 grid h-7 w-7 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
</script>

<template>
  <section
    aria-label="Notifikasi"
    aria-live="off"
    class="pointer-events-none fixed right-4 z-[60] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2"
    :style="{ top: 'calc(var(--sticky-top, 5rem) + 0.25rem)' }"
    data-ui="toast-viewport"
    @focusin="onFocusIn"
  >
    <!-- Live region (tersembunyi) — hanya teks pesan, tanpa tombol. -->
    <div role="alert" aria-live="assertive" aria-atomic="false" class="sr-only" data-region="assertive">
      <p v-for="t in penting" :key="t.id">{{ t.title ? `${t.title}. ` : '' }}{{ t.message }}</p>
    </div>
    <div role="status" aria-live="polite" aria-atomic="false" class="sr-only" data-region="polite">
      <p v-for="t in sopan" :key="t.id">{{ t.title ? `${t.title}. ` : '' }}{{ t.message }}</p>
    </div>

    <!-- Kartu terlihat (di luar live region). -->
    <div
      v-for="t in terlihat"
      :key="t.id"
      :class="KARTU"
      tabindex="-1"
      :data-type="t.type"
      data-ui="toast"
      @pointerdown.stop
      @mouseenter="toast.pause(t.id)"
      @mouseleave="toast.resume(t.id)"
      @focusin="toast.pause(t.id)"
      @focusout="toast.resume(t.id)"
      @keydown.esc.stop="tutup(t, $event)"
    >
      <component :is="NADA[t.type].icon" class="mt-0.5 h-5 w-5 shrink-0" :class="NADA[t.type].ikon" aria-hidden="true" />
      <div class="min-w-0 flex-1" aria-hidden="true">
        <p v-if="t.title" class="text-[14px] font-medium leading-[22px] text-v5-text">{{ t.title }}</p>
        <p class="text-[13px] leading-5" :class="t.title ? 'text-v5-text-secondary' : 'text-v5-text'">{{ t.message }}</p>
      </div>
      <button type="button" :class="TUTUP" :aria-label="`Tutup notifikasi: ${t.message}`" @click="tutup(t, $event)">
        <X class="h-4 w-4" aria-hidden="true" />
      </button>
    </div>
  </section>
</template>
