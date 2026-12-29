<script setup lang="ts">
/**
 * Data Presensi (F5-15, D-03; PRD Fase 5A §7.6.4, §7.8.1; role 1, 3, 4, 5) [K `list_ad.php`, `list.php`]: daftar pegawai
 * dalam lingkup (server; role 3 satker sendiri) dengan pencarian + filter unit/satker → detail presensi per pegawai
 * (`?nip=`, rentang tanggal, bawaan 100 baris terbaru) dengan kolom Sumber (badge Online/Manual/Impor) dan lokasi.
 * Akun khusus (`can_kelola_manual`/`can_create`/`aksi` dari server) mendapat "Tambah Presensi" + ⋮ Edit → Hapus
 * (`danger`, `ConfirmDialog`). Tanpa frame Figma → pola komponen Fase 3 (AGENTS §3.6).
 */
import { CalendarSearch, Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { useRoute, useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableSkeleton, UiTextField, tipeStateKegagalan, useToast } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'

import PresensiManualDialog from '../components/PresensiManualDialog.vue'
import { formatJam, formatTanggal, labelSumber, presensiService, type OpsiMaster } from '../services/presensi.service'
import type { BarisPresensiAdmin, DaftarPegawaiPresensi, DetailPresensiPegawai, PegawaiPresensi } from '../types'

const route = useRoute()
const router = useRouter()

const nipDipilih = computed(() => (typeof route.query.nip === 'string' && route.query.nip !== '' ? route.query.nip : null))
const crumbs = computed(() => [
  { label: 'Beranda', to: { name: 'home' } },
  { label: 'Presensi' },
  nipDipilih.value ? { label: 'Data Presensi', to: { name: 'presensi-data' } } : { label: 'Data Presensi' },
  ...(nipDipilih.value ? [{ label: detail.value?.pegawai.nama || nipDipilih.value }] : []),
])

const toast = useToast()
const failure = ref<string | null>(null)
// CR-273: jenis keadaan galat (offline/tanpa hak/galat) untuk UiStateMessage; pesannya tetap dari API.
const tipeFailure = ref<ReturnType<typeof tipeStateKegagalan>>('error')
const tipeGalatDetail = ref<ReturnType<typeof tipeStateKegagalan>>('error')
/** CR-273 R1: tombol muat ulang hanya untuk galat jaringan/server; 403/404 (di luar lingkup, tidak ditemukan) pasti gagal lagi. */
const ulangDaftar = ref(false)
const ulangDetail = ref(false)
const bisaUlang = (kind: string) => kind === 'network' || kind === 'other'
const tipeDari = (kind: string) => (kind === 'forbidden' ? ('no-permission' as const) : kind === 'not-found' ? ('no-result' as const) : tipeStateKegagalan(kind))

// --- Daftar pegawai -----------------------------------------------------------------------------------------------
const search = ref('')
const unit = ref('')
const satker = ref('')
const page = ref(1)
const perPage = 20
const daftar = ref<DaftarPegawaiPresensi | null>(null)
/** CR-267 R1 (F-4): frame pertama sudah skeleton untuk mode yang akan dimuat saat mount (daftar, atau detail bila ?nip). */
const memuatDaftar = ref(nipDipilih.value === null)
const opsiUnit = ref<OpsiMaster[]>([])
const opsiSatker = ref<OpsiMaster[]>([])

async function muatDaftar(): Promise<void> {
  const saya = pemuat.mulai()
  memuatDaftar.value = true
  failure.value = null
  try {
    const hasil = await presensiService.daftarPegawai({ search: pemuat.cariBerlaku.value, id_unit: unit.value, id_satker: satker.value, page: page.value, per_page: perPage })
    if (!pemuat.terkini(saya)) return
    daftar.value = hasil
  } catch (err) {
    if (!pemuat.terkini(saya)) return
    daftar.value = null
    const gagal = describeApiError(err)
    failure.value = gagal.message
    tipeFailure.value = tipeDari(gagal.kind)
    ulangDaftar.value = bisaUlang(gagal.kind)
  } finally {
    if (pemuat.terkini(saya)) memuatDaftar.value = false
  }
}

/**
 * CR-317 (audit #6): satu muat per perubahan filter. Ganti Unit dulu = satker dikosongkan + page = 1 + muat (hingga 3 request)
 * dan tanpa penanda respons basi; kini satker direset sinkron di tick yang sama dan `useMuatDaftar` memuat sekali.
 */
watch(
  unit,
  () => {
    satker.value = ''
    opsiSatker.value = []
  },
  { flush: 'sync' },
)
watch(unit, async (u) => {
  if (!u) return
  try {
    const opsi = await presensiService.opsiSatker(u)
    if (unit.value === u) opsiSatker.value = opsi
  } catch {
    if (unit.value === u) opsiSatker.value = []
  }
})
const pemuat = useMuatDaftar({ page, filter: [unit, satker], cari: search, muat: muatDaftar, aktif: () => nipDipilih.value === null })

function aksiPegawai(): RowAction[] {
  return [{ key: 'lihat', label: 'Lihat presensi', icon: CalendarSearch }]
}

function bukaDetail(p: PegawaiPresensi): void {
  void router.push({ query: { ...route.query, nip: p.nip } })
}

// --- Detail presensi pegawai ----------------------------------------------------------------------------------------
const tglMulai = ref('')
const tglAkhir = ref('')
const pageDetail = ref(1)
const detail = ref<DetailPresensiPegawai | null>(null)
const memuatDetail = ref(nipDipilih.value !== null)
const galatDetail = ref<string | null>(null)

/** CR-396 (P-X): nama pegawai tetap tampil saat rentang tanggal salah atau rincian gagal dimuat. */
const namaPegawai = ref('')

const rentangTerbalik = computed(() => tglMulai.value !== '' && tglAkhir.value !== '' && tglAkhir.value < tglMulai.value)

let tokenDetail = 0
async function muatDetail(): Promise<void> {
  const nip = nipDipilih.value
  if (!nip) return
  const saya = ++tokenDetail
  if (rentangTerbalik.value) {
    // CR-355 (T-10): rentang terbalik tidak dikirim; pesannya tampil di kotak tanggal, bukan "Belum ada data presensi".
    detail.value = null
    galatDetail.value = null
    memuatDetail.value = false
    return
  }
  memuatDetail.value = true
  galatDetail.value = null
  try {
    const hasil = await presensiService.detailPegawai(nip, { tgl_mulai: tglMulai.value, tgl_akhir: tglAkhir.value, page: pageDetail.value })
    if (saya !== tokenDetail) return
    detail.value = hasil
    namaPegawai.value = hasil.pegawai.nama
  } catch (err) {
    if (saya !== tokenDetail) return
    detail.value = null
    const jenis = describeApiError(err).kind
    tipeGalatDetail.value = tipeDari(jenis)
    ulangDetail.value = bisaUlang(jenis)
    galatDetail.value = isApiError(err) && (err.status === 403 || err.status === 404 || err.status === 422) && err.message ? err.message : describeApiError(err).message
  } finally {
    if (saya === tokenDetail) memuatDetail.value = false
  }
}

// CR-212 R3: kotak tanggal ber-:key nip → dipasang ulang saat pegawai berganti (teks/galat tanggal lama tidak tertinggal).
// CR-317: reset pegawai/tanggal → halaman detail kembali 1 secara sinkron; satu pemantau gabungan memuat detail sekali.
watch(
  nipDipilih,
  () => {
    tglMulai.value = ''
    tglAkhir.value = ''
    pageDetail.value = 1
    detail.value = null
    namaPegawai.value = ''
    tokenDetail++
  },
  { flush: 'sync' },
)
watch(
  [tglMulai, tglAkhir],
  () => {
    if (pageDetail.value !== 1) pageDetail.value = 1
  },
  { flush: 'sync' },
)
watch([nipDipilih, tglMulai, tglAkhir, pageDetail], () => {
  if (nipDipilih.value) void muatDetail()
  else if (!daftar.value) void muatDaftar()
})

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [detail, daftar, memuatDetail, memuatDaftar])

// --- Presensi manual (akun khusus) ----------------------------------------------------------------------------------
const dialogOpen = ref(false)
const barisEdit = ref<BarisPresensiAdmin | null>(null)
const konfirmasi = ref<{ open: boolean; baris: BarisPresensiAdmin | null; loading: boolean }>({ open: false, baris: null, loading: false })
const bolehTambah = computed(() => (nipDipilih.value ? detail.value?.can_create === true : daftar.value?.can_kelola_manual === true))
const adaAksiBaris = computed(() => (detail.value?.items ?? []).some((b) => b.aksi.ubah || b.aksi.hapus))

function aksiBaris(b: BarisPresensiAdmin): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: !b.aksi.ubah },
    { key: 'hapus', label: 'Hapus', icon: Trash2, danger: true, hidden: !b.aksi.hapus },
  ]
}

function onAksi(b: BarisPresensiAdmin, key: string): void {
  if (key === 'edit') {
    barisEdit.value = b
    dialogOpen.value = true
  } else if (key === 'hapus') {
    konfirmasi.value = { open: true, baris: b, loading: false }
  }
}

function tambah(): void {
  barisEdit.value = null
  dialogOpen.value = true
}

function onTersimpan(pesan: string): void {
  toast.success(pesan)
  if (nipDipilih.value) void muatDetail()
}

async function hapus(): Promise<void> {
  const b = konfirmasi.value.baris
  if (!b) return
  konfirmasi.value.loading = true
  try {
    await presensiService.hapusManual(b.nip, b.tgl)
    toast.success(`Presensi NIP ${b.nip} tanggal ${formatTanggal(b.tgl).tanggal} dihapus.`)
  } catch (err) {
    toast.error(isApiError(err) && err.message && err.status !== null && err.status < 500 ? err.message : describeApiError(err).message)
  } finally {
    konfirmasi.value = { open: false, baris: null, loading: false }
    void muatDetail()
  }
}

onMounted(async () => {
  if (nipDipilih.value) void muatDetail()
  else void muatDaftar()
  try {
    opsiUnit.value = await presensiService.opsiUnit()
  } catch {
    opsiUnit.value = []
  }
})

// CR-273: sel tabel V5 (sama dengan tabel V5 lain).
const TH = 'whitespace-nowrap border-y border-v5-border-subtle bg-slate-50 px-5 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'border-b border-v5-border-subtle px-5 py-4 text-[0.875rem] leading-5 text-v5-text'
const adaSaring = computed(() => search.value.trim() !== '' || unit.value !== '' || satker.value !== '')
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-273: tampilan V5 (Figma Fase 5 A-02) — satu kartu kaca "Data Presensi" (aksi di header), filter berlabel, tabel V5,
         keadaan kosong/gagal lewat UiStateMessage. Alur, hak aksi, dan API tidak berubah. -->
    <div class="page-fill flex flex-col gap-4" data-testid="data-presensi-page">
      <h1 class="sr-only">Data Presensi</h1>

      <UiCard glass title="Data Presensi" flush fill class="flex min-h-0 flex-1 flex-col">
        <template #actions>
          <UiButton v-if="nipDipilih" variant="secondary" appearance="v5" data-testid="data-presensi-kembali" @click="router.push({ name: 'presensi-data' })">Daftar Pegawai</UiButton>
          <UiButton v-if="bolehTambah" data-testid="data-presensi-tambah" @click="tambah">
            <Plus class="h-4 w-4" aria-hidden="true" /> Tambah Presensi
          </UiButton>
        </template>

        <p class="shrink-0 border-t border-white/60 px-5 pt-4 text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="data-presensi-keterangan">
          {{ nipDipilih ? `Presensi ${namaPegawai} (NIP ${nipDipilih})` : 'Lihat data presensi pegawai dalam lingkup Anda.' }}
        </p>

        <!-- Daftar pegawai -->
        <template v-if="!nipDipilih">
          <div class="flex shrink-0 flex-wrap items-end gap-3 px-5 py-4">
            <UiSelect v-model="unit" :options="opsiUnit" clearable searchable label="Unit" placeholder="Semua Unit" class="w-full sm:w-56" data-testid="data-presensi-unit" />
            <UiSelect v-model="satker" :options="opsiSatker" clearable searchable :disabled="!unit" label="Satker" placeholder="Semua Satker" class="w-full sm:w-56" data-testid="data-presensi-satker" />
            <UiSearchInput v-model="search" placeholder="Cari NIP / nama" label="Cari NIP atau nama pegawai" class="min-w-[12.5rem] flex-1" data-testid="data-presensi-search" />
          </div>

          <div v-if="failure" class="border-t border-v5-border-subtle p-5" data-testid="data-presensi-failure" :data-state="tipeFailure">
            <UiStateMessage :type="tipeFailure" :title="failure" compact>
              <template v-if="ulangDaftar" #actions>
                <UiButton variant="primary" data-testid="data-presensi-muat-ulang" @click="muatDaftar">{{ tipeFailure === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
              </template>
            </UiStateMessage>
          </div>
          <!-- CR-082 (T5A-04): baris lama tetap terpasang selama muat ulang (fokus ⋮ tidak ikut lepas). -->
          <div v-else-if="memuatDaftar && (!daftar || daftar.items.length === 0)" class="table-fill border-t border-v5-border-subtle" data-testid="data-presensi-memuat">
            <UiTableSkeleton :rows="6" :cols="5" />
          </div>
          <div v-else-if="daftar && daftar.items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="data-presensi-kosong">
            <UiStateMessage :type="adaSaring ? 'no-result' : 'no-data'" title="Tidak ada pegawai yang cocok." compact />
          </div>
          <div v-else ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" @scroll.passive="updateActionsShadow">
            <!-- CR-395 (U-40): di bawah lg kolom Aksi menutupi kolom lain dengan latar putih, jadi seluruh tabel berlatar sama. -->
            <table class="w-full min-w-[44rem] border-collapse text-left max-lg:bg-white" data-testid="data-presensi-pegawai">
              <thead>
                <tr>
                  <th scope="col" :class="TH">NIP</th>
                  <th scope="col" :class="[TH, 'min-w-[12rem]']">Nama Pegawai</th>
                  <th scope="col" :class="[TH, 'min-w-[12rem]']">Unit</th>
                  <th scope="col" :class="[TH, 'min-w-[12rem]']">Satker</th>
                  <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in daftar?.items ?? []" :key="p.nip" class="group hover:bg-slate-50/70" :data-testid="`data-presensi-pegawai-${p.nip}`">
                  <td :class="[TD, 'whitespace-nowrap tabular-nums text-v5-text-secondary']">{{ p.nip }}</td>
                  <td :class="[TD, 'font-medium']">{{ p.nama }}</td>
                  <td :class="[TD, 'text-v5-text-secondary']">{{ p.unit ?? '-' }}</td>
                  <td :class="[TD, 'text-v5-text-secondary']">{{ p.satker ?? '-' }}</td>
                  <td :class="[TD, 'sticky right-0 z-10 bg-white text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
                    <RowActionsMenu :actions="aksiPegawai()" :label="`Aksi untuk ${p.nama}`" :testid="`presensi-pegawai-actions-${p.nip}`" @select="bukaDetail(p)" />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="daftar && daftar.total > perPage" class="shrink-0 border-t border-v5-border-subtle p-4">
            <UiPagination v-model:page="page" :per-page="perPage" :total="daftar.total" />
          </div>
        </template>

        <!-- Detail presensi pegawai -->
        <template v-else>
          <div class="baris-filter flex shrink-0 flex-wrap gap-3 px-5 py-4">
            <UiTextField :key="`mulai-${nipDipilih}`" v-model="tglMulai" type="date" label="Dari tanggal" class="w-full sm:w-44" data-testid="data-presensi-tgl-mulai" />
            <UiTextField :key="`akhir-${nipDipilih}`" v-model="tglAkhir" type="date" label="Sampai tanggal" class="w-full sm:w-44" :state="rentangTerbalik ? 'error' : 'default'" :help-text="rentangTerbalik ? 'Tanggal akhir tidak boleh sebelum tanggal awal.' : undefined" data-testid="data-presensi-tgl-akhir" />
            <p class="py-2.5 text-[0.75rem] leading-4 text-v5-text-muted">Tanpa rentang: 100 data terbaru.</p>
          </div>

          <div v-if="rentangTerbalik" class="border-t border-v5-border-subtle p-5" data-testid="data-presensi-rentang-terbalik">
            <UiStateMessage type="no-result" title="Perbaiki rentang tanggal untuk melihat data presensi." compact />
          </div>
          <div v-else-if="galatDetail" class="border-t border-v5-border-subtle p-5" data-testid="data-presensi-galat-detail" :data-state="tipeGalatDetail">
            <UiStateMessage :type="tipeGalatDetail" :title="galatDetail" compact>
              <template v-if="ulangDetail" #actions>
                <UiButton variant="primary" data-testid="data-presensi-detail-muat-ulang" @click="muatDetail">{{ tipeGalatDetail === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
              </template>
            </UiStateMessage>
          </div>
          <div v-else-if="memuatDetail && (!detail || detail.items.length === 0)" class="table-fill border-t border-v5-border-subtle" data-testid="data-presensi-detail-memuat">
            <UiTableSkeleton :rows="6" :cols="adaAksiBaris ? 8 : 7" />
          </div>
          <div v-else-if="detail && detail.items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="data-presensi-detail-kosong">
            <UiStateMessage type="no-data" title="Belum ada data presensi." compact />
          </div>
          <div v-else ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" @scroll.passive="updateActionsShadow">
            <table class="w-full min-w-[56rem] border-collapse text-left max-lg:bg-white" data-testid="data-presensi-detail">
              <thead>
                <tr>
                  <th scope="col" :class="TH">Hari</th>
                  <th scope="col" :class="TH">Tanggal</th>
                  <th scope="col" :class="TH">Jam Masuk</th>
                  <th scope="col" :class="TH">Jam Pulang</th>
                  <th scope="col" :class="TH">Sumber</th>
                  <th scope="col" :class="[TH, 'min-w-[10rem]']">Lokasi Masuk</th>
                  <th scope="col" :class="[TH, 'min-w-[10rem]']">Lokasi Pulang</th>
                  <th v-if="adaAksiBaris" scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="b in detail?.items ?? []" :key="b.tgl" class="group hover:bg-slate-50/70" :data-testid="`data-presensi-baris-${b.tgl}`">
                  <td :class="TD">{{ formatTanggal(b.tgl).hari }}</td>
                  <td :class="[TD, 'whitespace-nowrap']">{{ formatTanggal(b.tgl).tanggal }}</td>
                  <td :class="[TD, 'tabular-nums']">{{ formatJam(b.jam_masuk) }}</td>
                  <td :class="[TD, 'tabular-nums']">{{ formatJam(b.jam_pulang) }}</td>
                  <td :class="TD" :data-testid="`data-presensi-sumber-${b.tgl}`">
                    <UiBadge :tone="b.sumber === 2 ? 'warning' : b.sumber === 1 ? 'info' : 'neutral'" size="sm" dot>{{ labelSumber(b.sumber) }}</UiBadge>
                  </td>
                  <td :class="[TD, 'text-v5-text-secondary']">{{ b.lokasi_masuk ?? '-' }}</td>
                  <td :class="[TD, 'text-v5-text-secondary']">{{ b.lokasi_pulang ?? '-' }}</td>
                  <td v-if="adaAksiBaris" :class="[TD, 'sticky right-0 z-10 bg-white text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
                    <RowActionsMenu
                      :actions="aksiBaris(b)"
                      :label="`Aksi untuk presensi ${formatTanggal(b.tgl).tanggal}`"
                      :testid="`presensi-actions-${b.nip}-${b.tgl}`"
                      @select="onAksi(b, $event)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="detail && detail.total > detail.per_page" class="shrink-0 border-t border-v5-border-subtle p-4">
            <UiPagination v-model:page="pageDetail" :per-page="detail.per_page" :total="detail.total" />
          </div>
        </template>
      </UiCard>

      <PresensiManualDialog
        v-model:open="dialogOpen"
        :baris="barisEdit"
        :nip-awal="nipDipilih ?? ''"
        :nama-pegawai="nipDipilih && !barisEdit ? detail?.pegawai.nama : undefined"
        @saved="onTersimpan"
      />
      <ConfirmDialog
        :open="konfirmasi.open"
        title="Hapus Presensi"
        :description="`Hapus presensi NIP ${konfirmasi.baris?.nip ?? ''} tanggal ${konfirmasi.baris ? formatTanggal(konfirmasi.baris.tgl).tanggal : ''}? Data dihapus permanen dan tercatat di audit.`"
        confirm-label="Ya, hapus"
        danger
        :loading="konfirmasi.loading"
        @update:open="(v) => !konfirmasi.loading && (konfirmasi.open = v)"
        @confirm="hapus"
      />
    </div>
  </RedesignShell>
</template>
