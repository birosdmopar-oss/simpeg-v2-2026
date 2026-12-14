<script setup lang="ts">
/**
 * Rekap Uang Makan (5B MAKE-042, F5B-2, F5B-20; PRD 5C §7.5; role 1, 3). Daftar baris `NIP | Tanggal Absen` (satu per
 * hari dibayar, aturan slip) seperti `V/rekap_uma.php` [K], tanpa nominal. Tab Instansi Lain hanya role 1 (F5B-6) dan
 * hanya memakai Bulan. Ekspor XLSX dua kolom. Bantuan teks: perbedaan pegawai baru dibanding legacy (Q5B-26 vs F5B-2).
 */
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { Role } from '@/features/auth/types'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard, UiExportMenu, UiNotice, UiPagination, UiSelect, UiStateMessage, UiTableSkeleton, UiTabs, useToast } from '@/shared/ui'

import FilterLaporanBar from '../components/FilterLaporanBar.vue'
import { useFilterLaporan } from '../composables/useFilterLaporan'
import { rekapUangMakanService, type BarisUangMakan, type DaftarRekap } from '../services/rekapKehadiran.service'
import { formatTanggal } from '../services/presensi.service'
import { labelBulan } from '../formatLaporan'
import { PER_PAGE_LAPORAN } from '../types.laporan'

const auth = useAuthStore()
const crumbs = [{ label: 'Home', to: { name: 'home' } }, { label: 'Presensi' }, { label: 'Rekap Uang Makan' }]
const bisaIl = computed(() => auth.role === Role.SUPER_ADMIN)

const { filter, param, unitOpsi, satkerOpsi, jenisPegawaiOpsi, muatOpsi } = useFilterLaporan({ bisaPilihUnit: bisaIl.value })

const tab = ref<'pegawai' | 'il'>('pegawai')
const tabItems = computed(() => (bisaIl.value ? [{ value: 'pegawai', label: 'Pegawai' }, { value: 'il', label: 'Instansi Lain' }] : [{ value: 'pegawai', label: 'Pegawai' }]))
const il = computed(() => tab.value === 'il' && bisaIl.value)
// CR-179: tab adalah filter lokal (tidak di URL), jadi pergantiannya mengembalikan ke halaman 1 seperti filter lain di
// useFilterLaporan. Sinkron agar pemuat (watch di bawah) hanya meminta sekali dengan page=1, bukan page lama ke rekap lain.
// Penerapan query URL (onBeforeRouteUpdate) tidak mengubah tab, sehingga halaman dari URL tetap dipakai.
watch(tab, () => (filter.page = 1), { flush: 'sync' })

const daftar = ref<DaftarRekap<BarisUangMakan> | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const failure = ref<string | null>(null)
const toast = useToast()
const sedangUnduh = ref(false)

const perPageOpsi = PER_PAGE_LAPORAN.map((n) => ({ value: String(n), label: String(n) }))
const judulBulan = computed(() => labelBulan(filter.bulan))

// Penjaga urutan respons (CR-179 R3, pola RekapTukinPage): hanya permintaan terbaru yang boleh menulis hasil/galat dan
// mematikan `memuat`, supaya respons tab/filter lama yang datang belakangan tidak menimpa tampilan terbaru.
let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  failure.value = null
  try {
    const hasil = await rekapUangMakanService.daftar(
      { bulan: param.value.bulan, unit_satker: param.value.unit_satker, jenis_pegawai: param.value.jenis_pegawai, page: filter.page, per_page: filter.perPage },
      il.value,
    )
    if (saya === token) daftar.value = hasil
  } catch (err) {
    if (saya !== token) return
    daftar.value = null
    failure.value = describeApiError(err).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(() => [param.value, filter.page, il.value], () => void muat(), { deep: true })

async function unduh(): Promise<void> {
  if (sedangUnduh.value) return
  sedangUnduh.value = true
  try {
    const berkas = await rekapUangMakanService.unduh({ bulan: param.value.bulan, unit_satker: param.value.unit_satker, jenis_pegawai: param.value.jenis_pegawai }, il.value)
    simpanBerkas(berkas)
    toast.success(`Berkas ${berkas.nama} diunduh.`)
  } catch (err) {
    toast.error(isApiError(err) && err.message && err.status !== null && err.status < 500 ? err.message : describeApiError(err).message)
  } finally {
    sedangUnduh.value = false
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
    <div class="page-fill flex flex-col gap-5" data-testid="rekap-uang-makan-page">
      <h1 class="sr-only">Rekap Uang Makan</h1>

      <!-- CR-279: tampilan V5 (Figma Fase 5 G-02) — satu kartu kaca berisi keterangan, tab Pegawai / Instansi Lain, filter, tabel
           V5, catatan, dan paginasi; Ekspor di header kartu. Perhitungan, ekspor, dan API tidak berubah. -->
      <UiCard glass title="Rekap Uang Makan" flush fill class="flex min-h-0 flex-1 flex-col" data-testid="rekap-uang-makan-panel">
        <template #actions>
          <!-- CR-212: satu format → tombol langsung "Ekspor Excel" + tooltip ".xlsx — NIP | Tanggal Absen". -->
          <UiExportMenu :formats="[{ key: 'xlsx', isi: 'NIP | Tanggal Absen' }]" :loading="sedangUnduh" testid="rekap-uang-makan-ekspor" @select="unduh" />
        </template>

        <div class="shrink-0 space-y-4 border-t border-white/60 px-5 pb-4 pt-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Hari yang dibayar uang makan untuk {{ judulBulan }}, satu baris per pegawai dan hari.</p>
          <UiNotice v-if="failure" appearance="v5" tone="danger" data-testid="rekap-uang-makan-failure">{{ failure }}</UiNotice>
          <UiTabs v-if="bisaIl" v-model="tab" :items="tabItems" aria-label="Jenis rekap uang makan" data-testid="rekap-uang-makan-tab" />
          <FilterLaporanBar
            v-model:bulan="filter.bulan"
            v-model:id-unit="filter.idUnit"
            v-model:id-satker="filter.idSatker"
            v-model:jenis-pegawai="filter.jenisPegawai"
            :bisa-pilih-unit="!il && bisaIl"
            :unit-opsi="unitOpsi"
            :satker-opsi="satkerOpsi"
            :jenis-pegawai-opsi="il ? [] : jenisPegawaiOpsi"
            :tampil-cari="false"
          />
          <p v-if="il" class="text-[0.75rem] leading-4 text-v5-text-muted" data-testid="rekap-uang-makan-il-catatan">Instansi Lain: lingkup seluruh instansi, tanpa filter unit dan jenis pegawai.</p>
        </div>

        <!-- Pembungkus = containing block tabel (CR-079): di bawah lg `.table-fill` sticky tidak bergeser ke catatan/paginasi di
             bawahnya (tanpa celah di atas tabel, tanpa tumpang tindih); di lg ikut mengisi sisa tinggi kartu. -->
        <div class="flex min-h-0 flex-1 flex-col" data-testid="rekap-uang-makan-bingkai">
          <div class="table-fill scrollbar-slim overflow-auto border-t border-v5-border-subtle" data-testid="rekap-uang-makan-wadah">
            <table class="w-full min-w-max border-collapse text-left text-[0.875rem] leading-5" data-testid="rekap-uang-makan-tabel">
              <thead>
                <tr>
                  <th scope="col" :class="TH" class="col-sticky-kiri w-56 whitespace-nowrap py-3 pl-5 pr-4">NIP</th>
                  <th scope="col" :class="TH" class="whitespace-nowrap px-4 py-3">Tanggal Absen</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-v5-border-subtle">
                <tr v-if="memuat">
                  <td colspan="2" class="p-0"><UiTableSkeleton :rows="6" :cols="2" /></td>
                </tr>
                <tr v-else-if="daftar && daftar.items.length === 0">
                  <td colspan="2" class="p-5" data-testid="rekap-uang-makan-kosong"><UiStateMessage type="no-result" title="Tidak ada data untuk filter ini." compact /></td>
                </tr>
                <tr v-for="(b, i) in daftar?.items ?? []" v-else :key="`${b.nip}-${b.tgl_absen}-${i}`" class="group hover:bg-slate-50" :data-testid="`rekap-uang-makan-baris-${b.nip}`">
                  <td class="col-sticky-kiri whitespace-nowrap py-3 pl-5 pr-4 tabular-nums text-v5-text-secondary">{{ b.nip }}</td>
                  <td class="whitespace-nowrap px-4 py-3 text-v5-text">{{ formatTanggal(b.tgl_absen).hari }}, {{ formatTanggal(b.tgl_absen).tanggal }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 px-5 py-3">
          <p class="text-[0.75rem] leading-4 text-v5-text-muted">
            Pegawai yang dibuat setelah awal bulan dihitung dari hari presensinya (aturan slip). Rekap kehadiran mengikuti aturan lama, sehingga angka keduanya dapat berbeda.
          </p>
          <div class="flex items-center gap-2">
            <span class="text-[0.75rem] leading-4 text-v5-text-muted">Baris per halaman</span>
            <div class="w-24">
              <UiSelect :model-value="String(filter.perPage)" :options="perPageOpsi" aria-label="Jumlah baris" data-testid="rekap-uang-makan-per-page" @update:model-value="ubahPerPage" />
            </div>
          </div>
        </div>
        <div v-if="daftar && daftar.total > filter.perPage" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="filter.page" :per-page="filter.perPage" :total="daftar.total" />
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
