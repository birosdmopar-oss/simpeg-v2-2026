<script setup lang="ts">
/**
 * CR-346 (Figma Laporan `3190:225050`): kartu komposisi — donat dengan total di tengah + legenda bernilai dan persen.
 * Memakai `UiDonutChart` (tanpa legenda bawaan) supaya tabel sr-only + caption tetap dari komponen bersama.
 */
import { computed } from 'vue'

import { UiDonutChart } from '@/shared/ui'

const props = defineProps<{
  judul: string
  keterangan: string
  slices: { label: string; value: number; color: string }[]
  testid?: string
}>()

const nf = new Intl.NumberFormat('id-ID')
const total = computed(() => props.slices.reduce((j, s) => j + s.value, 0))
const persen = (v: number): string => (total.value > 0 ? `${Math.round((v / total.value) * 100)}%` : '0%')
</script>

<template>
  <section class="min-w-0 rounded-v5-lg border border-white/70 bg-white/80 p-5 shadow-card" :data-testid="testid">
    <header class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
      <h3 class="text-body1 font-semibold text-v5-text">{{ judul }}</h3>
      <p class="text-caption text-v5-text-muted">{{ keterangan }}</p>
    </header>
    <div class="flex flex-wrap items-center gap-6">
      <div class="relative h-44 w-44 shrink-0">
        <UiDonutChart :slices="slices" legend="none" :caption="judul" />
        <div class="pointer-events-none absolute inset-0 grid place-content-center text-center" aria-hidden="true">
          <span class="text-h3 font-semibold tabular-nums text-v5-text">{{ nf.format(total) }}</span>
          <span class="text-caption text-v5-text-muted">pegawai</span>
        </div>
      </div>
      <ul class="min-w-0 grow basis-48 space-y-2.5">
        <li v-for="s in slices" :key="s.label" class="flex items-center gap-2.5 text-body2 text-slate-700">
          <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: s.color }" aria-hidden="true" />
          <span class="min-w-0 flex-1 break-words">{{ s.label }}</span>
          <span class="font-semibold tabular-nums text-v5-text">{{ nf.format(s.value) }}</span>
          <span class="w-9 text-right text-caption tabular-nums text-v5-text-muted">{{ persen(s.value) }}</span>
        </li>
      </ul>
    </div>
  </section>
</template>
