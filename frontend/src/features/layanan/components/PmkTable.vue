<script setup lang="ts">
/**
 * Tabel pengajuan PMK (tab Pengajuan Saya / Perlu Persetujuan / Monitoring). Aksi baris lewat ⋮ (AGENTS.md §1,
 * `pmk-actions-<id>`), kolom Aksi sticky kanan dengan bayangan saat tergulir. Status = `StatusLayananBadge` dari server.
 *
 * CR-252 (V5 Fase 4, Figma H-02..H-04, H-10): header V5 (abu, 12 px muted, sticky lewat `table-fill`), baris hover V5,
 * kosong = `UiStateMessage` (judul = teks main; baris kedua opsional dari pemanggil; `no-result` bila ada filter). Kolom,
 * periode tanggal penuh (D-5: PMK tetap tanggal penuh), baris "Ditolak: <alasan>", dan isi ⋮ tidak berubah.
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { computed, ref } from 'vue'

import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiStateMessage, UiTableSkeleton } from '@/shared/ui'

import { aksiBarisPmk, labelAksiPmk } from '../rowActionsPmk'
import type { PmkItem } from '../types'

import StatusLayananBadge from './StatusLayananBadge.vue'

const props = withDefaults(
  defineProps<{
    items: PmkItem[]
    memuat?: boolean
    tampilkanPegawai?: boolean
    busyId?: number | null
    kosong?: string
    /** Baris kedua keadaan kosong (opsional). */
    kosongDeskripsi?: string
    adaFilter?: boolean
    labelBerkas?: Record<string, string>
  }>(),
  { memuat: false, tampilkanPegawai: false, busyId: null, kosong: 'Belum ada pengajuan PMK.', kosongDeskripsi: '', adaFilter: false, labelBerkas: () => ({}) },
)

const emit = defineEmits<{ action: [key: string, row: PmkItem] }>()

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])
const kolom = computed(() => (props.tampilkanPegawai ? 7 : 6))

const periode = (r: PmkItem): string => `${tgl(r.tgl_awal)} s.d. ${tgl(r.tgl_akhir)}`

const TH = 'bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'px-4 py-4 text-[0.875rem] text-v5-text'
</script>

<template>
  <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="pmk-table-scroll" @scroll.passive="updateActionsShadow">
    <table class="w-full min-w-[52rem] border-collapse text-left" data-testid="pmk-table">
      <thead>
        <tr>
          <th v-if="tampilkanPegawai" scope="col" :class="TH">Pegawai</th>
          <th scope="col" :class="TH">Jenis</th>
          <th scope="col" :class="TH">Instansi</th>
          <th scope="col" :class="TH">Periode</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Masa Kerja</th>
          <th scope="col" :class="TH">Status</th>
          <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-v5-border-subtle">
        <tr v-if="memuat && items.length === 0">
          <td :colspan="kolom" class="p-0" data-testid="pmk-memuat"><UiTableSkeleton :rows="6" :cols="kolom" /></td>
        </tr>
        <tr v-else-if="items.length === 0">
          <td :colspan="kolom" class="p-0" data-testid="pmk-empty">
            <UiStateMessage :type="adaFilter ? 'no-result' : 'no-data'" :title="kosong" :description="adaFilter ? '' : kosongDeskripsi" compact />
          </td>
        </tr>
        <tr v-for="row in items" v-else :key="row.id" class="group transition-colors hover:bg-slate-50/70" :data-testid="`pmk-row-${row.id}`">
          <td v-if="tampilkanPegawai" :class="TD">
            <span v-if="row.nama" class="block font-medium">{{ row.nama }}</span>
            <span class="block text-[0.8125rem] tabular-nums text-v5-text-muted">{{ row.nip }}</span>
          </td>
          <td :class="TD">{{ row.jenis_pmk }}</td>
          <td :class="TD">{{ row.instansi }}</td>
          <td :class="TD">{{ periode(row) }}</td>
          <td :class="[TD, 'whitespace-nowrap']">{{ row.mker_th }} th {{ row.mker_bl }} bln</td>
          <td class="px-4 py-4">
            <StatusLayananBadge :label="row.label_status" :nada="row.nada_status" />
            <span v-if="row.status === 2 && row.reason_note" class="mt-1 block text-[0.75rem] leading-4 text-v5-error-strong">Ditolak: {{ row.reason_note }}</span>
          </td>
          <td class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
            <RowActionsMenu
              :actions="aksiBarisPmk(row, { busy: busyId === row.id, labelBerkas })"
              :label="labelAksiPmk(row, periode(row))"
              :testid="`pmk-actions-${row.id}`"
              @select="(key) => emit('action', key, row)"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
