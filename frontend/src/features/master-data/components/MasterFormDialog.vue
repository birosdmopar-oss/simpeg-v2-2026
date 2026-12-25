<script setup lang="ts">
/**
 * Form tambah/edit master generik (Modul G) — Radix Vue Dialog + VeeValidate/Zod. Field dibangun dari metadata
 * master: kode (hanya saat tambah dan hanya master ber-kode manual; kode tidak bisa diubah), induk (dropdown
 * berjenjang), nama, kolom tambahan legacy (kd_area, kd_pos, status_pegawai, ...), urutan.
 * Error 422 backend (keunikan kode/nama, induk non-aktif) dipetakan ke field.
 * Field yang tidak dikirim di list admin (`listExclude`, mis. isi artikel FAQ bertipe html) dimuat dari detail
 * sebelum form edit bisa disimpan, agar nilainya tidak terkirim kosong.
 * CR-009: field `ref` = dropdown dari `{entity}/options` (berjenjang lewat `depends_on`: memilih induk mengosongkan &
 * memuat ulang turunannya; nilai tersimpan yang kini non-aktif tetap tampil sebagai pilihan bertanda), field
 * `boolean` = checkbox 1/0, field angka memakai batas min/max meta, dan urutan mode manual (nilai tetap, entri lain
 * tidak bergeser, dibatasi `order_max`).
 * CR-010 (kantor, DBV-003): field ref ber-`allow_system` mendapat pilihan LAIN-LAIN (kode `system_ids` master rujukan,
 * di akhir daftar seperti legacy). Memilih LAIN-LAIN mengisi LAIN-LAIN di semua level turunan; level di bawah
 * LAIN-LAIN terkunci pada LAIN-LAIN tanpa memanggil API. Field ber-`other_for` hanya tampil (dan wajib) bila field
 * ref-nya LAIN-LAIN; saat disembunyikan nilainya dikosongkan.
 * CR-026 (kelas jabatan, DBV-008): master `code_as_name` (kode = nama) hanya punya input kode (berlabel nama master,
 * dibatasi `id_range`) saat tambah dan tanpa input nama; nilai nama terkirim = kode, jadi kode tidak berubah saat edit.
 *
 * CR-198 (V5): kerangka UiFormDialog (640; 800 bila ada field html) dengan field `layout="inline"` (label kiri 180 px,
 * bertumpuk < 640 px); field html, textarea lebar, dan grup checkbox tetap bertumpuk selebar form. Judul edit
 * "Ubah <label>" (K7), tombol "Simpan" + spinner saat menyimpan. Field, placeholder berjenjang (K13), aturan wajib, galat
 * 422 per field + notice inline, dan teks lain tetap main.
 */
import { toTypedSchema } from '@vee-validate/zod'
import { type TypedSchema, useForm } from 'vee-validate'
import { computed, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, RINGKASAN_GALAT } from '@/shared/composables/useGalatForm'
import UiButton from '@/shared/ui/UiButton.vue'
import UiFormDialog from '@/shared/ui/UiFormDialog.vue'

import { resolveAncestorPath, useCascadeOptions } from '../composables/useCascadeOptions'
import {
  ancestorChain,
  buildMasterSchema,
  fieldsMissingFromRow,
  formatMasterNumber,
  isManualOrder,
  isSystemValue,
  MASTER_SYSTEM_LABEL,
  systemIdsOf,
} from '../schemas/master.schema'
import { masterService } from '../services/master.service'
import type { MasterFieldMeta, MasterFormValues, MasterMeta, MasterOption, MasterRow } from '../types'

import CheckboxGroupField from './CheckboxGroupField.vue'

const props = defineProps<{ open: boolean; meta: MasterMeta; allMeta: MasterMeta[]; row: MasterRow | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: MasterRow] }>()

const isEdit = computed(() => props.row !== null)
const submitting = ref(false)
const formError = ref('')
/** id <form>: tombol Simpan berada di footer dialog (di luar <form>) dan mengirim lewat atribut `form`. */
const formId = `master-form-${useId()}`

const chain = computed(() => ancestorChain(props.meta, props.allMeta))
const cascade = useCascadeOptions(chain)

/** Pilihan dropdown field ref per nama field (CR-009), dari `{entity}/options?parent=<nilai depends_on>`. */
const refState = ref<Record<string, { options: MasterOption[]; loading: boolean }>>({})
const refTokens: Record<string, number> = {}
/**
 * G-03 aturan lokasi presensi (CR-031): target disimpan backend sebagai JSON array (format legacy); form tidak
 * menampilkan JSON mentah. Target lokasi/unit-satker/jenis pegawai dipilih lewat daftar centang dari endpoint options,
 * hari berlaku lewat centang Senin..Minggu (disimpan "1,3,5"). Kolom *_desc diisi backend.
 */
const isAturanLokasi = computed(() => props.meta.key === 'aturan-lokasi-presensi')
const ATURAN_TARGET_FIELDS = ['target_lp', 'target_uns', 'target_jp']
const HARI = [
  { value: '1', label: 'Senin' },
  { value: '2', label: 'Selasa' },
  { value: '3', label: 'Rabu' },
  { value: '4', label: 'Kamis' },
  { value: '5', label: 'Jumat' },
  { value: '6', label: 'Sabtu' },
  { value: '7', label: 'Minggu' },
]
/** Kode `target_uns` untuk seluruh kementerian (legacy P-5). */
const SELURUH_KEMENTERIAN = { value: '0', label: 'Seluruh Kementerian' }
/** Jenis pegawai yang tidak dapat dipilih (K-8, legacy Lm_lokasi.php:276). */
const JENIS_PEGAWAI_DIKECUALIKAN = '7'

type ChoiceOption = { value: string; label: string }
const aturanOptions = ref<Record<string, ChoiceOption[]>>({})
const aturanOptionsLoading = ref(false)
/**
 * Opsi unit/satker (D-1, ikut legacy K-7) muncul bila master unit/satker (G-02) terdaftar; tanpa master itu hanya
 * "Seluruh Kementerian" yang bisa dipilih.
 */
const unitSatkerAvailable = computed(() => props.allMeta.some((m) => m.key === 'unit' || m.key === 'satker'))

/** Nilai JSON array tersimpan → daftar teks; nilai rusak/kosong → []. */
function parseJsonList(raw: unknown): string[] {
  try {
    const parsed: unknown = JSON.parse(String(raw ?? ''))
    return Array.isArray(parsed) ? parsed.filter((v) => typeof v === 'string' || typeof v === 'number').map(String) : []
  } catch {
    return []
  }
}

function selectedTargets(field: string): string[] {
  return parseJsonList(values[field])
}

function setTargets(field: string, selected: string[]): void {
  updateField(field, selected.length > 0 ? JSON.stringify(selected) : '')
}

function selectedDays(): string[] {
  return String(values.hari_berlaku ?? '')
    .split(',')
    .filter((d) => d !== '')
}

/** Hari berlaku: angka ISO unik dan terurut (sama dengan normalisasi backend). */
function setDays(selected: string[]): void {
  updateField('hari_berlaku', [...new Set(selected)].sort().join(','))
}

/** Pilihan target + nilai tersimpan yang tidak ada di pilihan aktif (tetap tampil, bertanda, agar bisa dilepas). */
function targetOptions(field: string): ChoiceOption[] {
  const options = aturanOptions.value[field] ?? []
  const missing = selectedTargets(field)
    .filter((v) => !options.some((o) => o.value === v))
    .map((v) => ({ value: v, label: `${v} — tidak aktif / tidak dikenal` }))
  return [...options, ...missing]
}

function targetHint(field: string): string {
  if (aturanOptionsLoading.value) return 'Memuat pilihan...'
  if (field === 'target_uns' && !unitSatkerAvailable.value) {
    return 'Data unit/satker belum tersedia di SIMPEG v2; sementara hanya Seluruh Kementerian yang dapat dipilih.'
  }
  if (field === 'target_lp') return 'Hanya lokasi presensi aktif. Pilih minimal satu.'
  return 'Pilih minimal satu.'
}

async function loadAturanOptions(): Promise<void> {
  if (!isAturanLokasi.value) return
  aturanOptionsLoading.value = true
  try {
    const hasUnit = props.allMeta.some((m) => m.key === 'unit')
    const hasSatker = props.allMeta.some((m) => m.key === 'satker')
    const [locations, jenisPegawai, units, satkers] = await Promise.all([
      masterService.options('lokasi-presensi'),
      masterService.options('jenis-pegawai'),
      hasUnit ? masterService.options('unit') : Promise.resolve([]),
      hasSatker ? masterService.options('satker') : Promise.resolve([]),
    ])
    aturanOptions.value = {
      target_lp: locations.map((o) => ({ value: o.id, label: o.nama })),
      target_uns: [
        SELURUH_KEMENTERIAN,
        ...units.map((o) => ({ value: o.id, label: o.nama })),
        // Nama satker unik per unit saja: label diberi nama unit agar satker bernama sama bisa dibedakan.
        ...satkers.map((o) => {
          const unit = units.find((u) => u.id === o.parent)
          return { value: `sat_${o.id}`, label: unit ? `${o.nama} (${unit.nama})` : o.nama }
        }),
      ],
      target_jp: jenisPegawai.filter((o) => o.id !== JENIS_PEGAWAI_DIKECUALIKAN).map((o) => ({ value: o.id, label: o.nama })),
    }
  } catch (err) {
    formError.value = `Gagal memuat pilihan aturan lokasi presensi. ${isApiError(err) ? err.message : ''}`.trim()
  } finally {
    aturanOptionsLoading.value = false
  }
}

const refFields = computed(() => props.meta.fields.filter((f) => f.type === 'ref'))

/** Field ref yang bergantung langsung pada field `name` (depends_on). */
function dependentsOf(name: string): MasterFieldMeta[] {
  return refFields.value.filter((f) => f.depends_on === name)
}

const schema = computed(
  () => toTypedSchema(buildMasterSchema(props.meta, isEdit.value, props.allMeta)) as unknown as TypedSchema<MasterFormValues>,
)

const { values, handleSubmit, errors, resetForm, setFieldError, setFieldValue, submitCount } = useForm<MasterFormValues>({
  validationSchema: schema,
})

/**
 * Field di form ini tidak didaftarkan lewat useField, sehingga validasi "silent" vee-validate setelah resetForm tetap
 * mengisi `errors` untuk semua field (form baru langsung merah). Pesan hanya ditampilkan untuk field yang sudah
 * diisi/diubah pengguna, atau setelah form dikirim (termasuk error 422 dari backend).
 */
const interacted = ref(new Set<string>())

function fieldError(field: string): string | undefined {
  return submitCount.value > 0 || interacted.value.has(field) ? errors.value[field] : undefined
}

function updateField(field: string, value: string): void {
  interacted.value.add(field)
  // CR-389 (U-25): galat server (mis. "Kode 8 sudah dipakai.") tidak menempel setelah isiannya diubah.
  setFieldError(field, undefined)
  lepasBanner(field)
  setFieldValue(field, value)
}

/**
 * CR-396 (U-25): banner penolakan server hanya mengulang galat isian (mis. "Kode 5 sudah dipakai."), jadi ikut hilang setelah
 * semua isian yang ditolak diubah.
 */
let kolomBanner: string[] = []
function lepasBanner(field: string): void {
  if (!kolomBanner.includes(field)) return
  kolomBanner = kolomBanner.filter((k) => k !== field)
  if (kolomBanner.length === 0) formError.value = ''
}

const rowId = computed(() => (props.row ? String(props.row[props.meta.primary_key] ?? '') : ''))

/** Pilihan LAIN-LAIN (baris sistem master rujukan) untuk field ref ber-allow_system; null bila tidak berlaku. */
function systemOption(field: MasterFieldMeta): MasterOption | null {
  if (field.type !== 'ref' || !field.allow_system) return null
  const id = systemIdsOf(field.entity, props.allMeta)[0]
  return id ? { id, nama: MASTER_SYSTEM_LABEL, parent: null } : null
}

/** Nilai field ref `name` saat ini adalah LAIN-LAIN. */
function isSystemField(name: string): boolean {
  return isSystemValue(props.meta, name, String(values[name] ?? ''), props.allMeta)
}

/** Field `other_for` hanya tampil bila field ref-nya LAIN-LAIN; field lain selalu tampil. */
function isFieldVisible(field: MasterFieldMeta): boolean {
  return !field.other_for || isSystemField(field.other_for)
}

/** Field yang tampil; isian `other_for` hanya tampil saat wajib, jadi ditandai wajib (tanda *). */
const visibleFields = computed(() =>
  props.meta.fields.filter((field) => isFieldVisible(field)).map((field) => (field.other_for ? { ...field, required: true } : field)),
)

/** Kosongkan isian `other_for` yang tersembunyi (field ref-nya bukan lagi LAIN-LAIN). */
function clearHiddenOtherFields(): void {
  for (const field of props.meta.fields) {
    if (field.other_for && !isFieldVisible(field) && String(values[field.name] ?? '') !== '') setFieldValue(field.name, '', false)
  }
}

/** Entri berstatus 10 (Dihapus) tidak punya urutan tampil (backend menolak 422); urutan diatur setelah dipulihkan. */
const showOrder = computed(() => props.meta.has_order && String(props.row?.status ?? '') !== '10')

/** Form lebar untuk master yang punya field HTML (textarea besar + pratinjau). */
const hasHtmlField = computed(() => props.meta.fields.some((f) => f.type === 'html'))

/** Field edit yang nilainya sedang dimuat dari detail (tidak ada di baris list). */
const pendingFields = ref(new Set<string>())
const detailFailed = ref(false)
let detailToken = 0

async function loadMissingFields(row: MasterRow, missing: MasterFieldMeta[], token: number): Promise<void> {
  try {
    const full = await masterService.get(props.meta.key, String(row[props.meta.primary_key] ?? ''))
    if (token !== detailToken) return
    for (const field of missing) setFieldValue(field.name, String(full[field.name] ?? ''), false)
  } catch (err) {
    if (token !== detailToken) return
    detailFailed.value = true
    formError.value = `Gagal memuat data lengkap (${missing.map((f) => f.label).join(', ')}). ${
      isApiError(err) ? err.message : 'Tutup lalu buka kembali form ini.'
    }`
  } finally {
    if (token === detailToken) pendingFields.value = new Set()
  }
}

watch(
  () => [props.open, props.row, props.meta.key] as const,
  async ([open, row]) => {
    detailToken++
    if (!open) return
    formError.value = ''
    kolomBanner = []
    const m = props.meta
    const initial: MasterFormValues = {
      [m.primary_key]: row ? String(row[m.primary_key] ?? '') : '',
      [m.name_field]: row ? String(row[m.name_field] ?? '') : '',
    }
    if (showOrder.value) initial.order = row ? String(row.order ?? '') : ''
    for (const field of m.fields) {
      const empty = field.type === 'boolean' ? '0' : ''
      initial[field.name] = row ? String(row[field.name] ?? empty) : empty
    }
    if (m.parent) initial[m.parent.field] = row ? String(row[m.parent.field] ?? '') : ''
    // errors: {} — schema baru (computed) memicu validasi ulang; form yang baru dibuka tidak boleh langsung merah.
    resetForm({ values: initial, errors: {} })
    interacted.value = new Set()

    const missing = fieldsMissingFromRow(m, row)
    pendingFields.value = new Set(missing.map((f) => f.name))
    detailFailed.value = false
    if (row && missing.length > 0) void loadMissingFields(row, missing, detailToken)
    void initRefOptions()
    void loadAturanOptions()

    if (m.parent) {
      const directParent = row ? String(row[m.parent.field] ?? '') : ''
      const token = detailToken
      let path: string[] = []
      try {
        if (directParent) path = await resolveAncestorPath(chain.value, directParent)
        if (token !== detailToken) return
        await cascade.init(path)
      } catch (err) {
        if (token === detailToken) galatInduk(err)
      }
    }
  },
  { immediate: true },
)

/**
 * Muat pilihan satu field ref. Field ber-depends_on yang induknya belum dipilih tidak dimuat (kosong & terkunci). Nilai
 * tersimpan yang tidak ada di pilihan aktif (entri rujukan kini non-aktif/dihapus) tetap ditampilkan dengan tanda,
 * agar form edit tidak diam-diam mengosongkannya.
 */
async function loadRefOptions(field: MasterFieldMeta): Promise<void> {
  const token = (refTokens[field.name] = (refTokens[field.name] ?? 0) + 1)
  const entity = field.entity ?? ''
  const parent = field.depends_on ? String(values[field.depends_on] ?? '') : null
  if (!entity || parent === '') {
    refState.value[field.name] = { options: [], loading: false }
    return
  }
  const lainLain = systemOption(field)
  if (lainLain && field.depends_on && isSystemField(field.depends_on)) {
    // Induk LAIN-LAIN: level ini hanya bisa LAIN-LAIN (legacy kantor/form.php:280-299), tanpa memanggil API.
    refState.value[field.name] = { options: [lainLain], loading: false }
    return
  }
  refState.value[field.name] = { options: refState.value[field.name]?.options ?? [], loading: true }
  let options: MasterOption[] = []
  let loaded = true
  try {
    options = await masterService.options(entity, parent)
  } catch (err) {
    loaded = false
    formError.value = `Gagal memuat pilihan ${field.label}. ${isApiError(err) ? err.message : ''}`.trim()
  }
  if (lainLain) options = [...options, lainLain]
  const current = String(values[field.name] ?? '')
  if (current !== '' && !options.some((o) => o.id === current)) {
    // Pilihan gagal dimuat: nilai tersimpan tetap dipertahankan, tanpa tanda non-aktif (statusnya tidak diketahui).
    const kept = loaded ? await unavailableRefOption(entity, current) : { id: current, nama: current, parent: null }
    options = [...options, kept]
  }
  if (token !== refTokens[field.name]) return
  refState.value[field.name] = { options, loading: false }
}

async function unavailableRefOption(entity: string, id: string): Promise<MasterOption> {
  const refMeta = props.allMeta.find((m) => m.key === entity)
  try {
    const row = await masterService.get(entity, id)
    return { id, nama: `${refMeta ? String(row[refMeta.name_field] ?? id) : id} — tidak aktif`, parent: null }
  } catch {
    return { id, nama: `${id} — tidak ditemukan`, parent: null }
  }
}

/** Muat pilihan seluruh field ref: field tanpa depends_on lebih dulu, lalu turunannya berjenjang. */
async function initRefOptions(): Promise<void> {
  refState.value = {}
  const load = async (field: MasterFieldMeta): Promise<void> => {
    await loadRefOptions(field)
    for (const child of dependentsOf(field.name)) await load(child)
  }
  for (const root of refFields.value.filter((f) => !f.depends_on)) await load(root)
}

/**
 * Ganti pilihan field ref: field yang bergantung padanya (berjenjang) dikosongkan lalu pilihannya dimuat ulang. Bila
 * pilihan baru LAIN-LAIN, turunan ber-allow_system langsung ikut LAIN-LAIN.
 */
async function onRefChange(field: MasterFieldMeta, value: string): Promise<void> {
  updateField(field.name, value)
  await resetDependents(field.name)
  clearHiddenOtherFields()
}

async function resetDependents(name: string): Promise<void> {
  clearDependents(name)
  await loadDependents(name)
}

/** CR-377: seluruh turunan dikosongkan seketika, sebelum pilihannya dimuat, supaya Simpan tidak membawa nilai induk lama. */
function clearDependents(name: string): void {
  const parentIsSystem = isSystemField(name)
  for (const child of dependentsOf(name)) {
    const lainLain = parentIsSystem ? systemOption(child) : null
    setFieldValue(child.name, lainLain ? lainLain.id : '', false)
    clearDependents(child.name)
  }
}

async function loadDependents(name: string): Promise<void> {
  for (const child of dependentsOf(name)) {
    await loadRefOptions(child)
    await loadDependents(child.name)
  }
}

function refBlocked(field: MasterFieldMeta): boolean {
  return Boolean(field.depends_on) && String(values[field.depends_on ?? ''] ?? '') === ''
}

/** Level di bawah LAIN-LAIN terkunci pada LAIN-LAIN. */
function refLocked(field: MasterFieldMeta): boolean {
  return systemOption(field) !== null && Boolean(field.depends_on) && isSystemField(field.depends_on ?? '')
}

function refPlaceholder(field: MasterFieldMeta): string {
  if (refState.value[field.name]?.loading) return 'Memuat...'
  if (refBlocked(field)) {
    const parentLabel = props.meta.fields.find((f) => f.name === field.depends_on)?.label ?? 'induk'
    return `Pilih ${parentLabel} dulu`
  }
  return `Pilih ${field.label}`
}

function refSelectOptions(field: MasterFieldMeta): Array<{ value: string; label: string }> {
  // Rujukan ke master code_as_name (CR-026, mis. kelas jabatan): nama = kode, cukup ditampilkan sekali.
  const codeAsName = props.allMeta.some((m) => m.key === field.entity && m.code_as_name === true)
  return (refState.value[field.name]?.options ?? []).map((o) => ({ value: o.id, label: codeAsName && o.nama === o.id ? o.nama : `${o.nama} (${o.id})` }))
}

/** CR-365: pilihan induk yang gagal dimuat diberi pesan, bukan dropdown kosong tanpa keterangan. */
function galatInduk(err: unknown): void {
  formError.value = `Gagal memuat pilihan induk. ${isApiError(err) ? err.message : ''} Tutup lalu buka kembali form ini.`.replace('  ', ' ')
}

async function onLevelChange(index: number, value: string): Promise<void> {
  const memuat = cascade.select(index, value)
  // CR-377: nilai induk mengikuti pilihan baru seketika, tidak menunggu pilihan level berikutnya termuat.
  if (props.meta.parent) updateField(props.meta.parent.field, cascade.leafValue())
  try {
    await memuat
  } catch (err) {
    galatInduk(err)
  }
}

/**
 * CR-391 (P-J): periode aktif terbaru menjadi acuan seluruh aplikasi (bagan, atasan, penanda tangan), jadi menambahnya
 * meminta konfirmasi. Nilai form yang sudah lolos validasi ditahan di sini sampai dikonfirmasi.
 */
const konfirmasiPeriode = ref(false)
let nilaiTertahan: Record<string, unknown> = {}

/** CR-389 (U-25): banner ringkas ikut hilang setelah isian bertanda terakhir dibetulkan. */
watch(errors, (e) => {
  if (Object.keys(e).length === 0 && RINGKASAN_GALAT.includes(formError.value)) formError.value = ''
})

const onSubmit = handleSubmit(async (formValues) => {
  // Nilai field listExclude belum termuat: jangan kirim (akan terkirim kosong / menghapus isi).
  if (pendingFields.value.size > 0 || detailFailed.value) return
  if (!isEdit.value && props.meta.key === 'periode-struktur-jabatan') {
    nilaiTertahan = formValues
    konfirmasiPeriode.value = true
    return
  }
  await simpan(formValues)
}, () => void fokusGalat())

async function simpan(formValues: Record<string, unknown>): Promise<void> {
  submitting.value = true
  formError.value = ''
  kolomBanner = []
  const m = props.meta
  const payload: Record<string, string | number> = { [m.name_field]: String(formValues[m.name_field] ?? '').trim() }
  if (m.parent) payload[m.parent.field] = String(formValues[m.parent.field] ?? '')
  for (const field of m.fields) {
    const value = String(formValues[field.name] ?? '').trim()
    // Saat edit, kolom opsional yang dikosongkan tetap dikirim agar nilainya terhapus.
    if (value !== '' || field.required || isEdit.value) payload[field.name] = value
  }

  // Kirim urutan hanya kalau diubah: memindah posisi menggeser entri lain (tiap geseran teraudit).
  if (showOrder.value) {
    const order = String(formValues.order ?? '').trim()
    const originalOrder = props.row ? String(props.row.order ?? '') : ''
    if (order !== '' && order !== originalOrder) payload.order = Number(order)
  }

  try {
    let saved: MasterRow
    if (isEdit.value) {
      saved = await masterService.update(m.key, rowId.value, payload)
    } else {
      if (!m.auto_increment) payload[m.primary_key] = String(formValues[m.primary_key] ?? '').trim()
      saved = await masterService.create(m.key, payload)
    }
    emit('saved', saved)
    emit('update:open', false)
  } catch (err) {
    if (isApiError(err) && err.errors) {
      for (const [field, messages] of Object.entries(err.errors)) {
        setFieldError(field, messages[0])
      }
      kolomBanner = Object.keys(err.errors)
      formError.value = err.message
    } else if (isApiError(err)) {
      formError.value = err.message
    } else {
      formError.value = 'Terjadi kesalahan. Silakan coba lagi.'
    }
    // CR-394: gulir/fokus SESUDAH galat server dipasang; bila dipanggil lebih dulu, ia berjalan sebelum galat dirender.
    void fokusGalat()
  } finally {
    submitting.value = false
  }
}

/** CR-028: field teks panjang (textarea/html) memakai dua kolom penuh pada grid form. */
function isWideField(field: MasterFieldMeta): boolean {
  return field.type === 'textarea' || field.type === 'html'
}

/** Pemetaan tipe field backend → tipe input FormField. */
function fieldInputType(field: MasterFieldMeta): 'text' | 'number' | 'select' | 'date' | 'textarea' | 'html' | 'checkbox' {
  // Desimal (mis. koordinat) memakai input teks: input number menolak sebagian ketikan tanda minus.
  if (field.type === 'int') return 'number'
  if (field.type === 'boolean') return 'checkbox'
  if (field.type === 'select' || field.type === 'ref') return 'select'
  if (field.type === 'date') return 'date'
  if (field.type === 'textarea') return 'textarea'
  if (field.type === 'html') return 'html'
  return 'text'
}

function fieldPlaceholder(field: MasterFieldMeta): string | undefined {
  if (pendingFields.value.has(field.name)) return 'Memuat...'
  if (field.type === 'select') return `Pilih ${field.label}`
  if (field.type === 'html') return '<p>Tulis isi dalam format HTML...</p>'
  return undefined
}

function fieldHint(field: MasterFieldMeta): string {
  if (field.hint) return field.hint
  if (field.other_for) {
    const target = props.meta.fields.find((f) => f.name === field.other_for)?.label ?? field.other_for
    return `Wajib diisi karena ${target} ${MASTER_SYSTEM_LABEL}.`
  }
  if (field.type === 'int' || field.type === 'decimal') {
    const min = field.min ?? null
    const max = field.max ?? null
    if (min !== null && max !== null) return `Angka ${formatMasterNumber(min)} sampai ${formatMasterNumber(max)}.`
    if (min !== null) return `Minimal ${formatMasterNumber(min)}.`
    if (max !== null) return `Maksimal ${formatMasterNumber(max)}.`
  }
  if (field.type === 'html') {
    return 'Format HTML. Tag yang diizinkan: p, br, strong, em, u, s, sub, sup, ul, ol, li, a, img, h2-h4, blockquote, pre, code, hr, table, span. Script, style, dan atribut on* dibuang otomatis saat disimpan.'
  }
  return ''
}

/** Label field lingkup urutan (order_scope), mis. " per Jenis Diklat". */
const orderScopeText = computed(() => {
  const labels = (props.meta.order_scope ?? []).map((name) => props.meta.fields.find((f) => f.name === name)?.label ?? name)
  return labels.length > 0 ? ` per ${labels.join(' dan ')}` : ''
})

const orderLabel = computed(() => (isManualOrder(props.meta) ? 'Urutan (nilai tetap)' : 'Urutan tampil'))

const orderHint = computed(() => {
  if (isManualOrder(props.meta)) {
    const max = props.meta.order_max ?? null
    const limit = max !== null ? `, maksimal ${formatMasterNumber(max)}` : ''
    return `Nilai urutan (mis. level) disimpan apa adanya${limit}; entri lain tidak bergeser.${isEdit.value ? '' : ' Kosongkan = nilai terbesar + 1.'}`
  }
  return isEdit.value
    ? `Ubah untuk memindah posisi${orderScopeText.value}; entri lain ikut bergeser.`
    : `Kosongkan = ditaruh paling akhir${orderScopeText.value}.`
})

const codeHint = computed(() => {
  if (props.meta.id_digits !== null) return `Tepat ${props.meta.id_digits} digit angka, tanpa titik (kode wilayah legacy).`
  const range = props.meta.id_range ?? null
  if (range !== null) return `Bilangan bulat ${range[0]} sampai ${range[1]}, tanpa nol di depan.`
  return `Maksimal ${props.meta.id_max_length} karakter, tanpa spasi.`
})

/** CR-026: master code_as_name (kode = nama, mis. kelas jabatan) memakai label nama untuk input kode. */
const codeLabel = computed(() => (props.meta.code_as_name ? props.meta.name_label : 'Kode'))

const { levels } = cascade
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="isEdit ? `Ubah ${meta.label}` : `Tambah ${meta.label}`"
    :description="isEdit ? `Kode ${rowId} (kode tidak dapat diubah)` : meta.auto_increment ? 'Kode dibuat otomatis oleh sistem.' : 'Kode tidak dapat diubah setelah disimpan.'"
    :size="hasHtmlField ? 'lg' : 'md'"
    testid="master-form-dialog"
    @update:open="emit('update:open', $event)"
  >
        <form :id="formId" :class="FORM_INLINE_CLASS" novalidate data-testid="master-form" @submit="onSubmit">
          <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">
            {{ formError }}
          </p>

          <FormField
            v-if="!isEdit && !meta.auto_increment"
            layout="inline"
            :model-value="values[meta.primary_key]"
            :name="meta.primary_key"
            :label="codeLabel"
            required
            :max-chars="meta.id_digits ?? (meta.id_range ? undefined : meta.id_max_length)"
            :hint="codeHint"
            :error="fieldError(meta.primary_key)"
            @update:model-value="updateField(meta.primary_key, $event)"
          />

          <template v-if="meta.parent">
            <FormField
              v-for="(level, index) in levels"
              :key="level.meta.key"
              :model-value="level.value"
              :name="index === levels.length - 1 ? meta.parent.field : `cascade_${level.meta.key}`"
              layout="inline"
              :label="level.meta.label"
              type="select"
              :required="index === levels.length - 1"
              :placeholder="level.loading ? 'Memuat...' : `Pilih ${level.meta.label}`"
              :disabled="level.loading || (index > 0 && !levels[index - 1]?.value)"
              :options="level.options.map((o) => ({ value: o.id, label: `${o.nama} (${o.id})` }))"
              :error="index === levels.length - 1 ? fieldError(meta.parent.field) : ''"
              @update:model-value="onLevelChange(index, $event)"
            />
          </template>

          <FormField
            v-if="meta.name_required !== false && !meta.code_as_name"
            layout="inline"
            :model-value="values[meta.name_field]"
            :name="meta.name_field"
            :label="meta.name_label"
            required
            :max-chars="meta.name_max_length"
            :error="fieldError(meta.name_field)"
            @update:model-value="updateField(meta.name_field, $event)"
          />

          <template v-for="field in visibleFields" :key="field.name">
            <CheckboxGroupField
              v-if="isAturanLokasi && ATURAN_TARGET_FIELDS.includes(field.name)"
              :model-value="selectedTargets(field.name)"
              :name="field.name"
              :label="field.label"
              :required="field.required"
              :options="targetOptions(field.name)"
              :empty-text="aturanOptionsLoading ? 'Memuat pilihan...' : 'Belum ada pilihan aktif.'"
              :hint="targetHint(field.name)"
              :error="fieldError(field.name)"
              @update:model-value="setTargets(field.name, $event)"
            />
            <CheckboxGroupField
              v-else-if="isAturanLokasi && field.name === 'hari_berlaku'"
              :model-value="selectedDays()"
              :name="field.name"
              :label="field.label"
              :options="HARI"
              :columns="4"
              hint="Kosongkan semua untuk berlaku setiap hari."
              :error="fieldError(field.name)"
              @update:model-value="setDays($event)"
            />
            <FormField
              v-else-if="field.type === 'ref'"
              layout="inline"
              :model-value="values[field.name]"
              :name="field.name"
              :label="field.label"
              type="select"
              :required="field.required"
              :allow-empty="!field.required"
              :options="refSelectOptions(field)"
              :placeholder="refPlaceholder(field)"
              :disabled="Boolean(refState[field.name]?.loading) || refBlocked(field) || refLocked(field)"
              :hint="field.hint ?? ''"
              :error="fieldError(field.name)"
              @update:model-value="onRefChange(field, $event)"
            />
            <FormField
              v-else
              :model-value="values[field.name]"
              :name="field.name"
              :label="field.label"
              :type="fieldInputType(field)"
              :required="field.required"
              :options="field.options ?? []"
              :placeholder="fieldPlaceholder(field)"
              :allow-empty="!field.required"
              :disabled="pendingFields.has(field.name)"
              :hint="fieldHint(field)"
              :layout="isWideField(field) ? 'stacked' : 'inline'"
              :error="fieldError(field.name)"
              @update:model-value="updateField(field.name, $event)"
            />
          </template>

          <FormField
            v-if="showOrder"
            layout="inline"
            :model-value="values.order"
            name="order"
            :label="orderLabel"
            type="number"
            :hint="orderHint"
            :error="fieldError('order')"
            @update:model-value="updateField('order', $event)"
          />

        </form>

        <ConfirmDialog
          :open="konfirmasiPeriode"
          tone="warning"
          title="Ganti periode struktur jabatan?"
          description="Periode baru langsung menggantikan periode yang berjalan di seluruh aplikasi: struktur organisasi, atasan pada data jabatan, dan pejabat penanda tangan laporan. Struktur jabatan periode lama tidak ikut pindah."
          confirm-label="Ya, simpan"
          @update:open="konfirmasiPeriode = $event"
          @confirm="simpan(nilaiTertahan)"
        />

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" data-testid="master-form-cancel" @click="mintaTutup">Batal</UiButton>
      <UiButton
        type="submit"
        :form="formId"
        :loading="submitting"
        :disabled="submitting || pendingFields.size > 0 || detailFailed"
        data-testid="master-form-submit"
      >
        {{ submitting ? 'Menyimpan...' : 'Simpan' }}
      </UiButton>
    </template>
  </UiFormDialog>
</template>
