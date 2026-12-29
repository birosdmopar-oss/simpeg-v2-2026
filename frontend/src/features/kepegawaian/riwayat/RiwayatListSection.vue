<script setup lang="ts">
/**
 * Tab riwayat engine berbentuk daftar: kartu dengan judul, pencarian, tombol "+ Tambah …", tabel (kolom dari
 * konfigurasi jenis + badge status verifikasi + kolom Aksi), paginasi, dialog tambah/ubah, proses (Setujui/Tolak),
 * dan konfirmasi hapus. Data dari `GET pegawai/{nip}/riwayat/{jenis}`.
 *
 * Hak aksi HANYA dari descriptor tab (`can_create/can_edit/can_delete/can_process`); penguncian per baris (mis. baris
 * Disetujui untuk UL_PEGAWAI) ditegakkan server — galatnya ditampilkan. Aksi baris lewat menu ⋮ (AGENTS.md §1):
 * Edit → Setujui/Tolak → Lampiran → Hapus. "Lampiran" (jenis berlampiran) membuka ArsipTable per kode `jenis_rwy`.
 *
 * Jenis tanpa `fields` di konfigurasinya (mis. `skp-periodik` sampai Definisi-nya ditetapkan) tidak menampilkan
 * Tambah/Edit walaupun descriptor mengizinkan — tidak ada isian yang bisa dikirim.
 *
 * Role di `config.pilihStatusSaatUbah` (KP/KGB/Pendidikan role 1, ikut legacy) mendapat isian `status` di form Edit
 * (bawaan Disetujui, sama dengan form legacy) dan `reason_note` yang wajib bila memilih Ditolak; role lain tidak
 * mengirim status (server menghitungnya).
 *
 * CR-231 (P2-a Riwayat V5, Figma Flow 03–06): header kolom `UiSortableTh`, memuat = `UiTableSkeleton`, kosong = `UiStateMessage`
 * di badan tabel, galat = `UiStateMessage` + "Coba lagi" (+ "Hubungi Halo Simpeg" bagi role Halo, P-24), hasil
 * simpan/hapus/proses = toast (teks main), badge "Hanya lihat" bila descriptor tidak memberi aksi apa pun, dialog form V5.
 * Pegawai (role 2/6/7) yang menyimpan = pengajuan (alur SelfService, status Menunggu): dikonfirmasi dulu (P-15).
 */
import { Eye, LifeBuoy, Plus, RotateCw } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { UL_PEGAWAI } from '@/features/auth/types'
import { HALO_ROLES } from '@/features/halo-simpeg/constants'

import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'
import { approvalRowActions, type ApprovalAksi, type ApprovalPayload } from '@/shared/components/approvalActions'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import StatusBadge from '@/shared/components/StatusBadge.vue'
import {
  UiBadge,
  UiButton,
  UiCard,
  UiPagination,
  UiSearchInput,
  UiSortableTh,
  UiStateMessage,
  UiTableSkeleton,
  tipeStateKegagalan,
  useToast,
  type StateMessageType,
} from '@/shared/ui'

import { galatKonflikProses } from '../kunciPengajuan'
import { describeApiError, splitValidationErrors, type ApiFailure, type RiwayatValidationErrors } from '../services/apiErrors'
import { lampiranService } from '../services/lampiran.service'
import { STATUS_RIWAYAT, STATUS_RIWAYAT_LABELS, type JenisEngine, type RiwayatRow, type RiwayatTabDescriptor } from '../types'

import RiwayatFormDialog from './RiwayatFormDialog.vue'
import BerkasKolomDialog from './BerkasKolomDialog.vue'
import KeluargaAnakDialog from './KeluargaAnakDialog.vue'
import RiwayatDetailDialog from './RiwayatDetailDialog.vue'
import RiwayatLampiranDialog from './RiwayatLampiranDialog.vue'
import { formatRibuan, A, S, type ColumnDef, type FieldDef, type RiwayatJenisConfig } from './riwayat.config'
import { adaBerkas } from './penandaBerkas'
import { riwayatService, type BerkasMap, type RiwayatValues } from './riwayat.service'
import { arahBerikut, urutkanBaris, type ArahUrut } from './riwayatUrut'

const props = withDefaults(defineProps<{ nip: string; config: RiwayatJenisConfig; descriptor: RiwayatTabDescriptor; muatUlang?: number }>(), { muatUlang: 0 })
/** CR-361: data jenis ini berubah dari bagian ini (bagian lain berjenis sama memuat ulang). */
const emit = defineEmits<{ berubah: [] }>()

const PER_PAGE = 5

/**
 * Isian status form Edit untuk role pemilih status (nilai = kolom `status`; Diproses tidak ditawarkan selama flag
 * nonaktif) + alasan yang wajib bila memilih Ditolak (engine-v1 MAKE-005: 422 `errors.reason_note`, maks 255 byte).
 */
const STATUS_FIELDS: FieldDef[] = [
  S(
    'status',
    'Status',
    [STATUS_RIWAYAT.DISETUJUI, STATUS_RIWAYAT.DITOLAK, STATUS_RIWAYAT.MENUNGGU].map((v) => ({ value: String(v), label: STATUS_RIWAYAT_LABELS[v] })),
    { required: true },
  ),
  A('reason_note', 'Alasan Penolakan', { required: true, max: 255, showWhen: { field: 'status', in: [String(STATUS_RIWAYAT.DITOLAK)] } }),
]

const auth = useAuthStore()
const toast = useToast()

const jenis = computed(() => props.config.jenis as JenisEngine)

const rows = ref<RiwayatRow[]>([])
const loading = ref(true)
const failure = ref<ApiFailure | null>(null)
const search = ref('')
const page = ref(1)

const formOpen = ref(false)
const editing = ref<RiwayatRow | null>(null)
const saving = ref(false)
const formErrors = ref<RiwayatValidationErrors | null>(null)
/** Jumlah lampiran tersimpan per kode wajib baris yang sedang diedit (untuk wajib-saat-ubah legacy). */
const lampiranTersimpan = ref<Record<number, number>>({})

const lampiranRow = ref<RiwayatRow | null>(null)
const lampiranOpen = ref(false)
/** CR-350 (Q-350-1): baris yang dibuka di dialog baca-saja "Lihat detail". */
const detailRow = ref<RiwayatRow | null>(null)
const detailOpen = ref(false)

const anakRow = ref<RiwayatRow | null>(null)
const anakOpen = ref(false)

const berkasRow = ref<RiwayatRow | null>(null)
const berkasOpen = ref(false)

/** Kolom berkas yang sudah terisi pada baris yang diedit (tidak diwajibkan lagi). */
const kolomTerisi = computed<Record<string, boolean>>(() =>
  Object.fromEntries(berkasKolom.value.map((b) => [b.kolom, adaBerkas(editing.value?.[b.kolom])])),
)

const deleting = ref<RiwayatRow | null>(null)
/** Dipisah dari baris terpilih: klik konfirmasi menutup dialog SEBELUM handler confirm jalan. */
const deleteOpen = ref(false)

const processing = ref<RiwayatRow | null>(null)
const processOpen = ref(false)
const processMode = ref<ApprovalAksi>('setujui')
const processBusy = ref(false)
const processError = ref('')

// Jenis tanpa isian tetapi ber-berkas kolom (mis. SKP periodik) tetap punya Edit (unggah berkas), tidak punya Tambah.
const punyaIsian = computed(() => props.config.fields.length > 0)
const berkasKolom = computed(() => props.config.berkasKolom ?? [])
const canCreate = computed(() => props.descriptor.can_create && punyaIsian.value)
const canEdit = computed(() => props.descriptor.can_edit && (punyaIsian.value || berkasKolom.value.length > 0))
const hasLampiran = computed(() => props.config.lampiran.length > 0)
const hasActions = computed(
  () => canEdit.value || props.descriptor.can_delete || props.descriptor.can_process || hasLampiran.value || Boolean(props.config.kelolaAnak) || berkasKolom.value.length > 0,
)

const pilihStatus = computed(() => editing.value !== null && auth.role !== null && (props.config.pilihStatusSaatUbah ?? []).includes(auth.role))
const formFields = computed<FieldDef[]>(() => (pilihStatus.value ? [...STATUS_FIELDS, ...props.config.fields] : props.config.fields))
const fieldNames = computed(() => formFields.value.map((f) => f.name))

const rowId = (row: RiwayatRow): string => String(row[props.config.primaryKey] ?? '')
const rowStatus = (row: RiwayatRow): number => Number(row.status ?? STATUS_RIWAYAT.MENUNGGU)

let requestId = 0
async function load(): Promise<void> {
  const current = ++requestId
  loading.value = true
  failure.value = null
  try {
    const result = await riwayatService.list(props.nip, jenis.value)
    if (current !== requestId) return
    rows.value = result
    page.value = Math.min(page.value, Math.max(1, Math.ceil(filtered.value.length / PER_PAGE))) // CR-378
  } catch (error) {
    if (current !== requestId) return
    rows.value = []
    failure.value = describeApiError(error)
  } finally {
    if (current === requestId) loading.value = false
  }
}
onMounted(load)
watch(
  () => [props.nip, props.config.jenis],
  () => {
    page.value = 1
    search.value = ''
    void load()
  },
)
watch(() => props.muatUlang, () => void load())
watch(search, () => (page.value = 1))

const filtered = computed(() => {
  const needle = search.value.trim().toLowerCase()
  if (!needle) return rows.value
  return rows.value.filter((r) => props.config.columns.some((c) => cell(r, c).toLowerCase().includes(needle)))
})
/**
 * Urutan klik header (CR-049 D-F7; CR-309): null = urutan bawaan server. Siklus klik kolom yang sama: naik → turun →
 * kembali ke urutan server; kolom lain mulai dari naik. Keadaan ini milik satu bagian (satu instans komponen), jadi urutan
 * bagian lain tidak terpengaruh.
 */
const urut = ref<{ key: string; arah: ArahUrut } | null>(null)
/** Kolom Status (badge) ikut bisa diurutkan menurut labelnya. */
const KOLOM_STATUS = '__status'

const urutAktif = (key: string): boolean => urut.value?.key === key
const urutArah = (): 'asc' | 'desc' => (urut.value?.arah === 'descending' ? 'desc' : 'asc')

function urutkan(key: string): void {
  const arah = arahBerikut(urut.value?.key === key ? urut.value.arah : null)
  urut.value = arah === null ? null : { key, arah }
  page.value = 1
}

const sorted = computed(() => {
  const u = urut.value
  if (!u) return filtered.value
  if (u.key === KOLOM_STATUS) {
    const label = (r: RiwayatRow): string => STATUS_RIWAYAT_LABELS[rowStatus(r) as keyof typeof STATUS_RIWAYAT_LABELS] ?? String(rowStatus(r))
    return urutkanBaris(filtered.value, { jenis: 'text', mentah: label, tampil: label }, u.arah)
  }
  const col = props.config.columns.find((c) => c.key === u.key)
  if (!col) return filtered.value
  // Jenis nilai per kolom (`ColumnDef.sort`): tanggal dari nilai mentah ISO, angka, golongan, atau teks tampilan. Kolom
  // berkode (`options`) diurutkan menurut labelnya. Kosong selalu di akhir.
  const jenisUrut = col.options ? 'text' : (col.sort ?? (col.format === 'date' ? 'date' : 'text'))
  return urutkanBaris(filtered.value, { jenis: jenisUrut, mentah: (r) => r[col.key], tampil: (r) => cell(r, col) }, u.arah)
})
const paged = computed(() => sorted.value.slice((page.value - 1) * PER_PAGE, page.value * PER_PAGE))

function cell(row: RiwayatRow, col: ColumnDef): string {
  const raw = row[col.key]
  if (raw === null || raw === undefined || raw === '') return '—'
  const value = String(raw)
  if (col.options) return col.options.find((o) => o.value === value)?.label ?? value
  if (col.format === 'date') {
    const d = new Date(`${value.slice(0, 10)}T00:00:00`)
    return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
  }
  if (col.format === 'ribuan') return formatRibuan(value)
  return value
}

function rowLabel(row: RiwayatRow): string {
  // CR-049 D-F12: kolom penamaan per jenis (`labelKolom`), bawaan kolom pertama.
  const kunci = props.config.labelKolom ?? props.config.columns.slice(0, 1).map((c) => c.key)
  const teks = kunci
    .map((k) => props.config.columns.find((c) => c.key === k) ?? { key: k, label: k })
    .map((c) => cell(row, c))
    .filter((t) => t && t !== '—')
  return teks.length ? teks.join(' — ') : props.config.title
}

/** Baris Disetujui terkunci untuk role pengguna (salinan aturan Definisi di konfigurasi jenis). */
function terkunci(row: RiwayatRow, roles: readonly number[] | undefined): boolean {
  return rowStatus(row) === STATUS_RIWAYAT.DISETUJUI && auth.role !== null && (roles ?? []).includes(auth.role)
}

/**
 * CR-228 (K4): baris Menunggu/Diproses sedang ditinjau admin → isi tidak bisa diubah siapa pun; lampiran dan anak hanya
 * boleh ditambah/diubah PEMILIK (UL_PEGAWAI, putusan S-2; versi baris naik sehingga admin yang membuka lebih dulu mendapat 409).
 * Admin tetap boleh MELIHAT/mengunduh lampiran, anak, dan berkas sebelum memutus: dialognya dibuka dalam mode baca
 * (`bacaSaja`, tanpa unggah/hapus/tambah/ubah).
 */
// Hanya alur `self-service` dikunci BE (KunciPengajuan); alur `admin` dan tab tanpa alur (null/tanpa nilai) tidak.
const sedangDitinjau = (row: RiwayatRow): boolean =>
  props.descriptor.alur === 'self-service' && (rowStatus(row) === STATUS_RIWAYAT.MENUNGGU || rowStatus(row) === STATUS_RIWAYAT.DIPROSES)
const pemilik = computed(() => auth.role !== null && UL_PEGAWAI.includes(auth.role))
/** Admin pada baris yang sedang ditinjau: lampiran/anak hanya dilihat/diunduh. */
const bacaSaja = (row: RiwayatRow | null): boolean => row !== null && sedangDitinjau(row) && !pemilik.value

function rowActions(row: RiwayatRow): RowAction[] {
  const busy = processBusy.value && processing.value === row
  const ditinjau = sedangDitinjau(row)
  return [
    { key: 'edit', label: 'Edit', hidden: !canEdit.value, disabled: ditinjau || terkunci(row, props.config.kunciUbahDisetujuiRole) },
    // CR-350 (putusan Horii Q-350-1): dialog baca-saja, sesudah Edit (AGENTS §1), untuk semua yang boleh melihat jenis.
    { key: 'detail', label: 'Lihat detail', icon: Eye, hidden: props.config.fields.length === 0 },
    ...approvalRowActions({ canProcess: props.descriptor.can_process, status: rowStatus(row), busy }),
    { key: 'lampiran', label: 'Lampiran', hidden: !hasLampiran.value },
    { key: 'anak', label: 'Anak', hidden: !props.config.kelolaAnak },
    { key: 'berkas', label: 'Berkas', hidden: berkasKolom.value.length === 0 },
    { key: 'hapus', label: 'Hapus', danger: true, hidden: !props.descriptor.can_delete, disabled: terkunci(row, props.config.kunciHapusDisetujuiRole) },
  ]
}

function openCreate(): void {
  editing.value = null
  formErrors.value = null
  formOpen.value = true
}

async function muatLampiranTersimpan(row: RiwayatRow): Promise<void> {
  const id = rowId(row)
  const hasil: Record<number, number> = {}
  await Promise.all(
    props.config.lampiran
      .filter((def) => def.wajib)
      .map(async (def) => {
        try {
          hasil[def.id_riwayat] = (await lampiranService.list(props.nip, { id_riwayat: def.id_riwayat, id_entri: id })).length
        } catch {
          // Tidak diketahui → tidak diwajibkan di form; server tetap menegakkan (422 berkas.<id>).
        }
      }),
  )
  if (editing.value === row) lampiranTersimpan.value = hasil
}

/** CR-350: chip lampiran di dialog detail → tutup detail, buka dialog Lampiran baris yang sama. */
function lampiranDariDetail(): void {
  const row = detailRow.value
  detailOpen.value = false
  if (!row) return
  lampiranRow.value = row
  lampiranOpen.value = true
}

function onAction(key: string, row: RiwayatRow): void {
  if (key === 'edit') {
    editing.value = row
    formErrors.value = null
    lampiranTersimpan.value = {}
    formOpen.value = true
    void muatLampiranTersimpan(row)
  } else if (key === 'detail') {
    detailRow.value = row
    detailOpen.value = true
  } else if (key === 'lampiran') {
    lampiranRow.value = row
    lampiranOpen.value = true
  } else if (key === 'anak') {
    anakRow.value = row
    anakOpen.value = true
  } else if (key === 'berkas') {
    berkasRow.value = row
    berkasOpen.value = true
  } else if (key === 'setujui' || key === 'tolak') {
    processing.value = row
    processMode.value = key
    processError.value = ''
    processOpen.value = true
  } else if (key === 'hapus') {
    deleting.value = row
    deleteOpen.value = true
  }
}

/** Pratinjau isian turunan form tambah (MAKE-017) — hanya saat tambah dan jenis punya `pratinjau`. */
const pratinjauForm = computed(() =>
  props.config.pratinjau && !editing.value
    ? { def: props.config.pratinjau, muat: (query: Record<string, string>) => riwayatService.pratinjau(props.nip, jenis.value, query) }
    : null,
)

const initialValues = computed<Record<string, string> | null>(() => {
  const row = editing.value
  if (!row) return null
  const values = Object.fromEntries(props.config.fields.map((f) => [f.name, row[f.name] === null || row[f.name] === undefined ? '' : String(row[f.name])]))
  // Form legacy memilih "Disetujui" sebagai bawaan isian status (kp/form.php, kgb/form.php).
  return pilihStatus.value ? { status: String(STATUS_RIWAYAT.DISETUJUI), reason_note: '', ...values } : values
})

/** P-15: pegawai (UL_PEGAWAI 2/6/7) menyimpan = pengajuan (AlurRiwayat SelfService → Menunggu); admin langsung tersimpan. */
const mengajukan = computed(() => auth.role !== null && (UL_PEGAWAI as readonly number[]).includes(auth.role))
const ajukanOpen = ref(false)
let tertunda: [Record<string, string>, BerkasMap, Record<string, string[]>] | null = null

function onSubmit(teks: Record<string, string>, berkas: BerkasMap, jamak: Record<string, string[]> = {}): void {
  if (mengajukan.value) {
    tertunda = [teks, berkas, jamak]
    ajukanOpen.value = true
    return
  }
  void simpan(teks, berkas, jamak)
}

/**
 * Batal/Esc mengosongkan nilai tertunda. Radix `AlertDialogAction` menutup dialog (update:open false) SEBELUM `confirm`
 * dipancarkan pada klik yang sama, jadi pengosongan ditunda ke akhir event agar "Ya, ajukan" tetap mendapat nilainya.
 */
function onAjukanOpen(v: boolean): void {
  ajukanOpen.value = v
  if (!v) setTimeout(() => {
    if (!ajukanOpen.value) tertunda = null
  }, 0)
}

function onAjukan(): void {
  ajukanOpen.value = false
  const kirim = tertunda
  tertunda = null
  if (kirim) void simpan(...kirim)
}

async function simpan(teks: Record<string, string>, berkas: BerkasMap, jamak: Record<string, string[]> = {}): Promise<void> {
  saving.value = true
  formErrors.value = null
  // Nilai multiselect (MAKE-018) digabung ke payload sebagai array ID.
  const values: RiwayatValues = { ...teks, ...jamak }
  try {
    if (editing.value) await riwayatService.update(props.nip, jenis.value, rowId(editing.value), formFields.value, values, berkas)
    else await riwayatService.create(props.nip, jenis.value, formFields.value, values, berkas)
    formOpen.value = false
    page.value = 1
    if (mengajukan.value) toast.success(`Data ${props.config.singular} diajukan dan menunggu persetujuan admin.`, { title: 'Pengajuan terkirim' })
    else toast.success(`Data ${props.config.singular} tersimpan.`)
    emit('berubah')
    await load()
  } catch (error) {
    const split = splitValidationErrors(
      error,
      [...fieldNames.value, ...berkasKolom.value.map((b) => `berkas.${b.kolom}`)],
      props.config.lampiran.map((l) => l.id_riwayat),
    )
    const failed = describeApiError(error)
    formErrors.value = failed.kind === 'validation' ? { ...split, kind: 'validation' } : { fields: {}, berkas: {}, general: [failed.message], kind: failed.kind }
  } finally {
    saving.value = false
  }
}

/** CR-396 (U-58): Jumlah Anak ikut berubah, jadi bagian lain berjenis sama (kartu dan panel riwayat) juga memuat ulang. */
function onAnakBerubah(): void {
  emit('berubah')
  void load()
}

async function confirmDelete(): Promise<void> {
  deleteOpen.value = false
  const row = deleting.value
  if (!row) return
  try {
    await riwayatService.remove(props.nip, jenis.value, rowId(row))
    toast.success(`Data ${rowLabel(row)} dihapus.`)
    emit('berubah')
    await load()
    if (page.value > 1 && paged.value.length === 0) page.value -= 1
  } catch (error) {
    toast.error(describeApiError(error).message)
  }
}

async function onProcess(payload: ApprovalPayload): Promise<void> {
  const row = processing.value
  if (!row) return
  processBusy.value = true
  processError.value = ''
  try {
    await riwayatService.process(props.nip, jenis.value, rowId(row), { ...payload, versi: (row.updated_at as string | null | undefined) ?? null })
    processOpen.value = false
    toast.success(payload.aksi === 'setujui' ? `Data ${rowLabel(row)} disetujui.` : `Data ${rowLabel(row)} ditolak.`)
    emit('berubah')
    await load()
  } catch (error) {
    const konflik = galatKonflikProses(error)
    if (konflik) {
      // CR-228: 409 (sudah diproses/berubah) atau 404 (ditarik pemilik) → toast berpesan server + muat ulang daftar.
      processOpen.value = false
      toast.error(konflik.pesan)
      await load()
      return
    }
    const split = splitValidationErrors(error, ['reason_note', 'aksi'])
    processError.value = split.fields.reason_note ?? split.general[0] ?? describeApiError(error).message
  } finally {
    processBusy.value = false
  }
}

const colspan = computed(() => props.config.columns.length + 1 + (hasActions.value ? 1 : 0))

/** CR-231 (a6-1): tanpa aksi apa pun dari descriptor → badge "Hanya lihat". */
const hanyaLihat = computed(
  () => !props.descriptor.can_create && !props.descriptor.can_edit && !props.descriptor.can_delete && !props.descriptor.can_process,
)
const failureType = computed<StateMessageType>(() => {
  switch (failure.value?.kind) {
    case 'forbidden':
      return 'no-permission'
    case 'not-found':
      return 'no-result'
    default:
      return tipeStateKegagalan(failure.value?.kind ?? 'other')
  }
})
const bisaCobaLagi = computed(() => failure.value?.kind === 'other' || failure.value?.kind === 'network')
const bisaHalo = computed(() => bisaCobaLagi.value && auth.role !== null && HALO_ROLES.includes(auth.role))

/** CR-395 (U-31): riwayat berkolom banyak (mis. Jabatan) dipadatkan supaya No. SK dan Status terbaca di laptop. */
const KOLOM_BANYAK = 8
// CR-350 (Figma `2909:182918`): header tabel riwayat berlatar primary-subtle seperti frame Kelola Data V2.
const TH = 'bg-brand-secondary px-5 pb-3 pt-4 align-bottom text-[0.8125rem] font-semibold text-v5-text shadow-[inset_0_-1px_0_rgb(226_232_240)]'
</script>

<template>
  <div class="space-y-4" :data-testid="`riwayat-section-${config.jenis}`">
    <UiCard :title="config.title" :subtitle="config.subtitle" flush actions-full>
      <template #actions>
        <!-- CR-269 (perintah Horii 14-12): kotak cari sejajar judul kartu (slot actions), bukan baris sendiri; di layar
             sempit turun di bawah judul dengan lebar penuh. Disembunyikan saat gagal memuat (pola CR-268). -->
        <div v-if="!failure" class="w-full sm:w-64" data-testid="riwayat-cari">
          <UiSearchInput v-model="search" :placeholder="`Cari ${config.title.toLowerCase()}...`" :label="`Cari ${config.title.toLowerCase()}`" />
        </div>
        <UiBadge v-if="hanyaLihat" tone="neutral" data-testid="riwayat-hanya-lihat">Hanya lihat</UiBadge>
        <UiButton v-if="canCreate" data-testid="riwayat-add" @click="openCreate">
          <template #icon-left><Plus class="h-4 w-4" aria-hidden="true" /></template>
          Tambah {{ config.singular }}
        </UiButton>
      </template>

      <div v-if="failure" class="mt-3 border-t border-slate-200" data-testid="riwayat-failure" :data-kind="failure.kind">
        <UiStateMessage :type="failureType" :title="failure.message" compact>
          <template v-if="bisaCobaLagi" #actions>
            <UiButton variant="primary" data-testid="riwayat-retry" @click="load">
              <template #icon-left><RotateCw class="h-4 w-4" aria-hidden="true" /></template>
              Coba lagi
            </UiButton>
            <UiButton v-if="bisaHalo" variant="primary" appearance="ghost" :to="{ name: 'halo-simpeg' }" data-testid="riwayat-halo">
              <template #icon-left><LifeBuoy class="h-4 w-4" aria-hidden="true" /></template>
              Hubungi Halo Simpeg
            </UiButton>
          </template>
        </UiStateMessage>
      </div>

      <template v-else>
        <!-- CR-231 R1: jumlah hasil diumumkan pembaca layar (pengganti penghitung "N data" yang terlihat). -->
        <p class="sr-only" aria-live="polite" data-testid="riwayat-jumlah">{{ filtered.length }} data</p>

        <div class="scrollbar-slim mt-3 overflow-x-auto border-t border-slate-200">
          <table class="tabel-rapat w-full min-w-[40rem] border-collapse text-left text-body1" :class="{ 'tabel-padat': config.columns.length >= KOLOM_BANYAK }" data-testid="riwayat-table">
            <thead>
              <tr>
                <UiSortableTh
                  v-for="col in config.columns"
                  :key="col.key"
                  :class="TH"
                  :label="col.label"
                  :active="urutAktif(col.key)"
                  :order="urutArah()"
                  :testid="`riwayat-sort-${col.key}`"
                  @sort="urutkan(col.key)"
                />
                <UiSortableTh
                  :class="TH"
                  label="Status"
                  :active="urutAktif(KOLOM_STATUS)"
                  :order="urutArah()"
                  testid="riwayat-sort-status"
                  @sort="urutkan(KOLOM_STATUS)"
                />
                <th v-if="hasActions" scope="col" :class="[TH, 'sticky right-0 text-right']">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-if="loading">
                <td :colspan="colspan" class="p-0" data-testid="riwayat-loading">
                  <UiTableSkeleton :rows="PER_PAGE" :cols="Math.min(colspan, 6)" :label="`Memuat ${config.title.toLowerCase()}`" />
                </td>
              </tr>
              <tr v-else-if="filtered.length === 0">
                <td :colspan="colspan" class="p-0" data-testid="riwayat-empty">
                  <UiStateMessage
                    :type="search ? 'no-result' : 'no-data'"
                    :title="search ? 'Tidak ada data yang cocok' : `Belum ada ${config.title.toLowerCase()}`"
                    :description="canCreate && !search ? `Gunakan &quot;Tambah ${config.singular}&quot; untuk menambahkan.` : ''"
                    compact
                  />
                </td>
              </tr>
              <template v-else>
                <tr v-for="row in paged" :key="rowId(row)" class="transition-colors hover:bg-slate-50/70" :data-testid="`riwayat-row-${rowId(row)}`">
                  <td v-for="col in config.columns" :key="col.key" class="px-5 py-4 text-[0.875rem] text-v5-text" :class="{ 'min-w-[4rem] [overflow-wrap:anywhere]': col.key === 'no_sk' }"><template v-if="col.key === 'no_sk'"><template v-for="(bagian, i) in cell(row, col).split('/')" :key="i"><template v-if="i">/<wbr /></template>{{ bagian }}</template></template><template v-else>{{ cell(row, col) }}</template></td>
                  <td class="px-5 py-4">
                    <StatusBadge :status="rowStatus(row)" />
                    <p v-if="rowStatus(row) === STATUS_RIWAYAT.DITOLAK && row.reason_note" class="mt-1 max-w-56 text-caption text-v5-text-muted">
                      {{ row.reason_note }}
                    </p>
                  </td>
                  <td v-if="hasActions" class="sticky right-0 bg-white px-5 py-4 text-right">
                    <RowActionsMenu
                      :actions="rowActions(row)"
                      :label="`Aksi untuk ${rowLabel(row)}`"
                      :testid="`riwayat-actions-${rowId(row)}`"
                      @select="(key) => onAction(key, row)"
                    />
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <div class="border-t border-slate-200 px-5 py-4"><UiPagination v-model:page="page" :per-page="PER_PAGE" :total="filtered.length" /></div>
      </template>
    </UiCard>

    <RiwayatFormDialog
      v-model:open="formOpen"
      :config="config"
      :fields="formFields"
      :initial="initialValues"
      :baris="editing"
      :pratinjau="pratinjauForm"
      :lampiran-tersimpan="lampiranTersimpan"
      :kolom-terisi="kolomTerisi"
      :server-errors="formErrors"
      :busy="saving"
      @submit="onSubmit"
    />

    <RiwayatDetailDialog v-model:open="detailOpen" :config="config" :row="detailRow" :ada-lampiran="hasLampiran" @lampiran="lampiranDariDetail" />

    <RiwayatLampiranDialog
      v-if="lampiranRow"
      v-model:open="lampiranOpen"
      :nip="nip"
      :config="config"
      :descriptor="descriptor"
      :id-entri="rowId(lampiranRow)"
      :subject="rowLabel(lampiranRow)"
      :baca-saja="bacaSaja(lampiranRow)"
      :nilai="lampiranRow"
      :ringkasan="config.columns.map((c) => ({ label: c.label, nilai: cell(lampiranRow!, c) }))"
    />

    <KeluargaAnakDialog
      v-if="anakRow"
      v-model:open="anakOpen"
      :nip="nip"
      :id-keluarga="rowId(anakRow)"
      :subject="rowLabel(anakRow)"
      :izin-ubah="descriptor.can_edit && !bacaSaja(anakRow)"
      :terkunci-ubah="terkunci(anakRow, config.kunciUbahDisetujuiRole)"
      :terkunci-hapus="terkunci(anakRow, config.kunciHapusDisetujuiRole)"
      @changed="onAnakBerubah"
    />

    <BerkasKolomDialog
      v-if="berkasRow"
      v-model:open="berkasOpen"
      :nip="nip"
      :jenis="jenis"
      :id-baris="rowId(berkasRow)"
      :row="berkasRow"
      :berkas="berkasKolom"
      :subject="rowLabel(berkasRow)"
    />

    <ApprovalDialog
      v-model:open="processOpen"
      :mode="processMode"
      :subject="processing ? rowLabel(processing) : ''"
      :loading="processBusy"
      :error="processError"
      @confirm="onProcess"
    />

    <ConfirmDialog
      :open="deleteOpen"
      :title="`Hapus ${config.singular}?`"
      :description="deleting ? `Data ${rowLabel(deleting)} akan dihapus.` : ''"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (deleteOpen = v)"
      @confirm="confirmDelete"
    />

    <ConfirmDialog
      :open="ajukanOpen"
      :title="editing ? 'Ajukan perubahan data?' : 'Ajukan penambahan riwayat?'"
      description="Perubahan diajukan dan berlaku setelah disetujui admin."
      confirm-label="Ya, ajukan"
      tone="confirmation"
      @update:open="onAjukanOpen"
      @confirm="onAjukan"
    />
  </div>
</template>
