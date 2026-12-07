<script setup lang="ts">
/**
 * Wadah toast V5 (CR-195; dipasang SEKALI di App.vue oleh CR-196). Halaman memanggil `useToast()`.
 *
 * - Posisi (R1 P3, R2 P3-a), maksimal 3 kartu (lihat useToast):
 *   - Layar ≥ lg: BAWAH-TENGAH viewport. CTA halaman ("Tambah …") dan lonceng ada di kanan atas, tombol paginasi di
 *     kanan bawah, menu ⋮ terbuka di dekat barisnya — bawah-tengah paling sedikit menutupi. Selama tampil, toast tetap
 *     bisa menutupi sebagian tengah baris paling bawah (mis. teks ringkasan paginasi; tidak interaktif).
 *   - Layar < lg: ATAS, tepat di bawah navbar sticky (`top: var(--sticky-top)`), selebar layar dikurangi gutter. Di
 *     seluler paginasi berada di ujung bawah halaman dan tidak bisa digulir keluar, sehingga toast bawah akan
 *     menghalanginya; isi yang tertutup di atas masih bisa digulir keluar dari bawah toast.
 * - Lapisan (R1 P3): `z-[45]` — di atas navbar (z-20) dan overlay/drawer seluler (z-30/40), tetapi DI BAWAH menu ⋮ dan
 *   dropdown radix (z-50) serta popover pilihan/tanggal (UiSelect, UiCombobox, UiDatePicker dkk., z-60) sehingga menu
 *   yang terbuka tidak tertutup. Selama ada elemen `[role=dialog|alertdialog][data-state=open]` wadah naik ke `z-[60]`
 *   agar toast terlihat di atas overlay dialog modal. Pemilih itu juga menangkap popover radix (ber-`role="dialog"`);
 *   akibatnya hanya lapisan toast ikut naik ke z-60, dan popover tetap di atas toast karena di-portal setelah wadah ini
 *   (urutan DOM). Menu ⋮ (z-50) di DALAM dialog terbuka bisa berada di bawah toast bila posisinya bertumpuk (jarang).
 * - Pengumuman: dua live region tersembunyi yang SELALU ada di DOM — success/info di region sopan (`role="status"`,
 *   polite), error/warning di region tegas (`role="alert"`, assertive). Kartu yang terlihat berada DI LUAR live region
 *   (teksnya `aria-hidden`, tombol × berlabel pesan) sehingga × tidak ikut dibacakan (CR-196).
 * - Hitung mundur success/info/warning berhenti selama kartu di-hover ATAU difokus, dan baru berlanjut bila kartu tidak
 *   di-hover DAN tidak difokus (R1 P2). Error tidak hilang sendiri.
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
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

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

/** R1 P2: status hover/fokus per kartu — timer hanya lanjut bila keduanya tidak aktif. */
const dihover = new Set<number>()
const difokus = new Set<number>()

/** R2 (catatan 5): id toast yang hilang tanpa lewat × (tergusur toast ke-4, kedaluwarsa) dibuang dari kedua Set. */
watch(
  () => toast.items.value.map((t) => t.id),
  (ids) => {
    const ada = new Set(ids)
    for (const kumpulan of [dihover, difokus]) for (const id of [...kumpulan]) if (!ada.has(id)) kumpulan.delete(id)
  },
)

/** R2: jumlah id yang dilacak (khusus test). */
defineExpose({ ukuranJeda: () => ({ dihover: dihover.size, difokus: difokus.size }) })

function masuk(t: ToastItem, jenis: 'hover' | 'fokus'): void {
  ;(jenis === 'hover' ? dihover : difokus).add(t.id)
  toast.pause(t.id)
}

function keluar(t: ToastItem, jenis: 'hover' | 'fokus', event?: FocusEvent): void {
  if (jenis === 'fokus') {
    const tujuan = event?.relatedTarget as Node | null
    if (tujuan && (event?.currentTarget as HTMLElement).contains(tujuan)) return
    difokus.delete(t.id)
  } else {
    dihover.delete(t.id)
  }
  if (!dihover.has(t.id) && !difokus.has(t.id)) toast.resume(t.id)
}

/** R1 P3: naik ke atas overlay hanya selama dialog modal terbuka. */
const adaDialog = ref(false)
const PILIH_DIALOG = '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]'
let pengamat: MutationObserver | null = null
function periksaDialog(): void {
  adaDialog.value = document.querySelector(PILIH_DIALOG) !== null
}
onMounted(() => {
  periksaDialog()
  pengamat = new MutationObserver(periksaDialog)
  pengamat.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-state'] })
})
onBeforeUnmount(() => pengamat?.disconnect())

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
  dihover.delete(t.id)
  difokus.delete(t.id)
  if (!fokusDiToast) return
  const tujuan = fokusSebelum && document.contains(fokusSebelum) ? fokusSebelum : document.getElementById('main-content')
  tujuan?.focus()
}

/** CR-229: jalankan aksi toast (mis. "Coba lagi"), lalu tutup toast-nya. */
function jalankanAksi(t: ToastItem, event: Event): void {
  const aksi = t.action
  tutup(t, event)
  aksi?.onClick()
}

const AKSI =
  'shrink-0 self-center rounded-full px-3 py-1 text-[0.8125rem] font-semibold text-brand-primary transition hover:bg-brand-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
const KARTU =
  'glass-regular pointer-events-auto flex w-full items-start gap-3 rounded-v5-lg px-4 py-3 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
const TUTUP =
  '-mr-1 grid h-7 w-7 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary'
</script>

<template>
  <section
    aria-label="Notifikasi"
    aria-live="off"
    class="pointer-events-none fixed left-1/2 flex w-[min(24rem,calc(100vw-2rem))] -translate-x-1/2 flex-col gap-2 max-lg:top-[var(--sticky-top)] lg:bottom-4"
    :class="adaDialog ? 'z-[60]' : 'z-[45]'"
    :data-lapisan="adaDialog ? 'dialog' : 'halaman'"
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
      @mouseenter="masuk(t, 'hover')"
      @mouseleave="keluar(t, 'hover')"
      @focusin="masuk(t, 'fokus')"
      @focusout="keluar(t, 'fokus', $event)"
      @keydown.esc.stop="tutup(t, $event)"
    >
      <component :is="NADA[t.type].icon" class="mt-0.5 h-5 w-5 shrink-0" :class="NADA[t.type].ikon" aria-hidden="true" />
      <div class="min-w-0 flex-1" aria-hidden="true">
        <p v-if="t.title" class="text-[0.875rem] font-medium leading-[1.375rem] text-v5-text">{{ t.title }}</p>
        <p class="text-[0.8125rem] leading-5" :class="t.title ? 'text-v5-text-secondary' : 'text-v5-text'">{{ t.message }}</p>
      </div>
      <button v-if="t.action" type="button" :class="AKSI" data-ui="toast-action" @click="jalankanAksi(t, $event)">
        {{ t.action.label }}
      </button>
      <button type="button" :class="TUTUP" :aria-label="`Tutup notifikasi: ${t.message}`" @click="tutup(t, $event)">
        <X class="h-4 w-4" aria-hidden="true" />
      </button>
    </div>
  </section>
</template>
