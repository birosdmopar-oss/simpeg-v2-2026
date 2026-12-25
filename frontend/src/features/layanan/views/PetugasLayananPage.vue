<script setup lang="ts">
/**
 * Petugas Layanan (PIC), role 1 saja (PRD Fase 4 §6.10; brief §6). Daftar PIC per jenis layanan dengan filter jenis, status,
 * dan pencarian. Tambah (`can_create`); ⋮ Edit → Aktifkan/Nonaktifkan → Hapus, dengan item dari `aksi {}` server.
 * Hapus lewat ConfirmDialog (hapus fisik); aktifkan/nonaktifkan langsung lewat PUT kolom status.
 */
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableSkeleton, UiTableToolbar, useToast } from '@/shared/ui'
import type { SelectOption } from '@/shared/ui'

import PetugasLayananFormDialog from '../components/PetugasLayananFormDialog.vue'
import { aksiBarisPetugas, labelAksiPetugas } from '../rowActionsPetugas'
import {
  petugasLayananService,
  type JenisLayanan,
  type PetugasLayanan,
  type PetugasListResponse,
} from '../services/petugasLayanan.service'

const toast = useToast()
const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Layanan' }, { label: 'Petugas Layanan (PIC)' }]
const PER_PAGE = 20

const jenis = ref<JenisLayanan[]>([])
const idJenis = ref('')
const status = ref('')
const search = ref('')
const page = ref(1)
const hasil = ref<PetugasListResponse | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const failure = ref<string | null>(null)

const jenisOpsi = computed<SelectOption[]>(() => [{ value: '', label: 'Semua Jenis Layanan' }, ...jenis.value.map((j) => ({ value: String(j.id_jenis_layanan), label: j.jenis_layanan }))])
const statusOpsi: SelectOption[] = [
  { value: '', label: 'Semua Status' },
  { value: '1', label: 'Aktif' },
  { value: '0', label: 'Tidak Aktif' },
]

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [hasil, memuat])

async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  failure.value = null
  try {
    const r = await petugasLayananService.list({ id_jenis_layanan: idJenis.value, status: status.value, search: pemuat.cariBerlaku.value, page: page.value, per_page: PER_PAGE })
    if (!pemuat.terkini(saya)) return
    hasil.value = r
  } catch (err) {
    if (!pemuat.terkini(saya)) return
    hasil.value = null
    failure.value = describeApiError(err).message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

// CR-317 (audit #7): satu request per perubahan filter + penanda respons basi.
const pemuat = useMuatDaftar({ page, filter: [idJenis, status], cari: search, muat })

// --- Aksi baris (⋮) --------------------------------------------------------------------------------------------------
const formOpen = ref(false)
const formRow = ref<PetugasLayanan | null>(null)
const hapus = ref<{ open: boolean; row: PetugasLayanan | null; loading: boolean }>({ open: false, row: null, loading: false })
const sibuk = ref<number | null>(null)

function tambah(): void {
  formRow.value = null
  formOpen.value = true
}

async function onAksi(row: PetugasLayanan, key: string): Promise<void> {
  if (key === 'edit') {
    formRow.value = row
    formOpen.value = true
  } else if (key === 'aktifkan' || key === 'nonaktifkan') {
    sibuk.value = row.id
    try {
      await petugasLayananService.ubah(row.id, { status: key === 'aktifkan' ? 1 : 0 })
      toast.success(`PIC ${row.nama ?? row.nip} ${key === 'aktifkan' ? 'diaktifkan' : 'dinonaktifkan'}.`)
    } catch (err) {
      toast.error(describeApiError(err).message)
    } finally {
      sibuk.value = null
      void muat()
    }
  } else if (key === 'hapus') {
    hapus.value = { open: true, row, loading: false }
  }
}

function onSelesai(pesan: string): void {
  toast.success(pesan)
  void muat()
}

async function konfirmasiHapus(): Promise<void> {
  const row = hapus.value.row
  if (!row) return
  hapus.value.loading = true
  try {
    await petugasLayananService.hapus(row.id)
    toast.success(`PIC ${row.nama ?? row.nip} dihapus.`)
  } catch (err) {
    toast.error(describeApiError(err).message)
  } finally {
    hapus.value = { open: false, row: null, loading: false }
    void muat()
  }
}

onMounted(async () => {
  // CR-267 (4A): daftar tidak menunggu opsi jenis layanan (filter awal kosong).
  void muat()
  try {
    jenis.value = await petugasLayananService.jenis()
  } catch {
    jenis.value = []
  }
})
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col gap-4" data-testid="layanan-petugas-page">
      <UiCard glass flush fill>
        <template #header>
          <h1 class="text-h5 font-semibold text-v5-text">Petugas Layanan (PIC)</h1>
          <p class="text-body2 text-v5-text-muted">Pegawai yang memproses pengajuan Tugas Belajar, Izin Belajar, dan Peninjauan Masa Kerja.</p>
        </template>
        <template #actions>
          <UiButton v-if="hasil?.can_create" data-testid="layanan-petugas-tambah" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah PIC</UiButton>
        </template>
        <UiTableToolbar>
          <template #right>
            <div class="flex flex-wrap items-end gap-2 sm:justify-end">
              <UiSelect v-model="idJenis" :options="jenisOpsi" label="Filter jenis layanan" class="w-full sm:w-56" data-testid="layanan-petugas-filter-jenis" />
              <UiSelect v-model="status" :options="statusOpsi" label="Filter status" class="w-full sm:w-40" data-testid="layanan-petugas-filter-status" />
              <UiSearchInput v-model="search" placeholder="Cari NIP / nama" label="Cari NIP atau nama PIC" class="sm:w-64" data-testid="layanan-petugas-search" />
            </div>
          </template>
        </UiTableToolbar>

        <div ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" data-testid="layanan-petugas-table-scroll" @scroll.passive="updateActionsShadow">
          <table class="tabel-hp tabel-rapat w-full border-collapse text-left text-body1" data-testid="layanan-petugas-tabel">
            <thead>
              <tr class="border-b border-v5-border-subtle text-body2 text-v5-text-muted">
                <th scope="col" class="font-medium whitespace-nowrap px-4 py-3">NIP</th>
                <th scope="col" class="font-medium min-w-[12rem] px-4 py-3">Nama</th>
                <th scope="col" class="font-medium min-w-[10rem] px-4 py-3">Jabatan</th>
                <th scope="col" class="font-medium min-w-[10rem] px-4 py-3">Satker</th>
                <th scope="col" class="font-medium min-w-[10rem] px-4 py-3">Unit</th>
                <th scope="col" class="font-medium min-w-[10rem] px-4 py-3">Jenis Layanan</th>
                <th scope="col" class="font-medium whitespace-nowrap px-4 py-3">Status</th>
                <th scope="col" class="font-medium sticky right-0 z-10 whitespace-nowrap bg-white px-4 py-3 text-right" :class="{ 'shadow-sticky-end': actionsShadow }">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-v5-border-subtle">
              <tr v-if="memuat">
                <td colspan="8" class="p-0"><UiTableSkeleton :rows="6" :cols="8" /></td>
              </tr>
              <tr v-else-if="failure">
                <td colspan="8" class="p-0"><UiStateMessage type="error" :title="failure" data-testid="layanan-petugas-failure" /></td>
              </tr>
              <tr v-else-if="hasil && hasil.items.length === 0">
                <td colspan="8" class="p-0"><UiStateMessage title="Belum ada PIC." data-testid="layanan-petugas-kosong" /></td>
              </tr>
              <tr v-for="row in hasil?.items ?? []" v-else :key="row.id" class="group hover:bg-slate-50" :data-testid="`layanan-petugas-baris-${row.id}`">
                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-slate-700">{{ row.nip }}</td>
                <td class="px-4 py-3 font-medium text-slate-800">{{ row.nama ?? '-' }}</td>
                <td data-label="Jabatan" class="px-4 py-3 text-slate-600">{{ row.jabatan ?? '-' }}</td>
                <td data-label="Satker" class="px-4 py-3 text-slate-600">{{ row.satker ?? '-' }}</td>
                <td data-label="Unit" class="px-4 py-3 text-slate-600">{{ row.unit ?? '-' }}</td>
                <td data-label="Jenis Layanan" class="px-4 py-3 text-slate-600">{{ row.jenis_layanan ?? '-' }}</td>
                <td class="px-4 py-3" :data-testid="`layanan-petugas-status-${row.id}`">
                  <UiBadge dot :tone="row.status === 1 ? 'success' : 'neutral'" size="sm" class="whitespace-nowrap">{{ row.label_status }}</UiBadge>
                </td>
                <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                  <RowActionsMenu
                    :actions="aksiBarisPetugas(row, { busy: sibuk === row.id })"
                    :label="labelAksiPetugas(row)"
                    :testid="`layanan-petugas-actions-${row.id}`"
                    @select="onAksi(row, $event)"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="hasil && hasil.total > PER_PAGE" class="p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="hasil.total" />
        </div>
      </UiCard>

      <PetugasLayananFormDialog v-model:open="formOpen" :row="formRow" :jenis="jenis" @saved="onSelesai(formRow ? 'PIC diperbarui.' : 'PIC ditambahkan.')" />
      <ConfirmDialog
        :open="hapus.open"
        title="Hapus PIC Layanan"
        :description="`Hapus ${hapus.row?.nama ?? hapus.row?.nip ?? 'PIC'} sebagai PIC? Data dihapus permanen dan tercatat di audit.`"
        confirm-label="Ya, hapus"
        danger
        :loading="hapus.loading"
        @update:open="(v) => !hapus.loading && (hapus.open = v)"
        @confirm="konfirmasiHapus"
      />
    </div>
  </RedesignShell>
</template>
