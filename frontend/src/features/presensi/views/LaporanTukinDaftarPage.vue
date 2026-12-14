<script setup lang="ts">
/**
 * Laporan Tukin — daftar pegawai (PRD 5C §7.3; role 1, 3; varian Instansi Lain role 1). `GET presensi/tukin/pegawai[-il]`:
 * filter Unit/Satker (role 1), Jenis Pegawai, Cari; Bulan dipakai saat membuka/mengunduh laporan per pegawai (daftar
 * sendiri tidak bergantung bulan). Aksi baris: dua tombol ikon (Lihat laporan, Unduh PDF). CR-276: tampilan V5 mengikuti
 * Figma Fase 5 D-01 (kartu kaca; aksi baris tetap tombol ikon, bukan ⋮).
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiPagination, UiSelect, UiStateMessage, useToast } from '@/shared/ui'

import DaftarPegawaiTukinTable from '../components/DaftarPegawaiTukinTable.vue'
import FilterLaporanBar from '../components/FilterLaporanBar.vue'
import { useFilterLaporan } from '../composables/useFilterLaporan'
import { laporanTukinService, pesanGalatLaporan } from '../services/laporanTukin.service'
import { PER_PAGE_LAPORAN } from '../types.laporan'
import type { DaftarPegawaiTukin, PegawaiTukin } from '../types.laporan.tukin'

const props = withDefaults(defineProps<{ il?: boolean }>(), { il: false })

const router = useRouter()
const auth = useAuthStore()
const crumbs = computed(() => [{ label: 'Home', to: { name: 'home' } }, { label: 'Presensi' }, { label: props.il ? 'Laporan Tukin Instansi Lain' : 'Laporan Tukin' }])

const bisaPilihUnit = !props.il && auth.role === Role.SUPER_ADMIN
const { filter, param, unitOpsi, satkerOpsi, jenisPegawaiOpsi, muatOpsi } = useFilterLaporan({ bisaPilihUnit, bulanTukin: true })
const perPageOpsi = PER_PAGE_LAPORAN.map((n) => ({ value: String(n), label: String(n) }))
const perPage = computed({ get: () => String(filter.perPage), set: (v: string) => (filter.perPage = Number(v)) })

const data = ref<DaftarPegawaiTukin | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const galat = ref('')
// CR-283 (keputusan Horii 14-12): hasil aksi unduh/ekspor lewat toast (pola CR-266); galat muat tetap di dalam halaman.
const toast = useToast()
const mengunduh = ref<string | null>(null)
let token = 0
let timer: ReturnType<typeof setTimeout> | undefined

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await laporanTukinService.daftar(param.value, props.il)
    if (saya === token) data.value = hasil
  } catch (e) {
    if (saya !== token) return
    data.value = null
    galat.value = pesanGalatLaporan(e)
  } finally {
    if (saya === token) memuat.value = false
  }
}

onMounted(async () => {
  void muat()
  if (!props.il) await muatOpsi()
})
// Bulan tidak memuat ulang daftar; filter lain, halaman, dan jumlah baris ya (pencarian ditunda 300 ms).
watch(
  () => [filter.idUnit, filter.idSatker, filter.jenisPegawai.join(','), filter.perPage, filter.page],
  () => void muat(),
)
watch(
  () => filter.search,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => void muat(), 300)
  },
)
onBeforeUnmount(() => clearTimeout(timer))

async function onAction(key: 'lihat' | 'pdf', row: PegawaiTukin): Promise<void> {
  if (key === 'lihat') {
    void router.push({ name: 'presensi-tukin-pegawai', params: { nip: row.nip }, query: { bulan: filter.bulan } })
    return
  }
  mengunduh.value = row.nip
  try {
    const berkas = await laporanTukinService.pdf(row.nip, filter.bulan)
    simpanBerkas(berkas)
    toast.success(`Berkas ${berkas.nama} diunduh.`)
  } catch (e) {
    toast.error(`Gagal mengunduh PDF: ${pesanGalatLaporan(e)}`)
  } finally {
    mengunduh.value = null
  }
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-276: tampilan V5 (Figma Fase 5 D-01/D-01b) — satu kartu kaca berjudul halaman; pemilih Pegawai / Instansi Lain di
         header kartu; keterangan, subjudul "Daftar Pegawai", filter, lalu tabel V5 selebar kartu. Alur dan API tidak berubah. -->
    <div class="page-fill flex flex-col gap-4" data-testid="tukin-daftar-page">
      <h1 class="sr-only">{{ il ? 'Laporan Tukin Instansi Lain' : 'Laporan Tukin' }}</h1>

      <UiCard glass :title="il ? 'Laporan Tukin Instansi Lain' : 'Laporan Tukin'" flush fill class="flex min-h-0 flex-1 flex-col" data-testid="tukin-daftar-panel">
        <template v-if="auth.role === Role.SUPER_ADMIN" #actions>
          <UiButton :variant="il ? 'secondary' : 'primary'" appearance="v5" :aria-pressed="!il" data-testid="tukin-tab-pegawai" @click="router.push({ name: 'presensi-tukin' })">Pegawai</UiButton>
          <UiButton :variant="il ? 'primary' : 'secondary'" appearance="v5" :aria-pressed="il" data-testid="tukin-tab-il" @click="router.push({ name: 'presensi-tukin-il' })">Instansi Lain</UiButton>
        </template>

        <div class="shrink-0 space-y-4 border-t border-white/60 px-5 pb-4 pt-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Pilih bulan, lalu buka laporan tunjangan kinerja per pegawai atau unduh PDF-nya.</p>
          <h2 class="text-[1rem] font-semibold leading-6 text-v5-text">Daftar Pegawai</h2>
          <FilterLaporanBar
            v-model:bulan="filter.bulan"
            v-model:id-unit="filter.idUnit"
            v-model:id-satker="filter.idSatker"
            v-model:jenis-pegawai="filter.jenisPegawai"
            v-model:search="filter.search"
            :bisa-pilih-unit="bisaPilihUnit"
            :unit-opsi="unitOpsi"
            :satker-opsi="satkerOpsi"
            :jenis-pegawai-opsi="il ? [] : jenisPegawaiOpsi"
          />
          <div class="flex justify-end">
            <div class="w-24"><UiSelect v-model="perPage" :options="perPageOpsi" aria-label="Jumlah baris" /></div>
          </div>
        </div>

        <div v-if="galat" class="border-t border-v5-border-subtle p-5" data-testid="tukin-daftar-galat">
          <UiStateMessage type="error" :title="galat" compact />
        </div>
        <DaftarPegawaiTukinTable v-else :items="data?.items ?? []" :memuat="memuat" :ada-hasil="data !== null" :mengunduh="mengunduh" @action="onAction" />

        <div v-if="data && data.total > filter.perPage" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="filter.page" :per-page="filter.perPage" :total="data.total" />
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
