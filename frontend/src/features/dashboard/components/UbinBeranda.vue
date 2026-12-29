<script setup lang="ts">
/**
 * Ubin angka berwarna Beranda (CR-343; Figma Beranda Opsi 4 `3164:224211` / `3193:212848` "UiStatTile berwarna + ikon"):
 * latar tint per nada, label di kiri atas, ikon putih dalam kotak membulat berwarna penuh di kanan atas, nilai besar, lalu
 * keterangan opsional (`null` = baris keterangan tidak dirender; string kosong tetap dirender supaya tinggi ubin sebaris seragam). Lokal `dashboard/` (bukan `shared/ui`) karena hanya dipakai kartu Beranda.
 */
import type { Component } from 'vue'

export type NadaUbin = 'warning' | 'success' | 'info' | 'primary'

withDefaults(defineProps<{ label: string; nilai: string; keterangan?: string | null; icon: Component; nada?: NadaUbin }>(), {
  keterangan: null,
  nada: 'primary',
})

const NADA: Record<NadaUbin, { latar: string; ikon: string }> = {
  warning: { latar: 'bg-warning-soft', ikon: 'bg-warning' },
  success: { latar: 'bg-success-soft', ikon: 'bg-success' },
  info: { latar: 'bg-info-soft', ikon: 'bg-info' },
  primary: { latar: 'bg-brand-secondary', ikon: 'bg-brand-primary' },
}
</script>

<template>
  <article class="flex h-full flex-col gap-1.5 rounded-v5-xl border border-v5-border px-5 py-[1.125rem]" :class="NADA[nada].latar" :data-nada="nada">
    <div class="flex items-center justify-between gap-3">
      <p class="min-w-0 text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px] text-v5-text-secondary" data-testid="label">{{ label }}</p>
      <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-v5-sm text-white" :class="NADA[nada].ikon" aria-hidden="true">
        <component :is="icon" class="h-[1.125rem] w-[1.125rem]" />
      </span>
    </div>
    <!-- Nilai kosong tetap memakan satu baris supaya tinggi ubin seragam; `mt-auto` = nilai sebaris sejajar walau label ubin lain turun baris. -->
    <p class="mt-auto min-h-[1.875rem] text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.45px] text-v5-text" data-testid="judul">{{ nilai }}</p>
    <p v-if="keterangan !== null" class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary" data-testid="ket">{{ keterangan }}</p>
  </article>
</template>
