<script setup lang="ts">
/**
 * Mode halaman usulan mandiri mesin riwayat FE (WS1.md §3.4.5/§3.4.7, M4 MAKE-007) — dipakai halaman Usulan Karpeg/Karis.
 * Layout ikut legacy (`karpeg/list.php`, `list_ad.php`), style redesign:
 *
 * - Role pengusul (izin `tambah`, 2/7) → "usulan saya" (`GET usulan/{jenis}/saya`): tombol Ajukan (Karis/Karsu hanya bila
 *   punya riwayat keluarga aktif), tabel usulan sendiri, ⋮ Edit → Berkas → Hapus; Edit/Hapus nonaktif untuk baris
 *   Disetujui (kunci baris legacy).
 * - Role lain (1/4/5) → antrean (`GET usulan/{jenis}`): filter status, tabel semua usulan, ⋮ Berkas → Setujui/Tolak
 *   (`can_process`, baris Menunggu; ApprovalDialog, alasan wajib saat tolak).
 *
 * Berkas kolom diunduh lewat `…/{id}/berkas/{kolom}`. Hapus = status 10 (ConfirmDialog). Pesan galat baku (apiErrors).
 *
 * CR-233 (P3-a Kartu V5, Figma Flow 07): memuat = `UiTableSkeleton`, kosong = `UiStateMessage` di badan tabel, galat =
 * `UiStateMessage` + "Coba lagi" (+ "Hubungi Halo Simpeg" bagi role Halo, P-24), paginasi klien (data sudah utuh di klien),
 * hasil simpan/hapus/proses/unduh = toast (teks main), dialog form V5. Pengusul dikonfirmasi dulu sebelum mengajukan (P-15).
 *
 * CR-236 (putusan Horii 08-12-2026, K-1 = (b) ikut legacy `karpeg/list.php:115`): pemilik tetap boleh Edit usulan Menunggu
 * (versi naik di BE). Proses mengirim `versi` (= `updated_at` baris yang dilihat); 409 (sudah diproses / berubah) atau 404
 * (ditarik pemilik) → toast pesan server + muat ulang (pola CR-228 `galatKonflikProses`).
 */
import { LifeBuoy, Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { HALO_ROLES } from '@/features/halo-simpeg/constants'
import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'
import { approvalRowActions, type ApprovalAksi, type ApprovalPayload } from '@/shared/components/approvalActions'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import StatusBadge from '@/shared/components/StatusBadge.vue'
import {
  UiButton,
  UiCard,
  UiNotice,
  UiPagination,
  UiSelect,
  UiStateMessage,
  UiTableSkeleton,
  tipeStateKegagalan,
  useToast,
  type StateMessageType,
} from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import { describeApiError, splitValidationErrors, type ApiFailure, type ApiFailureKind } from '../services/apiErrors'
import { STATUS_RIWAYAT, STATUS_RIWAYAT_LABELS, type RiwayatRow } from '../types'

import BerkasKolomDialog from './BerkasKolomDialog.vue'
import { riwayatService, type BerkasMap } from './riwayat.service'
import { USULAN_PENGUSUL_ROLES, type UsulanConfig } from './usulan.config'
import UsulanFormDialog from './UsulanFormDialog.vue'
import { adaBerkas } from './penandaBerkas'
import { usulanService, type UsulanAntrean, type UsulanSaya } from './usulan.service'
import { galatKonflikProses } from '../kunciPengajuan'
import { simpanBerkas } from '../services/berkasUnduhan'

const props = defineProps<{ config: UsulanConfig }>()

const auth = useAuthStore()
const toast = useToast()

const modeSaya = computed(() => auth.role !== null && USULAN_PENGUSUL_ROLES.includes(auth.role))
/** CR-235 (AGENTS §3.4): antrean = tabel panjang → mengisi tinggi halaman (page-fill), hanya badan tabel menggulir.
 *  Mode pengusul (daftar usulan sendiri yang pendek + tombol Ajukan) tetap menggulir normal. */
const isiPenuh = computed(() => !modeSaya.value)

const saya = ref<UsulanSaya | null>(null)
const antrean = ref<UsulanAntrean | null>(null)
const loading = ref(true)
const failure = ref<ApiFailure | null>(null)
const statusFilter = ref('')

const formOpen = ref(false)
const editing = ref<RiwayatRow | null>(null)
const saving = ref(false)
const formErrors = ref<{ fields: Record<string, string>; umum: string[]; kind?: ApiFailureKind } | null>(null)

const berkasRow = ref<RiwayatRow | null>(null)
const berkasOpen = ref(false)

const deleting = ref<RiwayatRow | null>(null)
const deleteOpen = ref(false)

const processing = ref<RiwayatRow | null>(null)
const processOpen = ref(false)
const processMode = ref<ApprovalAksi>('setujui')
const processBusy = ref(false)
const processError = ref('')

const pk = computed(() => `id_riwayat_${props.config.jenis}`)
const rows = computed<RiwayatRow[]>(() => (modeSaya.value ? saya.value?.items : antrean.value?.items) ?? [])
/** Paginasi klien (CR-233): endpoint usulan mengirim seluruh baris sekaligus. */
const PER_PAGE = 10
const page = ref(1)
const paged = computed(() => rows.value.slice((page.value - 1) * PER_PAGE, page.value * PER_PAGE))
const rowId = (row: RiwayatRow): string => String(row[pk.value] ?? '')
const rowStatus = (row: RiwayatRow): number => Number(row.status ?? STATUS_RIWAYAT.MENUNGGU)
const rowNip = (row: RiwayatRow): string => String(row.nip ?? '')
const rowLabel = (row: RiwayatRow): string =>
  modeSaya.value ? `${props.config.title} ${formatApiDateTime(String(row.created_at ?? '')) || rowId(row)}` : `${props.config.title} ${String(row.nama ?? rowNip(row))}`

const judul = computed(() => {
  const jk = Number(saya.value?.pegawai.jenis_kelamin ?? 0) as 1 | 2
  return props.config.titleMenurutJenisKelamin && (jk === 1 || jk === 2) ? props.config.titleMenurutJenisKelamin[jk] : props.config.title
})

const STATUS_OPTIONS = [STATUS_RIWAYAT.MENUNGGU, STATUS_RIWAYAT.DISETUJUI, STATUS_RIWAYAT.DITOLAK].map((v) => ({ value: String(v), label: STATUS_RIWAYAT_LABELS[v] }))

let requestId = 0
async function load(): Promise<void> {
  const current = ++requestId
  loading.value = true
  failure.value = null
  try {
    if (modeSaya.value) {
      const hasil = await usulanService.saya(props.config.jenis)
      if (current === requestId) saya.value = hasil
    } else {
      const hasil = await usulanService.antrean(props.config.jenis, statusFilter.value)
      if (current === requestId) antrean.value = hasil
    }
  } catch (error) {
    if (current === requestId) failure.value = describeApiError(error)
  } finally {
    if (current === requestId) loading.value = false
  }
}
onMounted(load)
watch(statusFilter, () => {
  page.value = 1
  void load()
})
// Baris berkurang (hapus/filter) → halaman tidak melewati halaman terakhir.
watch(rows, (r) => {
  const akhir = Math.max(1, Math.ceil(r.length / PER_PAGE))
  if (page.value > akhir) page.value = akhir
})
watch(() => props.config.jenis, () => void load())

function rowActions(row: RiwayatRow): RowAction[] {
  const disetujui = rowStatus(row) === STATUS_RIWAYAT.DISETUJUI
  if (modeSaya.value) {
    return [
      { key: 'edit', label: 'Edit', hidden: !saya.value?.can_edit, disabled: disetujui },
      { key: 'berkas', label: 'Berkas' },
      // Aditif WS-2 MAKE-013: tanda terima PDF hanya untuk usulan Disetujui (legacy tt_pdf saat disetujui).
      { key: 'tanda-terima', label: 'Unduh tanda terima', hidden: !disetujui, disabled: unduhId.value === rowId(row) },
      { key: 'hapus', label: 'Hapus', danger: true, hidden: !saya.value?.can_delete, disabled: disetujui },
    ]
  }
  // AGENTS.md §1: Setujui/Tolak lebih dulu, lalu aksi lain (Berkas).
  return [
    ...approvalRowActions({ canProcess: Boolean(antrean.value?.can_process), status: rowStatus(row), busy: processBusy.value && processing.value === row }),
    { key: 'berkas', label: 'Berkas' },
    { key: 'tanda-terima', label: 'Unduh tanda terima', hidden: !disetujui, disabled: unduhId.value === rowId(row) },
  ]
}

function onAction(key: string, row: RiwayatRow): void {
  if (key === 'edit') {
    editing.value = row
    formErrors.value = null
    formOpen.value = true
  } else if (key === 'berkas') {
    berkasRow.value = row
    berkasOpen.value = true
  } else if (key === 'hapus') {
    deleting.value = row
    deleteOpen.value = true
  } else if (key === 'tanda-terima') {
    void unduhTandaTerima(row)
  } else if (key === 'setujui' || key === 'tolak') {
    processing.value = row
    processMode.value = key
    processError.value = ''
    processOpen.value = true
  }
}

/** Baris yang sedang mengunduh tanda terima (aditif WS-2 MAKE-013): item ⋮ dinonaktifkan selama proses. */
const unduhId = ref<string | null>(null)

async function unduhTandaTerima(row: RiwayatRow): Promise<void> {
  const id = rowId(row)
  unduhId.value = id
  try {
    const berkas = await usulanService.tandaTerima(props.config.jenis, id)
    simpanBerkas(berkas)
  } catch (error) {
    toast.error(describeApiError(error).message)
  } finally {
    unduhId.value = null
  }
}

function openCreate(): void {
  editing.value = null
  formErrors.value = null
  formOpen.value = true
}

/** P-15: pengusul (role 2/7) mengajukan usulan → konfirmasi dulu; isian ditahan sampai "Ya, ajukan". */
const ajukanOpen = ref(false)
let tertunda: [Record<string, string>, BerkasMap] | null = null

function onSubmit(values: Record<string, string>, berkas: BerkasMap): void {
  if (modeSaya.value) {
    tertunda = [values, berkas]
    ajukanOpen.value = true
    return
  }
  void simpan(values, berkas)
}

/** Batal/Esc mengosongkan isian tertunda; ditunda ke akhir event karena radix menutup dialog sebelum `confirm` (CR-231). */
function onAjukanOpen(v: boolean): void {
  ajukanOpen.value = v
  if (!v)
    setTimeout(() => {
      if (!ajukanOpen.value) tertunda = null
    }, 0)
}

function onAjukan(): void {
  ajukanOpen.value = false
  const kirim = tertunda
  tertunda = null
  if (kirim) void simpan(...kirim)
}

async function simpan(values: Record<string, string>, berkas: BerkasMap): Promise<void> {
  const nip = saya.value?.pegawai.nip ?? ''
  saving.value = true
  formErrors.value = null
  try {
    if (editing.value) await riwayatService.update(nip, props.config.jenis, rowId(editing.value), props.config.fields, values, berkas)
    else await riwayatService.create(nip, props.config.jenis, props.config.fields, values, berkas)
    formOpen.value = false
    toast.success(`${judul.value}: usulan tersimpan dan menunggu proses.`, { title: 'Pengajuan terkirim' })
    await load()
  } catch (error) {
    const kunci = [...props.config.fields.map((f) => f.name), ...props.config.berkas.map((b) => `berkas.${b.kolom}`)]
    const split = splitValidationErrors(error, kunci)
    const failed = describeApiError(error)
    formErrors.value = failed.kind === 'validation' ? { fields: split.fields, umum: split.general, kind: 'validation' } : { fields: {}, umum: [failed.message], kind: failed.kind }
  } finally {
    saving.value = false
  }
}

async function confirmDelete(): Promise<void> {
  deleteOpen.value = false
  const row = deleting.value
  if (!row) return
  try {
    // Mode pengusul: NIP pemilik dari identitas sesi (usulan/saya), bukan dari baris.
    await riwayatService.remove(saya.value?.pegawai.nip ?? rowNip(row), props.config.jenis, rowId(row))
    toast.success('Usulan dihapus.')
    await load()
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
    await riwayatService.process(rowNip(row), props.config.jenis, rowId(row), { ...payload, versi: (row.updated_at as string | null | undefined) ?? null })
    processOpen.value = false
    toast.success(payload.aksi === 'setujui' ? 'Usulan disetujui.' : 'Usulan ditolak.')
    await load()
  } catch (error) {
    const konflik = galatKonflikProses(error)
    if (konflik) {
      // CR-236: 409 (sudah diproses/berubah) atau 404 (ditarik pemilik) → toast berpesan server + muat ulang antrean.
      processOpen.value = false
      toast.error(konflik.pesan)
      await load()
      return
    }
    const split = splitValidationErrors(error, ['reason_note', 'aksi', 'status'])
    processError.value = split.fields.reason_note ?? split.fields.status ?? split.general[0] ?? describeApiError(error).message
  } finally {
    processBusy.value = false
  }
}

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
const colspan = computed(() => (modeSaya.value ? 4 : 7) + (props.config.fields.length ? 1 : 0))

const TH = 'bg-slate-50 px-5 pb-3 pt-4 align-bottom text-[0.8125rem] font-semibold text-v5-text shadow-[inset_0_-1px_0_rgb(226_232_240)]'
const TD = 'px-5 py-4 text-[0.875rem] text-v5-text'

const jumlahBerkas = (row: RiwayatRow): number => props.config.berkas.filter((b) => adaBerkas(row[b.kolom])).length
</script>

<template>
  <div :class="isiPenuh ? 'flex min-h-0 flex-1 flex-col' : 'space-y-4'" :data-testid="`usulan-${config.jenis}`">
    <UiCard :fill="isiPenuh" :title="modeSaya ? `Usulan ${judul}` : `Antrean Usulan ${config.title}`" :subtitle="modeSaya ? 'Daftar usulan Anda.' : 'Usulan seluruh pegawai.'" flush>
      <template #actions>
        <!-- CR-268 (perintah Horii 14-12): filter status antrean sejajar judul kartu (slot actions), bukan baris sendiri;
             di layar sempit header membungkus sehingga filter turun di bawah judul. -->
        <div v-if="!modeSaya && !failure" class="w-full sm:w-56" data-testid="usulan-filter">
          <UiSelect v-model="statusFilter" :options="STATUS_OPTIONS" placeholder="Semua status" clearable aria-label="Saring status" data-field="status" />
        </div>
        <UiButton v-if="modeSaya && saya?.can_create" :disabled="!saya.syarat_terpenuhi" data-testid="usulan-add" @click="openCreate">
          <template #icon-left><Plus class="h-4 w-4" aria-hidden="true" /></template>
          Ajukan
        </UiButton>
      </template>

      <UiNotice v-if="modeSaya && saya && !saya.syarat_terpenuhi" tone="info" class="mx-5 mt-3" data-testid="usulan-syarat">
        Lengkapi data riwayat keluarga terlebih dahulu sebelum mengajukan {{ judul }}.
      </UiNotice>

      <div v-if="failure" class="mt-3 border-t border-slate-200" data-testid="usulan-failure" :data-kind="failure.kind">
        <UiStateMessage :type="failureType" :title="failure.message" compact>
          <template v-if="bisaCobaLagi" #actions>
            <UiButton variant="primary" data-testid="usulan-retry" @click="load">Coba lagi</UiButton>
            <UiButton v-if="bisaHalo" variant="primary" appearance="ghost" :to="{ name: 'halo-simpeg' }" data-testid="usulan-halo">
              <template #icon-left><LifeBuoy class="h-4 w-4" aria-hidden="true" /></template>
              Hubungi Halo Simpeg
            </UiButton>
          </template>
        </UiStateMessage>
      </div>

      <template v-else>
        <!-- Jumlah hasil diumumkan pembaca layar (pola CR-231 R1); di luar wadah filter agar ada di kedua mode. -->
        <p class="sr-only" aria-live="polite" data-testid="usulan-jumlah">{{ rows.length }} data</p>
        <div class="scrollbar-slim overflow-x-auto" :class="modeSaya ? 'mt-3 border-t border-slate-200' : 'table-fill border-t border-slate-200 bg-white'" data-testid="usulan-gulir">
          <table class="w-full min-w-[44rem] border-collapse text-left text-body1" data-testid="usulan-table">
            <thead>
              <tr>
                <template v-if="!modeSaya">
                  <th scope="col" :class="TH">NIP</th>
                  <th scope="col" :class="TH">Nama</th>
                  <th scope="col" :class="TH">Satuan/Unit Kerja</th>
                </template>
                <th scope="col" :class="TH">Tgl. Permohonan</th>
                <th v-if="config.fields.length" scope="col" :class="TH">Jenis Permohonan</th>
                <th scope="col" :class="TH">Berkas</th>
                <th scope="col" :class="TH">Status</th>
                <th scope="col" :class="[TH, 'sticky right-0 text-right']">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-if="loading">
                <td :colspan="colspan" class="p-0" data-testid="usulan-loading">
                  <UiTableSkeleton :rows="5" :cols="Math.min(colspan, 6)" label="Memuat usulan" />
                </td>
              </tr>
              <tr v-else-if="rows.length === 0">
                <td :colspan="colspan" class="p-0" data-testid="usulan-empty">
                  <UiStateMessage type="no-data" title="Belum ada usulan" compact />
                </td>
              </tr>
              <template v-else>
                <tr v-for="row in paged" :key="rowId(row)" class="transition-colors hover:bg-slate-50/70" :data-testid="`usulan-row-${rowId(row)}`">
                  <template v-if="!modeSaya">
                    <td :class="TD">{{ row.nip }}</td>
                    <td :class="TD">{{ [row.glr_awal, row.nama, row.glr_akhir].filter(Boolean).join(' ') }}</td>
                    <td :class="[TD, 'text-v5-text-muted']">{{ row.satker || row.unit || '—' }}</td>
                  </template>
                  <td :class="TD">{{ formatApiDateTime(String(row.created_at ?? '')) || '—' }}</td>
                  <td v-if="config.fields.length" :class="TD">{{ row.jenis_permohonan ?? '—' }}</td>
                  <td :class="[TD, 'text-v5-text-muted']">{{ jumlahBerkas(row) }} berkas</td>
                  <td class="px-5 py-4">
                    <StatusBadge :status="rowStatus(row)" />
                    <p v-if="rowStatus(row) === STATUS_RIWAYAT.DITOLAK && row.reason_note" class="mt-1 max-w-56 text-caption text-v5-text-muted">{{ row.reason_note }}</p>
                  </td>
                  <td class="sticky right-0 bg-white px-5 py-4 text-right">
                    <RowActionsMenu
                      :actions="rowActions(row)"
                      :label="`Aksi untuk ${rowLabel(row)}`"
                      :testid="`usulan-actions-${rowId(row)}`"
                      @select="(key) => onAction(key, row)"
                    />
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <div class="border-t border-slate-200 px-5 py-4"><UiPagination v-model:page="page" :per-page="PER_PAGE" :total="rows.length" /></div>
      </template>
    </UiCard>

    <UsulanFormDialog v-model:open="formOpen" :config="config" :row="editing" :busy="saving" :server-errors="formErrors" @submit="onSubmit" />

    <BerkasKolomDialog
      v-if="berkasRow"
      v-model:open="berkasOpen"
      :nip="rowNip(berkasRow)"
      :jenis="config.jenis"
      :id-baris="rowId(berkasRow)"
      :row="berkasRow"
      :berkas="config.berkas"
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
      title="Hapus usulan?"
      :description="deleting ? `${rowLabel(deleting)} akan dihapus.` : ''"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (deleteOpen = v)"
      @confirm="confirmDelete"
    />

    <ConfirmDialog
      :open="ajukanOpen"
      :title="editing ? 'Ajukan perubahan data?' : `Ajukan usulan ${judul}?`"
      description="Usulan dikirim ke admin dan diproses setelah disetujui."
      confirm-label="Ya, ajukan"
      tone="confirmation"
      @update:open="onAjukanOpen"
      @confirm="onAjukan"
    />
  </div>
</template>
