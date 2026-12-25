<script setup lang="ts">
/**
 * Tabel Riwayat PMK final (`riwayat_pmk`, dari impor/SIASN — tidak dibuat lewat aplikasi). Menu ⋮ untuk semua yang
 * melihat riwayat: Unduh per arsip (keputusan Horii 28-10, ikut legacy `list.php:70-77`); role 1 (`can_edit` server) menambah Kelola arsip → Hapus (`danger`). Aksi baris lewat ⋮ (AGENTS.md §1, `riwayat-pmk-actions-<id>`).
 *
 * CR-252 (V5 Fase 4, Figma H-01): header V5 (abu, 12 px muted), baris hover V5, kosong = `UiStateMessage` (teks main;
 * `no-result` bila ada pencarian). Kolom, "N berkas", tanggal penuh, dan isi ⋮ tidak berubah.
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { computed, ref } from 'vue'

import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiStateMessage, UiTableSkeleton } from '@/shared/ui'

import type { RiwayatPmkItem } from '../types'

const props = withDefaults(defineProps<{ items: RiwayatPmkItem[]; memuat?: boolean; tampilkanNip?: boolean; bisaUbah?: boolean; adaFilter?: boolean }>(), {
  memuat: false,
  tampilkanNip: false,
  bisaUbah: false,
  adaFilter: false,
})

const emit = defineEmits<{ action: [key: string, row: RiwayatPmkItem] }>()

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])
const kolom = computed(() => (props.tampilkanNip ? 8 : 7))

/** Unduh per arsip (semua yang melihat riwayat) → Kelola arsip → Hapus (hanya `bisaUbah`, role 1; AGENTS §1). */
const aksi = (row: RiwayatPmkItem): RowAction[] => [
  ...row.arsip.map((a) => ({ key: `unduh:${a.id_attachment}`, label: `Unduh ${a.display_name ?? `arsip ${a.id_attachment}`}` })),
  { key: 'arsip', label: 'Kelola arsip', hidden: !props.bisaUbah },
  { key: 'hapus', label: 'Hapus', danger: true, hidden: !props.bisaUbah },
]

const periode = (r: RiwayatPmkItem): string => (r.tgl_awal && r.tgl_akhir ? `${tgl(r.tgl_awal)} s.d. ${tgl(r.tgl_akhir)}` : '—')

const TH = 'bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'px-4 py-4 text-[0.875rem] text-v5-text'
</script>

<template>
  <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="riwayat-pmk-table-scroll" @scroll.passive="updateActionsShadow">
    <table class="w-full min-w-[52rem] border-collapse text-left" data-testid="riwayat-pmk-table">
      <thead>
        <tr>
          <th v-if="tampilkanNip" scope="col" :class="TH">Pegawai</th>
          <th scope="col" :class="TH">No. SK</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Tanggal SK</th>
          <th scope="col" :class="TH">Instansi</th>
          <th scope="col" :class="TH">Periode</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Masa Kerja</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Arsip SK</th>
          <th scope="col" :class="[TH, 'sticky right-0 z-10 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-v5-border-subtle">
        <tr v-if="memuat && items.length === 0">
          <td :colspan="kolom" class="p-0" data-testid="riwayat-pmk-memuat"><UiTableSkeleton :rows="6" :cols="kolom" /></td>
        </tr>
        <tr v-else-if="items.length === 0">
          <td :colspan="kolom" class="p-0" data-testid="riwayat-pmk-empty">
            <UiStateMessage :type="adaFilter ? 'no-result' : 'no-data'" title="Belum ada riwayat PMK." compact />
          </td>
        </tr>
        <tr v-for="row in items" v-else :key="row.id" class="group transition-colors hover:bg-slate-50/70" :data-testid="`riwayat-pmk-row-${row.id}`">
          <td v-if="tampilkanNip" :class="TD">
            <span v-if="row.nama" class="block font-medium">{{ row.nama }}</span>
            <span class="block text-[0.8125rem] tabular-nums text-v5-text-muted">{{ row.nip }}</span>
          </td>
          <td :class="TD">{{ row.no_sk }}</td>
          <td :class="[TD, 'whitespace-nowrap']">{{ tgl(row.tgl_sk) }}</td>
          <td :class="TD">{{ row.instansi ?? '—' }}</td>
          <td :class="TD">{{ periode(row) }}</td>
          <td :class="[TD, 'whitespace-nowrap']">{{ row.mker_th }} th {{ row.mker_bl }} bln</td>
          <td :class="[TD, 'whitespace-nowrap']">
            <span v-if="row.arsip.length === 0" class="text-v5-text-muted">Belum ada</span>
            <template v-else>{{ row.arsip.length }} berkas</template>
          </td>
          <td class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
            <RowActionsMenu
              :actions="aksi(row)"
              :label="`Aksi untuk riwayat PMK ${row.no_sk}`"
              :testid="`riwayat-pmk-actions-${row.id}`"
              @select="(key) => emit('action', key, row)"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
