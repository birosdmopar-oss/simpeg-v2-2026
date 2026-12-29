<script setup lang="ts">
/**
 * Tabel Daftar Pegawai (§4.1.5, Gambar 18–21): kolom dinamis (dipilih lewat "Filter Kolom"), sel Nama/NIP berisi
 * avatar inisial + nama (tautan ke detail) + NIP.
 * Filter daftar = panel filter + pencarian lanjutan di halaman (MAKE-014); baris filter per kolom (Gambar 18) belum dibawa
 * (kartu lanjutan).
 *
 * Penyimpangan disengaja dari mockup: tombol ⋮ berada di kolom "Aksi" paling KANAN (menempel saat digulir),
 * bukan di kiri seperti Gambar 18 — aturan proyek AGENTS.md §1 mewajibkan semua tabel seragam. Menunggu keputusan.
 *
 * CR-218 (V5, putusan H4): urut lewat judul kolom (`UiSortableTh`, `aria-sort`) untuk kolom yang punya kunci `sort` di
 * server (Nama/NIP → nama, Jabatan, Satuan Kerja, Unit Kerja, KP (Gol)); kolom lain berjudul teks biasa. Komponen ini
 * hanya memancarkan `sort`; halaman yang menentukan arah. Isi keadaan kosong bisa diganti lewat slot `kosong`.
 *
 * CR-336: selama memuat (awal maupun muat ulang karena cari/filter/urut/halaman) tampil pil spinner "Memuat data
 * pegawai…" di tengah area tabel (sticky, tetap terlihat saat digulir); saat muat ulang baris lama diredupkan (opacity
 * per `<tr>`; opacity `<tbody>` tidak dirender Chrome pada tabel border-collapse) dan tabel `aria-busy`. Muat awal
 * tetap memakai kerangka `UiTableSkeleton` (label status sudah ada di sana, pil aria-hidden).
 */
import { computed } from 'vue'

import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { UiAvatar, UiBadge, UiSortableTh, UiSpinner, UiStateMessage, UiTableSkeleton, UiTooltip } from '@/shared/ui'

import { COLUMN_BY_KEY, fullName, nadaJenisPegawai, type KunciUrut } from '../columns'
import type { AksiPegawaiBaris, PegawaiListItem } from '../types'

const props = defineProps<{
  rows: PegawaiListItem[]
  columnKeys: string[]
  loading: boolean
  canDelete: boolean
  /** CR-243 R1 (F-9): item ⋮ "Edit Biodata" (Super Admin), terpisah dari hak Hapus. */
  canEditBiodata?: boolean
  /** NIP yang sedang dihapus: item "Hapus" baris itu nonaktif (AGENTS.md §1.4). */
  busyNip?: string | null
  /** Kunci dan arah urut yang sedang berlaku (untuk `aria-sort` dan ikon judul kolom). */
  sort?: KunciUrut
  order?: 'asc' | 'desc'
}>()

const emit = defineEmits<{
  action: [key: AksiPegawaiBaris, row: PegawaiListItem]
  sort: [key: KunciUrut]
}>()

/** CR-395 (U-31): mulai jumlah kolom ini (mis. dengan kolom SKP Periodik) tabel dipadatkan supaya muat di laptop. */
const KOLOM_BANYAK = 8
const columns = computed(() => props.columnKeys.map((k) => COLUMN_BY_KEY[k]).filter(Boolean))
/** CR-336: muat ulang saat baris lama masih tampil. */
const muatUlang = computed(() => props.loading && props.rows.length > 0)

function actionsFor(row: PegawaiListItem): RowAction[] {
  return [
    { key: 'detail', label: 'Lihat detail' },
    // CR-243 (K-2/K-3, F-9): hanya Super Admin (sama dengan hak Hapus); pegawai berstatus 10 tidak bisa diubah.
    { key: 'edit-biodata', label: 'Edit Biodata', hidden: !props.canEditBiodata, disabled: Number(row.status) === 10 },
    { key: 'hapus', label: 'Hapus', danger: true, hidden: !props.canDelete, disabled: props.busyNip === row.nip },
  ]
}
/**
 * CR-200 (D3): header satu baris, latar opak slate-50 (termasuk pojok Aksi) dan garis bawah inset yang ikut menempel saat
 * tabel digulir (baris pengatur jarak terpisah ikut sticky di top 0 sehingga garisnya hilang). z-index dari main.css.
 */
const TH = 'bg-slate-50 px-4 pb-3 pt-4 align-bottom shadow-[inset_0_-1px_0_rgb(226_232_240)]'
</script>

<template>
  <div class="table-fill scrollbar-slim overflow-x-auto">
    <!-- CR-336: pil spinner memuat; sticky di tengah area gulir (h-0 agar tidak menggeser tabel), di bawah header (z 16). -->
    <div v-if="loading" class="pointer-events-none sticky left-0 top-1/2 z-[15] flex h-0 w-full justify-center" data-testid="pegawai-memuat">
      <div
        class="flex -translate-y-1/2 items-center gap-3 rounded-full border border-slate-200 bg-white px-5 py-3 text-body1 font-semibold text-brand-primary shadow-lg"
        :role="muatUlang ? 'status' : undefined"
        :aria-hidden="muatUlang ? undefined : 'true'"
      >
        <UiSpinner size="lg" decorative />
        <span>Memuat data pegawai…</span>
      </div>
    </div>
    <table
      class="tabel-rapat w-full min-w-[52rem] border-collapse text-left text-body1"
      :class="{ 'tabel-padat': columns.length >= KOLOM_BANYAK }"
      :aria-busy="loading || undefined"
      data-testid="pegawai-table"
    >
      <thead>
        <tr class="text-body2 font-semibold text-slate-900">
          <UiSortableTh
            v-for="column in columns"
            :key="column.key"
            :class="TH"
            :label="column.label"
            :sortable="!!column.sort"
            :active="!!column.sort && column.sort === sort"
            :order="order"
            :testid="`urut-${column.key}`"
            @sort="column.sort && emit('sort', column.sort)"
          />
          <th scope="col" :class="[TH, 'sticky right-0 text-right max-sm:px-2']">Aksi</th>
        </tr>
      </thead>

      <tbody class="divide-y divide-slate-200">
        <!-- CR-215: skeleton dan keadaan kosong memakai komponen V5 bersama (UiTableSkeleton / UiStateMessage); teks tetap. -->
        <tr v-if="loading && rows.length === 0">
          <td :colspan="columns.length + 1" class="p-0" data-testid="pegawai-loading">
            <UiTableSkeleton :rows="8" :cols="Math.min(columns.length, 6)" label="Memuat data pegawai" />
          </td>
        </tr>

        <tr v-else-if="rows.length === 0">
          <td :colspan="columns.length + 1" class="p-0" data-testid="pegawai-empty">
            <slot name="kosong">
              <UiStateMessage type="no-result" title="Tidak ada pegawai yang cocok" description="Ubah kata kunci untuk melihat data lain." />
            </slot>
          </td>
        </tr>

        <template v-else>
        <tr
          v-for="row in rows"
          :key="row.nip"
          class="transition-[background-color,opacity] hover:bg-slate-50/70"
          :class="{ 'opacity-40': muatUlang }"
          :data-testid="`pegawai-row-${row.nip}`"
        >
          <td v-for="column in columns" :key="column.key" class="px-4 py-3 align-middle">
            <div v-if="column.key === 'nama_nip'" class="flex min-w-[14rem] items-center gap-3 max-sm:min-w-[10.5rem]">
              <UiAvatar :name="row.nama" size="md" alt="" />
              <div class="min-w-0">
                <RouterLink
                  :to="{ name: 'pegawai-detail', params: { nip: row.nip } }"
                  class="block font-medium text-slate-900 hover:text-brand-link hover:underline"
                >
                  {{ fullName(row) }}
                </RouterLink>
                <span class="block text-body2 text-slate-500">{{ row.nip }}</span>
                <!-- CR-298: penanda "Ada perubahan diproses" (CR-243 K-1 B) tidak lagi ditampilkan di daftar; kolom
                     `ada_pengajuan_biodata` tetap dikirim server. -->
              </div>
            </div>
            <UiTooltip v-else-if="column.key === 'jenis_pegawai' && row.jenis_pegawai" :content="row.jenis_pegawai">
              <UiBadge :tone="nadaJenisPegawai(row.id_jenis_pegawai)" data-testid="badge-jenis-pegawai">
                {{ row.jenis_pegawai }}
              </UiBadge>
            </UiTooltip>
            <span v-else class="text-slate-700">{{ column.value(row) }}</span>
          </td>

          <td class="sticky right-0 bg-white px-4 py-3 text-right align-middle max-sm:px-2 max-sm:shadow-sticky-end">
            <RowActionsMenu
              :actions="actionsFor(row)"
              :label="`Aksi untuk ${row.nama}`"
              :testid="`pegawai-actions-${row.nip}`"
              @select="(key) => emit('action', key as AksiPegawaiBaris, row)"
            />
          </td>
        </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>
