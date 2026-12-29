<script setup lang="ts">
/**
 * Rekap Kehadiran (5B MAKE-042, PRD 5B §7.4.1; PRD 5C §7.5; role 1, 3, 4). Tabel ringkas densitas tinggi per pegawai
 * (kolom sesuai `V/rekap.php:114-133` + TB [V2]) dengan filter Bulan, Unit/Satker (role 1), dan Jenis Pegawai. Ekspor
 * "Excel ringkas" dan "Excel harian" (seluruh lingkup). Rekap tanpa warna baris; kode ditampilkan lewat legenda (AC-FE5C.3).
 * Tanpa frame Figma → pola halaman 5A/Fase 4 (AGENTS §3.6).
 */
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard, UiExportMenu, UiNotice, UiPagination, UiSelect, UiStateMessage, UiTableSkeleton, useToast } from '@/shared/ui'

import FilterLaporanBar from '../components/FilterLaporanBar.vue'
import LegendaStatusPresensi from '../components/LegendaStatusPresensi.vue'
import { useFilterLaporan } from '../composables/useFilterLaporan'
import { rekapKehadiranService, type BarisRekapKehadiran, type DaftarRekap } from '../services/rekapKehadiran.service'
import { labelBulan } from '../formatLaporan'
import { PER_PAGE_LAPORAN } from '../types.laporan'
import { REKAP_KEHADIRAN_PILIH_UNIT_ROLES } from '../roles'

const auth = useAuthStore()
const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: 'Rekap Kehadiran' }]

// Unit/Satker: role 1 dan 4 boleh memilih (lingkup penuh); role 3 dipaksa server (`CakupanLaporan`).
const bisaPilihUnit = auth.role !== null && REKAP_KEHADIRAN_PILIH_UNIT_ROLES.includes(auth.role)
const { filter, param, unitOpsi, satkerOpsi, jenisPegawaiOpsi, muatOpsi } = useFilterLaporan({ bisaPilihUnit })

const daftar = ref<DaftarRekap<BarisRekapKehadiran> | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const failure = ref<string | null>(null)
const toast = useToast()
const sedangUnduh = ref<'' | 'ringkas' | 'harian'>('')

const perPageOpsi = PER_PAGE_LAPORAN.map((n) => ({ value: String(n), label: String(n) }))
const judulBulan = computed(() => labelBulan(filter.bulan))

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  failure.value = null
  try {
    const hasil = await rekapKehadiranService.daftar({
      bulan: param.value.bulan,
      unit_satker: param.value.unit_satker,
      jenis_pegawai: param.value.jenis_pegawai,
      page: filter.page,
      per_page: filter.perPage,
    })
    if (saya !== token) return
    daftar.value = hasil
  } catch (err) {
    if (saya !== token) return
    daftar.value = null
    failure.value = describeApiError(err).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(
  () => [param.value, filter.page],
  () => void muat(),
  { deep: true },
)

async function unduh(bentuk: 'ringkas' | 'harian'): Promise<void> {
  if (sedangUnduh.value) return
  sedangUnduh.value = bentuk
  try {
    const berkas = await rekapKehadiranService.unduh(bentuk === 'ringkas' ? 'xlsx' : 'xlsx-harian', {
      bulan: param.value.bulan,
      unit_satker: param.value.unit_satker,
      jenis_pegawai: param.value.jenis_pegawai,
    })
    simpanBerkas(berkas)
    toast.success(`Berkas ${berkas.nama} diunduh.`)
  } catch (err) {
    toast.error(isApiError(err) && err.message && err.status !== null && err.status < 500 ? err.message : describeApiError(err).message)
  } finally {
    sedangUnduh.value = ''
  }
}

function ubahPerPage(nilai: string | number | null): void {
  const n = Number(nilai)
  if ((PER_PAGE_LAPORAN as readonly number[]).includes(n)) filter.perPage = n
}

onMounted(() => {
  void muatOpsi()
  void muat()
})

// CR-279: kepala tabel V5 (abu, 12 px, tidak tebal); `!bg` supaya sel kepala kolom sticky kiri ikut abu.
const TH = 'border-b border-v5-border-subtle !bg-slate-50 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col gap-5" data-testid="rekap-kehadiran-page">
      <h1 class="sr-only">Rekap Kehadiran</h1>

      <!-- CR-279: tampilan V5 (Figma Fase 5 G-01) — satu kartu kaca berisi keterangan, filter, tabel lebar V5, catatan, paginasi, dan legenda Kode;
           Ekspor di header kartu. Perhitungan, ekspor, dan API tidak berubah. -->
      <UiCard glass title="Rekap Kehadiran" flush fill class="flex min-h-0 flex-1 flex-col" data-testid="rekap-kehadiran-panel">
        <template #actions>
          <!-- CR-212: dua varian berformat sama → satu tombol "Ekspor" ber-menu; teks varian lama dipertahankan isinya. -->
          <UiExportMenu
            :formats="[
              { key: 'xlsx', id: 'ringkas', label: 'Excel ringkas (.xlsx), seluruh lingkup' },
              { key: 'xlsx', id: 'harian', label: 'Excel harian (.xlsx), seluruh lingkup' },
            ]"
            :loading="sedangUnduh !== ''"
            testid="rekap-kehadiran-ekspor"
            @select="(_f, id) => unduh(id === 'harian' ? 'harian' : 'ringkas')"
          />
        </template>

        <div class="shrink-0 space-y-4 border-t border-white/60 px-5 pb-4 pt-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Rekap kehadiran per pegawai untuk {{ judulBulan }}. Angka dihitung sampai hari ini untuk bulan berjalan.</p>
          <UiNotice v-if="failure" appearance="v5" tone="danger" data-testid="rekap-kehadiran-failure">{{ failure }}</UiNotice>
          <FilterLaporanBar
            v-model:bulan="filter.bulan"
            v-model:id-unit="filter.idUnit"
            v-model:id-satker="filter.idSatker"
            v-model:jenis-pegawai="filter.jenisPegawai"
            :bisa-pilih-unit="bisaPilihUnit"
            :unit-opsi="unitOpsi"
            :satker-opsi="satkerOpsi"
            :jenis-pegawai-opsi="jenisPegawaiOpsi"
            :tampil-cari="false"
          />
        </div>

        <!-- Pembungkus = containing block tabel (CR-079): di bawah lg `.table-fill` sticky tidak bergeser ke catatan/paginasi di
             bawahnya (tanpa celah di atas tabel, tanpa tumpang tindih); di lg ikut mengisi sisa tinggi kartu. -->
        <div class="flex min-h-0 flex-1 flex-col" data-testid="rekap-kehadiran-bingkai">
          <div class="table-fill scrollbar-slim overflow-auto border-t border-v5-border-subtle" data-testid="rekap-kehadiran-wadah">
            <table class="w-full min-w-max border-collapse text-left text-[0.875rem] leading-5" data-testid="rekap-kehadiran-tabel">
              <thead>
                <tr>
                  <th scope="col" :class="TH" class="col-sticky-kiri w-56 min-w-[14rem] px-3 py-3">Nama</th>
                  <th scope="col" :class="TH" class="col-sticky-kiri whitespace-nowrap px-3 py-3" style="--sticky-kiri: 14rem">NIP</th>
                  <th scope="col" :class="TH" class="min-w-[12rem] px-3 py-3">Jabatan</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Hari Kerja</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Hadir</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">TL</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">PSW</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">TK</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Sakit</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Dinas Luar</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Lain-lain</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Cuti</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right">Tidak Hadir</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-3 py-3 text-right" data-testid="rekap-kehadiran-kolom-tb">TB</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-v5-border-subtle">
                <tr v-if="memuat">
                  <td colspan="14" class="p-0"><UiTableSkeleton :rows="6" :cols="14" /></td>
                </tr>
                <tr v-else-if="daftar && daftar.items.length === 0">
                  <td colspan="14" class="p-5" data-testid="rekap-kehadiran-kosong"><UiStateMessage type="no-result" title="Tidak ada data untuk filter ini." compact /></td>
                </tr>
                <tr v-for="b in daftar?.items ?? []" v-else :key="b.nip" class="group hover:bg-slate-50" :data-testid="`rekap-kehadiran-baris-${b.nip}`">
                  <td class="col-sticky-kiri w-56 min-w-[14rem] px-3 py-3 font-medium text-v5-text">{{ b.nama }}</td>
                  <td class="col-sticky-kiri whitespace-nowrap px-3 py-3 tabular-nums text-v5-text-secondary" style="--sticky-kiri: 14rem">{{ b.nip }}</td>
                  <td class="px-3 py-3 text-v5-text-secondary">{{ b.jabatan ?? '-' }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.hari_kerja }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.hadir }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.tl }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.psw }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.tk }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.sakit }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.dinas_luar }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.lain_lain }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.cuti }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.tidak_hadir }}</td>
                  <td class="px-3 py-3 text-right tabular-nums text-v5-text">{{ b.tb }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 px-5 py-3">
          <p class="text-[0.75rem] leading-4 text-v5-text-muted" data-testid="rekap-kehadiran-catatan-tb">
            Kolom TB berisi jumlah hari tugas belajar. Hanya informasi, tidak mengurangi kolom lain.
          </p>
          <div class="flex items-center gap-2">
            <span class="text-[0.75rem] leading-4 text-v5-text-muted">Baris per halaman</span>
            <div class="w-24">
              <UiSelect :model-value="String(filter.perPage)" :options="perPageOpsi" aria-label="Jumlah baris" data-testid="rekap-kehadiran-per-page" @update:model-value="ubahPerPage" />
            </div>
          </div>
        </div>
        <div v-if="daftar && daftar.total > filter.perPage" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="filter.page" :per-page="filter.perPage" :total="daftar.total" />
        </div>

        <!-- CR-284 (keputusan Horii 14-12): legenda Kode di dalam kartu utama, di kaki kartu sesudah paginasi (Figma G-01). -->
        <div class="shrink-0 border-t border-v5-border-subtle px-5 py-4" data-testid="rekap-kehadiran-legenda">
          <LegendaStatusPresensi ringkas />
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
