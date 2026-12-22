<script setup lang="ts">
/**
 * Halaman Daftar Pegawai (§4.1.5, Gambar 18–21) — Fase 3, B-20 (pemilik WS-2). Data dari `GET pegawai` (disaring
 * lingkup pemanggil di backend). Pencarian, filter (status, unit → satker, jenis pegawai, urutan; MAKE-014 —
 * disembunyikan untuk role 8 sesuai WS2 §3.4.2 #12), "Filter Kolom", tabel, paginasi. Pencarian lanjutan (role 1, 3, 4, 5;
 * legacy advsearch) mengganti sumber daftar dengan `POST pegawai/pencarian`; Export CSV/XLSX mengikuti sumber aktif
 * (filter atau kriteria) dan kolom yang sedang tampil (`GET pegawai/export` / `POST pegawai/pencarian/export`).
 * Akses: role 1, 3, 4, 5, 8; tombol "+ Data Pegawai" dan aksi "Hapus" hanya role 1.
 *
 * CR-217 (V5, Figma B-20; putusan Horii H1, H2, H3, H5, H8, H9):
 * - Toolbar satu baris: Cari · Filter (angka) · Filter Kolom · Ekspor; kepala kartu hanya "+ Data Pegawai".
 * - Filter dan Pencarian Lanjutan berada di panel samping bertab. Filter Cepat punya DRAF (`draf`) yang baru berlaku ke
 *   `filter` saat "Terapkan"; tabel, paginasi, chip, angka, dan ekspor hanya membaca `filter`/`kriteria` yang berlaku.
 * - Chip filter aktif di bawah toolbar (× menghapus satu filter, "Reset" kembali ke Status: Aktif).
 * - Filter Cepat dan Pencarian Lanjutan tidak pernah aktif bersamaan: menerapkan yang satu melepas yang lain. Saat
 *   pencarian lanjutan aktif: satu chip "Pencarian lanjutan · N kriteria" (×, "Ubah") dan kotak cari nonaktif.
 * - Pemilih jumlah baris pindah ke kaki tabel.
 * - R1 (putusan Horii 03-12): status "Semua" tampil sebagai chip "Status: Semua" (ikut dihitung; × mengembalikan ke
 *   bawaan Aktif). Penghematan tinggi di ≥ lg: kaki tabel satu baris (label "Baris per halaman" hanya untuk pembaca
 *   layar di bawah xl) dan, mulai xl, "+ Data Pegawai" pindah ke toolbar; di bawah xl tombol itu tetap di kepala kartu.
 * CR-218 (putusan H4, H6, H7):
 * - Urut lewat judul kolom (klik kolom yang sama membalik arah; kolom lain mulai naik); dropdown Urutkan/Arah dihapus.
 * - Keadaan kosong dibedakan menurut sebab (pencarian lanjutan / kata kunci / filter / belum ada data) dengan tombol yang
 *   hanya memanggil fungsi yang sudah ada; galat memuat punya "Muat Ulang"; paginasi disembunyikan saat kosong.
 * - Toast untuk sukses hapus dan gagal ekspor; gagal hapus (422, pesan panjang) tetap pemberitahuan di halaman.
 * - Fokus sesudah chip dihapus pindah ke × chip berikutnya; bila chip habis ke tautan "Reset", lalu tombol Filter
 *   (tidak jatuh ke body).
 *
 * Tanpa data contoh: galat endpoint (mis. 404/501) tampil sebagai keadaan galat yang jelas.
 * Tambah (TambahPegawaiDialog) dan Hapus (⋮ → ConfirmDialog → `DELETE pegawai/{nip}`, hapus PERMANEN ikut legacy;
 * 422 bila pegawai masih punya data terkait) tersambung B-05 (MAKE-011).
 */
import { Plus, SlidersHorizontal } from 'lucide-vue-next'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import { Role } from '@/features/auth/types'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import {
  UiButton,
  UiCard,
  UiChip,
  UiDrawer,
  UiExportMenu,
  UiNotice,
  UiPagination,
  UiSearchInput,
  UiSelect,
  UiStateMessage,
  tipeStateKegagalan,
  UiTabs,
  useToast,
  type TabItem,
} from '@/shared/ui'

import PegawaiColumnPicker from '../components/PegawaiColumnPicker.vue'
import PegawaiFilterPanel, { type LabelFilter, type PegawaiFilter } from '../components/PegawaiFilterPanel.vue'
import PencarianLanjutanPanel from '../components/PencarianLanjutanPanel.vue'
import PegawaiTable from '../components/PegawaiTable.vue'
import TambahPegawaiDialog from '../components/TambahPegawaiDialog.vue'
import { fullName, SKP_COLUMN_KEYS, type KunciUrut } from '../columns'
import { bacaKolomTersimpan, simpanKolom } from '../kolomTersimpan'
import { describeApiError, type ApiFailure } from '../services/apiErrors'
import { simpanBerkas } from '../services/berkasUnduhan'
import { pegawaiService } from '../services/pegawai.service'
import { teksKonfirmasiHapusPegawai } from '../teksHapusPegawai'
import type { AksiPegawaiBaris, KriteriaPencarian, PegawaiListItem } from '../types'

const auth = useAuthStore()
const router = useRouter()
const toast = useToast()

const isSuperAdmin = computed(() => auth.role === Role.SUPER_ADMIN)
/** WS2 §3.4.2 #12: filter disembunyikan untuk role 8 (Pimpinan); pencarian tetap ada. */
const bolehFilter = computed(() => auth.role !== Role.PIMPINAN)
/** Pencarian lanjutan: role 1, 3, 4, 5 (legacy advsearch). */
const bolehLanjutan = computed(() => ([Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI] as number[]).includes(auth.role ?? 0))
const kriteria = ref<KriteriaPencarian[] | null>(null)
const galatKriteria = ref<Record<string, string>>({})
/** Galat non-422 (500/jaringan) saat "Cari" pencarian lanjutan; tampil di dalam panel. */
const galatCari = ref('')
const mengekspor = ref(false)
// CR-212 + CR-265: item ekspor dua baris "<Format> (.<ekst>)" + keterangan kecil (UiExportMenu).
const EXPORT_FORMATS = [
  { key: 'xlsx' as const, isi: 'Sesuai filter dan kolom yang tampil' },
  { key: 'csv' as const, isi: 'Sesuai filter dan kolom yang tampil' },
]
/** Status bawaan Aktif (legacy list.php initComplete; keputusan user 13-10-2026 Q-M6-3). */
const BAWAAN: PegawaiFilter = { status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'nama', order: 'asc' }
const LABEL_KOSONG: LabelFilter = { unit: '', satker: '', group: '', subGroup: '', jenis: '', periode: '' }
/** Filter yang BERLAKU (dikirim ke server). */
const filter = ref<PegawaiFilter>({ ...BAWAAN })
/** Draf di panel samping; disalin dari `filter` tiap panel dibuka, berlaku saat "Terapkan". */
const draf = ref<PegawaiFilter>({ ...BAWAAN })
/** Nama opsi filter yang berlaku, untuk teks chip. */
const labelFilter = ref<LabelFilter>({ ...LABEL_KOSONG })

type TabPanel = 'cepat' | 'lanjutan'
const panelOpen = ref(false)
const tab = ref<TabPanel>('cepat')
/**
 * Tab Pencarian Lanjutan baru dipasang (dan katalognya baru di-GET) saat pertama kali dibuka selama panel terbuka; sesudah
 * itu tetap terpasang (v-show) supaya kriteria tidak hilang saat pindah tab. Di-reset saat panel ditutup.
 */
const pernahLanjutan = ref(false)
watch(
  [tab, panelOpen],
  ([t, buka]) => {
    if (!buka) pernahLanjutan.value = false
    else if (t === 'lanjutan') pernahLanjutan.value = true
  },
  { flush: 'sync' },
)
const TAB: TabItem[] = [
  { value: 'cepat', label: 'Filter Cepat' },
  { value: 'lanjutan', label: 'Pencarian Lanjutan' },
]
const panelCepat = ref<InstanceType<typeof PegawaiFilterPanel> | null>(null)
const panelLanjutan = ref<InstanceType<typeof PencarianLanjutanPanel> | null>(null)
const idFormLanjutan = useId()
const idCariNonaktif = useId()

const search = ref('')
/** CR-356 (K-11): pilihan Filter Kolom diingat per akun di browser ini. */
const columnKeys = ref<string[]>(bacaKolomTersimpan(auth.user?.id_pengguna))
watch(columnKeys, (kolom) => simpanKolom(auth.user?.id_pengguna, kolom), { deep: true })
/** CR-308: kolom SKP Periodik ikut tampil (dan ikut ekspor, seperti legacy) bila filter Periode SKP Periodik berlaku. */
const kolomTampil = computed(() => (filter.value.periode_skp && !kriteria.value ? [...columnKeys.value, ...SKP_COLUMN_KEYS] : columnKeys.value))

const perPage = ref('10')
const page = ref(1)

const rows = ref<PegawaiListItem[]>([])
const total = ref(0)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
const failure = ref<ApiFailure | null>(null)

const notice = ref<string | null>(null)
const deleting = ref<PegawaiListItem | null>(null)
/** Dipisah dari baris terpilih: klik konfirmasi menutup dialog SEBELUM handler confirm jalan. */
const deleteOpen = ref(false)
const tambahOpen = ref(false)
const busyNip = ref<string | null>(null)

// CR-298: + 100 dan "Semua" (`per_page=semua`; server membatasi BATAS_SEMUA baris per halaman).
const SEMUA = 'semua'
const BATAS_SEMUA = 20000
const PER_PAGE_OPTIONS = [...['10', '25', '50', '100'].map((v) => ({ value: v, label: v })), { value: SEMUA, label: 'Semua' }]
/** Jumlah baris per halaman yang berlaku untuk hitungan paginasi. */
const barisPerHalaman = computed(() => (perPage.value === SEMUA ? BATAS_SEMUA : Number(perPage.value)))
const perPageKirim = (): number | 'semua' => (perPage.value === SEMUA ? SEMUA : Number(perPage.value))

let requestId = 0
let timer: ReturnType<typeof setTimeout> | null = null
/**
 * Nomor halaman yang diubah oleh kode yang sudah memuat sendiri (`muatSegera` → 1, mundur ke halaman terakhir): pantauan
 * `page` melewati tepat perubahan ke nilai itu, supaya tidak ada muat kedua.
 */
let halamanDilewati: number | null = null
/** Kata kunci yang dipakai pada muat daftar terakhir (sesudah debounce) — dasar pesan kosong, bukan isi kotak cari. */
const cariBerlaku = ref('')

/** Hasil satu kali muat: `basi` = respons dibuang karena ada permintaan yang lebih baru. */
type HasilMuat = 'ok' | '422' | 'gagal' | 'basi'

async function load(opsi: { pertahankanGalat?: boolean } = {}): Promise<HasilMuat> {
  const current = ++requestId
  loading.value = true
  failure.value = null
  const kataKunci = search.value
  try {
    const result = kriteria.value
      ? await pegawaiService.pencarian(kriteria.value, { page: page.value, per_page: perPageKirim(), ...urutBerlaku() })
      : await pegawaiService.list({
          page: page.value,
          per_page: perPageKirim(),
          search: kataKunci || undefined,
          ...paramFilter(),
        })
    // Abaikan respons yang sudah basi (pengguna keburu mengubah pencarian).
    if (current !== requestId) return 'basi'
    cariBerlaku.value = kriteria.value ? '' : kataKunci
    // Halaman lewat batas (mis. baris terakhir di halaman terakhir dihapus): mundur ke halaman terakhir, satu muat ulang.
    const terakhir = Math.max(1, Math.ceil(result.total / barisPerHalaman.value))
    if (result.items.length === 0 && result.total > 0 && page.value > terakhir) {
      halamanDilewati = terakhir
      page.value = terakhir
      return await load(opsi)
    }
    rows.value = result.items
    total.value = result.total
    if (!opsi.pertahankanGalat) galatKriteria.value = {}
    return 'ok'
  } catch (error) {
    if (current !== requestId) return 'basi'
    rows.value = []
    total.value = 0
    if (kriteria.value && isApiError(error) && error.status === 422 && error.errors) {
      galatKriteria.value = Object.fromEntries(Object.entries(error.errors).map(([k, v]) => [k, v?.[0] ?? '']))
      return '422'
    }
    failure.value = describeApiError(error)
    return 'gagal'
  } finally {
    if (current === requestId) loading.value = false
  }
}

/** Urutan selalu dikirim (juga role 8 yang tidak punya filter): judul kolom bisa diklik oleh semua role. */
const urutBerlaku = (): Pick<PegawaiFilter, 'sort' | 'order'> => ({ sort: filter.value.sort, order: filter.value.order })
/** Unit/satker/jenis hanya untuk role yang punya filter; role tanpa filter memakai status bawaan Aktif (CR-355, T-12). */
const paramFilter = (): Partial<PegawaiFilter> => (bolehFilter.value ? filter.value : { status: BAWAAN.status, ...urutBerlaku() })

function schedule(resetPage: boolean): void {
  if (resetPage) page.value = 1
  if (timer) clearTimeout(timer)
  timer = setTimeout(load, 250)
}

/**
 * Muat segera (aksi eksplisit: Terapkan, hapus chip, Reset, Cari): membatalkan muat tertunda, kembali ke halaman 1, dan
 * memuat TEPAT SATU KALI — pantauan `page` dilewati supaya tidak memasang muat kedua yang membuat respons pertama basi.
 */
function muatSegera(opsi: { pertahankanGalat?: boolean } = {}): Promise<HasilMuat> {
  if (timer) clearTimeout(timer)
  timer = null
  if (page.value !== 1) {
    halamanDilewati = 1
    page.value = 1
  }
  return load(opsi)
}

watch([search, perPage], () => schedule(true))
watch(page, (baru) => {
  // Hanya perubahan ke nilai yang dicatat yang dilewati; catatan selalu dilepas supaya tidak tertinggal.
  const lewati = halamanDilewati === baru
  halamanDilewati = null
  if (!lewati) schedule(false)
})

onMounted(load)
onBeforeUnmount(() => {
  if (timer) clearTimeout(timer)
})

// ── Panel samping ───────────────────────────────────────────────────────────────────────────────────────────────
function bukaPanel(tujuan: TabPanel): void {
  draf.value = { ...filter.value }
  galatKriteria.value = {}
  galatCari.value = ''
  tab.value = tujuan === 'lanjutan' && bolehLanjutan.value ? 'lanjutan' : 'cepat'
  panelOpen.value = true
}

/** "Terapkan" Filter Cepat: draf menjadi filter berlaku; pencarian lanjutan (bila aktif) dilepas. */
function terapkan(): void {
  labelFilter.value = panelCepat.value?.labels() ?? labelFilter.value
  filter.value = { ...draf.value }
  kriteria.value = null
  panelOpen.value = false
  void muatSegera()
}

/** "Reset" di kaki panel Filter Cepat: draf kembali ke bawaan (Status: Aktif); berlaku setelah "Terapkan". */
function resetDraf(): void {
  draf.value = { ...BAWAAN, sort: draf.value.sort, order: draf.value.order }
}

/** "Cari" Pencarian Lanjutan. 422 → galat per kriteria tampil di panel dan sumber daftar sebelumnya dipulihkan. */
async function cariLanjutan(isi: KriteriaPencarian[]): Promise<void> {
  const sebelum = kriteria.value
  galatCari.value = ''
  kriteria.value = isi
  const hasil = await muatSegera()
  // Diputuskan dari hasil permintaan INI, bukan dari keadaan bersama (yang bisa ditimpa permintaan lain).
  if (hasil === '422') {
    kriteria.value = sebelum
    await muatSegera({ pertahankanGalat: true })
    return
  }
  // 500/jaringan: bukan sukses — pesan tampil di panel, sumber sebelumnya dipulihkan, filter cepat tidak disentuh.
  if (hasil === 'gagal') {
    const pesan = failure.value?.message ?? ''
    kriteria.value = sebelum
    await muatSegera()
    galatCari.value = pesan
    return
  }
  // Disusul permintaan yang lebih baru: jangan menyimpulkan apa pun; panel tetap terbuka.
  if (hasil !== 'ok') return
  // Berhasil: Filter Cepat dilepas (kembali ke bawaan) supaya keduanya tidak aktif bersamaan.
  filter.value = { ...BAWAAN, sort: filter.value.sort, order: filter.value.order }
  labelFilter.value = { ...LABEL_KOSONG }
  panelOpen.value = false
}

/** × pada chip pencarian lanjutan: kembali ke daftar dengan filter bawaan (Status: Aktif). */
function tutupLanjutan(): void {
  galatKriteria.value = {}
  kriteria.value = null
  fokusSetelahChip(0)
  void muatSegera()
}

/** Klik judul kolom: kolom yang sama membalik arah, kolom lain mulai naik. Berlaku juga saat pencarian lanjutan aktif. */
function urutkan(kunci: KunciUrut): void {
  const sama = filter.value.sort === kunci
  filter.value = { ...filter.value, sort: kunci, order: sama && filter.value.order === 'asc' ? 'desc' : 'asc' }
  void muatSegera()
}

/** Sebab daftar kosong, menentukan pesan dan tombolnya (H7). */
const sebabKosong = computed<'lanjutan' | 'cari' | 'filter' | 'belum-ada'>(() => {
  if (kriteria.value) return 'lanjutan'
  if (cariBerlaku.value.trim()) return 'cari'
  if (bolehFilter.value && !filterBawaan.value) return 'filter'
  return 'belum-ada'
})

function hapusPencarian(): void {
  search.value = ''
  void nextTick(() => akarEl.value?.querySelector<HTMLElement>('[data-testid="pegawai-toolbar"] input[type="search"]')?.focus())
}

// ── Chip filter aktif ───────────────────────────────────────────────────────────────────────────────────────────
type KunciChip = 'status' | 'id_unit' | 'id_satker' | 'id_group_jabatan' | 'id_sub_group_jabatan' | 'id_jenis_pegawai' | 'periode_skp'
const chips = computed<{ kunci: KunciChip; teks: string }[]>(() => {
  const f = filter.value
  const daftar: { kunci: KunciChip; teks: string }[] = []
  // Status selalu punya chip: Aktif / Tidak Aktif / Semua (status kosong = keduanya).
  daftar.push({ kunci: 'status', teks: `Status: ${f.status === '1' ? 'Aktif' : f.status === '2' ? 'Tidak Aktif' : 'Semua'}` })
  if (f.id_unit) daftar.push({ kunci: 'id_unit', teks: `Unit Kerja: ${labelFilter.value.unit || f.id_unit}` })
  if (f.id_satker) daftar.push({ kunci: 'id_satker', teks: `Satuan Kerja: ${labelFilter.value.satker || f.id_satker}` })
  if (f.id_group_jabatan) daftar.push({ kunci: 'id_group_jabatan', teks: `Group Jabatan: ${labelFilter.value.group || f.id_group_jabatan}` })
  if (f.id_sub_group_jabatan) daftar.push({ kunci: 'id_sub_group_jabatan', teks: `Sub Group Jabatan: ${labelFilter.value.subGroup || f.id_sub_group_jabatan}` })
  if (f.id_jenis_pegawai) daftar.push({ kunci: 'id_jenis_pegawai', teks: `Jenis Pegawai: ${labelFilter.value.jenis || f.id_jenis_pegawai}` })
  if (f.periode_skp) daftar.push({ kunci: 'periode_skp', teks: `SKP Periodik: ${labelFilter.value.periode || f.periode_skp}` })
  return daftar
})
const filterBawaan = computed(() => {
  const f = filter.value
  return f.status === BAWAAN.status && !f.id_unit && !f.id_satker && !f.id_group_jabatan && !f.id_sub_group_jabatan && !f.id_jenis_pegawai && !f.periode_skp
})
/** Angka pada tombol Filter: jumlah chip filter, atau jumlah kriteria saat pencarian lanjutan aktif. */
const jumlahAktif = computed(() => (kriteria.value ? kriteria.value.length : chips.value.length))

const akarEl = ref<HTMLElement | null>(null)

/**
 * Sesudah chip/tautan yang berfokus hilang dari DOM: pindahkan fokus ke tombol × chip pada posisi yang sama (atau chip
 * terakhir), kalau tidak ada ke tautan "Reset", kalau tidak ada ke tombol Filter — supaya fokus tidak jatuh ke body.
 */
function fokusSetelahChip(indeks: number): void {
  void nextTick(() => {
    const akar = akarEl.value
    if (!akar) return
    const tombol = [...akar.querySelectorAll<HTMLElement>('[data-testid="filter-chips"] [data-ui="chip-remove"]')]
    const tujuan =
      tombol[Math.min(indeks, tombol.length - 1)] ??
      akar.querySelector<HTMLElement>('[data-testid="filter-reset"]') ??
      akar.querySelector<HTMLElement>('[data-testid="filter-trigger"]')
    tujuan?.focus()
  })
}

function hapusChip(kunci: KunciChip): void {
  const indeks = chips.value.findIndex((c) => c.kunci === kunci)
  // × pada chip Status: Aktif / Tidak Aktif → "Semua"; × pada "Status: Semua" → kembali ke bawaan (Aktif).
  const nilai = kunci === 'status' && filter.value.status === '' ? BAWAAN.status : ''
  // Melepas Unit Kerja ikut melepas Satuan Kerja di bawahnya; melepas Group Jabatan ikut melepas Sub Group (berjenjang).
  const ikut = kunci === 'id_unit' ? { id_satker: '' } : kunci === 'id_group_jabatan' ? { id_sub_group_jabatan: '' } : {}
  filter.value = { ...filter.value, [kunci]: nilai, ...ikut }
  fokusSetelahChip(indeks)
  void muatSegera()
}

function resetFilter(): void {
  filter.value = { ...BAWAAN, sort: filter.value.sort, order: filter.value.order }
  labelFilter.value = { ...LABEL_KOSONG }
  fokusSetelahChip(0)
  void muatSegera()
}

async function ekspor(format: 'pdf' | 'xlsx' | 'csv'): Promise<void> {
  if (format === 'pdf') return
  mengekspor.value = true
  // Kolom tampil tanpa Nama/NIP (server selalu menyertakannya paling kiri).
  const kolom = kolomTampil.value.filter((k) => k !== 'nama_nip')
  try {
    // Selalu memakai sumber yang BERLAKU (kriteria atau filter), bukan draf di panel.
    const berkas = kriteria.value
      ? await pegawaiService.eksporPencarian(format, kolom, kriteria.value, urutBerlaku())
      : await pegawaiService.ekspor(format, kolom, { search: search.value || undefined, ...paramFilter() })
    simpanBerkas(berkas)
  } catch (error) {
    toast.error(`Gagal mengekspor: ${pesanServer(error)}`)
  } finally {
    mengekspor.value = false
  }
}

function onAction(key: AksiPegawaiBaris, row: PegawaiListItem): void {
  if (key === 'detail') void router.push({ name: 'pegawai-detail', params: { nip: row.nip } })
  // CR-243 (K-3): buka Detail Pegawai dengan form Data Umum (hak tetap dari server).
  else if (key === 'edit-biodata') void router.push({ name: 'pegawai-detail', params: { nip: row.nip }, query: { edit: 'data-umum' } })
  else {
    deleting.value = row
    deleteOpen.value = true
  }
}

async function confirmDelete(): Promise<void> {
  deleteOpen.value = false
  const row = deleting.value
  if (!row) return
  // Pemberitahuan lama (mis. "Gagal menghapus …" dari percobaan sebelumnya) tidak boleh tertinggal di samping hasil baru.
  notice.value = null
  busyNip.value = row.nip
  try {
    await pegawaiService.hapus(row.nip)
    toast.success(`Data pegawai ${fullName(row)} (${row.nip}) dihapus permanen.`)
    void load()
  } catch (error) {
    notice.value = `Gagal menghapus pegawai: ${pesanServer(error)}`
  } finally {
    busyNip.value = null
    deleting.value = null
  }
}

/** Pesan 422 server (mis. "masih memiliki data terkait") bila ada; selain itu pesan baku per jenis galat. */
function pesanServer(error: unknown): string {
  return (isApiError(error) ? Object.values(error.errors ?? {})[0]?.[0] : undefined) ?? describeApiError(error).message
}

function onCreated(): void {
  notice.value = 'Pegawai baru ditambahkan. Lanjutkan dengan mengisi Riwayat Jabatan pegawai tersebut.'
  void load()
}

const crumbs = [{ label: 'Home', to: { name: 'home' } }, { label: 'Daftar Pegawai' }]
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div ref="akarEl" class="page-fill flex flex-col gap-4" data-testid="pegawai-list-page">
    <UiNotice v-if="notice" tone="info" dismissible class="mb-4" @dismiss="notice = null">{{ notice }}</UiNotice>

    <UiCard title="Daftar Pegawai" flush fill>
      <template #actions>
        <!-- R1: di ≥ xl tombol ini pindah ke toolbar (lihat `add-pegawai-toolbar`); di bawah xl tetap di kepala kartu —
             di lg (1024) lima kontrol tidak muat sebaris dan toolbar justru turun ke baris kedua (terukur −30 px tabel). -->
        <UiButton v-if="isSuperAdmin" variant="accent" class="whitespace-nowrap xl:hidden" data-testid="add-pegawai" @click="tambahOpen = true">
          <template #icon-left><Plus class="h-4 w-4" aria-hidden="true" /></template>
          Data Pegawai
        </UiButton>
      </template>

      <div class="mt-2 flex min-h-0 flex-1 flex-col gap-4 pb-5">
        <!-- CR-217: toolbar satu baris (Cari · Filter · Filter Kolom · Ekspor). CR-200 (D2): ≥ sm satu baris, cari min
             200 px. CR-338: < sm cari selebar kartu, lalu Filter · Filter Kolom · Ekspor sebaris (flex, lebar ikut isi + sisa
             dibagi, teks tidak dilipat, padding/teks ringkas; layar < 360 px → tombol boleh turun ke baris kedua); ≥ sm pembungkus `sm:contents` sehingga tata letak tetap. -->
        <div class="flex flex-col gap-3 px-5 sm:flex-row sm:flex-wrap sm:items-start" data-testid="pegawai-toolbar">
          <div class="w-full sm:min-w-[12.5rem] sm:flex-1">
            <UiSearchInput
              v-model="search"
              placeholder="Cari pegawai..."
              label="Cari pegawai"
              :disabled="!!kriteria"
              :aria-describedby="kriteria ? idCariNonaktif : undefined"
            />
            <p v-if="kriteria" :id="idCariNonaktif" class="mt-1 text-[0.75rem] leading-4 text-v5-text-muted" data-testid="cari-nonaktif">
              Tidak dipakai saat pencarian lanjutan aktif.
            </p>
          </div>
          <div
            class="flex gap-1.5 max-[359px]:flex-wrap sm:contents max-sm:[&>*]:w-auto max-sm:[&>*]:grow max-sm:min-[360px]:[&>*]:min-w-0 max-sm:[&>*_button]:w-full max-sm:[&_button]:gap-1 max-sm:[&_button]:whitespace-nowrap max-sm:[&_button]:px-2 max-sm:[&_button]:text-[0.8125rem] max-sm:[&_svg]:shrink-0"
            data-testid="pegawai-toolbar-aksi"
          >
            <UiButton
              v-if="bolehFilter"
              variant="secondary"
              appearance="soft"
              class="w-full whitespace-nowrap sm:w-auto"
              data-testid="filter-trigger"
              aria-haspopup="dialog"
              :aria-label="jumlahAktif > 0 ? `Filter, ${jumlahAktif} aktif` : 'Filter'"
              @click="bukaPanel(kriteria ? 'lanjutan' : 'cepat')"
            >
              <template #icon-left><SlidersHorizontal class="h-4 w-4" aria-hidden="true" /></template>
              Filter
              <span
                v-if="jumlahAktif > 0"
                class="ml-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-primary px-1.5 text-[0.6875rem] font-semibold leading-none tabular-nums text-white"
                aria-hidden="true"
                data-testid="filter-jumlah"
                >{{ jumlahAktif }}</span
              >
            </UiButton>
            <PegawaiColumnPicker v-model="columnKeys" />
            <UiExportMenu :formats="EXPORT_FORMATS" :loading="mengekspor" @select="ekspor" />
          </div>
          <UiButton v-if="isSuperAdmin" variant="accent" class="hidden whitespace-nowrap xl:inline-flex" data-testid="add-pegawai-toolbar" @click="tambahOpen = true">
            <template #icon-left><Plus class="h-4 w-4" aria-hidden="true" /></template>
            Data Pegawai
          </UiButton>
        </div>

        <!-- Chip filter aktif (role 8 tanpa filter → tanpa baris chip). -->
        <ul
          v-if="bolehFilter"
          class="flex flex-wrap items-center gap-2 px-5"
          aria-label="Filter aktif"
          data-testid="filter-chips"
        >
          <template v-if="kriteria">
            <li>
              <UiChip
                :label="`Pencarian lanjutan · ${kriteria.length} kriteria`"
                remove-label="Hapus pencarian lanjutan"
                testid="chip-lanjutan"
                @remove="tutupLanjutan"
              />
            </li>
            <li>
              <button
                type="button"
                class="rounded-v5-sm px-1 text-[0.8125rem] font-medium text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
                data-testid="chip-lanjutan-ubah"
                @click="bukaPanel('lanjutan')"
              >
                Ubah
              </button>
            </li>
          </template>
          <template v-else>
            <li v-for="c in chips" :key="c.kunci">
              <UiChip :label="c.teks" :remove-label="`Hapus filter ${c.teks}`" :testid="`chip-${c.kunci}`" @remove="hapusChip(c.kunci)" />
            </li>
            <li v-if="!filterBawaan">
              <button
                type="button"
                class="rounded-v5-sm px-1 text-[0.8125rem] font-medium text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
                data-testid="filter-reset"
                @click="resetFilter"
              >
                Reset
              </button>
            </li>
          </template>
        </ul>

        <!-- CR-215: galat memuat memakai State Message V5; teks = pesan yang sama seperti sebelumnya. -->
        <div v-if="failure" data-testid="pegawai-failure">
          <UiStateMessage :type="tipeStateKegagalan(failure.kind)" :title="failure.message">
            <template #actions>
              <UiButton variant="secondary" data-testid="pegawai-muat-ulang" @click="load()">Muat Ulang</UiButton>
            </template>
          </UiStateMessage>
        </div>

        <PegawaiTable
          v-if="!failure"
          :rows="rows"
          :column-keys="kolomTampil"
          :loading="loading"
          :can-delete="isSuperAdmin"
          :can-edit-biodata="isSuperAdmin"
          :busy-nip="busyNip"
          :sort="filter.sort"
          :order="filter.order"
          @action="onAction"
          @sort="urutkan"
        >
          <template #kosong>
            <UiStateMessage
              v-if="sebabKosong === 'lanjutan'"
              type="no-result"
              title="Tidak ada pegawai yang memenuhi kriteria"
              description="Ubah kriteria pencarian lanjutan untuk melihat data lain."
              data-sebab="lanjutan"
            >
              <template #actions>
                <UiButton variant="secondary" data-testid="kosong-ubah-kriteria" @click="bukaPanel('lanjutan')">Ubah Kriteria</UiButton>
              </template>
            </UiStateMessage>
            <UiStateMessage
              v-else-if="sebabKosong === 'cari'"
              type="no-result"
              title="Pegawai tidak ditemukan"
              description="Ubah kata kunci untuk melihat data lain."
              data-sebab="cari"
            >
              <template #actions>
                <UiButton variant="secondary" data-testid="kosong-hapus-pencarian" @click="hapusPencarian">Hapus pencarian</UiButton>
              </template>
            </UiStateMessage>
            <UiStateMessage
              v-else-if="sebabKosong === 'filter'"
              type="no-result"
              title="Tidak ada pegawai yang cocok"
              description="Ubah atau reset filter untuk melihat data lain."
              data-sebab="filter"
            >
              <template #actions>
                <UiButton variant="secondary" data-testid="kosong-reset" @click="resetFilter">Reset</UiButton>
              </template>
            </UiStateMessage>
            <UiStateMessage v-else type="no-data" title="Belum ada data pegawai" data-sebab="belum-ada">
              <template v-if="isSuperAdmin" #actions>
                <UiButton variant="accent" data-testid="kosong-tambah" @click="tambahOpen = true">
                  <template #icon-left><Plus class="h-4 w-4" aria-hidden="true" /></template>
                  Data Pegawai
                </UiButton>
              </template>
            </UiStateMessage>
          </template>
        </PegawaiTable>

        <!-- CR-217 (H5): pemilih jumlah baris di kaki tabel, di samping paginasi. -->
        <!-- R1: satu baris di ≥ lg (pemilih baris · "Menampilkan …" · paginasi); label hanya tampil mulai xl. -->
        <div v-if="!failure && (loading || total > 0)" class="flex flex-col gap-3 px-5 lg:flex-row lg:items-center" data-testid="pegawai-kaki">
          <div class="flex shrink-0 items-center gap-2">
            <span class="text-[0.8125rem] leading-5 text-v5-text-secondary lg:hidden xl:inline" aria-hidden="true" data-testid="label-per-halaman">Baris per halaman</span>
            <div class="w-24 lg:w-20 xl:w-24"><UiSelect v-model="perPage" :options="PER_PAGE_OPTIONS" placeholder="10" aria-label="Baris per halaman" data-testid="pegawai-per-halaman" /></div>
          </div>
          <div class="min-w-0 flex-1"><UiPagination v-model:page="page" :per-page="barisPerHalaman" :total="total" /></div>
        </div>
      </div>
    </UiCard>
    </div>

    <UiDrawer v-if="bolehFilter" v-model:open="panelOpen" title="Filter" testid="filter-panel" :dirty="false">
      <template v-if="bolehLanjutan" #tabs>
        <UiTabs v-model="tab" :items="TAB" aria-label="Jenis filter" />
      </template>

      <!-- R1 (C2): kedua tab tetap terpasang selama panel terbuka (v-show), supaya kriteria yang sedang diisi tidak
           hilang saat berpindah tab. -->
      <PegawaiFilterPanel v-show="tab === 'cepat'" ref="panelCepat" v-model="draf" />
      <div v-if="bolehLanjutan && pernahLanjutan" v-show="tab === 'lanjutan'" class="space-y-4">
        <UiNotice v-if="galatCari" tone="danger" data-testid="pencarian-galat">{{ galatCari }}</UiNotice>
        <UiNotice tone="info" data-testid="pencarian-info">
          Pencarian lanjutan hanya menampilkan pegawai aktif; filter dan pencarian biasa tidak dipakai.
        </UiNotice>
        <PencarianLanjutanPanel ref="panelLanjutan" :form-id="idFormLanjutan" :awal="kriteria" :errors="galatKriteria" @cari="cariLanjutan" />
      </div>

      <template #footer>
        <template v-if="tab === 'cepat'">
          <UiButton variant="secondary" data-testid="filter-reset-draf" @click="resetDraf">Reset</UiButton>
          <UiButton data-testid="filter-terapkan" @click="terapkan">Terapkan</UiButton>
        </template>
        <template v-else>
          <UiButton variant="secondary" data-testid="pencarian-reset" @click="panelLanjutan?.reset()">Reset</UiButton>
          <UiButton type="submit" :form="idFormLanjutan" :loading="loading" data-testid="pencarian-cari">Cari</UiButton>
        </template>
      </template>
    </UiDrawer>

    <TambahPegawaiDialog v-if="isSuperAdmin" v-model:open="tambahOpen" @created="onCreated" />

    <ConfirmDialog
      :open="deleteOpen"
      title="Hapus pegawai?"
      :description="deleting ? teksKonfirmasiHapusPegawai(fullName(deleting), deleting.nip) : ''"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (deleteOpen = v)"
      @confirm="confirmDelete"
    />
  </RedesignShell>
</template>
