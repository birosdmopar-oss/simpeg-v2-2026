<script setup lang="ts">
/**
 * Daftar Kasus — PIC (semua kasus) dan Biro Keuangan (kasus tahap ≥ 6 berdampak keuangan, FD-06). PRD §6.2, prototipe v28
 * `vKasus`; tanpa frame Figma (PN-D7). Cari nomor/nama/NIP terlapor, saring tahap, dan saringan cepat (`GET disiplin/kasus`).
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiNotice, UiPagination, UiRadioGroup, UiSearchInput, UiSelect } from '@/shared/ui'

import KasusTable from '../components/KasusTable.vue'
import { NAMA_TAHAP, SARING_CEPAT } from '../constants'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import { petugasPic } from '../stores/disiplin'
import type { Halaman, KasusItem, Saring } from '../types'

const PER_HALAMAN = 20
const OPSI_TAHAP = Object.entries(NAMA_TAHAP).map(([n, nama]) => ({ value: n, label: `${n} · ${nama}` }))

const router = useRouter()
const cari = ref('')
const tahap = ref('')
// CR-262: bawaan layar "Kasus aktif"; bawaan API tetap `semua`.
const saring = ref<string>('aktif')
const halaman = ref(1)
const data = ref<Halaman<KasusItem> | null>(null)
const memuat = ref(true)
const galat = ref('')
let urutan = 0
let tunda: ReturnType<typeof setTimeout> | null = null

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.daftar({
      q: cari.value,
      tahap: tahap.value === '' ? null : Number(tahap.value),
      saring: saring.value as Saring,
      page: halaman.value,
      per_page: PER_HALAMAN,
    })
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Daftar kasus gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function muatDariAwal(): void {
  halaman.value = 1
  void muat()
}

watch([tahap, saring], muatDariAwal)
watch(cari, () => {
  if (tunda) clearTimeout(tunda)
  tunda = setTimeout(muatDariAwal, 300)
})
onBeforeUnmount(() => {
  if (tunda) clearTimeout(tunda)
})

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

function buka(item: KasusItem): void {
  void router.push({ name: 'disiplin-kasus-detail', params: { id: item.id } })
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="page-fill flex flex-col gap-4" data-testid="disiplin-kasus">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Daftar Kasus</h1>
          <p class="text-sm text-v5-text-secondary">
            {{ petugasPic ? 'Seluruh kasus disiplin pegawai.' : 'Kasus dengan keputusan berdampak keuangan (tahap 6 ke atas).' }}
          </p>
        </div>
        <UiButton v-if="petugasPic" :to="{ name: 'disiplin-registrasi' }" data-testid="disiplin-kasus-registrasi">+ Registrasi Temuan</UiButton>
      </div>

      <div class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white p-3">
        <UiSearchInput v-model="cari" placeholder="Cari nomor, nama, atau NIP terlapor" label="Cari kasus" class="w-72" />
        <UiSelect v-model="tahap" :options="OPSI_TAHAP" clearable size="sm" placeholder="Semua tahap" aria-label="Saring tahap" class="w-56" />
        <UiRadioGroup v-model="saring" :options="SARING_CEPAT" appearance="pill" label="Saringan cepat" label-hidden />
      </div>

      <UiNotice v-if="galat" tone="danger" data-testid="disiplin-kasus-galat">{{ galat }}</UiNotice>

      <UiCard flush fill>
        <KasusTable :items="data?.items ?? []" :memuat="memuat" kosong="Tidak ada kasus yang cocok." @buka="buka" />
      </UiCard>

      <UiPagination v-if="data && data.total > PER_HALAMAN" :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />
    </section>
  </RedesignShell>
</template>
