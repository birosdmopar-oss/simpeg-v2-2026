<script setup lang="ts">
/**
 * Kartu angka ringkas dengan ikon berlatar lembut — dipakai baris atas Dashboard Admin (§4.1.1,
 * Pensiun/Naik Pangkat/Tanda Jasa/KGB, dengan sparkline) dan kartu Pensiun/Naik Pangkat/Tanda Jasa/KGB
 * pada Dashboard Pengguna (§4.2.1, tanpa sparkline tapi dengan garis tepi berwarna).
 *
 * CR-281 (aditif; Figma Fase 5 C-01 "Stat Tile"): `appearance="v5"` = ubin V5 — label huruf kapital kecil, angka besar yang
 * berwarna mengikuti `tone` status (success / warning / danger; tone lain tetap warna teks utama), ikon opsional dalam
 * lingkaran di kanan, radius dan garis V5 tanpa bayangan. Tone `neutral` (abu) juga aditif. Tanpa prop ini tampilan lama
 * tidak berubah.
 *
 * Reusable.
 */
import type { Component } from 'vue'

import UiSparkline from './UiSparkline.vue'

export type StatTone = 'violet' | 'success' | 'danger' | 'warning' | 'info' | 'primary' | 'neutral'

const props = withDefaults(
  defineProps<{
    label: string
    value: string | number
    hint?: string
    icon?: Component
    tone?: StatTone
    /** Deret angka sparkline; kosong = kartu tanpa grafik. */
    trend?: number[]
    /** Garis tepi tipis berwarna senada (varian Dashboard Pengguna). */
    outlined?: boolean
    /** Posisi nilai: 'below' (admin) atau 'beside' ikon di kanan (pengguna). */
    layout?: 'stacked' | 'split'
    /** CR-281: `v5` = ubin statistik V5 (label kapital kecil, angka berwarna per tone status, ikon bulat di kanan). */
    appearance?: 'default' | 'v5'
  }>(),
  { hint: '', icon: undefined, tone: 'primary', trend: () => [], outlined: false, layout: 'stacked', appearance: 'default' },
)

const TONES: Record<StatTone, { chipBg: string; chipText: string; stroke: string; ring: string }> = {
  violet: { chipBg: 'bg-[#7367F0]/10', chipText: 'text-[#7367F0]', stroke: '#7367F0', ring: 'border-[#7367F0]/35' },
  // CR-195: teks chip memakai *-strong (>= 4,5:1 di atas tint); garis sparkline = warna status V5.
  success: { chipBg: 'bg-success-soft', chipText: 'text-success-strong', stroke: '#22A06B', ring: 'border-success/35' },
  danger: { chipBg: 'bg-danger-soft', chipText: 'text-danger', stroke: '#D70015', ring: 'border-danger/35' },
  warning: { chipBg: 'bg-warning-soft', chipText: 'text-warning-strong', stroke: '#F59E0B', ring: 'border-warning/35' },
  info: { chipBg: 'bg-info-soft', chipText: 'text-info-strong', stroke: '#1593C9', ring: 'border-info/35' },
  primary: { chipBg: 'bg-brand-tertiary/10', chipText: 'text-brand-tertiary', stroke: '#4560E6', ring: 'border-brand-tertiary/35' },
  neutral: { chipBg: 'bg-v5-disabled', chipText: 'text-v5-text-secondary', stroke: '#8E8E93', ring: 'border-v5-border' },
}

/** CR-281: warna angka ubin V5 — hanya tone status yang berwarna. */
const ANGKA_V5: Partial<Record<StatTone, string>> = { success: 'text-success-strong', warning: 'text-warning-strong', danger: 'text-danger-strong' }
</script>

<template>
  <article v-if="appearance === 'v5'" class="flex items-center justify-between gap-3 rounded-v5-lg border border-v5-border-subtle bg-white px-4 py-3" data-appearance="v5" :data-tone="tone">
    <div class="min-w-0">
      <p class="text-[0.6875rem] font-semibold uppercase leading-4 tracking-[0.06em] text-v5-text-secondary">{{ label }}</p>
      <p class="mt-0.5 text-[1.375rem] font-semibold leading-7 tabular-nums" :class="ANGKA_V5[tone] ?? 'text-v5-text'" data-ui="stat-angka">{{ value }}</p>
      <p v-if="hint" class="mt-0.5 text-[0.75rem] leading-4 text-v5-text-muted">{{ hint }}</p>
    </div>
    <span v-if="props.icon" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full" :class="[TONES[tone].chipBg, TONES[tone].chipText]" aria-hidden="true">
      <component :is="props.icon" class="h-[1.125rem] w-[1.125rem]" />
    </span>
  </article>

  <article
    v-else
    class="flex flex-col overflow-hidden rounded-card border bg-white shadow-card"
    :class="outlined ? TONES[tone].ring : 'border-slate-200'"
  >
    <div class="flex items-start justify-between gap-3 p-5" :class="layout === 'split' ? 'flex-row-reverse' : 'flex-col'">
      <span
        v-if="props.icon"
        class="inline-flex h-10 w-10 items-center justify-center rounded-lg"
        :class="[TONES[tone].chipBg, TONES[tone].chipText]"
        aria-hidden="true"
      >
        <component :is="props.icon" class="h-5 w-5" />
      </span>

      <div :class="layout === 'split' ? '' : 'mt-4'">
        <p v-if="layout === 'split'" class="text-body2 text-slate-500">{{ label }}</p>
        <p class="text-h4 text-slate-900">{{ value }}</p>
        <p v-if="layout === 'stacked'" class="text-body2 text-slate-500">{{ label }}</p>
        <p v-if="hint" class="mt-0.5 text-caption text-slate-400">{{ hint }}</p>
      </div>
    </div>

    <div v-if="trend.length > 1" class="h-16 w-full">
      <UiSparkline :points="trend" :color="TONES[tone].stroke" />
    </div>
  </article>
</template>
