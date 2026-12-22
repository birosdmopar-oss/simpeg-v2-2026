<script setup lang="ts">
/**
 * Rekap Tukin (PRD 5C §7.4; role 1, 3; varian Instansi Lain role 1): `GET presensi/tukin/rekap[-il]` dengan filter Bulan,
 * Unit/Satker (role 1), Jenis Pegawai; tabel densitas tinggi, ekspor Excel (seluruh lingkup) dan PDF (hanya unit/satker ≤
 * batas baris server; selain itu 422 `unit_satker` tampil sebagai pesan). Blok penanda tangan tidak tampil di layar
 * (Q5C-08, hanya di berkas). Tanpa frame Figma (QAUI-005) → pola Status Layanan.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { UiButton, UiCard, UiExportMenu, UiNotice, UiPagination, UiSelect, UiStateMessage, useToast } from '@/shared/ui'

import FilterLaporanBar from '../components/FilterLaporanBar.vue'
import TabelRekapTukin from '../components/TabelRekapTukin.vue'
import { useFilterLaporan } from '../composables/useFilterLaporan'
import { pesanGalatRekap, rekapTukinService } from '../services/rekapTukin.service'
import { PER_PAGE_LAPORAN } from '../types.laporan'
import type { FormatEksporRekap, RekapTukin } from '../types.laporan.rekap'

const props = withDefaults(defineProps<{ il?: boolean }>(), { il: false })

const router = useRouter()
const auth = useAuthStore()
const crumbs = computed(() => [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: props.il ? 'Rekap Tukin Instansi Lain' : 'Rekap Tukin' }])

const bisaPilihUnit = !props.il && auth.role === Role.SUPER_ADMIN
const { filter, param, unitOpsi, satkerOpsi, jenisPegawaiOpsi, muatOpsi } = useFilterLaporan({ bisaPilihUnit, bulanTukin: true })
const perPageOpsi = PER_PAGE_LAPORAN.map((n) => ({ value: String(n), label: String(n) }))
const perPage = computed({ get: () => String(filter.perPage), set: (v: string) => (filter.perPage = Number(v)) })

// CR-212: pola label ekspor seragam (UiExportMenu); isi mengikuti batas server (XLSX seluruh lingkup, PDF unit/satker).
const FORMAT_EKSPOR = computed(() => [
  { key: 'xlsx' as const, isi: 'Seluruh lingkup sesuai filter' },
  ...(props.il ? [] : [{ key: 'pdf' as const, isi: 'Per unit/satker sesuai filter' }]),
])

const data = ref<RekapTukin | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const galat = ref('')
// CR-283 (keputusan Horii 14-12): hasil aksi unduh/ekspor lewat toast (pola CR-266); galat muat tetap di dalam halaman.
const toast = useToast()
const mengekspor = ref(false)
let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await rekapTukinService.daftar(param.value, props.il)
    if (saya === token) data.value = hasil
  } catch (e) {
    if (saya !== token) return
    data.value = null
    galat.value = pesanGalatRekap(e)
  } finally {
    if (saya === token) memuat.value = false
  }
}

onMounted(async () => {
  void muat()
  if (!props.il) await muatOpsi()
})
watch(() => [filter.bulan, filter.idUnit, filter.idSatker, filter.jenisPegawai.join(','), filter.perPage, filter.page], () => void muat())

/** Ekspor sesuai filter aktif (bukan hanya halaman ini); lingkup dan batas baris PDF ditegakkan server. */
async function ekspor(format: string): Promise<void> {
  if (format !== 'xlsx' && format !== 'pdf') return
  mengekspor.value = true
  try {
    const berkas = await rekapTukinService.ekspor(format as FormatEksporRekap, param.value, props.il)
    simpanBerkas(berkas)
    toast.success(`Berkas ${berkas.nama} diunduh.`)
  } catch (e) {
    toast.error(`Gagal mengekspor: ${pesanGalatRekap(e)}`)
  } finally {
    mengekspor.value = false
  }
}

const mulaiNomor = computed(() => (filter.page - 1) * filter.perPage + 1)
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-277: tampilan V5 (Figma Fase 5 E-01/E-01b) — satu kartu kaca berjudul halaman; pemilih Pegawai / Instansi Lain di
         header kartu; subjudul "Rekap Potongan Tukin" sejajar tombol Ekspor; filter; tabel lebar V5 selebar kartu. -->
    <div class="page-fill flex flex-col gap-4" data-testid="rekap-tukin-page">
      <h1 class="sr-only">{{ il ? 'Rekap Tukin Instansi Lain' : 'Rekap Tukin' }}</h1>

      <UiCard glass :title="il ? 'Rekap Tukin Instansi Lain' : 'Rekap Tukin'" subtitle="Rekap potongan tunjangan kinerja seluruh pegawai pada lingkup dan bulan yang dipilih." flush fill class="flex min-h-0 flex-1 flex-col" data-testid="rekap-tukin-panel">
        <!-- CR-286: judul seksi ganda "Rekap Potongan Tukin" dihapus; Ekspor pindah ke header kartu (sejajar pemilih Pegawai / Instansi Lain). -->
        <template #actions>
          <!-- R1 (N-2): urutan DOM/fokus = pemilih Pegawai / Instansi Lain dulu, lalu Ekspor (aksi halaman di ujung). -->
          <template v-if="auth.role === Role.SUPER_ADMIN">
            <UiButton :variant="il ? 'secondary' : 'primary'" appearance="v5" :aria-pressed="!il" data-testid="rekap-tab-pegawai" @click="router.push({ name: 'presensi-rekap-tukin' })">Pegawai</UiButton>
            <UiButton :variant="il ? 'primary' : 'secondary'" appearance="v5" :aria-pressed="il" data-testid="rekap-tab-il" @click="router.push({ name: 'presensi-rekap-tukin-il' })">Instansi Lain</UiButton>
          </template>
          <UiExportMenu :formats="FORMAT_EKSPOR" :disabled="data === null" :loading="mengekspor" @select="ekspor" />
        </template>

        <div class="shrink-0 space-y-3 border-t border-white/60 px-5 pb-3 pt-3">
          <FilterLaporanBar
            v-model:bulan="filter.bulan"
            v-model:id-unit="filter.idUnit"
            v-model:id-satker="filter.idSatker"
            v-model:jenis-pegawai="filter.jenisPegawai"
            :bisa-pilih-unit="bisaPilihUnit"
            :unit-opsi="unitOpsi"
            :satker-opsi="satkerOpsi"
            :jenis-pegawai-opsi="il ? [] : jenisPegawaiOpsi"
            :tampil-cari="false"
          >
            <template #toolbar>
              <p v-if="data" class="text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="rekap-ringkas">
                <span v-if="data.lingkup">Lingkup: <strong class="font-semibold text-v5-text">{{ data.lingkup.nama }}</strong> · </span>
                Periode {{ tgl(data.periode.awal) }} s.d. {{ tgl(data.periode.akhir) }} · {{ data.total }} pegawai
              </p>
              <div class="w-24"><UiSelect v-model="perPage" :options="perPageOpsi" aria-label="Jumlah baris" /></div>
            </template>
          </FilterLaporanBar>

          <UiNotice v-if="data && data.jumlah_galat > 0" appearance="v5" tone="warning" data-testid="rekap-jumlah-galat">
            {{ data.jumlah_galat }} pegawai pada halaman ini tidak dapat dihitung; barisnya ditandai Galat.
          </UiNotice>
        </div>

        <div v-if="galat" class="border-t border-v5-border-subtle p-5" data-testid="rekap-tukin-galat">
          <UiStateMessage type="error" :title="galat" compact />
        </div>
        <TabelRekapTukin v-else :items="data?.items ?? []" :memuat="memuat" :ada-hasil="data !== null" :mulai-nomor="mulaiNomor" />

        <dl class="flex shrink-0 flex-wrap gap-x-5 gap-y-1 px-5 py-3 text-[0.75rem] leading-4 text-v5-text-muted" data-testid="rekap-legenda">
          <div><dt class="inline font-semibold text-v5-text-secondary">TL</dt> <dd class="inline">Datang terlambat</dd></div>
          <div><dt class="inline font-semibold text-v5-text-secondary">PSW</dt> <dd class="inline">Pulang sebelum waktunya</dd></div>
          <div><dt class="inline font-semibold text-v5-text-secondary">TK</dt> <dd class="inline">Tanpa keterangan</dd></div>
          <div><dt class="inline font-semibold text-v5-text-secondary">TA</dt> <dd class="inline">Tanpa absen</dd></div>
          <div><dt class="inline font-semibold text-v5-text-secondary">TB</dt> <dd class="inline">Tugas belajar</dd></div>
        </dl>

        <div v-if="data && data.total > filter.perPage" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="filter.page" :per-page="filter.perPage" :total="data.total" />
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
