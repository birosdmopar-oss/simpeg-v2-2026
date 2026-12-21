<script setup lang="ts">
/**
 * Popup pengumuman beranda (F-04, PRD Fase 7 v2.0 §5.3, Q7-02): popup aktif milik aktor tampil SEKALI PER SESI LOGIN
 * sebagai carousel gambar (padanan flashdata `listPU` legacy). Tanpa props; memuat data sendiri. Daftar kosong, 403, atau
 * galat → tidak merender apa pun dan tidak memancarkan galat ke parent. Esc/Tutup menutup; gambar ber-URL menjadi tautan.
 * CR-343 (Figma "F7 · Popup Viewer Dialog (Navigasi)" `3113:220064` + 4 frame QA A-05): panel putih bersudut 30, gambar
 * bersudut 20, baris navigasi 36 (Sebelumnya · "i / n" · Berikutnya) memakai `UiButton`; posisi Pertama = Sebelumnya
 * nonaktif tanpa X, Tengah = keduanya aktif, Terakhir = X tampil dan Berikutnya hilang (diganti pengisi selebar tombol),
 * Tunggal = tanpa baris navigasi. Perilaku (tutup hanya di gambar terakhir) tidak berubah.
 * Tampil lewat antrean dialog (`minta('popup-konten')`): menunggu form digital dan pengingat cuti, dan hanya diminta bila ada popup.
 */
import { ChevronLeft, ChevronRight, X } from 'lucide-vue-next'
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'radix-vue'
import { computed, onMounted, ref } from 'vue'

import { useAntreanDialog } from '@/shared/composables/antreanDialog'
import { UiButton } from '@/shared/ui'

import GambarKonten from './GambarKonten.vue'
import { sediakanCacheGambar } from '../cacheGambar'
import { kontenService } from '../services/konten.service'
import { popupSudahDitampilkan, tandaiPopupDitampilkan } from '../sesi'
import type { PopupAktif } from '../types'

const { daftar: daftarAntrean } = useAntreanDialog()
// CR-118: daftar sinkron di setup (sebelum fetch) supaya urutan antrean deterministik.
const peserta = popupSudahDitampilkan() ? null : daftarAntrean('popup-konten')

// Gambar per path diunduh sekali selama dialog hidup (bolak-balik Sebelumnya/Berikutnya tanpa unduh ulang; T-08).
sediakanCacheGambar()
let selesai: (() => void) | null = null

const daftar = ref<PopupAktif[]>([])
const open = ref(false)
const indeks = ref(0)

const aktif = computed<PopupAktif | undefined>(() => daftar.value[indeks.value])
const terakhir = computed(() => indeks.value >= daftar.value.length - 1)

onMounted(async () => {
  if (peserta === null) return
  try {
    const rows = await kontenService.popupAktif()
    if (rows.length === 0) return peserta.batal()
    daftar.value = rows
    indeks.value = 0
    selesai = await peserta.minta()
    open.value = true
    tandaiPopupDitampilkan()
  } catch (e) {
    peserta.batal()
    if (import.meta.env.DEV) console.warn('[konten] popup aktif gagal dimuat', e)
  }
})

/** Ikut legacy (`pu_image.php`): popup baru bisa ditutup pada gambar TERAKHIR; sebelum itu hanya "Berikutnya". */
function onUpdate(v: boolean): void {
  if (!v && !terakhir.value) return
  open.value = v
  if (!v) {
    selesai?.()
    selesai = null
  }
}

function tahan(e: Event): void {
  if (!terakhir.value) e.preventDefault()
}

function berikutnya(): void {
  if (!terakhir.value) indeks.value += 1
}

function sebelumnya(): void {
  if (indeks.value > 0) indeks.value -= 1
}
</script>

<template>
  <DialogRoot :open="open" @update:open="onUpdate">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-[rgb(28_33_64/0.45)]" />
      <DialogContent
        v-if="aktif"
        class="fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 -translate-y-1/2 rounded-v5-2xl bg-white p-4 shadow-[0_16px_48px_0_rgb(0_0_0/0.25)] focus:outline-none"
        data-testid="konten-popup-aktif"
        @escape-key-down="tahan"
        @pointer-down-outside="tahan"
        @interact-outside="tahan"
      >
        <DialogTitle class="sr-only">Pengumuman {{ indeks + 1 }} dari {{ daftar.length }}</DialogTitle>
        <DialogDescription class="sr-only">{{ aktif.keterangan ?? 'Pengumuman SIMPEG' }}</DialogDescription>
        <DialogClose
          v-if="terakhir"
          class="absolute right-7 top-7 z-10 inline-flex h-8 w-8 items-center justify-center rounded-full bg-white text-v5-text shadow transition hover:bg-v5-page focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2"
          aria-label="Tutup"
          data-testid="konten-popup-tutup"
        >
          <X class="h-4 w-4" aria-hidden="true" />
        </DialogClose>
        <a
          v-if="aktif.url"
          :href="aktif.url"
          target="_blank"
          rel="noopener noreferrer"
          data-testid="konten-popup-tautan"
        >
          <GambarKonten :path="aktif.gambar_url" :alt="aktif.keterangan ?? 'Pengumuman'" class="w-full rounded-[1.25rem]" />
        </a>
        <GambarKonten v-else :path="aktif.gambar_url" :alt="aktif.keterangan ?? 'Pengumuman'" class="w-full rounded-[1.25rem]" />
        <div v-if="daftar.length > 1" class="mt-3 flex h-9 items-center justify-between" data-testid="konten-popup-navigasi">
          <UiButton variant="secondary" appearance="ghost" size="sm" class="w-[7.5rem] justify-start" :disabled="indeks === 0" data-testid="konten-popup-sebelumnya" @click="sebelumnya">
            <template #icon-left><ChevronLeft class="h-4 w-4" aria-hidden="true" /></template>
            Sebelumnya
          </UiButton>
          <span class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary" aria-live="polite">{{ indeks + 1 }} / {{ daftar.length }}</span>
          <UiButton v-if="!terakhir" variant="secondary" appearance="ghost" size="sm" class="w-[7.5rem] justify-end" data-testid="konten-popup-berikutnya" @click="berikutnya">
            Berikutnya
            <template #icon-right><ChevronRight class="h-4 w-4" aria-hidden="true" /></template>
          </UiButton>
          <span v-else class="h-9 w-[7.5rem]" aria-hidden="true" />
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
