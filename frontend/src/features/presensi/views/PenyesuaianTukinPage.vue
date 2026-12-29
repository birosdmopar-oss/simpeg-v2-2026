<script setup lang="ts">
/**
 * Penyesuaian Tukin per NIP (5B MAKE-045, PRD 5B §7.3.10; PRD 5C §7.4; role 1 saja). Daftar paginasi server dengan
 * filter NIP, Bulan, dan Status; tambah lewat tombol halaman, ubah & hapus lewat ⋮ (Edit → Hapus `danger` + ConfirmDialog,
 * AGENTS §1). Aktifkan/Nonaktifkan lewat ⋮ tanpa konfirmasi (pola Master Data: tidak destruktif). Kolom Status hanya
 * badge. CR-278: tampilan V5 mengikuti Figma Fase 5 F-01 (kartu kaca, filter berlabel, tabel V5).
 */
import { Pencil, Plus, Power, PowerOff, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableSkeleton, UiTextField, useToast } from '@/shared/ui'

import { mundurBilaKosong, useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'

import PenyesuaianTukinFormDialog from '../components/PenyesuaianTukinFormDialog.vue'
import { labelBulan } from '../formatLaporan'
import {
  formatPersen,
  penyesuaianTukinService,
  type DaftarPenyesuaian,
  type PenyesuaianTukin,
  type StatusPenyesuaian,
} from '../services/penyesuaianTukin.service'

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: 'Penyesuaian Tukin' }]

const PER_PAGE = 25
const nip = ref('')
const bulan = ref('')
const status = ref('')
const page = ref(1)
const daftar = ref<DaftarPenyesuaian | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const failure = ref<string | null>(null)
const toast = useToast()

const statusFilter = computed<StatusPenyesuaian | undefined>(() => (status.value === '1' ? 1 : status.value === '2' ? 2 : undefined))
const OPSI_STATUS_FILTER = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Nonaktif' },
]

async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  failure.value = null
  try {
    const hasil = await penyesuaianTukinService.daftar({
      nip: pemuat.cariBerlaku.value || undefined,
      bulan: bulan.value || undefined,
      status: statusFilter.value,
      page: page.value,
      per_page: PER_PAGE,
    })
    if (!pemuat.terkini(saya)) return
    if (mundurBilaKosong(page, { jumlah: hasil.items.length, total: hasil.total, perPage: PER_PAGE })) return
    daftar.value = hasil
  } catch (err) {
    if (!pemuat.terkini(saya)) return
    daftar.value = null
    failure.value = describeApiError(err).message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

// CR-317 (audit #7): satu request per perubahan filter + penanda respons basi.
const pemuat = useMuatDaftar({ page, filter: [bulan, status], cari: nip, muat })

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [daftar, memuat])

const periode = (b: PenyesuaianTukin): string => `${labelBulan(b.bulan_mulai)} s.d. ${labelBulan(b.bulan_akhir)}`
const labelAksi = (b: PenyesuaianTukin): string => `Aksi untuk penyesuaian ${b.nama || b.nip} ${periode(b)}`

function aksiBaris(b: PenyesuaianTukin): RowAction[] {
  const busy = busyId.value !== null
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, disabled: busy },
    { key: 'aktifkan', label: 'Aktifkan', icon: Power, hidden: b.status !== 2, disabled: busy },
    { key: 'nonaktifkan', label: 'Nonaktifkan', icon: PowerOff, hidden: b.status !== 1, disabled: busy },
    { key: 'hapus', label: 'Hapus', icon: Trash2, danger: true, disabled: busy },
  ]
}

/** Id baris yang sedang diubah statusnya (⋮ dinonaktifkan selama memproses). */
const busyId = ref<number | null>(null)

async function ubahStatus(b: PenyesuaianTukin, status: 1 | 2): Promise<void> {
  busyId.value = b.id
  try {
    await penyesuaianTukinService.ubahStatus(b, status)
    toast.success(`Penyesuaian Tukin ${b.nama || b.nip} (${periode(b)}) ${status === 1 ? 'diaktifkan' : 'dinonaktifkan'}.`)
    await muat()
  } catch (err) {
    toast.error(isApiError(err) && err.message && err.status !== null && err.status < 500 ? err.message : describeApiError(err).message)
  } finally {
    busyId.value = null
  }
}

// --- Tambah / ubah / hapus -----------------------------------------------------------------------------------------
const dialogOpen = ref(false)
const barisEdit = ref<PenyesuaianTukin | null>(null)
const konfirmasi = ref<{ open: boolean; baris: PenyesuaianTukin | null; loading: boolean }>({ open: false, baris: null, loading: false })

function tambah(): void {
  barisEdit.value = null
  dialogOpen.value = true
}

function onAksi(b: PenyesuaianTukin, key: string): void {
  if (key === 'edit') {
    barisEdit.value = b
    dialogOpen.value = true
  } else if (key === 'aktifkan') {
    void ubahStatus(b, 1)
  } else if (key === 'nonaktifkan') {
    void ubahStatus(b, 2)
  } else if (key === 'hapus') {
    konfirmasi.value = { open: true, baris: b, loading: false }
  }
}

function onTersimpan(pesan: string): void {
  toast.success(pesan)
  void muat()
}

async function hapus(): Promise<void> {
  const b = konfirmasi.value.baris
  if (!b) return
  konfirmasi.value.loading = true
  try {
    await penyesuaianTukinService.hapus(b.id)
    toast.success(`Penyesuaian Tukin ${b.nama || b.nip} (${periode(b)}) dihapus.`)
  } catch (err) {
    toast.error(isApiError(err) && err.message && err.status !== null && err.status < 500 ? err.message : describeApiError(err).message)
  } finally {
    konfirmasi.value = { open: false, baris: null, loading: false }
    void muat()
  }
}

onMounted(() => void muat())

// CR-278: sel tabel V5.
const TH = 'whitespace-nowrap border-y border-v5-border-subtle bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted first:pl-5 last:pr-5'
const TD = 'border-b border-v5-border-subtle px-4 py-4 text-[0.875rem] leading-5 text-v5-text first:pl-5 last:pr-5'
const adaSaring = computed(() => nip.value.trim() !== '' || bulan.value !== '' || status.value !== '')
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-278: tampilan V5 (Figma Fase 5 F-01) — satu kartu kaca "Penyesuaian Tukin" dengan Tambah Penyesuaian di header,
         filter berlabel, tabel V5 selebar kartu, kosong lewat UiStateMessage. Alur, aksi ⋮, dan API tidak berubah. -->
    <div class="page-fill flex flex-col gap-4" data-testid="penyesuaian-tukin-page">
      <h1 class="sr-only">Penyesuaian Tukin</h1>

      <UiCard glass title="Penyesuaian Tukin" flush fill class="flex min-h-0 flex-1 flex-col" data-testid="penyesuaian-tukin-panel">
        <template #actions>
          <UiButton appearance="v5" data-testid="penyesuaian-tukin-tambah" @click="tambah">
            <Plus class="h-4 w-4" aria-hidden="true" /> Tambah Penyesuaian
          </UiButton>
        </template>

        <div class="shrink-0 space-y-4 border-t border-white/60 px-5 pb-4 pt-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Penyesuaian persen Tukin per NIP dan rentang bulan. Hanya Super Admin.</p>
          <UiNotice v-if="failure" appearance="v5" tone="danger" data-testid="penyesuaian-tukin-failure">{{ failure }}</UiNotice>
          <div class="flex flex-wrap items-end gap-3">
            <UiSearchInput v-model="nip" placeholder="Cari NIP" label="Cari NIP" label-visible class="min-w-[12.5rem] flex-1" data-testid="penyesuaian-tukin-cari" />
            <UiTextField v-model="bulan" type="month" label="Bulan berlaku" class="w-full sm:w-52" data-testid="penyesuaian-tukin-bulan" />
            <UiSelect
              v-model="status"
              :options="OPSI_STATUS_FILTER"
              clearable
              placeholder="Semua Status"
              aria-label="Filter status"
              class="w-full sm:w-44"
              data-testid="penyesuaian-tukin-status-filter"
            />
          </div>
        </div>

        <!-- CR-082 (T5A-04): baris lama tetap terpasang selama muat ulang (Aktifkan/Nonaktifkan memuat ulang daftar). -->
        <div v-if="memuat && (!daftar || daftar.items.length === 0)" class="table-fill border-t border-v5-border-subtle" data-testid="penyesuaian-tukin-memuat">
          <UiTableSkeleton :rows="6" :cols="7" />
        </div>
        <div v-else-if="daftar && daftar.items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="penyesuaian-tukin-kosong">
          <UiStateMessage :type="adaSaring ? 'no-result' : 'no-data'" title="Tidak ada penyesuaian untuk filter ini." compact />
        </div>
        <div v-else ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" @scroll.passive="updateActionsShadow">
          <table class="w-full min-w-[56rem] border-collapse text-left" data-testid="penyesuaian-tukin-tabel">
            <thead>
              <tr>
                <th scope="col" :class="TH">NIP</th>
                <th scope="col" :class="[TH, 'min-w-[12rem]']">Nama Pegawai</th>
                <th scope="col" :class="[TH, 'min-w-[14rem]']">Periode</th>
                <th scope="col" :class="[TH, 'text-right']">Persen</th>
                <th scope="col" :class="[TH, 'min-w-[14rem]']">Alasan</th>
                <th scope="col" :class="TH">Status</th>
                <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <!-- Hover: baris dan sel Aksi sticky memakai nada yang sama (slate-50); sel sticky tetap opak. -->
              <tr v-for="b in daftar?.items ?? []" :key="b.id" class="group hover:bg-slate-50" :data-testid="`penyesuaian-tukin-baris-${b.id}`">
                <td :class="[TD, 'whitespace-nowrap tabular-nums text-v5-text-secondary']">{{ b.nip }}</td>
                <td :class="[TD, 'font-medium']">{{ b.nama || '-' }}</td>
                <td :class="[TD, 'text-v5-text-secondary']">{{ periode(b) }}</td>
                <td :class="[TD, 'whitespace-nowrap text-right tabular-nums']">{{ formatPersen(b.persen) }}</td>
                <td :class="[TD, 'text-v5-text-secondary']">{{ b.alasan }}</td>
                <td :class="TD">
                  <UiBadge :tone="b.status === 1 ? 'success' : 'neutral'" size="sm" dot :data-testid="`penyesuaian-tukin-status-${b.id}`">
                    {{ b.status === 1 ? 'Aktif' : 'Nonaktif' }}
                  </UiBadge>
                </td>
                <td :class="[TD, 'sticky right-0 z-10 bg-white text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
                  <RowActionsMenu :actions="aksiBaris(b)" :label="labelAksi(b)" :testid="`penyesuaian-actions-${b.id}`" @select="onAksi(b, $event)" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="daftar && daftar.total > PER_PAGE" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="daftar.total" />
        </div>
      </UiCard>

      <PenyesuaianTukinFormDialog v-model:open="dialogOpen" :baris="barisEdit" @saved="onTersimpan" />
      <ConfirmDialog
        :open="konfirmasi.open"
        title="Hapus Penyesuaian Tukin"
        :description="`Hapus penyesuaian ${konfirmasi.baris?.nama || konfirmasi.baris?.nip || ''} (${konfirmasi.baris ? periode(konfirmasi.baris) : ''})? Data dinonaktifkan dan tercatat di audit.`"
        confirm-label="Ya, hapus"
        danger
        :loading="konfirmasi.loading"
        @update:open="(v) => !konfirmasi.loading && (konfirmasi.open = v)"
        @confirm="hapus"
      />
    </div>
  </RedesignShell>
</template>
