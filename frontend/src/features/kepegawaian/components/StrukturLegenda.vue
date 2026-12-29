<script setup lang="ts">
/**
 * CR-349: legenda warna bagan Struktur Organisasi (Figma Flow 43, komponen "Struktur · Legenda Warna" `3238:275654`):
 * kotak contoh per tingkat (warna sama dengan `OrgChartNode`), Lowong, JF garis putus-putus, lencana Plt./Plh. Komponen
 * lokal fitur (hanya dipakai halaman ini; swatch + `UiBadge` yang sudah ada). Informasi saja, bukan kontrol.
 */
import { UiBadge } from '@/shared/ui'

const ITEM = [
  { label: 'Menteri', kelas: 'border-v5-error-strong bg-v5-error-subtle' },
  { label: 'Eselon I', kelas: 'border-v5-warning-strong bg-v5-warning-subtle' },
  { label: 'Eselon II', kelas: 'border-v5-success-strong bg-v5-success-subtle' },
  { label: 'Eselon III', kelas: 'border-v5-info-strong bg-v5-info-subtle' },
  { label: 'Eselon IV', kelas: 'border-v5-primary bg-brand-secondary' },
  { label: 'Lowong', kelas: 'border-v5-border-strong bg-v5-disabled' },
  { label: 'Jabatan fungsional dan pelaksana', kelas: 'border-dashed border-v5-border-strong bg-white/70' },
] as const
</script>

<template>
  <ul class="flex flex-wrap items-center gap-x-3.5 gap-y-2" aria-label="Keterangan warna bagan" data-testid="struktur-legenda">
    <li v-for="item in ITEM" :key="item.label" class="flex items-center gap-1.5">
      <span class="h-4 w-4 shrink-0 rounded border" :class="item.kelas" aria-hidden="true" />
      <span class="text-body2 text-v5-text-secondary">{{ item.label }}</span>
    </li>
    <li>
      <UiBadge tone="secondary" size="md" dot>Plt./Plh.</UiBadge>
    </li>
  </ul>
</template>
