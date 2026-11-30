<script setup lang="ts">
/**
 * Wadah toast V5 (CR-195, spesifikasi §3.3 Toast; pengganti Notivue di desain). Pasang SEKALI di shell/App (CR-196);
 * halaman memanggil `useToast()`.
 *
 * - Posisi kanan atas DI BAWAH top navbar (`--sticky-top` dari main.css + offset) agar tidak menutupi lonceng dan CTA
 *   kartu; maksimal 3 (lihat useToast).
 * - Dua live region yang SELALU ada di DOM (syarat agar isi baru diumumkan): success/info di region sopan
 *   (`role="status"`, aria-live polite), error/warning di region tegas (`role="alert"`, aria-live assertive).
 * - Tutup lewat tombol × (aria-label "Tutup notifikasi") atau Esc saat fokus berada di toast. Error tidak hilang sendiri.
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
  warning: { icon: TriangleAlert, ikon: 'text-warning' },
  error: { icon: CircleAlert, ikon: 'text-danger' },
}

const tegas = (t: ToastItem): boolean => t.type === 'error' || t.type === 'warning'
const sopan = computed(() => toast.items.value.filter((t) => !tegas(t)))
const penting = computed(() => toast.items.value.filter(tegas))

const KARTU = 'glass-regular pointer-events-auto flex w-full items-start gap-3 rounded-v5-lg px-4 py-3 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
const TUTUP =
  '-mr-1 grid h-7 w-7 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
</script>

<template>
  <section
    aria-label="Notifikasi"
    class="pointer-events-none fixed right-4 z-[60] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2"
    :style="{ top: 'calc(var(--sticky-top, 5rem) + 0.25rem)' }"
    data-ui="toast-viewport"
  >
    <div role="alert" aria-live="assertive" aria-atomic="false" class="flex flex-col gap-2" data-region="assertive">
      <div
        v-for="t in penting"
        :key="t.id"
        :class="KARTU"
        tabindex="-1"
        :data-type="t.type"
        data-ui="toast"
        @keydown.esc.stop="toast.dismiss(t.id)"
      >
        <component :is="NADA[t.type].icon" class="mt-0.5 h-5 w-5 shrink-0" :class="NADA[t.type].ikon" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p v-if="t.title" class="text-[14px] font-medium leading-[22px] text-v5-text">{{ t.title }}</p>
          <p class="text-[13px] leading-5" :class="t.title ? 'text-v5-text-secondary' : 'text-v5-text'">{{ t.message }}</p>
        </div>
        <button type="button" :class="TUTUP" aria-label="Tutup notifikasi" @click="toast.dismiss(t.id)">
          <X class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>
    </div>
    <div role="status" aria-live="polite" aria-atomic="false" class="flex flex-col gap-2" data-region="polite">
      <div
        v-for="t in sopan"
        :key="t.id"
        :class="KARTU"
        tabindex="-1"
        :data-type="t.type"
        data-ui="toast"
        @keydown.esc.stop="toast.dismiss(t.id)"
      >
        <component :is="NADA[t.type].icon" class="mt-0.5 h-5 w-5 shrink-0" :class="NADA[t.type].ikon" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p v-if="t.title" class="text-[14px] font-medium leading-[22px] text-v5-text">{{ t.title }}</p>
          <p class="text-[13px] leading-5" :class="t.title ? 'text-v5-text-secondary' : 'text-v5-text'">{{ t.message }}</p>
        </div>
        <button type="button" :class="TUTUP" aria-label="Tutup notifikasi" @click="toast.dismiss(t.id)">
          <X class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>
    </div>
  </section>
</template>
