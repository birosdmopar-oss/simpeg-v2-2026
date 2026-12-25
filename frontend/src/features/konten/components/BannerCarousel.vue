<script setup lang="ts">
/**
 * Banner beranda (F-05, PRD Fase 7 v2.0 §5.4): carousel gambar rasio 4:1 dari banner aktif milik aktor (urut `order`).
 * Navigasi sebelumnya/berikutnya + indikator + panah keyboard; autoplay dapat dijeda (hover/fokus + tombol jeda) dan
 * TIDAK berjalan bila pengguna meminta gerak berkurang (prefers-reduced-motion). Kosong/403/galat → tidak merender apa pun.
 *
 * CR-343 (Figma Opsi 4 "F7 · Banner Carousel" + catatan `3223:272586`): pembingkai navy bersudut 24 setinggi tetap; gambar
 * tampil UTUH di tengah (`object-contain`, tidak dipotong/diregangkan) dan sisa ruang diisi latar pembingkai. Warna latar =
 * navy tetap (warna dominan gambar tidak dihitung). Indikator di tengah bawah, tombol jeda di kanan bawah.
 */
import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { BERLAKU_BERANDA_MS, simpanSementara } from '@/shared/services/masterOptionsCache'

import GambarKonten from './GambarKonten.vue'
import { sediakanCacheGambar } from '../cacheGambar'
import { kontenService } from '../services/konten.service'
import type { BannerAktif } from '../types'

/** `class` dari parent diteruskan otomatis ke elemen akar (fallthrough attrs). */
const props = withDefaults(defineProps<{ intervalMs?: number }>(), { intervalMs: 6000 })

// CR-330: gambar per path diunduh sekali per SESI (endpoint no-store; T-08) — membuka Beranda lagi tidak mengunduh ulang.
// Cache tingkat sesi dikosongkan (object URL di-revoke) saat sesi berakhir dan saat konten banner diubah di halaman kelola.
sediakanCacheGambar({ sesi: true })

const daftar = ref<BannerAktif[]>([])
const indeks = ref(0)
const dijeda = ref(false) // dijeda pengguna lewat tombol
const tertahan = ref(false) // hover/fokus sementara
const gerakBerkurang = ref(false)
let timer: ReturnType<typeof setInterval> | null = null

const aktif = computed<BannerAktif | undefined>(() => daftar.value[indeks.value])
const berjalan = computed(() => !gerakBerkurang.value && !dijeda.value && !tertahan.value && daftar.value.length > 1)

function bersihkanTimer(): void {
  if (timer !== null) {
    clearInterval(timer)
    timer = null
  }
}

function atur(): void {
  bersihkanTimer()
  if (berjalan.value) timer = setInterval(berikutnya, props.intervalMs)
}

function pergi(i: number): void {
  const n = daftar.value.length
  if (n === 0) return
  indeks.value = ((i % n) + n) % n
}

function berikutnya(): void {
  pergi(indeks.value + 1)
}

function sebelumnya(): void {
  pergi(indeks.value - 1)
}

function toggleJeda(): void {
  dijeda.value = !dijeda.value
  atur()
}

function tahan(v: boolean): void {
  tertahan.value = v
  atur()
}

function onKey(e: KeyboardEvent): void {
  if (e.key === 'ArrowRight') {
    e.preventDefault()
    berikutnya()
  } else if (e.key === 'ArrowLeft') {
    e.preventDefault()
    sebelumnya()
  }
}

onMounted(async () => {
  try {
    gerakBerkurang.value = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true
  } catch {
    gerakBerkurang.value = false
  }
  try {
    daftar.value = await simpanSementara('beranda:konten:banner', () => kontenService.bannerAktif(), BERLAKU_BERANDA_MS)
    atur()
  } catch (e) {
    if (import.meta.env.DEV) console.warn('[konten] banner aktif gagal dimuat', e)
  }
})

onBeforeUnmount(bersihkanTimer)
</script>

<template>
  <section
    v-if="aktif"
    class="relative overflow-hidden rounded-v5-xl bg-brand-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2"
    role="region"
    aria-roledescription="tayangan bergilir"
    aria-label="Banner"
    tabindex="0"
    data-testid="konten-banner"
    @keydown="onKey"
    @mouseenter="tahan(true)"
    @mouseleave="tahan(false)"
    @focusin="tahan(true)"
    @focusout="tahan(false)"
  >
    <a v-if="aktif.url" :href="aktif.url" target="_blank" rel="noopener noreferrer" data-testid="konten-banner-tautan">
      <GambarKonten :path="aktif.gambar_url" :alt="aktif.keterangan ?? 'Banner'" class="mx-auto block h-[11rem] w-full object-contain sm:h-[16.25rem]" />
    </a>
    <GambarKonten v-else :path="aktif.gambar_url" :alt="aktif.keterangan ?? 'Banner'" class="mx-auto block h-[11rem] w-full object-contain sm:h-[16.25rem]" />

    <template v-if="daftar.length > 1">
      <!-- CR-388: tombol di baris sendiri di bawah gambar, tidak menindih tulisan pada gambar banner. -->
      <div class="flex items-center justify-center gap-2 py-2">
        <button
          type="button"
          class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-white/80 text-v5-text shadow transition hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
          aria-label="Banner sebelumnya"
          data-testid="konten-banner-sebelumnya"
          @click="sebelumnya"
        >
          <ChevronLeft class="h-4 w-4" aria-hidden="true" />
        </button>
        <button
          v-for="(b, i) in daftar"
          :key="b.id"
          type="button"
          class="h-2 w-2 rounded-full"
          :class="i === indeks ? 'bg-white' : 'bg-white/50'"
          :aria-label="`Banner ${i + 1} dari ${daftar.length}`"
          :aria-current="i === indeks ? 'true' : undefined"
          data-testid="konten-banner-indikator"
          @click="pergi(i)"
        />
        <button
          type="button"
          class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-white/80 text-v5-text shadow transition hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
          aria-label="Banner berikutnya"
          data-testid="konten-banner-berikutnya"
          @click="berikutnya"
        >
          <ChevronRight class="h-4 w-4" aria-hidden="true" />
        </button>
        <button
          v-if="!gerakBerkurang"
          type="button"
          class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-white/80 text-v5-text transition hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
          :aria-label="dijeda ? 'Putar banner otomatis' : 'Jeda banner otomatis'"
          data-testid="konten-banner-jeda"
          @click="toggleJeda"
        >
          <Play v-if="dijeda" class="h-3 w-3" aria-hidden="true" />
          <Pause v-else class="h-3 w-3" aria-hidden="true" />
        </button>
      </div>
    </template>
  </section>
</template>
