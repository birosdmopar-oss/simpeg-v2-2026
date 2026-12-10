<script setup lang="ts">
/**
 * Petugas Approval Cuti (Modul C, role 1, 3; PRD Fase 4 §6.2): daftar aturan `pa_layanan` jenis cuti dengan petugas
 * pemegang saat ini, serta tambah dan ubah/hapus per baris lewat ⋮. Role 3 hanya melihat unit pemohon sendiri; ubah/hapus
 * unit lain ditolak server (403). Ubah hanya untuk baris status 1 (ditegakkan server).
 *
 * CR-249 (V5 Fase 4, Figma D-10/D-11): satu `UiCard glass fill` "Daftar Petugas" (judul halaman jadi `h1` tersembunyi,
 * deskripsi halaman jadi subjudul kartu — tanpa teks baru), `UiTableToolbar` (Tambah Petugas kiri; kotak cari kanan),
 * tabel V5, kosong/galat `UiStateMessage`. Kotak cari "Cari pemohon atau petugas" (D-10 b-13) mengirim `search` yang
 * sudah diterima server (CR-253). Galat hapus → toast + muat ulang (D-7). Kolom, isi menu ⋮, dan hak akses tidak berubah.
 */
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { tipeStateGalat, UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiStateMessage, UiTableSkeleton, UiTableToolbar, useToast } from '@/shared/ui'
import type { StateMessageType } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'

import PetugasApprovalFormDialog from '../components/PetugasApprovalFormDialog.vue'
import { cutiPetugasApprovalService, type PetugasApprovalCuti } from '../services/cutiPetugasApproval.service'

const crumbs = [
  { label: 'Home', to: { name: 'home' } },
  { label: 'Layanan' },
  { label: 'Cuti', to: { name: 'layanan-cuti' } },
  { label: 'Petugas Approval Cuti' },
]
const PER_PAGE = 20
const TH = 'border-b border-v5-border-subtle bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'border-b border-v5-border-subtle px-4 py-4 text-[0.875rem] leading-5 text-v5-text'

const toast = useToast()
const page = ref(1)
const search = ref('')
const daftar = ref<{ items: PetugasApprovalCuti[]; total: number } | null>(null)
const memuat = ref(false)
const failure = ref<string | null>(null)
const tipeGalat = ref<StateMessageType>('error')
const notice = ref('')
let token = 0

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [daftar, memuat])

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  failure.value = null
  try {
    const cari = search.value.trim()
    const hasil = await cutiPetugasApprovalService.list({ page: page.value, per_page: PER_PAGE, ...(cari ? { search: cari } : {}) })
    if (saya !== token) return
    daftar.value = hasil
  } catch (err) {
    if (saya !== token) return
    daftar.value = null
    tipeGalat.value = tipeStateGalat(err)
    failure.value = describeApiError(err).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(page, () => void muat())
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    if (page.value !== 1) page.value = 1
    else void muat()
  }, 300)
})
onBeforeUnmount(() => clearTimeout(timer))

// --- Aksi baris (⋮) ---------------------------------------------------------------------------------------------------
const formOpen = ref(false)
const formRow = ref<PetugasApprovalCuti | null>(null)
const hapus = ref<{ open: boolean; row: PetugasApprovalCuti | null; loading: boolean }>({ open: false, row: null, loading: false })

function aksiBaris(): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    { key: 'hapus', label: 'Hapus', icon: Trash2, danger: true },
  ]
}

function onAksi(row: PetugasApprovalCuti, key: string): void {
  notice.value = ''
  if (key === 'edit') {
    formRow.value = row
    formOpen.value = true
  } else if (key === 'hapus') {
    hapus.value = { open: true, row, loading: false }
  }
}

function tambah(): void {
  notice.value = ''
  formRow.value = null
  formOpen.value = true
}

function onTersimpan(): void {
  notice.value = formRow.value ? 'Petugas approval cuti diperbarui.' : 'Petugas approval cuti ditambahkan.'
  void muat()
}

async function konfirmasiHapus(): Promise<void> {
  const row = hapus.value.row
  if (!row) return
  hapus.value.loading = true
  try {
    await cutiPetugasApprovalService.hapus(row.id)
    notice.value = 'Petugas approval cuti dihapus.'
  } catch (err) {
    // D-7: galat aksi baris → toast, lalu daftar dimuat ulang.
    toast.error(describeApiError(err).message)
  } finally {
    hapus.value = { open: false, row: null, loading: false }
    void muat()
  }
}

/** Nama pemohon ringkas: unit pemohon, lalu group jabatan atau golongan/ruang. */
function pemohon(r: PetugasApprovalCuti): string {
  const pangkat = r.gol_ruang_pemohon ? `gol/ruang ${r.gol_ruang_pemohon}` : (r.sub_group_jabatan_pemohon ?? '')
  return [r.unit_pemohon, r.group_jabatan_pemohon, pangkat].filter(Boolean).join(' · ') || '-'
}

/** Label ⋮ yang bermakna: nama (atau jabatan) petugas + unit pemohon; id hanya bila keduanya kosong. */
function labelBaris(r: PetugasApprovalCuti): string {
  return [r.petugas.nama ?? r.petugas.jabatan, r.unit_pemohon].filter(Boolean).join(' · ') || String(r.id)
}

onMounted(() => void muat())
const tanpaData = computed(() => daftar.value !== null && daftar.value.items.length === 0)
const adaCari = computed(() => search.value.trim() !== '')
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col gap-4" data-testid="pa-page">
      <h1 class="sr-only">Petugas Approval Cuti</h1>

      <UiNotice v-if="notice" appearance="v5" tone="success" data-testid="pa-notice">{{ notice }}</UiNotice>

      <UiCard glass title="Daftar Petugas" subtitle="Petugas yang memproses cuti per unit dan golongan pemohon." flush fill class="flex min-h-0 flex-1 flex-col">
        <UiTableToolbar class="shrink-0 border-t border-white/60" data-testid="pa-filter">
          <template #left>
            <UiButton data-testid="pa-tambah" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Petugas</UiButton>
          </template>
          <template #right>
            <UiSearchInput v-model="search" label="Cari pemohon atau petugas" placeholder="Cari pemohon atau petugas" class="w-full sm:w-[17.5rem]" data-testid="pa-search" />
          </template>
        </UiTableToolbar>

        <div v-if="failure" class="p-5" data-testid="pa-failure" :data-state="tipeGalat">
          <UiStateMessage :type="tipeGalat" :title="failure" compact>
            <template #actions>
              <UiButton variant="primary" data-testid="pa-muat-ulang" @click="muat">{{ tipeGalat === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
            </template>
          </UiStateMessage>
        </div>
        <div v-else-if="memuat" class="table-fill" data-testid="pa-memuat"><UiTableSkeleton :rows="6" :cols="5" /></div>
        <div v-else-if="tanpaData" class="p-5" data-testid="pa-kosong">
          <UiStateMessage :type="adaCari ? 'no-result' : 'no-data'" title="Belum ada petugas approval cuti." compact />
        </div>
        <!-- Pembungkus = containing block tabel (CR-079): di bawah lg `.table-fill` sticky tidak bergeser menimpa paginasi
             dan tidak menyisakan celah di atas tabel; di lg ikut mengisi sisa tinggi kartu. -->
        <div v-else class="flex min-h-0 flex-1 flex-col" data-testid="pa-table-bingkai">
          <div ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" data-testid="pa-table-scroll" @scroll.passive="updateActionsShadow">
            <table class="w-full min-w-[52rem] border-collapse text-left" data-testid="pa-tabel">
              <thead>
                <tr>
                  <th scope="col" :class="[TH, 'min-w-[16rem]']">Pemohon</th>
                  <th scope="col" :class="[TH, 'whitespace-nowrap']">Jenis Pegawai</th>
                  <th scope="col" :class="[TH, 'min-w-[14rem]']">Petugas</th>
                  <th scope="col" :class="[TH, 'min-w-[14rem]']">Unit / Satker Petugas</th>
                  <th scope="col" :class="[TH, 'sticky right-0 z-10 whitespace-nowrap text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in daftar?.items ?? []" :key="row.id" class="group hover:bg-slate-50/70" :data-testid="`pa-baris-${row.id}`">
                  <td :class="TD">{{ pemohon(row) }}</td>
                  <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ row.jenis_pegawai ?? '-' }}</td>
                  <td :class="TD">
                    <p class="font-medium">{{ row.petugas.nama ?? row.petugas.jabatan ?? '-' }}</p>
                    <p v-if="row.petugas.nama" class="text-[0.75rem] leading-4 text-v5-text-muted">{{ row.petugas.jabatan ?? '' }}</p>
                  </td>
                  <td :class="[TD, 'text-v5-text-secondary']">{{ [row.unit_petugas, row.satker_petugas].filter(Boolean).join(' · ') || '-' }}</td>
                  <td :class="[TD, 'sticky right-0 z-10 bg-white text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
                    <RowActionsMenu :actions="aksiBaris()" :label="`Aksi untuk petugas approval ${labelBaris(row)}`" :testid="`pa-actions-${row.id}`" @select="onAksi(row, $event)" />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <div v-if="daftar && daftar.total > PER_PAGE" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="daftar.total" />
        </div>
      </UiCard>

      <PetugasApprovalFormDialog v-model:open="formOpen" :row="formRow" @saved="onTersimpan" />
      <ConfirmDialog
        :open="hapus.open"
        title="Hapus Petugas Approval"
        description="Hapus aturan petugas approval cuti ini? Data dihapus permanen dan tercatat di audit."
        confirm-label="Ya, hapus"
        danger
        :loading="hapus.loading"
        @update:open="(v) => !hapus.loading && (hapus.open = v)"
        @confirm="konfirmasiHapus"
      />
    </div>
  </RedesignShell>
</template>
