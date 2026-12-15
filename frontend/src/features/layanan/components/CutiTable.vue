<script setup lang="ts">
/**
 * Tabel daftar cuti (tab Cuti Saya / Perlu Persetujuan / Monitoring dan pengingat). Aksi baris lewat ⋮ (AGENTS.md §1,
 * `cuti-actions-<id>`), kolom Aksi sticky kanan dengan bayangan saat tergulir (`useStickyActionsShadow`). Status =
 * `StatusLayananBadge` dari data server; stepper tidak ditampilkan di tabel (ada di detail).
 *
 * CR-248 (V5 Fase 4, Figma B-01..B-05): header V5 (abu, 12 px muted, sticky lewat `table-fill`), baris hover V5, kosong =
 * `UiStateMessage` (teks main; `no-result` bila ada filter), Tanggal = rentang ringkas "14–18 Des 2026" (D-5). Atasan /
 * Pejabat tetap dua baris; isi ⋮ tetap dari `aksi {}` server.
 * CR-304: kolom Tanggal dipisah menjadi Tanggal Mulai dan Tanggal Selesai (format "14 Des 2026"); tidak sortable (tabel
 * Cuti tidak punya kolom sortable).
 */
import { computed, ref } from 'vue'

import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiStateMessage, UiTableSkeleton } from '@/shared/ui'
import { rentangTanggalRingkas } from '@/shared/utils/rentangTanggal'

import { aksiBarisCuti, labelAksiCuti } from '../rowActionsCuti'
import { periodePenuhCuti } from '../teksCuti'
import type { CutiItem } from '../types'

import StatusLayananBadge from './StatusLayananBadge.vue'

const props = withDefaults(
  defineProps<{ items: CutiItem[]; memuat?: boolean; tampilkanPegawai?: boolean; busyId?: number | null; kosong?: string; adaFilter?: boolean }>(),
  { memuat: false, tampilkanPegawai: false, busyId: null, kosong: 'Belum ada pengajuan cuti.', adaFilter: false },
)

const emit = defineEmits<{ action: [key: string, row: CutiItem] }>()

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])

const kolom = computed(() => (props.tampilkanPegawai ? 8 : 7))

/** Satu tanggal "14 Des 2026" (rentang dengan dirinya sendiri = tanggal tunggal). */
const tanggal = (v: string): string => rentangTanggalRingkas(v, v)

const TH = 'bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'px-4 py-4 text-[0.875rem] text-v5-text'
</script>

<template>
  <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="cuti-table-scroll" @scroll.passive="updateActionsShadow">
    <table class="w-full min-w-[58rem] border-collapse text-left" data-testid="cuti-table">
      <thead>
        <tr>
          <th v-if="tampilkanPegawai" scope="col" :class="TH">Pegawai</th>
          <th scope="col" :class="TH">Jenis Cuti</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Tanggal Mulai</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Tanggal Selesai</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Lama</th>
          <th scope="col" :class="TH">Atasan / Pejabat</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Status</th>
          <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-v5-border-subtle">
        <tr v-if="memuat && items.length === 0">
          <td :colspan="kolom" class="p-0" data-testid="cuti-memuat"><UiTableSkeleton :rows="6" :cols="kolom" /></td>
        </tr>
        <tr v-else-if="items.length === 0">
          <td :colspan="kolom" class="p-0" data-testid="cuti-empty">
            <UiStateMessage :type="adaFilter ? 'no-result' : 'no-data'" :title="kosong" compact />
          </td>
        </tr>
        <tr v-for="row in items" v-else :key="row.id" class="group transition-colors hover:bg-slate-50/70" :data-testid="`cuti-row-${row.id}`">
          <td v-if="tampilkanPegawai" :class="TD">
            <span class="block font-medium">{{ row.nama }}</span>
            <span class="block text-[0.8125rem] tabular-nums text-v5-text-muted">{{ row.nip }}</span>
          </td>
          <td :class="TD">{{ row.nama_jenis_cuti }}</td>
          <td :class="[TD, 'whitespace-nowrap']" data-testid="cuti-tgl-mulai">{{ tanggal(row.tgl_mulai) }}</td>
          <td :class="[TD, 'whitespace-nowrap']" data-testid="cuti-tgl-selesai">{{ tanggal(row.tgl_akhir) }}</td>
          <td :class="[TD, 'whitespace-nowrap']">{{ row.lama_cuti }} hari</td>
          <td :class="TD">
            <span class="block">{{ row.nama_atasan_langsung ?? '—' }}</span>
            <span class="block text-[0.8125rem] text-v5-text-muted">{{ row.nama_yang_menyetujui ?? '—' }}</span>
          </td>
          <td class="px-4 py-4"><StatusLayananBadge :label="row.label_status" :nada="row.nada_status" /></td>
          <td class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
            <RowActionsMenu
              :actions="aksiBarisCuti(row, { busy: busyId === row.id })"
              :label="labelAksiCuti(row, periodePenuhCuti(row), tampilkanPegawai)"
              :testid="`cuti-actions-${row.id}`"
              @select="(key) => emit('action', key, row)"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
