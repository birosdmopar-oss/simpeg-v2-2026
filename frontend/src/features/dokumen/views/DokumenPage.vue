<script setup lang="ts">
/**
 * Generator dokumen F-09 (MAKE-037, PRD Fase 7 §7.2.10): satu halaman untuk DUK, Nominatif, Proyeksi Pensiun, dan
 * Baperjakat (`/dokumen/:jenis`). Pemilih lingkup (dari `statistik/lingkup`, sama dengan laporan), filter tahun/sampai
 * untuk Pensiun, tabel berhalaman kolom inti (kolom lengkap ada di XLSX), unduh PDF/XLSX. Baperjakat: centang baris
 * (lintas halaman) + judul/subjudul/teks → POST. Fallback PDF F7-15 (ADR-034): PDF hanya per unit/satker dan maksimal
 * 1.700 baris — tombol PDF dinonaktifkan dengan penjelasan saat lingkup kementerian, dan pesan 422 server tampil apa
 * adanya. Aksi per baris (⋮): "Lihat DRH". Akses role 1, 3, 4, 5, 8; data dari API, tidak ada data contoh.
 *
 * CR-227 (putusan Horii 08-12, kontrak CR-226): + Daftar KP, Daftar KGB, Tanda Jasa, Alamat Struktural, Ulang Tahun —
 * XLSX saja (K-1), semua kolom respons ditampilkan, filter per jenis berlabel legacy (`views/hr/document/*.php`): Periode
 * (KP, `periode_kp`), Jenis Pegawai (KGB), Eselon (Alamat), Bulan (Ulang Tahun, bawaan bulan berjalan). Unduhan XLSX
 * mengikuti filter + pencarian + lingkup aktif.
 *
 * CR-347 (V5 Fase 7 P6b; Figma belum ada → pola CR-346 Laporan): kepala halaman jadi kartu kaca (judul + ringkasan + Ekspor),
 * kartu Baperjakat & tabel kaca, header tabel abu muda; galat daftar & data kosong = `UiStateMessage` (galat + "Muat Ulang").
 * Alur, filter, kolom, dan API tetap.
 *
 * CR-395 (U-23): kepala halaman dan tabel kini satu kartu (isian Baperjakat ikut di dalamnya), baris tabel dirapatkan di laptop.
 */
import { FileText, RefreshCw } from 'lucide-vue-next'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { fokusGalat } from '@/shared/composables/useGalatForm'
import { UiButton, UiCard, UiCheckbox, UiExportMenu, UiIconButton, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTextarea, UiTextField, UiTableSkeleton } from '@/shared/ui'
import type { ExportFormat, SelectOption } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { pegawaiService } from '@/features/kepegawaian/services/pegawai.service'
import { laporanService } from '@/features/laporan/laporan.service'
import type { LingkupPilihan, LingkupTersedia } from '@/features/laporan/types'

import { dokumenService, isDokumenJenis, pesanGalatUnduhan } from '../dokumen.service'
import { panjangKarakter } from '@/shared/ui/batasKarakter'
import {
  BAPERJAKAT_JUDUL_MAKS,
  BAPERJAKAT_NIP_MAKS,
  BAPERJAKAT_TEKS_MAKS,
  DOKUMEN_HANYA_XLSX,
  DOKUMEN_LABEL,
  KOLOM_INTI,
  OPSI_BULAN,
  OPSI_ESELON_ALAMAT,
  OPSI_JENIS_PEGAWAI_KGB,
  OPSI_PERIODE_KP,
  PDF_MAKS_BARIS,
  type DokumenData,
  type DokumenFormat,
  type DokumenItem,
  type DokumenJenis,
  type DokumenQuery,
} from '../types'

const PER_PAGE = 20
const nf = new Intl.NumberFormat('id-ID')
/** CR-288: kelas <th> header tabel — garis atas/bawah = bayangan inset (border collapse <tr> tidak ikut sticky). */
const TH_GARIS = 'px-5 py-3 shadow-[inset_0_1px_0_rgb(226_232_240),inset_0_-1px_0_rgb(226_232_240)]'

/** CR-395 (U-31): lebar minimum kolom supaya semua kolom muat di laptop; No. SK dan email panjang boleh turun baris. */
const KELAS_KOLOM: Record<string, string> = {
  nama: 'min-w-[8.5rem] max-lg:min-w-[11rem]',
  tmtsk_kgb: 'min-w-[4rem] min-[1600px]:min-w-[5.75rem]',
  no_sk_last_kgb: 'min-w-[6.5rem] min-[1600px]:min-w-[7.75rem] [overflow-wrap:anywhere]',
  email: 'min-w-[9rem] [overflow-wrap:anywhere]',
}

const route = useRoute()
const data = ref<DokumenData | null>(null)
/** CR-396 (P-X): judul terakhir dari server untuk jenis ini; tetap dipakai saat filter ditolak supaya judul tidak berganti. */
const judulServer = ref('')
const lingkupTersedia = ref<LingkupTersedia | null>(null)
const pilihan = ref<LingkupPilihan>('')
const search = ref('')
const page = ref(1)
const tahun = ref('')
const sampai = ref('')
// CR-227 filter per jenis (nilai = param kanonik backend; '' = semua).
const periodeKp = ref('')
const jenisPegawai = ref('')
const eselon = ref('')
/** Ulang Tahun: bawaan bulan berjalan (tanggal lokal, legacy `bday.php` `$month`). */
const bulanBerjalan = (): string => String(new Date().getMonth() + 1)
const bulan = ref(bulanBerjalan())
const failure = ref<string | null>(null)
const galatUnduh = ref<string | null>(null)
const memuat = ref(false)
const mengunduh = ref<DokumenFormat | null>(null)
/**
 * CR-212: pola label ekspor seragam "<Format> (.<ekst>) — <isi>"; PDF nonaktif bila melewati batas baris. CR-227 K-1: lima
 * jenis baru hanya XLSX → satu tombol langsung "Ekspor Excel" bertooltip ".xlsx" (semua kolom sudah tampil di tabel, R1).
 */
const formatEkspor = computed<ExportFormat[]>(() =>
  hanyaXlsx.value
    ? [{ key: 'xlsx' }]
    : [
        { key: 'pdf', isi: isBaperjakat.value ? 'Pegawai terpilih' : 'Kolom ringkas', disabled: alasanPdfTerkunci.value !== null },
        { key: 'xlsx', isi: isBaperjakat.value ? 'Pegawai terpilih' : 'Kolom lengkap' },
      ],
)

const terpilih = ref<Set<string>>(new Set())
const bap = reactive({ judul: '', subjudul: '', teks: '' })
const bapErrors = reactive<{ judul?: string; nip?: string }>({})

const jenis = computed<DokumenJenis>(() => (isDokumenJenis(route.params.jenis) ? route.params.jenis : 'duk'))
const isBaperjakat = computed(() => jenis.value === 'baperjakat')
const isPensiun = computed(() => jenis.value === 'pensiun')
const hanyaXlsx = computed(() => DOKUMEN_HANYA_XLSX.includes(jenis.value))

/** Filter khusus jenis aktif → query (K-9; nilai kosong dibuang `paramsDokumen`). */
const filterJenis = computed<DokumenQuery>(() => {
  switch (jenis.value) {
    case 'pensiun':
      return { tahun: tahun.value, sampai: sampai.value }
    case 'kp':
      return { periode_kp: periodeKp.value }
    case 'kgb':
      return { jenis_pegawai: jenisPegawai.value }
    case 'alamat-struktural':
      return { eselon: eselon.value }
    case 'ulang-tahun':
      return { bulan: bulan.value }
    default:
      return {}
  }
})

/** Opsi pemilih lingkup (pola laporan): kementerian (bila boleh), tiap unit, lalu satker di bawahnya. */
const lingkupOptions = computed<SelectOption[]>(() => {
  const l = lingkupTersedia.value
  if (!l) return []
  const opsi: SelectOption[] = []
  if (l.kementerian) opsi.push({ value: 'kementerian', label: l.kementerian.nama })
  for (const u of l.unit) {
    if (u.pilih_unit !== false) opsi.push({ value: `unit:${u.id}`, label: u.nama })
    for (const s of u.satker) opsi.push({ value: `satker:${s.id}`, label: `— ${s.nama}` })
  }
  return opsi
})

/**
 * Lingkup efektif kementerian: dipilih eksplisit, atau bawaan server untuk akun yang boleh lingkup kementerian
 * (role 1/4/5/8). Role 3 tanpa pilihan = satker/unit akun.
 */
const lingkupKementerian = computed(() => pilihan.value === 'kementerian' || (pilihan.value === '' && lingkupTersedia.value?.kementerian != null))

/** Alasan tombol PDF dinonaktifkan (fallback F7-15), atau null bila PDF boleh dicoba. */
const alasanPdfTerkunci = computed<string | null>(() => {
  if (hanyaXlsx.value) return null
  if (isBaperjakat.value) {
    return terpilih.value.size > PDF_MAKS_BARIS ? `PDF Baperjakat maksimal ${nf.format(PDF_MAKS_BARIS)} pegawai; kurangi pilihan atau unduh XLSX.` : null
  }
  if (lingkupKementerian.value) return 'PDF hanya tersedia per unit/satker. Pilih unit atau satker, atau unduh XLSX untuk seluruh kementerian.'
  if (data.value && data.value.total > PDF_MAKS_BARIS) return `PDF maksimal ${nf.format(PDF_MAKS_BARIS)} baris. Persempit lingkup atau unduh XLSX.`
  return null
})

async function muatLingkup(): Promise<void> {
  try {
    lingkupTersedia.value = await laporanService.lingkup()
  } catch (error) {
    failure.value = describeApiError(error).message
  }
}

/** Token permintaan: respons basi (jenis/filter sudah berganti) diabaikan. */
let permintaan = 0
async function load(): Promise<void> {
  const ini = ++permintaan
  memuat.value = true
  failure.value = null
  try {
    const hasil = await dokumenService.daftar(jenis.value, pilihan.value, {
      search: search.value,
      page: page.value,
      per_page: PER_PAGE,
      ...filterJenis.value,
    })
    if (ini !== permintaan) return
    data.value = hasil
    judulServer.value = hasil.judul
  } catch (error) {
    if (ini !== permintaan) return
    data.value = null
    failure.value = await pesanGalatUnduhan(error)
  } finally {
    if (ini === permintaan) memuat.value = false
  }
}

/**
 * CR-324 (N4): satu request per perubahan. Dulu ganti jenis = watch jenis + watch page + cari ber-jeda (hingga 3
 * request), ganti lingkup/filter dari halaman > 1 = 2. Kini semua reset dijalankan sinkron di tick yang sama, isian
 * ketik (Cari, Tahun, Sampai) berlaku sesudah jeda 300 ms, dan satu pemantau gabungan memuat sekali.
 */
const isianKetik = computed(() => JSON.stringify([search.value, tahun.value, sampai.value]))
const isianKetikBerlaku = ref(isianKetik.value)
let timer: ReturnType<typeof setTimeout> | null = null
watch(isianKetik, (v) => {
  if (timer) clearTimeout(timer)
  if (v === isianKetikBerlaku.value) return
  timer = setTimeout(() => (isianKetikBerlaku.value = v), 300)
})
onBeforeUnmount(() => {
  if (timer) clearTimeout(timer)
})

void muatLingkup()
watch(
  jenis,
  () => {
    periodeKp.value = ''
    jenisPegawai.value = ''
    eselon.value = ''
    bulan.value = bulanBerjalan()
    // R1: kolom, judul, dan ekspor jenis lama tidak tampil sesaat selama jenis baru dimuat.
    data.value = null
    judulServer.value = ''
    search.value = ''
    if (timer) clearTimeout(timer)
    isianKetikBerlaku.value = isianKetik.value
    page.value = 1
    galatUnduh.value = null
    terpilih.value = new Set()
  },
  { immediate: true, flush: 'sync' },
)
// Lingkup & filter pilihan (bukan ketikan): langsung dari halaman 1.
watch(
  [pilihan, periodeKp, jenisPegawai, eselon, bulan],
  () => {
    page.value = 1
    galatUnduh.value = null
  },
  { flush: 'sync' },
)
watch(
  isianKetikBerlaku,
  () => {
    page.value = 1
  },
  { flush: 'sync' },
)
watch([jenis, pilihan, periodeKp, jenisPegawai, eselon, bulan, isianKetikBerlaku, page], () => void load(), { immediate: true })

/** Kolom inti yang memang ada di respons (label dari server). */
const kolom = computed(() =>
  (KOLOM_INTI[jenis.value] ?? Object.keys(data.value?.kolom ?? {}))
    .filter((k) => data.value?.kolom[k] !== undefined)
    .map((k) => ({ key: k, label: data.value?.kolom[k] ?? k })),
)
const items = computed<DokumenItem[]>(() => data.value?.items ?? [])
const judul = computed(() => judulServer.value || `Dokumen ${DOKUMEN_LABEL[jenis.value]}`)
const keteranganTabel = computed(() =>
  isBaperjakat.value ? 'Daftar pegawai aktif; centang pegawai yang dimasukkan ke dokumen' : hanyaXlsx.value ? '' : 'Kolom lengkap tersedia di XLSX',
)
const crumbs = computed(() => [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Dokumen' }, { label: judul.value }])
const periode = computed(() => (data.value ? new Date(`${data.value.periode}T00:00:00`).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : ''))

// --- Baperjakat: pilihan baris lintas halaman ---
const nipHalaman = computed(() => items.value.map((r) => String(r.nip)))
const semuaHalamanTerpilih = computed(() => nipHalaman.value.length > 0 && nipHalaman.value.every((n) => terpilih.value.has(n)))

function pilih(nip: string, nilai: boolean): void {
  const baru = new Set(terpilih.value)
  if (nilai) baru.add(nip)
  else baru.delete(nip)
  terpilih.value = baru
}

function pilihHalaman(nilai: boolean): void {
  const baru = new Set(terpilih.value)
  for (const n of nipHalaman.value) {
    if (nilai) baru.add(n)
    else baru.delete(n)
  }
  terpilih.value = baru
}

function validasiBaperjakat(): boolean {
  bapErrors.judul = undefined
  bapErrors.nip = undefined
  if (terpilih.value.size === 0) bapErrors.nip = 'Pilih minimal satu pegawai.'
  else if (terpilih.value.size > BAPERJAKAT_NIP_MAKS) bapErrors.nip = `Maksimal ${nf.format(BAPERJAKAT_NIP_MAKS)} pegawai per dokumen.`
  if (bap.judul.trim() === '') bapErrors.judul = 'Judul wajib diisi.'
  else if (panjangKarakter(bap.judul.trim()) > BAPERJAKAT_JUDUL_MAKS) bapErrors.judul = `Judul maksimal ${BAPERJAKAT_JUDUL_MAKS} karakter.`
  return !bapErrors.judul && !bapErrors.nip
}
// CR-389 (U-25): galat hilang begitu isiannya dibetulkan.
watch(() => bap.judul, () => (bapErrors.judul = undefined))
watch(terpilih, () => (bapErrors.nip = undefined))

// --- Unduhan ---
async function unduh(format: DokumenFormat): Promise<void> {
  if (mengunduh.value) return
  galatUnduh.value = null
  if (isBaperjakat.value && !validasiBaperjakat()) return void fokusGalat()

  mengunduh.value = format
  try {
    const berkas = isBaperjakat.value
      ? await dokumenService.baperjakat(format, {
          nip: [...terpilih.value],
          judul: bap.judul.trim(),
          ...(bap.subjudul.trim() ? { subjudul: bap.subjudul.trim() } : {}),
          ...(bap.teks.trim() ? { teks: bap.teks.trim() } : {}),
        })
      : await dokumenService.unduh(jenis.value as Exclude<DokumenJenis, 'baperjakat'>, format, pilihan.value, {
          search: search.value,
          ...filterJenis.value,
        })
    simpanBerkas(berkas)
  } catch (error) {
    galatUnduh.value = await pesanGalatUnduhan(error)
  } finally {
    mengunduh.value = null
  }
}


async function onAksi(key: string, row: DokumenItem): Promise<void> {
  if (key !== 'drh') return
  try {
    simpanBerkas(await pegawaiService.drh(String(row.nip)))
  } catch (error) {
    galatUnduh.value = await pesanGalatUnduhan(error)
  }
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-386 (U-23): halaman daftar bertabel → `page-fill` (AGENTS §3.4): tabel mengisi sisa layar dari lg ke atas, dulu berhenti
         di tinggi minimum 18rem. Isian Baperjakat yang tinggi tetap bisa digulir di dalam `page-fill` (CR-077). -->
    <div class="page-fill flex flex-col gap-5" data-testid="dokumen-page" :aria-busy="memuat">
      <UiNotice v-if="failure && data" tone="danger">{{ failure }}</UiNotice>
      <UiNotice v-if="galatUnduh" tone="warning" dismissible data-testid="dokumen-unduh-galat" @dismiss="galatUnduh = null">{{ galatUnduh }}</UiNotice>
      <!-- CR-395 (U-23): satu kartu. Judul, keterangan, dan Ekspor (dulu kartu sendiri) jadi kepala kartu tabel supaya lebih banyak baris terlihat. -->
      <UiCard glass flush fill>
        <template #header>
          <h1 class="text-h5 font-semibold text-v5-text">{{ judul }}</h1>
          <div class="mt-0.5 flex flex-col text-body2 text-v5-text-secondary lg:flex-row lg:flex-wrap lg:gap-x-4">
            <p v-if="data?.subjudul" data-testid="dokumen-subjudul">{{ data.subjudul }}</p>
            <p v-if="data">{{ data.lingkup.nama }} · {{ nf.format(data.total) }} pegawai · Data per {{ periode }}</p>
            <p v-if="keteranganTabel" class="text-v5-text-muted">{{ keteranganTabel }}</p>
            <!-- CR-386 (P-F): KGB per unit/satker hanya PNS (K-4), kementerian PNS + PPPK. -->
            <p v-if="jenis === 'kgb' && data && data.lingkup.tipe !== 'kementerian'" class="text-v5-text-muted" data-testid="dokumen-kgb-cakupan">
              Daftar per unit atau satuan kerja hanya memuat PNS; PPPK tidak termasuk.
            </p>
          </div>
        </template>
        <template #actions>
          <div class="flex flex-col items-end gap-1">
            <!-- CR-212: dua format → satu tombol "Ekspor" ber-menu (UiExportMenu); PDF terkunci = item nonaktif + alasan di bawah. -->
            <UiExportMenu :formats="formatEkspor" :disabled="!data" :loading="mengunduh !== null" testid="dokumen-ekspor" @select="(f) => f !== 'csv' && unduh(f)" />
            <p v-if="data && alasanPdfTerkunci" class="max-w-sm text-right text-caption text-v5-text-secondary" data-testid="dokumen-pdf-alasan">{{ alasanPdfTerkunci }}</p>
          </div>
        </template>

        <!-- CR-288 (B): isian Baperjakat ringkas di atas filter; "N pegawai dipilih" di toolbar tabel. -->
        <section v-if="isBaperjakat" class="mb-4 shrink-0 border-y border-v5-border-subtle px-5 py-4" aria-labelledby="dokumen-isian-judul" data-testid="dokumen-baperjakat">
          <h2 id="dokumen-isian-judul" class="mb-3 text-[0.875rem] font-semibold leading-5 text-v5-text">Isian Dokumen</h2>
          <div class="grid gap-4 md:grid-cols-2">
            <UiTextField
              v-model="bap.judul"
              label="Judul"
              name="judul"
              required
              :max-chars="BAPERJAKAT_JUDUL_MAKS"
              :state="bapErrors.judul ? 'error' : 'default'"
              :help-text="bapErrors.judul ?? `Maks. ${BAPERJAKAT_JUDUL_MAKS} karakter`"
            />
            <UiTextField v-model="bap.subjudul" label="Subjudul" name="subjudul" :max-chars="BAPERJAKAT_JUDUL_MAKS" :help-text="`Opsional, maks. ${BAPERJAKAT_JUDUL_MAKS} karakter`" />
            <UiTextarea
              v-model="bap.teks"
              class="md:col-span-2"
              label="Teks"
              name="teks"
              :rows="2"
              :max-chars="BAPERJAKAT_TEKS_MAKS"
              testid="dokumen-bap-teks"
            />
          </div>
        </section>

        <!-- CR-390: pesan pemilihan pegawai tampil di kartu tabel, dekat centangnya. -->
        <!-- Pembungkus sendiri: fokusGalat menggulir ke pesan ini, tidak memfokuskan filter di kartu yang sama. -->
        <div v-if="bapErrors.nip" class="shrink-0 px-5 pb-3">
          <p role="alert" class="text-caption text-danger" data-testid="dokumen-bap-nip-galat">{{ bapErrors.nip }}</p>
        </div>
        <div class="flex min-h-0 flex-1 flex-col gap-3 pb-4">
          <!-- CR-288: filter jadi toolbar tabel (kartu "Filter" terpisah dihapus; hemat tinggi, hierarki satu kartu). -->
          <div class="shrink-0 px-5">
            <!-- CR-271: items-end — kotak cari (label sr-only) sejajar dasar kotak isian berlabel terlihat. -->
            <div class="baris-filter grid gap-4 md:grid-cols-3" data-testid="dokumen-filter">
              <div v-if="lingkupOptions.length" data-testid="dokumen-lingkup">
                <UiSelect v-model="pilihan" label="Lingkup" :options="lingkupOptions" placeholder="Lingkup bawaan akun" clearable />
              </div>
              <UiSearchInput v-model="search" placeholder="Cari nama atau NIP" label="Cari pegawai" />
              <p v-if="isBaperjakat" class="pb-2.5 text-body2 text-v5-text-secondary" aria-live="polite" aria-atomic="true" data-testid="dokumen-terpilih">{{ nf.format(terpilih.size) }} pegawai dipilih</p>
              <!-- CR-227: filter per jenis, label & opsi ikut legacy views/hr/document/*.php. -->
              <div v-if="jenis === 'kp'" data-testid="dokumen-filter-periode-kp">
                <UiSelect v-model="periodeKp" label="Periode" :options="[...OPSI_PERIODE_KP]" placeholder="Semua" clearable data-field="periode_kp" />
              </div>
              <div v-if="jenis === 'kgb'" data-testid="dokumen-filter-jenis-pegawai">
                <UiSelect v-model="jenisPegawai" label="Jenis Pegawai" :options="[...OPSI_JENIS_PEGAWAI_KGB]" placeholder="Semua" clearable data-field="jenis_pegawai" />
              </div>
              <div v-if="jenis === 'alamat-struktural'" data-testid="dokumen-filter-eselon">
                <UiSelect v-model="eselon" label="Eselon" :options="[...OPSI_ESELON_ALAMAT]" placeholder="Semua" clearable data-field="eselon" />
              </div>
              <div v-if="jenis === 'ulang-tahun'" data-testid="dokumen-filter-bulan">
                <UiSelect v-model="bulan" label="Bulan" :options="[...OPSI_BULAN]" data-field="bulan" />
              </div>
              <div v-if="isPensiun" class="grid grid-cols-2 gap-3" data-testid="dokumen-rentang">
                <UiTextField v-model="tahun" label="Tahun" placeholder="Tahun berjalan" name="tahun" />
                <UiTextField v-model="sampai" label="Sampai" placeholder="Opsional" name="sampai" help-text="Maks. 4 tahun sesudah Tahun" />
              </div>
            </div>
          </div>
          <div class="table-fill scrollbar-slim overflow-x-auto">
            <!-- CR-288 (A): garis header = bayangan inset pada <th> (bukan border <tr> collapse yang tidak ikut sticky → teks baris tampak di atas header). -->
            <table class="tabel-rapat tabel-padat w-full min-w-[48rem] border-collapse text-left text-body1" data-testid="dokumen-table">
              <thead>
                <tr class="bg-slate-100/80 text-caption font-medium text-v5-text-muted">
                  <th v-if="isBaperjakat" scope="col" :class="TH_GARIS" class="w-10">
                    <UiCheckbox :model-value="semuaHalamanTerpilih" label="Pilih semua di halaman ini" label-sr-only data-testid="dokumen-pilih-halaman" @update:model-value="pilihHalaman" />
                  </th>
                  <th scope="col" :class="TH_GARIS">No</th>
                  <th v-for="k in kolom" :key="k.key" scope="col" class="max-lg:whitespace-nowrap" :class="TH_GARIS">{{ k.label }}</th>
                  <th scope="col" class="text-right" :class="TH_GARIS">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200/70">
                <tr v-for="row in items" :key="String(row.nip)" :data-testid="`dokumen-row-${row.nip}`">
                  <td v-if="isBaperjakat" class="px-5 py-3">
                    <UiCheckbox
                      :model-value="terpilih.has(String(row.nip))"
                      :label="`Pilih ${row.nama}`"
                      label-sr-only
                      :data-testid="`dokumen-pilih-${row.nip}`"
                      @update:model-value="(v: boolean) => pilih(String(row.nip), v)"
                    />
                  </td>
                  <td class="px-5 py-3 tabular-nums">{{ row.no }}</td>
                  <!-- CR-227 R1: teks multi-baris (Alamat Struktural memakai "
") ditampilkan per baris. -->
                  <td v-for="k in kolom" :key="k.key" class="whitespace-pre-line px-5 py-3 text-v5-text" :class="KELAS_KOLOM[k.key]">{{ row[k.key] || '—' }}</td>
                  <td class="px-5 py-3 text-right">
                    <UiIconButton v-if="row.boleh_drh !== false" :icon="FileText" :label="`Lihat DRH ${row.nama}`" :testid="`dokumen-drh-${row.nip}`" @click="onAksi('drh', row)" />
                  </td>
                </tr>
                <tr v-if="data && items.length === 0">
                  <td :colspan="kolom.length + (isBaperjakat ? 3 : 2)" class="p-0" data-testid="dokumen-empty">
                    <UiStateMessage :type="search ? 'no-result' : 'no-data'" compact :title="search ? 'Tidak ada pegawai yang cocok' : 'Belum ada data pada lingkup ini'" />
                  </td>
                </tr>
                <tr v-if="!data && !memuat && failure">
                  <td :colspan="kolom.length + (isBaperjakat ? 3 : 2)" class="p-0">
                    <UiStateMessage type="error" compact title="Dokumen gagal dimuat">
                      <template #description><span data-testid="dokumen-failure">{{ failure }}</span></template>
                      <template #actions>
                        <UiButton variant="primary" size="sm" data-testid="dokumen-muat-ulang" @click="load">
                          <template #icon-left><RefreshCw class="h-4 w-4" aria-hidden="true" /></template>
                          Muat Ulang
                        </UiButton>
                      </template>
                    </UiStateMessage>
                  </td>
                </tr>
                <tr v-if="!data && memuat">
                  <td :colspan="kolom.length + (isBaperjakat ? 3 : 2)" class="p-0"><UiTableSkeleton :rows="6" :cols="kolom.length + (isBaperjakat ? 3 : 2)" /></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="data && data.total > data.per_page" class="px-5">
            <UiPagination v-model:page="page" :per-page="data.per_page" :total="data.total" />
          </div>
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
