<script setup lang="ts">
/**
 * Tabel daftar pegawai Laporan Tukin (PRD 5C §7.3; API `GET presensi/tukin/pegawai[-il]`). Kolom mengikuti respons API
 * (Nama + NIP, Gol/Ruang, Jabatan, Eselon, Unit/Satker, Pendidikan, Jenis Pegawai), bukan semua kolom legacy `list_lt.php`.
 * CR-282 (keputusan Horii 14-12, Figma Fase 5 D-01 "Menu aksi"): aksi baris lewat menu ⋮ `RowActionsMenu` (AGENTS.md §1) —
 * "Lihat laporan" lalu "Unduh PDF"; label tombol "Aksi untuk <nama>", testid `tukin-actions-<nip>`. Unduh PDF `disabled`
 * dengan keterangan alasannya selama satu unduhan berjalan. Ini pengecualian dari keputusan 30-11 (tombol ikon, MAKE-099).
 */
import { Download, Eye } from 'lucide-vue-next'
import { ref } from 'vue'

import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiAvatar, UiStateMessage, UiTableSkeleton } from '@/shared/ui'

import type { PegawaiTukin } from '../types.laporan.tukin'

/** CR-267: `adaHasil` false (belum ada respons / galat) → teks kosong tidak tampil. */
const props = withDefaults(
  defineProps<{ items: PegawaiTukin[]; memuat?: boolean; mengunduh?: string | null; adaHasil?: boolean }>(),
  { memuat: false, mengunduh: null, adaHasil: true },
)

const emit = defineEmits<{ action: [key: 'lihat' | 'pdf', row: PegawaiTukin] }>()

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])

/** Unduh PDF tidak boleh dipilih selama satu unduhan berjalan (alasan tampil sebagai keterangan item). */
function aksiBaris(): RowAction[] {
  const sibuk = props.mengunduh !== null
  return [
    { key: 'lihat', label: 'Lihat laporan', icon: Eye },
    { key: 'pdf', label: 'Unduh PDF', icon: Download, disabled: sibuk, keterangan: sibuk ? 'Tunggu unduhan PDF yang sedang berjalan selesai.' : undefined },
  ]
}

const pendidikan = (p: PegawaiTukin['pendidikan']): string => [p.strata, p.jurusan].filter((s) => s !== '').join(' - ')

// CR-276: sel tabel V5.
const TH = 'whitespace-nowrap border-y border-v5-border-subtle bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted first:pl-5 last:pr-5'
const TD = 'border-b border-v5-border-subtle px-4 py-3 text-[0.875rem] leading-5 text-v5-text first:pl-5 last:pr-5'
</script>

<template>
  <!-- CR-276: tabel V5 selebar kartu; skeleton dan keadaan kosong di luar tabel (UiStateMessage). Aksi baris lewat ⋮ (CR-282). -->
  <div v-if="memuat && items.length === 0" class="table-fill border-t border-v5-border-subtle [--table-fill-min:20rem]" data-testid="tukin-pegawai-memuat">
    <UiTableSkeleton :rows="6" :cols="8" />
  </div>
  <div v-else-if="adaHasil && items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="tukin-pegawai-kosong">
    <UiStateMessage type="no-result" title="Tidak ada pegawai untuk filter ini." compact />
  </div>
  <div v-else ref="wadah" class="table-fill scrollbar-slim overflow-x-auto [--table-fill-min:20rem]" @scroll.passive="updateActionsShadow">
    <table class="w-full border-collapse text-left" data-testid="tukin-pegawai-table">
      <thead>
        <tr>
          <th scope="col" :class="[TH, 'col-sticky-kiri !bg-slate-50']">Nama</th>
          <th scope="col" :class="TH">Gol/Ruang</th>
          <th scope="col" :class="TH">Jabatan</th>
          <th scope="col" :class="TH">Eselon</th>
          <th scope="col" :class="TH">Unit / Satker</th>
          <th scope="col" :class="TH">Pendidikan</th>
          <th scope="col" :class="TH">Jenis Pegawai</th>
          <th scope="col" :class="[TH, 'sticky right-0 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in items" :key="row.nip" class="align-top" :data-testid="`tukin-row-${row.nip}`">
          <td :class="[TD, 'col-sticky-kiri min-w-[20rem]']">
            <div class="flex items-center gap-3">
              <UiAvatar :name="row.nama" size="md" alt="" />
              <div class="min-w-0">
                <span class="block font-medium text-v5-text">{{ row.nama }}</span>
                <span class="block tabular-nums text-v5-text-secondary">{{ row.nip }}</span>
              </div>
            </div>
          </td>
          <td :class="TD">{{ row.gol_ruang || '-' }}</td>
          <td :class="[TD, 'min-w-[18rem]']">{{ row.jabatan || '-' }}</td>
          <td :class="TD">{{ row.eselon || '-' }}</td>
          <td :class="[TD, 'min-w-[24rem]']">
            <span class="block">{{ row.unit || '-' }}</span>
            <span v-if="row.satker" class="block text-[0.8125rem] text-v5-text-secondary">{{ row.satker }}</span>
          </td>
          <td :class="[TD, 'min-w-[18rem]']">{{ pendidikan(row.pendidikan) || '-' }}</td>
          <td :class="[TD, 'min-w-[10rem]']">{{ row.jenis_pegawai || '-' }}</td>
          <td :class="[TD, 'sticky right-0 whitespace-nowrap bg-white text-right', { 'shadow-sticky-end': actionsShadow }]">
            <RowActionsMenu :actions="aksiBaris()" :label="`Aksi untuk ${row.nama}`" :testid="`tukin-actions-${row.nip}`" @select="emit('action', $event as 'lihat' | 'pdf', row)" />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
