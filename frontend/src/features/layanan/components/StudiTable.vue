<script setup lang="ts">
/**
 * Tabel daftar TB/IB: NIP · Nama · Status (badge dari server) · Tanggal · Aksi ⋮ (AGENTS §1; item dari `aksi {}` server).
 * Kolom Aksi sticky kanan; wadah tabel memakai pola gulir CR-069/CR-070.
 *
 * CR-251 (V5 Fase 4, Figma F-01..F-04/G-01): header tabel V5 (12 px muted, tanpa huruf kapital), baris V5, keadaan
 * kosong `UiStateMessage` (teks main). Kolom, isi sel, dan tanggal penuh (D-5) tetap main.
 */
import { ref, toRef } from 'vue'

import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiStateMessage, UiTableSkeleton } from '@/shared/ui'

import { aksiBarisStudi, labelAksiStudi } from '../rowActionsStudi'
import type { StudiConfig } from '../studiConfig'
import type { StudiItem } from '../services/studi.service'
import type { NadaStatus } from '../types'

const props = withDefaults(defineProps<{ rows: StudiItem[]; cfg: StudiConfig; memuat: boolean; kosongPesan: string; adaFilter?: boolean }>(), { adaFilter: false })
const emit = defineEmits<{ aksi: [row: StudiItem, key: string] }>()

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [toRef(props, 'rows'), toRef(props, 'memuat')])

/** Nada status dari server → nada badge; nilai tak dikenal jatuh ke netral. */
const TONE: Partial<Record<NadaStatus, 'success' | 'warning' | 'danger' | 'info' | 'neutral'>> = {
  success: 'success',
  warning: 'warning',
  danger: 'danger',
  info: 'info',
  primary: 'info',
  neutral: 'neutral',
  secondary: 'neutral',
}
const nadaTone = (nada: NadaStatus) => TONE[nada] ?? 'neutral'

const TH = 'bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'

const tanggal = (t: string): string => (t ? t.split('-').reverse().join('/') : '-')
</script>

<template>
  <div ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" :data-testid="`${cfg.testid}-table-scroll`" @scroll.passive="updateActionsShadow">
    <table class="min-w-full text-left" :data-testid="`${cfg.testid}-tabel`">
      <thead>
        <tr>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">NIP</th>
          <th scope="col" :class="[TH, 'min-w-[12rem]']">Nama</th>
          <th scope="col" :class="[TH, 'min-w-[14rem]']">Institusi</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Periode</th>
          <th scope="col" :class="[TH, 'whitespace-nowrap']">Status</th>
          <th scope="col" :class="[TH, 'sticky right-0 z-10 whitespace-nowrap text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-v5-border-subtle">
        <tr v-if="memuat">
          <td colspan="6" class="p-0"><UiTableSkeleton :rows="6" :cols="6" /></td>
        </tr>
        <tr v-else-if="rows.length === 0">
          <td colspan="6" class="p-0" :data-testid="`${cfg.testid}-kosong`">
            <UiStateMessage :type="adaFilter ? 'no-result' : 'no-data'" :title="kosongPesan" compact />
          </td>
        </tr>
        <tr v-for="row in rows" v-else :key="row.id" class="group transition-colors hover:bg-slate-50/70" :data-testid="`${cfg.testid}-baris-${row.id}`">
          <td class="whitespace-nowrap px-4 py-4 text-[0.875rem] tabular-nums text-v5-text-secondary">{{ row.nip }}</td>
          <td class="px-4 py-4 text-[0.875rem] font-medium text-v5-text">{{ row.nama ?? '-' }}</td>
          <td class="px-4 py-4 text-[0.875rem] text-v5-text">{{ row.institusi_pendidikan || '-' }}</td>
          <td class="whitespace-nowrap px-4 py-4 text-[0.875rem] text-v5-text">{{ tanggal(row.tgl_mulai) }} – {{ tanggal(row.tgl_akhir) }}</td>
          <td class="px-4 py-4" :data-testid="`${cfg.testid}-status-${row.id}`">
            <UiBadge :tone="nadaTone(row.nada_status)" size="sm" class="whitespace-nowrap">
              {{ row.label_status }}
            </UiBadge>
          </td>
          <td class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
            <RowActionsMenu
              :actions="aksiBarisStudi(row, cfg)"
              :label="labelAksiStudi(row, cfg)"
              :testid="`${cfg.testid}-actions-${row.id}`"
              @select="emit('aksi', row, $event)"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
