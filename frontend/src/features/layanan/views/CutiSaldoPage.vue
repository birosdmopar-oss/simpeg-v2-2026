<script setup lang="ts">
/**
 * Saldo Cuti (Modul C, role 1, 3; PRD Fase 4 §6.2): daftar saldo per pegawai per tahun dengan filter tahun, unit/satker,
 * dan pencarian; tambah (target semua pegawai atau satu pegawai) dan ubah/hapus per baris lewat ⋮. Hasil tambah
 * (`ringkasan`, `dilewati`) ditampilkan utuh. Lingkup role 3 ditegakkan server (baris di luar lingkup → 404).
 *
 * CR-249 (V5 Fase 4, Figma D-07..D-09): satu `UiCard glass fill` "Daftar Saldo" (judul halaman jadi `h1` tersembunyi,
 * deskripsi halaman jadi subjudul kartu — tanpa teks baru), `UiTableToolbar` (Tambah Saldo kiri; Tahun + cari kanan),
 * tabel V5, kosong/galat `UiStateMessage`. Hasil Tambah Saldo bergaya stat (angka besar + keterangan) dengan ISI TETAP:
 * populasi, dibuat, dilewati, dan daftar pegawai yang dilewati beserta alasannya (D-14). Galat hapus → toast + muat ulang
 * (D-7). Kolom, filter, isi menu ⋮, dan hak akses tidak berubah.
 */
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { tipeStateGalat, UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiStateMessage, UiTableSkeleton, UiTableToolbar, UiTextField, useToast } from '@/shared/ui'
import type { StateMessageType } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'

import SaldoCutiFormDialog from '../components/SaldoCutiFormDialog.vue'
import { cutiSaldoService, type HasilTambahSaldo, type SaldoCuti } from '../services/cutiSaldo.service'

const crumbs = [{ label: 'Home', to: { name: 'home' } }, { label: 'Layanan' }, { label: 'Cuti', to: { name: 'layanan-cuti' } }, { label: 'Saldo Cuti' }]
const PER_PAGE = 20
const tahunIni = new Date().getFullYear()
const TH = 'whitespace-nowrap border-b border-v5-border-subtle bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'border-b border-v5-border-subtle px-4 py-4 text-[0.875rem] leading-5 text-v5-text'

const toast = useToast()
const tahun = ref(String(tahunIni))
const search = ref('')
const page = ref(1)
const daftar = ref<{ items: SaldoCuti[]; total: number } | null>(null)
const memuat = ref(false)
const failure = ref<string | null>(null)
const tipeGalat = ref<StateMessageType>('error')
const notice = ref('')
const hasilTambah = ref<HasilTambahSaldo | null>(null)

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [daftar, memuat])

async function muat(): Promise<void> {
  memuat.value = true
  failure.value = null
  try {
    const hasil = await cutiSaldoService.list({ tahun: tahun.value, search: search.value, page: page.value, per_page: PER_PAGE })
    daftar.value = hasil
  } catch (err) {
    daftar.value = null
    tipeGalat.value = tipeStateGalat(err)
    failure.value = describeApiError(err).message
  } finally {
    memuat.value = false
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    page.value = 1
    void muat()
  }, 300)
})
onBeforeUnmount(() => clearTimeout(timer))
watch(tahun, () => {
  page.value = 1
  void muat()
})
watch(page, () => void muat())

// --- Aksi baris (⋮) ---------------------------------------------------------------------------------------------------
const formOpen = ref(false)
const formRow = ref<SaldoCuti | null>(null)
const hapus = ref<{ open: boolean; row: SaldoCuti | null; loading: boolean }>({ open: false, row: null, loading: false })

function aksiBaris(): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    { key: 'hapus', label: 'Hapus', icon: Trash2, danger: true },
  ]
}

function onAksi(row: SaldoCuti, key: string): void {
  notice.value = ''
  hasilTambah.value = null
  if (key === 'edit') {
    formRow.value = row
    formOpen.value = true
  } else if (key === 'hapus') {
    hapus.value = { open: true, row, loading: false }
  }
}

function tambah(): void {
  notice.value = ''
  hasilTambah.value = null
  formRow.value = null
  formOpen.value = true
}

function onTersimpan(hasil: HasilTambahSaldo | null): void {
  if (hasil) {
    hasilTambah.value = hasil
    notice.value = hasil.message
  } else {
    notice.value = 'Saldo cuti diperbarui.'
  }
  void muat()
}

async function konfirmasiHapus(): Promise<void> {
  const row = hapus.value.row
  if (!row) return
  hapus.value.loading = true
  try {
    await cutiSaldoService.hapus(row.id)
    notice.value = `Saldo cuti ${row.nama} tahun ${row.tahun} dihapus.`
  } catch (err) {
    // D-7: galat aksi baris → toast, lalu daftar dimuat ulang (baris bisa sudah berubah di server).
    toast.error(describeApiError(err).message)
  } finally {
    hapus.value = { open: false, row: null, loading: false }
    void muat()
  }
}

onMounted(() => void muat())
const tanpaData = computed(() => daftar.value !== null && daftar.value.items.length === 0)
const adaCari = computed(() => search.value.trim() !== '')
/**
 * D-14: isi tetap (populasi, dibuat, dilewati); hanya tampilannya bergaya stat. Putusan Horii (R1): teks memakai kalimat
 * main "Populasi N pegawai · dibuat N · dilewati N" — label "Populasi"/"dibuat"/"dilewati", satuan "pegawai" di populasi.
 */
const statHasil = computed(() =>
  hasilTambah.value
    ? [
        { kunci: 'populasi', angka: hasilTambah.value.ringkasan.jumlah_populasi, label: 'Populasi', satuan: 'pegawai' },
        { kunci: 'dibuat', angka: hasilTambah.value.ringkasan.jumlah_dibuat, label: 'dibuat', satuan: '' },
        { kunci: 'dilewati', angka: hasilTambah.value.ringkasan.jumlah_dilewati, label: 'dilewati', satuan: '' },
      ]
    : [],
)
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col gap-4" data-testid="saldo-page">
      <h1 class="sr-only">Saldo Cuti</h1>

      <UiNotice v-if="notice" appearance="v5" tone="success" data-testid="saldo-notice">{{ notice }}</UiNotice>

      <UiCard v-if="hasilTambah" glass title="Hasil Tambah Saldo" class="shrink-0" data-testid="saldo-hasil">
        <dl class="grid gap-3 sm:grid-cols-3" data-testid="saldo-hasil-ringkasan">
          <!-- R1 F-5: dt (label) sebelum dd (angka) di DOM; angka tetap tampil di atas lewat flex-col-reverse. -->
          <div
            v-for="s in statHasil"
            :key="s.kunci"
            class="flex flex-col-reverse rounded-v5-lg border border-v5-border-subtle bg-white/70 px-4 py-3"
            :data-testid="`saldo-stat-${s.kunci}`"
          >
            <dt class="text-[0.8125rem] leading-5 text-v5-text-muted">{{ s.label }}</dt>
            <dd class="leading-9 text-v5-text">
              <span class="text-[1.75rem] font-semibold tabular-nums" data-ui="stat-angka">{{ s.angka }}</span>
              <span v-if="s.satuan" class="whitespace-pre text-[0.875rem] text-v5-text-secondary">{{ ` ${s.satuan}` }}</span>
            </dd>
          </div>
        </dl>
        <div v-if="hasilTambah.dilewati.length" class="mt-4">
          <p class="text-[0.875rem] font-semibold text-v5-text">Pegawai yang dilewati:</p>
          <ul class="scrollbar-slim mt-1 max-h-40 list-disc space-y-1 overflow-y-auto pl-5 text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="saldo-hasil-dilewati">
            <li v-for="d in hasilTambah.dilewati" :key="d.nip">{{ d.nama }} ({{ d.nip }}): {{ d.alasan }}</li>
          </ul>
        </div>
      </UiCard>

      <UiCard glass title="Daftar Saldo" subtitle="Saldo cuti pegawai per tahun dalam lingkup Anda." flush fill class="flex min-h-0 flex-1 flex-col">
        <UiTableToolbar class="shrink-0 border-t border-white/60" data-testid="saldo-filter">
          <template #left>
            <UiButton data-testid="saldo-tambah" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Saldo</UiButton>
          </template>
          <template #right>
            <label class="flex items-center gap-2 text-[0.8125rem] text-v5-text-secondary">
              Tahun
              <UiTextField v-model="tahun" type="number" appearance="v5" class="w-24" data-testid="saldo-filter-tahun" />
            </label>
            <UiSearchInput v-model="search" placeholder="Cari NIP / nama" label="Cari NIP atau nama pegawai" class="w-full sm:w-[17.5rem]" data-testid="saldo-search" />
          </template>
        </UiTableToolbar>

        <div v-if="failure" class="p-5" data-testid="saldo-failure" :data-state="tipeGalat">
          <UiStateMessage :type="tipeGalat" :title="failure" compact>
            <template #actions>
              <UiButton variant="primary" data-testid="saldo-muat-ulang" @click="muat">{{ tipeGalat === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
            </template>
          </UiStateMessage>
        </div>
        <div v-else-if="memuat" class="table-fill" data-testid="saldo-memuat"><UiTableSkeleton :rows="6" :cols="8" /></div>
        <div v-else-if="tanpaData" class="p-5" data-testid="saldo-kosong">
          <UiStateMessage :type="adaCari ? 'no-result' : 'no-data'" title="Belum ada saldo cuti untuk tahun ini." compact />
        </div>
        <div v-else ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" data-testid="saldo-table-scroll" @scroll.passive="updateActionsShadow">
          <table class="w-full min-w-[46rem] border-collapse text-left" data-testid="saldo-tabel">
            <thead>
              <tr>
                <th scope="col" :class="TH">NIP</th>
                <th scope="col" :class="[TH, 'min-w-[12rem]']">Nama</th>
                <th scope="col" :class="[TH, 'text-right']">N</th>
                <th scope="col" :class="[TH, 'text-right']">N-1</th>
                <th scope="col" :class="[TH, 'text-right']">N-2</th>
                <th scope="col" :class="[TH, 'text-right']">Utang</th>
                <th scope="col" :class="[TH, 'text-right']">Ditangguhkan</th>
                <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in daftar?.items ?? []" :key="row.id" class="group hover:bg-slate-50/70" :data-testid="`saldo-baris-${row.id}`">
                <td :class="[TD, 'whitespace-nowrap tabular-nums text-v5-text-secondary']">{{ row.nip }}</td>
                <td :class="[TD, 'font-medium']">{{ row.nama }}</td>
                <td :class="[TD, 'text-right tabular-nums']">{{ row.sisa_cuti }}</td>
                <td :class="[TD, 'text-right tabular-nums']">{{ row.sisa_cuti_n1 }}</td>
                <td :class="[TD, 'text-right tabular-nums']">{{ row.sisa_cuti_n2 }}</td>
                <td :class="[TD, 'text-right tabular-nums']">{{ row.utang_cuti }}</td>
                <td :class="[TD, 'text-right tabular-nums']">{{ row.sisa_cuti_ditangguhkan }}</td>
                <td :class="[TD, 'sticky right-0 z-10 bg-white text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
                  <RowActionsMenu :actions="aksiBaris()" :label="`Aksi untuk saldo ${row.nama} ${row.tahun}`" :testid="`saldo-actions-${row.id}`" @select="onAksi(row, $event)" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="daftar && daftar.total > PER_PAGE" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="daftar.total" />
        </div>
      </UiCard>

      <SaldoCutiFormDialog v-model:open="formOpen" :row="formRow" :tahun-awal="Number(tahun) || tahunIni" @saved="onTersimpan" />
      <ConfirmDialog
        :open="hapus.open"
        title="Hapus Saldo Cuti"
        :description="`Hapus saldo cuti ${hapus.row?.nama ?? ''} tahun ${hapus.row?.tahun ?? ''}? Data dihapus permanen dan tercatat di audit.`"
        confirm-label="Ya, hapus"
        danger
        :loading="hapus.loading"
        @update:open="(v) => !hapus.loading && (hapus.open = v)"
        @confirm="konfirmasiHapus"
      />
    </div>
  </RedesignShell>
</template>
