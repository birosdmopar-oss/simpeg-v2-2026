<script setup lang="ts">
/**
 * Panel "Perlu ditindak" tab Antrean (B3, AC-E08.13; pengganti popup login legacy F8-12/Q8-07). Daftar sendiri dari server
 * (`GET tiket?peran=petugas&perlu_tindak=1`, 5 butir; `total` = `Ringkasan.perlu_tindak`) lewat `daftarPerluTindak` — bukan
 * menyaring halaman aktif. Kosong tetap tampil ringkas (layout tidak meloncat saat polling). Dimuat ulang saat
 * `Ringkasan.perlu_tindak` berubah, tanpa polling sendiri. "Lihat semua" menyalakan filter `perlu_tindak` di tabel antrean.
 * CR-368 (Figma V5): kartu kaca sendiri; tiap baris = satu tombol (subjek, pemilik, "Menunggu N hari" merah dihitung dari pesan
 * terakhir) yang membuka percakapan.
 */
import { computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'

import { UiButton, UiCard, UiContentSkeleton } from '@/shared/ui'

import { haloState } from '../stores/haloSimpeg'
import { daftarPerluTindak } from '../stores/tiket'

const emit = defineEmits<{ 'lihat-semua': [] }>()
const router = useRouter()

const st = computed(() => daftarPerluTindak.state)
const items = computed(() => st.value.daftar?.items ?? [])
const total = computed(() => st.value.daftar?.total ?? 0)

const HARI_MS = 86_400_000
/** Lama menunggu sejak pesan terakhir, dalam hari penuh (selisih instan UTC, aman lintas zona). */
function menunggu(iso: string | null | undefined): string {
  const mulai = iso ? new Date(iso).getTime() : Number.NaN
  if (Number.isNaN(mulai)) return ''
  const hari = Math.floor((Date.now() - mulai) / HARI_MS)
  return hari < 1 ? 'Menunggu < 1 hari' : `Menunggu ${hari} hari`
}

onMounted(() => {
  void daftarPerluTindak.muat()
})

watch(
  () => haloState.ringkasan?.perlu_tindak,
  (baru, lama) => {
    if (baru !== undefined && lama !== undefined && baru !== lama) void daftarPerluTindak.muat()
  },
)
</script>

<template>
  <UiCard glass aria-labelledby="halo-perlu-tindak-judul" data-testid="halo-perlu-tindak">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 id="halo-perlu-tindak-judul" class="text-[0.9375rem] font-semibold leading-6 text-v5-text">
        Perlu ditindak <span data-testid="halo-perlu-tindak-jumlah">({{ total }})</span>
      </h2>
      <UiButton v-if="total > items.length" size="sm" variant="secondary" appearance="ghost" data-testid="halo-perlu-tindak-semua" @click="emit('lihat-semua')">
        Lihat semua
      </UiButton>
    </div>
    <UiContentSkeleton v-if="(st.statusDaftar === 'awal' || st.statusDaftar === 'memuat') && items.length === 0" varian="daftar" class="mt-2" />
    <p v-else-if="st.statusDaftar === 'galat'" class="mt-2 text-[0.8125rem] leading-5 text-danger" role="alert">{{ st.galatDaftar?.pesan }}</p>
    <p v-else-if="items.length === 0" class="mt-2 text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="halo-perlu-tindak-kosong">Tidak ada tiket yang perlu ditindak.</p>
    <ul v-else class="-mx-2 mt-1">
      <li v-for="t in items" :key="t.id" :data-testid="`halo-perlu-tindak-${t.id}`">
        <button
          type="button"
          class="flex w-full flex-wrap items-center justify-between gap-x-3 rounded-v5-md px-2 py-1.5 text-left text-[0.8125rem] leading-5 transition hover:bg-white/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
          @click="router.push({ name: 'halo-tiket', params: { id: t.id }, query: { tab: 'antrean' } })"
        >
          <span class="min-w-0 basis-full truncate font-medium text-v5-text sm:flex-1 sm:basis-0">{{ t.subjek }}</span>
          <span class="flex min-w-0 max-w-full items-center gap-2">
            <span class="min-w-0 truncate sm:max-w-[10rem] text-v5-text-muted">{{ t.pemilik_nama }}</span>
            <span class="shrink-0 text-danger-strong" data-kolom="menunggu">{{ menunggu(t.pesan_terakhir?.waktu) }}</span>
          </span>
        </button>
      </li>
    </ul>
  </UiCard>
</template>
