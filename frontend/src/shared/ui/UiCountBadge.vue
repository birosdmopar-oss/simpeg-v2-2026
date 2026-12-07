<script setup lang="ts">
/**
 * Badge angka hitung (CR-212, permintaan Horii 02-12): pil kecil merah berangka, menggantikan titik merah penanda di
 * lonceng topbar dan item menu sidebar (Notifikasi, Halo Simpeg).
 *
 * - `count` ≤ 0, bukan angka, atau kosong → tidak dirender sama sekali.
 * - `count` > `max` (bawaan 99) → "99+".
 * - Warna putih di atas `danger` (#D70015), kontras ±5,6:1 (≥ 4,5:1, WCAG AA teks kecil).
 * - `overlay` = menempel di sudut kanan atas ikon (lonceng, sidebar ciut) dengan cincin putih; tanpa `overlay` = sebaris
 *   di kanan label menu.
 * - Selalu `aria-hidden`: jumlah dibacakan lewat `aria-label` pemicu/tautan pemakai (mis. "Notifikasi, 3 perlu perhatian"),
 *   supaya pembaca layar tidak membaca "99+" tanpa konteks.
 */
import { computed } from 'vue'

const props = withDefaults(defineProps<{ count?: number | null; max?: number; overlay?: boolean; testid?: string }>(), {
  count: null,
  max: 99,
  overlay: false,
  testid: undefined,
})

const angka = computed(() => (typeof props.count === 'number' && Number.isFinite(props.count) ? Math.floor(props.count) : 0))
const teks = computed(() => (angka.value > props.max ? `${props.max}+` : String(angka.value)))
</script>

<template>
  <span
    v-if="angka > 0"
    aria-hidden="true"
    data-ui="count-badge"
    :data-testid="testid"
    class="inline-flex h-[1.125rem] min-w-[1.125rem] shrink-0 items-center justify-center rounded-full bg-danger px-1 text-[0.6875rem] font-semibold leading-none tabular-nums text-white"
    :class="overlay ? 'pointer-events-none absolute ring-2 ring-white' : ''"
    >{{ teks }}</span
  >
</template>
