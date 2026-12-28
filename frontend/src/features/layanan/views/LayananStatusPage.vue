<script setup lang="ts">
/**
 * Status Layanan (PRD §6.11.1, Gambar 17): monitoring semua pengajuan layanan (cuti, TB, IB, PMK) dengan tahap dan PIC.
 * Kartu "Status Layanan": filter Unit/Satker (role 1, 3, 4, 5), Jenis, Status (berjalan/selesai), pencarian, jumlah baris
 * 10/25/50, tabel + ⋮ "Lihat detail" (hanya bila `aksi.lihat_detail` server), paginasi. Lingkup data dan hak lihat
 * ditegakkan server; halaman read-only (tanpa aksi tulis). Role 8 → 403.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type RoleCode } from '@/features/auth/types'
import { pesanGalatUnduhan } from '@/features/dokumen/dokumen.service'
import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { masterOptionsTersimpan } from '@/shared/services/masterOptions'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { UiButton, UiCard, UiExportMenu, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableToolbar, type SelectOption } from '@/shared/ui'

import LayananStatusTable from '../components/LayananStatusTable.vue'
import { STATUS_LAYANAN_FILTER_UNIT_ROLES } from '../roles'
import { layananStatusService } from '../services/layananStatus.service'
import type { FormatEksporStatus, LayananStatusItem, LayananStatusResponse } from '../types'

const router = useRouter()
const auth = useAuthStore()
const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Layanan' }, { label: 'Status Layanan' }]

const PER_PAGE_OPTIONS = ['10', '25', '50'].map((v) => ({ value: v, label: v }))
const STATUS_OPSI = [
  { value: 'berjalan', label: 'Sedang Berjalan' },
  { value: 'selesai', label: 'Selesai' },
]
/** Nilai `jenis` yang diterima `GET layanan/status` (bukan master `jenis_layanan`, yang memuat KARPEG/KARISKARSU dan tanpa cuti). */
const JENIS_OPSI: SelectOption[] = [
  { value: 'cuti', label: 'Cuti' },
  { value: 'tb', label: 'Tugas Belajar' },
  { value: 'ib', label: 'Izin Belajar' },
  { value: 'pmk', label: 'PMK' },
]
/** Modul per role, sama dengan `LayananDashboardService::MODUL_ROLE` (CR-404); role lain melihat semuanya. */
const JENIS_ROLE: Partial<Record<RoleCode, string[]>> = { [Role.ADMIN_SATKER]: ['cuti'], [Role.PTT]: ['cuti'], [Role.PPPK]: ['cuti', 'ib'] }
const jenisOpsi = computed(() => {
  const boleh = auth.role !== null ? JENIS_ROLE[auth.role] : undefined
  return boleh ? JENIS_OPSI.filter((o) => boleh.includes(String(o.value))) : JENIS_OPSI
})

const filterUnit = computed(() => auth.role !== null && STATUS_LAYANAN_FILTER_UNIT_ROLES.includes(auth.role))

const data = ref<LayananStatusResponse | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const errorMuat = ref('')
const page = ref(1)
const perPage = ref('10')
const search = ref('')
const jenis = ref('')
const status = ref('')
const idUnit = ref('')
const idSatker = ref('')
const mengekspor = ref(false)
const noticeEkspor = ref('')
// CR-212: pola label ekspor seragam "<Format> (.<ekst>) — <isi>" (UiExportMenu).
const FORMAT_EKSPOR = [
  { key: 'xlsx' as const, isi: 'Status layanan sesuai filter' },
  { key: 'csv' as const, isi: 'Status layanan sesuai filter' },
]
const unitOpsi = ref<SelectOption[]>([])
const satkerOpsi = ref<SelectOption[]>([])
async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  errorMuat.value = ''
  try {
    const hasil = await layananStatusService.list({
      page: page.value,
      per_page: Number(perPage.value),
      jenis: jenis.value,
      status: status.value,
      id_unit: idUnit.value,
      id_satker: idSatker.value,
      search: pemuat.cariBerlaku.value,
    })
    if (!pemuat.terkini(saya)) return
    data.value = hasil
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    data.value = null
    errorMuat.value = describeApiError(e).message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

const keOpsi = (list: { id: string; nama: string }[]): SelectOption[] => list.map((o) => ({ value: o.id, label: o.nama }))

async function muatOpsiMaster(entity: string, parent?: string): Promise<SelectOption[]> {
  try {
    return keOpsi(await masterOptionsTersimpan(entity, parent))
  } catch {
    // Opsi filter gagal dimuat: filter itu kosong; daftar tetap bisa dipakai.
    return []
  }
}

onMounted(async () => {
  void muat()
  if (filterUnit.value) unitOpsi.value = await muatOpsiMaster('unit')
})

/**
 * CR-317 (audit #7): satu request per perubahan filter. Satker milik unit lama dikosongkan SINKRON saat Unit berganti
 * (dulu dikosongkan sesudah opsi satker dimuat, sehingga daftar dimuat dua kali), lalu `useMuatDaftar` memuat sekali.
 */
watch(
  idUnit,
  () => {
    idSatker.value = ''
    satkerOpsi.value = []
  },
  { flush: 'sync' },
)
watch(idUnit, async (unit) => {
  if (!unit) return
  const opsi = await muatOpsiMaster('satker', unit)
  if (idUnit.value === unit) satkerOpsi.value = opsi
})
const pemuat = useMuatDaftar({ page, filter: [jenis, status, idUnit, idSatker, perPage], cari: search, muat })

/** Ekspor data sesuai filter aktif (bukan hanya halaman ini); lingkup dan batas baris ditegakkan server. */
async function ekspor(format: 'pdf' | 'xlsx' | 'csv'): Promise<void> {
  if (format === 'pdf') return
  mengekspor.value = true
  noticeEkspor.value = ''
  try {
    simpanBerkas(
      await layananStatusService.ekspor(format as FormatEksporStatus, {
        jenis: jenis.value,
        status: status.value,
        id_unit: idUnit.value,
        id_satker: idSatker.value,
        search: search.value.trim(),
      }),
    )
  } catch (e) {
    noticeEkspor.value = `Gagal mengekspor: ${await pesanGalatUnduhan(e)}`
  } finally {
    mengekspor.value = false
  }
}

function onAction(key: string, row: LayananStatusItem): void {
  if (key === 'detail' && row.url_detail) void router.push(row.url_detail)
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col gap-4" data-testid="layanan-status-page">
      <UiCard glass flush fill>
        <template #header>
          <h1 class="text-h5 font-semibold text-v5-text">Status Layanan</h1>
          <p class="text-body2 text-v5-text-muted">Pantau tahap dan PIC seluruh pengajuan layanan.</p>
        </template>
        <template #actions>
          <UiExportMenu v-if="data?.can_export" :formats="FORMAT_EKSPOR" :loading="mengekspor" @select="ekspor" />
        </template>
        <!-- CR-395 (U-63): `!` karena `sm:items-center` bawaan toolbar menang urutan CSS, sehingga kotak jumlah baris lebih tinggi. -->
        <UiTableToolbar class="sm:!items-end [&>[data-slot=left]]:shrink-0 [&>[data-slot=right]]:flex-1">
          <template #left>
            <UiSelect v-model="perPage" class="w-20" :options="PER_PAGE_OPTIONS" placeholder="10" aria-label="Jumlah baris" />
          </template>
          <template #right>
            <div class="flex w-full flex-wrap items-end gap-2 sm:justify-end" data-testid="layanan-status-filter">
              <UiSelect v-if="filterUnit" v-model="idUnit" class="w-full sm:w-auto sm:min-w-[11.5rem] sm:flex-1" label="Unit" placeholder="Semua Unit" :options="unitOpsi" clearable />
              <UiSelect v-if="filterUnit" v-model="idSatker" class="w-full sm:w-auto sm:min-w-[11.5rem] sm:flex-1" label="Satker" :placeholder="idUnit ? 'Semua Satker' : 'Pilih Unit Dulu'" :options="satkerOpsi" :disabled="!idUnit" clearable />
              <UiSelect v-model="jenis" class="w-full sm:w-auto sm:min-w-[13rem] sm:flex-1" label="Jenis Layanan" placeholder="Semua Jenis Layanan" :options="jenisOpsi" clearable />
              <UiSelect v-model="status" class="w-full sm:w-auto sm:min-w-[11rem] sm:flex-1" label="Status" placeholder="Semua Status" :options="STATUS_OPSI" clearable />
              <UiSearchInput v-model="search" class="sm:w-auto sm:min-w-[12.5rem] sm:flex-1" label="Cari pegawai" placeholder="Cari nama atau NIP" />
            </div>
          </template>
        </UiTableToolbar>

        <UiNotice v-if="noticeEkspor" tone="danger" class="mb-4" data-testid="layanan-status-ekspor-error">{{ noticeEkspor }}</UiNotice>

        <UiStateMessage v-if="errorMuat" type="error" :title="errorMuat" data-testid="layanan-status-error">
          <template #actions><UiButton @click="muat">Muat Ulang</UiButton></template>
        </UiStateMessage>
        <LayananStatusTable v-else :items="data?.items ?? []" :memuat="memuat || data === null" @action="onAction" />

        <UiPagination v-if="data && data.total > Number(perPage)" v-model:page="page" class="p-4" :per-page="Number(perPage)" :total="data.total" />
      </UiCard>
    </div>
  </RedesignShell>
</template>
