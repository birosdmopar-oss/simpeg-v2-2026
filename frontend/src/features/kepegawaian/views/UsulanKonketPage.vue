<script setup lang="ts">
/**
 * Usulan Konket — Konfirmasi Ketidakhadiran (B-13, pemilik WS-2, MAKE-013; WS2 §3.4.3): halaman sendiri, layout ikut
 * legacy `hr/rwy/konket` (pegawai: daftar pengajuan sendiri + Ajukan) dan `list_ad` (role 1/3: antrean rentang tanggal,
 * pencarian, Tambah untuk pegawai lain), style redesign. Aksi baris lewat ⋮ (AGENTS.md §1): Edit → Setujui/Tolak →
 * Unduh bukti → Hapus (ConfirmDialog). Hak per baris dari `aksi` server.
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'
import { approvalRowActions, type ApprovalAksi, type ApprovalPayload } from '@/shared/components/approvalActions'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import StatusBadge from '@/shared/components/StatusBadge.vue'
import { useIsDesktop } from '@/shared/composables/useIsDesktop'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiSelect, UiTextField, UiTableSkeleton, useToast } from '@/shared/ui'

import KonketFormDialog from '../components/KonketFormDialog.vue'
import { mundurBilaKosong, useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { describeApiError } from '../services/apiErrors'
import { simpanBerkas } from '../services/berkasUnduhan'
import { konketService } from '../services/konket.service'
import type { KonketItem, KonketListResponse, KonketOpsi, StatusKonket } from '../types'

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Konfirmasi Ketidakhadiran' }]
const PER_PAGE = 20

/** Status konket → status riwayat StatusBadge (W 0 Menunggu, V 1 Disetujui, X 2 Ditolak). */
const STATUS_BADGE: Record<StatusKonket, number> = { W: 0, V: 1, X: 2 }

const opsi = ref<KonketOpsi | null>(null)
const data = ref<KonketListResponse | null>(null)
const page = ref(1)
const search = ref('')
const status = ref('')
const ds = ref('')
const de = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const toast = useToast()
/** CR-378: galat daftar dan galat pilihan form disimpan terpisah; yang satu berhasil tidak menghapus pesan yang lain. */
const galatDaftar = ref('')
const galatOpsi = ref('')
const notice = computed(() => galatOpsi.value || galatDaftar.value)
const formOpen = ref(false)
const editing = ref<KonketItem | null>(null)
const prosesOpen = ref(false)
const prosesMode = ref<ApprovalAksi>('setujui')
const prosesRow = ref<KonketItem | null>(null)
const prosesBusy = ref(false)
const prosesError = ref('')
const hapusOpen = ref(false)
const hapusRow = ref<KonketItem | null>(null)
const busyId = ref<number | null>(null)
/** Rentang bawaan diisi dari respons pertama: watch ds/de dilewati sekali supaya daftar tidak dimuat dua kali. */
let rentangDariServer = false

const admin = computed(() => opsi.value?.mode === 'admin')

async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  try {
    const hasil = await konketService.list({ page: page.value, per_page: PER_PAGE, search: pemuat.cariBerlaku.value, status: status.value, ds: ds.value, de: de.value })
    if (!pemuat.terkini(saya)) return
    if (mundurBilaKosong(page, { jumlah: hasil.items.length, total: hasil.meta.total, perPage: PER_PAGE })) return
    data.value = hasil
    galatDaftar.value = ''
    if (hasil.rentang && !ds.value) {
      rentangDariServer = true
      ds.value = hasil.rentang.ds
      de.value = hasil.rentang.de
    }
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    data.value = null
    galatDaftar.value = describeApiError(e).message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

async function muatAwal(): Promise<void> {
  galatDaftar.value = ''
  galatOpsi.value = ''
  // CR-267 (4A): daftar dimuat paralel dengan opsi, tidak menunggu opsi selesai.
  const daftar = muat()
  try {
    opsi.value = await konketService.opsi()
  } catch (e) {
    galatOpsi.value = describeApiError(e).message
  }
  await daftar
}
onMounted(muatAwal)

/**
 * CR-317 (audit #7): satu request per perubahan filter + penanda respons basi. Rentang bawaan yang diisi dari respons
 * server (`rentangDariServer`) tidak memicu muat ulang (sama seperti sebelumnya).
 */
const pemuat = useMuatDaftar({
  page,
  filter: [status, ds, de],
  cari: search,
  muat,
  aktif: () => {
    if (!rentangDariServer) return true
    rentangDariServer = false
    return false
  },
})

function actionsFor(row: KonketItem): RowAction[] {
  const busy = busyId.value === row.id
  return [
    { key: 'edit', label: 'Edit', hidden: !row.aksi.ubah, disabled: busy },
    ...approvalRowActions({ canProcess: row.aksi.proses, status: STATUS_BADGE[row.status], busy }),
    { key: 'berkas', label: 'Unduh bukti', hidden: !row.ada_berkas, disabled: busy },
    { key: 'hapus', label: 'Hapus', danger: true, hidden: !row.aksi.hapus, disabled: busy },
  ]
}

function onAction(key: string, row: KonketItem): void {
  if (key === 'edit') {
    editing.value = row
    formOpen.value = true
  } else if (key === 'setujui' || key === 'tolak') {
    prosesRow.value = row
    prosesMode.value = key
    prosesError.value = ''
    prosesOpen.value = true
  } else if (key === 'berkas') {
    void unduh(row)
  } else if (key === 'hapus') {
    hapusRow.value = row
    hapusOpen.value = true
  }
}

function tambah(): void {
  editing.value = null
  formOpen.value = true
}

async function unduh(row: KonketItem): Promise<void> {
  busyId.value = row.id
  try {
    const berkas = await konketService.berkas(row.id)
    simpanBerkas(berkas)
  } catch (e) {
    toast.error(describeApiError(e).message)
  } finally {
    busyId.value = null
  }
}

async function proses(payload: ApprovalPayload): Promise<void> {
  const row = prosesRow.value
  if (!row) return
  prosesBusy.value = true
  prosesError.value = ''
  try {
    await konketService.process(row.id, payload)
    prosesOpen.value = false
    toast.success(`Konfirmasi ketidakhadiran ${payload.aksi === 'setujui' ? 'disetujui' : 'ditolak'}.`)
    await muat()
  } catch (e) {
    prosesError.value = describeApiError(e).message
  } finally {
    prosesBusy.value = false
  }
}

async function hapus(): Promise<void> {
  const row = hapusRow.value
  hapusOpen.value = false
  if (!row) return
  busyId.value = row.id
  try {
    await konketService.remove(row.id)
    toast.success('Konfirmasi ketidakhadiran dihapus.')
    await muat()
  } catch (e) {
    toast.error(describeApiError(e).message)
  } finally {
    busyId.value = null
    hapusRow.value = null
  }
}

function onSaved(): void {
  toast.success('Konfirmasi ketidakhadiran disimpan.')
  void muat()
}

const periode = (r: KonketItem): string => (r.date_start === r.date_end ? tgl(r.date_start) : `${tgl(r.date_start)} s.d. ${tgl(r.date_end)}`)
const STATUS_OPSI = [
  { value: 'W', label: 'Menunggu' },
  { value: 'V', label: 'Disetujui' },
  { value: 'X', label: 'Ditolak' },
]

/** CR-395 (K-31): di bawah 1024 px kolom Status pindah ke depan, terlihat tanpa menggeser tabel; desktop urutannya tetap. */
const isDesktop = useIsDesktop()
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-265: `page-fill` di pembungkus (bukan di UiCard). -->
    <div class="page-fill flex flex-col">
    <UiCard title="Konfirmasi Ketidakhadiran" fill>
      <template #actions>
        <UiButton v-if="opsi && data?.can_create" data-testid="konket-tambah" @click="tambah">
          <Plus class="h-4 w-4" aria-hidden="true" /> {{ admin ? 'Tambah' : 'Ajukan' }}
        </UiButton>
      </template>

      <!-- CR-271: items-end — kotak cari (label sr-only) sejajar dasar kotak isian berlabel terlihat. -->
      <div v-if="admin" class="mb-4 grid items-end gap-3 md:grid-cols-4" data-testid="konket-filter">
        <UiTextField v-model="ds" type="date" label="Dari tanggal" />
        <UiTextField v-model="de" type="date" label="Sampai tanggal" />
        <UiSelect v-model="status" label="Status" placeholder="Semua status" :options="STATUS_OPSI" clearable />
        <UiSearchInput v-model="search" label="Cari pegawai" placeholder="Cari nama atau NIP" />
      </div>
      <div v-else class="mb-4 max-w-xs">
        <UiSelect v-model="status" label="Status" placeholder="Semua status" :options="STATUS_OPSI" clearable />
      </div>

      <UiNotice v-if="notice" tone="danger" class="mb-4" data-testid="konket-notice">
        {{ notice }}
        <UiButton variant="secondary" size="sm" class="mt-2" :loading="memuat" data-testid="konket-coba-lagi" @click="muatAwal">Coba Lagi</UiButton>
      </UiNotice>

      <div class="table-fill scrollbar-slim overflow-x-auto">
        <table class="tabel-rapat w-full min-w-[48rem] border-collapse text-left text-body1" data-testid="konket-table">
          <thead>
            <tr class="border-b border-slate-200 text-body2 font-semibold text-slate-900">
              <th v-if="admin" scope="col" class="px-4 py-3 max-lg:w-px">Pegawai</th>
              <!-- Urutan di HP: identitas baris (Pegawai, atau Tanggal bagi pegawai sendiri) lalu Status. -->
              <th v-if="!isDesktop && admin" scope="col" class="w-px px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3">Tanggal</th>
              <th v-if="!isDesktop && !admin" scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3">Jenis</th>
              <th scope="col" class="px-4 py-3">Alasan</th>
              <th v-if="admin" scope="col" class="px-4 py-3">Pengaruh Tukin</th>
              <th v-if="isDesktop" scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="sticky right-0 bg-white px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <tr v-if="memuat && !data" data-testid="konket-loading">
              <td :colspan="admin ? 7 : 5" class="p-0"><UiTableSkeleton :rows="6" :cols="admin ? 7 : 5" /></td>
            </tr>
            <!-- CR-267: kosong hanya sesudah respons berhasil (bukan sebelum muat, bukan sesudah galat). -->
            <tr v-else-if="data && data.items.length === 0">
              <td :colspan="admin ? 7 : 5" class="p-0" data-testid="konket-empty">
                <div class="isi-kosong px-4 py-10 text-center text-body2 text-slate-500">
                  Belum ada konfirmasi ketidakhadiran.
                </div>
              </td>
            </tr>
            <tr v-for="row in data?.items ?? []" v-else :key="row.id" :data-testid="`konket-row-${row.id}`">
              <td v-if="admin" class="px-4 py-3">
                <span class="block font-medium text-slate-900">{{ row.nama_lengkap }}</span>
                <span class="block text-body2 text-slate-500">{{ row.nip }}</span>
              </td>
              <td v-if="!isDesktop && admin" class="px-4 py-3"><StatusBadge :status="STATUS_BADGE[row.status]" /></td>
              <td class="px-4 py-3 text-slate-700">{{ periode(row) }}</td>
              <td v-if="!isDesktop && !admin" class="px-4 py-3"><StatusBadge :status="STATUS_BADGE[row.status]" /></td>
              <td class="px-4 py-3 text-slate-700">
                {{ row.jenis_konket ?? '—' }}
                <span v-if="row.jenis_dinas === 1" class="block text-caption text-slate-500">Dinas gabungan</span>
              </td>
              <td class="max-w-xs px-4 py-3 text-slate-700">
                <span class="line-clamp-2">{{ row.alasan }}</span>
                <span v-if="row.status === 'X' && row.reason_note" class="block text-caption text-danger">Ditolak: {{ row.reason_note }}</span>
              </td>
              <td v-if="admin" class="px-4 py-3 text-slate-700">{{ row.affect_tukin === 1 ? 'Ya' : 'Tidak' }}</td>
              <td v-if="isDesktop" class="px-4 py-3"><StatusBadge :status="STATUS_BADGE[row.status]" /></td>
              <td class="sticky right-0 bg-white px-4 py-3 text-right">
                <RowActionsMenu
                  :actions="actionsFor(row)"
                  :label="`Aksi untuk konket ${admin ? row.nama_lengkap + ' ' : ''}${periode(row)}`"
                  :testid="`konket-actions-${row.id}`"
                  @select="(key) => onAction(key, row)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <UiPagination v-if="data && data.meta.total > PER_PAGE" v-model:page="page" class="mt-4" :per-page="PER_PAGE" :total="data.meta.total" />
    </UiCard>
    </div>

    <KonketFormDialog v-if="opsi" v-model:open="formOpen" :opsi="opsi" :row="editing" @saved="onSaved" />

    <ApprovalDialog
      :open="prosesOpen"
      :mode="prosesMode"
      :subject="prosesRow ? `konfirmasi ketidakhadiran ${prosesRow.nama_lengkap} (${periode(prosesRow)})` : ''"
      :loading="prosesBusy"
      :error="prosesError"
      @update:open="(v) => (prosesOpen = v)"
      @confirm="proses"
    />

    <ConfirmDialog
      :open="hapusOpen"
      title="Hapus konfirmasi ketidakhadiran?"
      :description="hapusRow ? `Data ${periode(hapusRow)}${hapusRow.jenis_dinas === 1 ? ' beserta seluruh peserta dinas gabungan' : ''} akan dihapus.` : ''"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (hapusOpen = v)"
      @confirm="hapus"
    />
  </RedesignShell>
</template>
