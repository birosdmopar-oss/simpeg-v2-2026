<script setup lang="ts">
/**
 * Daftar batang horizontal satu seri (mis. "Kasus berjalan per tahap", "Kasus per pola"): label kiri, batang tipis, nilai
 * angka di kanan dalam warna teks (bukan warna seri). Satu hue (besaran), ujung batang membulat 4px, tanpa legenda (satu
 * seri, label langsung). Semantik `<dl>`: label = `<dt>`, nilai = `<dd>`; batang hanya hiasan (`aria-hidden`), sehingga
 * pembaca layar membaca "label — nilai" dan angkanya sama dengan teks yang tampil (mis. "<5").
 *
 * Label panjang: isi `keterangan` (teks lengkap). Label tampil dipendekkan, dibungkus `UiTooltip` pada tombol pemicu yang
 * bisa difokus keyboard; `aria-label` tombol = teks lengkap (AGENTS.md §3: tanpa atribut `title`).
 *
 * Reusable; bebas logika domain.
 */
import { computed } from 'vue'

import UiTooltip from './UiTooltip.vue'

export interface BarHorizontal {
  /** Kunci unik baris. */
  key: string
  /** Label tampil (boleh dipendekkan). */
  label: string
  /** Besaran untuk panjang batang (≥ 0). */
  value: number
  /** Teks nilai yang ditampilkan; bawaan = `value`. Dipakai untuk "<5", "90%", "3 / 4". */
  teks?: string
  /** Teks lengkap label (tooltip + `aria-label`) bila `label` dipendekkan. */
  keterangan?: string
}

const props = withDefaults(
  defineProps<{
    items: BarHorizontal[]
    /** Nama aksesibel daftar. */
    caption: string
    /** Nilai maksimum skala; bawaan = nilai terbesar (minimal 1). */
    max?: number
    tone?: 'primary' | 'success' | 'warning' | 'danger' | 'info'
    /** Lebar kolom label (kelas Tailwind), mis. `sm:w-40`. */
    lebarLabel?: string
    testid?: string
  }>(),
  { max: undefined, tone: 'primary', lebarLabel: 'sm:w-44', testid: undefined },
)

const TONES = {
  primary: 'bg-brand-tertiary',
  success: 'bg-success',
  warning: 'bg-warning',
  danger: 'bg-danger',
  info: 'bg-info',
} as const

const skala = computed(() => Math.max(1, props.max ?? Math.max(0, ...props.items.map((i) => i.value))))
const persen = (v: number): number => Math.min(100, Math.max(0, (v / skala.value) * 100))
</script>

<template>
  <dl class="flex flex-col gap-2" :aria-label="caption" :data-testid="testid">
    <div v-for="item in items" :key="item.key" class="flex flex-col gap-1 sm:flex-row sm:items-center sm:gap-3" :data-testid="testid ? `${testid}-${item.key}` : undefined">
      <dt class="min-w-0 text-sm text-slate-700 sm:shrink-0" :class="lebarLabel">
        <UiTooltip v-if="item.keterangan" :content="item.keterangan">
          <button
            type="button"
            class="block max-w-full cursor-help truncate rounded text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-tertiary"
            :aria-label="item.keterangan"
          >
            {{ item.label }}
          </button>
        </UiTooltip>
        <span v-else class="block truncate">{{ item.label }}</span>
      </dt>
      <dd class="flex flex-1 items-center gap-3">
        <span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
          <span class="block h-full rounded-full" :class="TONES[tone]" :style="{ width: `${persen(item.value)}%` }" data-bar />
        </span>
        <span class="w-14 shrink-0 text-right text-sm font-semibold tabular-nums text-slate-900">{{ item.teks ?? item.value }}</span>
      </dd>
    </div>
  </dl>
</template>
