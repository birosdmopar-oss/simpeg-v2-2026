<script setup lang="ts">
/**
 * Tab Monitoring Kelola Slip Gaji (`GET slip-gaji`, PRD 5A §6.2, §7.3.4) [K `admin_list.php`]: filter periode (wajib;
 * bawaan = periode terbaru yang tersedia, seperti legacy `admin`), satker (role 1 saja — role 3 dipaksa satker akun oleh
 * server), status pembukaan, pencarian NIP/nama; ringkasan jumlah/dibuka/belum; tabel NIP · Nama · Unit/Satker · Periode
 * · Status · Waktu dibuka · IP · Aksi ⋮ (AGENTS §1: Edit → Lihat detail → Cetak PDF → Buka ulang). Aksi yang tampil
 * mengikuti `aksi {}` dari server; "Buka ulang" lewat `ConfirmDialog`.
 */
import { CircleCheck, Eye, FileText, Pencil, Printer, RotateCcw, TriangleAlert } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiStatTile, UiTableSkeleton, useToast } from '@/shared/ui'
import type { SelectOption } from '@/shared/ui'

import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'

import { labelPeriode, slipGajiAdminService, type OpsiSatker } from '../services/slipGajiAdmin.service'
import type { DaftarMonitoring, SlipAdmin, SlipMonitoring } from '../types'
import SlipGajiDetailDialog from './SlipGajiDetailDialog.vue'
import SlipGajiKoreksiDialog from './SlipGajiKoreksiDialog.vue'

const props = defineProps<{ bolehFilterSatker: boolean; awal?: string }>()

/** Bulan berjalan menurut kalender lokal (`YYYY-MM`), hanya sebagai periode pertama sebelum daftar periode diketahui. */
function bulanIni(): string {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}

const periode = ref(props.awal ?? bulanIni())
const satker = ref('')
const status = ref<'semua' | 'dibuka' | 'belum'>('semua')
const search = ref('')
const page = ref(1)
const perPage = 20

const hasil = ref<DaftarMonitoring | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const failure = ref<string | null>(null)
const toast = useToast()
const opsiSatker = ref<OpsiSatker[]>([])
let pertama = props.awal === undefined

const opsiPeriode = computed<SelectOption[]>(() => {
  const ada = hasil.value?.periode_tersedia ?? []
  const semua = ada.includes(periode.value) ? ada : [periode.value, ...ada]
  return semua.map((p) => ({ value: p, label: labelPeriode(p) }))
})
const opsiStatus: SelectOption[] = [
  { value: 'semua', label: 'Semua Status' },
  { value: 'dibuka', label: 'Sudah Dibuka' },
  { value: 'belum', label: 'Belum Dibuka' },
]

/**
 * CR-205: "1 Desember 2026, 08:15:30 WIB" dipecah menjadi bagian tanggal dan jam (teks tetap sama, termasuk koma dan
 * spasi). Masing-masing tidak terputus, tetapi boleh turun baris di antaranya sehingga kolom bisa menyempit.
 */
function pecahWaktu(teks: string): string[] {
  const i = teks.lastIndexOf(', ')
  return i < 0 ? [teks] : [teks.slice(0, i + 1), teks.slice(i + 2)]
}

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [hasil, memuat])

async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  failure.value = null
  try {
    const data = await slipGajiAdminService.daftar({ periode: periode.value, unit_satker: satker.value, status_view: status.value, search: pemuat.cariBerlaku.value, page: page.value, per_page: perPage })
    if (!pemuat.terkini(saya)) return
    // Periode bawaan = periode terbaru yang tersedia [K `Sl_gaji.php:219-221`]; hanya sekali saat halaman dibuka.
    const terbaru = data.periode_tersedia[0]
    if (pertama && terbaru && !data.periode_tersedia.includes(periode.value)) {
      pertama = false
      periode.value = terbaru
      return
    }
    pertama = false
    hasil.value = data
  } catch (err) {
    if (!pemuat.terkini(saya)) return
    hasil.value = null
    failure.value = describeApiError(err).message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

// CR-317 (audit #7): satu request per perubahan filter + penanda respons basi.
const pemuat = useMuatDaftar({ page, filter: [periode, satker, status], cari: search, muat })

// --- Aksi baris -----------------------------------------------------------------------------------------------------
const detailOpen = ref(false)
const koreksiOpen = ref(false)
const slip = ref<SlipAdmin | null>(null)
const memuatDetail = ref(false)
const galatDetail = ref('')
const mencetak = ref(false)
const konfirmasi = ref<{ open: boolean; row: SlipMonitoring | null; loading: boolean }>({ open: false, row: null, loading: false })

function aksiBaris(row: SlipMonitoring): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: !row.aksi.koreksi },
    { key: 'lihat', label: 'Lihat detail', icon: Eye, hidden: !row.aksi.lihat },
    { key: 'cetak', label: 'Cetak PDF', icon: Printer, hidden: !row.aksi.cetak, disabled: mencetak.value },
    { key: 'buka-ulang', label: 'Buka ulang', icon: RotateCcw, hidden: !row.aksi.buka_ulang },
  ]
}

/** CR-363: rincian slip yang diminta terakhir; balasan slip sebelumnya diabaikan (hasil `null` tanpa galat). */
let tokenDetail = 0

async function ambilDetail(row: SlipMonitoring): Promise<SlipAdmin | null> {
  const saya = ++tokenDetail
  memuatDetail.value = true
  galatDetail.value = ''
  slip.value = null
  try {
    const hasilDetail = await slipGajiAdminService.detail(row.id)
    if (saya !== tokenDetail) return null
    slip.value = hasilDetail
    return hasilDetail
  } catch (err) {
    if (saya !== tokenDetail) return null
    galatDetail.value = describeApiError(err).message
    return null
  } finally {
    if (saya === tokenDetail) memuatDetail.value = false
  }
}

async function cetak(id: number, nip: string, kunci: string): Promise<void> {
  mencetak.value = true
  try {
    simpanBerkas(await slipGajiAdminService.pdf(id, nip, kunci))
  } catch (err) {
    toast.error(describeApiError(err).message)
  } finally {
    mencetak.value = false
  }
}

async function onAksi(row: SlipMonitoring, key: string): Promise<void> {
  if (key === 'lihat') {
    detailOpen.value = true
    await ambilDetail(row)
  } else if (key === 'edit') {
    const d = await ambilDetail(row)
    if (d) koreksiOpen.value = true
    else if (galatDetail.value) toast.error(galatDetail.value)
  } else if (key === 'cetak') {
    await cetak(row.id, row.nip, row.periode)
  } else if (key === 'buka-ulang') {
    konfirmasi.value = { open: true, row, loading: false }
  }
}

function onKoreksiTersimpan(baru: SlipAdmin): void {
  toast.success(`Data slip gaji ${baru.pegawai.nama ?? baru.nip} periode ${baru.label} diperbarui.`)
  void muat()
}

async function bukaUlang(): Promise<void> {
  const row = konfirmasi.value.row
  if (!row) return
  konfirmasi.value.loading = true
  try {
    await slipGajiAdminService.bukaUlang(row.id)
    toast.success(`Akses slip gaji ${row.nama ?? row.nip} dibuka kembali. Pegawai dapat membuka slipnya 1x lagi.`)
  } catch (err) {
    toast.error(isApiError(err) && err.status === 422 && err.message ? err.message : describeApiError(err).message)
  } finally {
    konfirmasi.value = { open: false, row: null, loading: false }
    void muat()
  }
}

onMounted(async () => {
  void muat()
  if (props.bolehFilterSatker) {
    try {
      opsiSatker.value = await slipGajiAdminService.opsiSatker()
    } catch {
      opsiSatker.value = []
    }
  }
})

defineExpose({ muat, periode })

// CR-275: sel tabel V5; padding datar 12 px (CR-205) dipertahankan agar delapan kolom muat tanpa gulir di 1440.
const TH = 'whitespace-nowrap border-y border-v5-border-subtle bg-slate-50 px-3 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted first:pl-5 last:pr-5'
const TD = 'border-b border-v5-border-subtle px-3 py-4 text-[0.875rem] leading-5 text-v5-text first:pl-5 last:pr-5'
</script>

<template>
  <!-- CR-275: isi tab Monitoring di dalam kartu kaca halaman — stat tile berikon, filter berlabel, tabel V5 selebar kartu. -->
  <div class="flex min-h-0 flex-1 flex-col">
    <div v-if="failure" class="shrink-0 px-5 pt-4"><UiNotice appearance="v5" tone="danger" data-testid="slipgaji-failure">{{ failure }}</UiNotice></div>

    <div class="grid shrink-0 gap-3 px-5 pt-4 sm:grid-cols-3" data-testid="slipgaji-ringkasan">
      <UiStatTile label="Total Data" :value="hasil?.ringkasan.jumlah ?? 0" :icon="FileText" tone="neutral" appearance="v5" />
      <UiStatTile label="Sudah Dibuka" :value="hasil?.ringkasan.dibuka ?? 0" :icon="CircleCheck" tone="success" appearance="v5" />
      <UiStatTile label="Belum Dibuka" :value="hasil?.ringkasan.belum_dibuka ?? 0" :icon="TriangleAlert" tone="warning" appearance="v5" />
    </div>

    <div class="flex shrink-0 flex-wrap items-end gap-3 px-5 py-4">
      <UiSelect v-model="periode" :options="opsiPeriode" label="Periode" class="w-full sm:w-48" data-testid="slipgaji-periode" />
      <UiSelect
        v-if="bolehFilterSatker"
        v-model="satker"
        :options="opsiSatker"
        clearable
        searchable
        label="Unit / Satker"
        placeholder="Semua Unit / Satker"
        class="w-full sm:w-64"
        data-testid="slipgaji-satker"
      />
      <UiSelect v-model="status" :options="opsiStatus" label="Status" class="w-full sm:w-44" data-testid="slipgaji-status" />
      <UiSearchInput v-model="search" placeholder="Cari NIP / nama" label="Cari NIP atau nama pegawai" class="min-w-[12.5rem] flex-1" data-testid="slipgaji-search" />
    </div>

    <!-- CR-082 (T5A-04): baris lama tetap terpasang selama muat ulang, supaya ⋮ yang memegang fokus tidak ikut lepas. -->
    <div v-if="memuat && (!hasil || hasil.items.length === 0)" class="table-fill border-t border-v5-border-subtle" data-testid="slipgaji-memuat">
      <UiTableSkeleton :rows="6" :cols="8" />
    </div>
    <div v-else-if="hasil && hasil.items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="slipgaji-kosong">
      <UiStateMessage
        v-if="hasil.ringkasan.jumlah === 0 && !search && status === 'semua'"
        type="no-data"
        :title="`Data slip gaji periode ${labelPeriode(periode)} belum tersedia.`"
        description="Impor data dari Biro Perencanaan Keuangan lewat tab Impor, atau pilih periode lain."
        compact
      />
      <UiStateMessage v-else type="no-result" title="Tidak ada data slip gaji yang cocok." compact />
    </div>
    <div
      v-else
      ref="tableScroller"
      class="table-fill scrollbar-slim overflow-x-auto"
      data-testid="slipgaji-table-scroll"
      @scroll.passive="updateActionsShadow"
    >
      <table class="w-full min-w-[60rem] border-collapse text-left">
        <!-- CR-205: padding sel 12 px (bukan 16) agar delapan kolom muat tanpa gulir di 1440. -->
        <thead>
          <tr>
            <th scope="col" :class="TH">NIP</th>
            <th scope="col" :class="[TH, 'min-w-[9rem]']">Nama Pegawai</th>
            <th scope="col" :class="[TH, 'min-w-[12rem]']">Unit / Satker</th>
            <th scope="col" :class="TH">Periode</th>
            <th scope="col" :class="TH">Status</th>
            <th scope="col" :class="TH">Waktu Dibuka</th>
            <th scope="col" :class="TH">IP Address</th>
            <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in hasil?.items ?? []" :key="row.id" class="group hover:bg-slate-50/70" :data-testid="`slipgaji-row-${row.id}`">
            <td :class="[TD, 'whitespace-nowrap tabular-nums text-v5-text-secondary']">{{ row.nip }}</td>
            <td :class="[TD, 'font-medium']">{{ row.nama ?? '-' }}</td>
            <td :class="[TD, 'text-v5-text-secondary']">{{ row.unit_satker || '-' }}</td>
            <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ labelPeriode(row.periode) }}</td>
            <td :class="TD" :data-testid="`slipgaji-status-${row.id}`">
              <UiBadge :tone="row.dibuka ? 'success' : 'warning'" size="sm" dot class="whitespace-nowrap">{{ row.dibuka ? 'Sudah Dibuka' : 'Belum Dibuka' }}</UiBadge>
            </td>
            <!-- CR-205: tanggal dan jam boleh turun baris (tiap bagian utuh) agar kolom ini tidak terdorong ke bawah kolom Aksi. -->
            <td :class="[TD, 'text-v5-text-secondary']" :data-testid="`slipgaji-waktu-${row.id}`">
              <template v-if="row.viewed_at_wib">
                <template v-for="(bagian, i) in pecahWaktu(row.viewed_at_wib)" :key="i">{{ i > 0 ? ' ' : '' }}<span class="whitespace-nowrap">{{ bagian }}</span></template>
              </template>
              <template v-else>-</template>
            </td>
            <td :class="[TD, 'whitespace-nowrap tabular-nums text-v5-text-secondary']">{{ row.viewed_ip ?? '-' }}</td>
            <td :class="[TD, 'sticky right-0 z-10 bg-white text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
              <RowActionsMenu
                :actions="aksiBaris(row)"
                :label="`Aksi untuk ${row.nama ?? row.nip}`"
                :testid="`slipgaji-actions-${row.id}`"
                @select="onAksi(row, $event)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="hasil && hasil.total > perPage" class="shrink-0 border-t border-v5-border-subtle p-4">
      <UiPagination v-model:page="page" :per-page="perPage" :total="hasil.total" />
    </div>

    <SlipGajiDetailDialog
      v-model:open="detailOpen"
      :slip="slip"
      :memuat="memuatDetail"
      :error="galatDetail"
      :mencetak="mencetak"
      @cetak="slip && cetak(slip.id, slip.nip, slip.periode)"
    />
    <SlipGajiKoreksiDialog v-model:open="koreksiOpen" :slip="slip" @saved="onKoreksiTersimpan" />
    <ConfirmDialog
      :open="konfirmasi.open"
      title="Buka Kembali Akses Lihat"
      :description="`Buka kembali akses lihat slip gaji ${konfirmasi.row?.nama ?? konfirmasi.row?.nip ?? ''} periode ${labelPeriode(konfirmasi.row?.periode ?? null)}? Pegawai akan bisa mengakses slip gajinya 1x lagi lewat aplikasi.`"
      confirm-label="Ya, Buka Akses"
      :loading="konfirmasi.loading"
      @update:open="(v) => !konfirmasi.loading && (konfirmasi.open = v)"
      @confirm="bukaUlang"
    />
  </div>
</template>
