<script setup lang="ts">
/**
 * Tabel kasus (Tugas Saya & Daftar Kasus, prototipe v28 `vTugas`/`vKasus`). Satu aksi baris → tombol ikon langsung "Buka"
 * (AGENTS.md §1: aria-label "Buka <nomor>", testid `disiplin-buka-<id>`), kolom Aksi sticky paling kanan.
 * Item Biro Keuangan tidak memuat tenggat (DTO terbatas) → "—".
 */
import { FolderOpen } from 'lucide-vue-next'
import { ref } from 'vue'

import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiIconButton, UiTableSkeleton } from '@/shared/ui'

import { LABEL_KEADAAN, NAMA_TAHAP } from '../constants'
import { teksTenggat } from '../kasus'
import type { Keadaan, KasusItem } from '../types'

const props = withDefaults(
  defineProps<{
    items: KasusItem[]
    memuat?: boolean
    /** Teks saat daftar kosong. */
    kosong?: string
  }>(),
  { memuat: false, kosong: 'Belum ada kasus.' },
)

const emit = defineEmits<{ buka: [item: KasusItem] }>()

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])

const TONE_KEADAAN: Record<Keadaan, 'info' | 'success' | 'neutral'> = {
  berjalan: 'info',
  selesai: 'success',
  tidak_dilanjutkan: 'neutral',
}

const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
</script>

<template>
  <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="disiplin-tabel" @scroll.passive="updateActionsShadow">
    <table class="min-w-full text-sm">
      <thead class="bg-slate-50">
        <tr>
          <th scope="col" :class="TH">Nomor</th>
          <th scope="col" :class="TH">Terlapor</th>
          <th scope="col" :class="TH">Tahap</th>
          <th scope="col" :class="TH">Status</th>
          <th scope="col" :class="TH">Tenggat</th>
          <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-if="memuat">
          <td colspan="6" class="p-0"><UiTableSkeleton :rows="5" :cols="6" label="Memuat daftar kasus" /></td>
        </tr>
        <tr v-else-if="items.length === 0">
          <td colspan="6" class="px-4 py-8 text-center text-slate-500" data-testid="disiplin-tabel-kosong">{{ kosong }}</td>
        </tr>
        <template v-else>
          <tr v-for="row in items" :key="row.id" class="group" :data-testid="`disiplin-baris-${row.id}`">
            <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">{{ row.nomor }}</td>
            <td class="px-4 py-3">
              <p class="text-slate-800">{{ row.terlapor.nama }}</p>
              <p class="text-xs text-slate-500">{{ row.terlapor.nip }} · {{ row.terlapor.jenis_asn }}</p>
            </td>
            <td class="px-4 py-3 text-slate-700">{{ row.mode === 'koreksi' ? 'Koreksi/Pemulihan' : `${row.tahap} · ${NAMA_TAHAP[row.tahap] ?? ''}` }}</td>
            <td class="px-4 py-3">
              <UiBadge :tone="TONE_KEADAAN[row.keadaan]" size="sm">{{ LABEL_KEADAAN[row.keadaan] }}</UiBadge>
            </td>
            <td class="whitespace-nowrap px-4 py-3" :class="row.lewat_hari && row.lewat_hari > 0 ? 'font-medium text-red-700' : 'text-slate-600'">
              {{ row.keadaan === 'berjalan' ? teksTenggat(row.batas_tahap, row.lewat_hari, row.sisa_hari_kerja, row.menunggu_putusan) : '—' }}
            </td>
            <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
              <UiIconButton :icon="FolderOpen" :label="`Buka ${row.nomor}`" :testid="`disiplin-buka-${row.id}`" @click="emit('buka', row)" />
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>
