<script setup lang="ts">
/**
 * Tombol — Laporan Redesign §3.3 (Gambar "Tombol"): 6 varian warna (Primary, Secondary, Error, Warning,
 * Info, Success) x 2 tampilan (Default/solid dan Outline).
 *
 * Catatan pemetaan (CR-194, V5 §3.1): "Primary" solid = aksi utama navy #2D3F9A (brand.primary, hover #3A52CC,
 * pressed #22348B). Outline/ghost/soft Primary memakai biru aktif #4560E6 (brand.tertiary). Varian `brand` = navy yang
 * sama (dipertahankan untuk pemanggil lama).
 *
 * Reusable: dipakai seluruh halaman redesign. Render sebagai <button> atau <RouterLink>/<a> lewat prop `to`/`href`.
 *
 * CR-190: `appearance="v5"` (aditif) = Button V5 Primary "Liquid Glass": pill tinggi 38, navy #2D3F9A + glow, ring fokus
 * 2 lapis; state Loading tetap navy dengan spinner, Disabled abu V5. `variant="secondary"` = Button V5 Secondary (isi abu
 * 12%, teks gelap; Batal/Kembali). Varian lain dan `size` diabaikan pada tampilan ini.
 * Tampilan bawaan (solid) dan tampilan lain tidak berubah.
 */
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'

const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'error' | 'warning' | 'info' | 'success' | 'brand'
    appearance?: 'solid' | 'outline' | 'ghost' | 'soft' | 'v5'
    size?: 'sm' | 'md' | 'lg'
    type?: 'button' | 'submit' | 'reset'
    disabled?: boolean
    loading?: boolean
    block?: boolean
    to?: RouteLocationRaw
    href?: string
  }>(),
  {
    variant: 'primary',
    appearance: 'solid',
    size: 'md',
    type: 'button',
    disabled: false,
    loading: false,
    block: false,
    to: undefined,
    href: undefined,
  },
)

const SOLID: Record<NonNullable<typeof props.variant>, string> = {
  primary: 'bg-brand-primary text-white hover:bg-brand-primary-hover active:bg-brand-primary-pressed',
  secondary: 'bg-muted text-white hover:bg-[#6f7378] active:bg-[#5d6166]',
  error: 'bg-danger text-white hover:bg-danger-strong active:bg-danger-strong',
  // CR-194 R1: teks putih di atas warning/info/success V5 < 4,5:1, jadi solid memakai tingkat `strong`.
  warning: 'bg-warning-strong text-white hover:bg-warning-strong/90 active:bg-warning-strong',
  info: 'bg-info-strong text-white hover:bg-info-strong/90 active:bg-info-strong',
  success: 'bg-success-strong text-white hover:bg-success-strong/90 active:bg-success-strong',
  brand: 'bg-brand-primary text-white hover:bg-brand-primary-hover active:bg-brand-primary-pressed',
}

const OUTLINE: Record<NonNullable<typeof props.variant>, string> = {
  primary: 'border border-brand-tertiary text-brand-tertiary hover:bg-brand-tertiary/10',
  secondary: 'border border-slate-300 text-muted hover:bg-muted-soft',
  error: 'border border-danger text-danger hover:bg-danger-soft',
  warning: 'border border-warning text-warning-strong hover:bg-warning-soft',
  info: 'border border-info text-info-strong hover:bg-info-soft',
  success: 'border border-success text-success-strong hover:bg-success-soft',
  brand: 'border border-brand-primary text-brand-primary hover:bg-brand-primary/10',
}

const GHOST: Record<NonNullable<typeof props.variant>, string> = {
  primary: 'text-brand-tertiary hover:bg-brand-tertiary/10',
  secondary: 'text-slate-600 hover:bg-slate-100',
  error: 'text-danger hover:bg-danger-soft',
  warning: 'text-warning-strong hover:bg-warning-soft',
  info: 'text-info-strong hover:bg-info-soft',
  success: 'text-success-strong hover:bg-success-soft',
  brand: 'text-brand-primary hover:bg-brand-primary/10',
}

/** Latar abu/tint lembut tanpa border — tombol "Export" / "Cetak" pada mockup bab 4. */
const SOFT: Record<NonNullable<typeof props.variant>, string> = {
  primary: 'bg-brand-tertiary/10 text-brand-tertiary hover:bg-brand-tertiary/20',
  secondary: 'bg-slate-100 text-slate-600 hover:bg-slate-200',
  error: 'bg-danger-soft text-danger hover:bg-danger/20',
  warning: 'bg-warning-soft text-warning-strong hover:bg-warning/20',
  info: 'bg-info-soft text-info-strong hover:bg-info/20',
  success: 'bg-success-soft text-success-strong hover:bg-success/20',
  brand: 'bg-brand-primary/10 text-brand-primary hover:bg-brand-primary/20',
}

const SIZES = {
  sm: 'h-8 gap-1.5 rounded-lg px-3 text-body2',
  md: 'h-10 gap-2 rounded-lg px-4 text-body1',
  lg: 'h-12 gap-2 rounded-xl px-5 text-body1',
} as const

/** V5 Primary (spesifikasi §3.1): pill 38, padding 20, gap 8, Body/Medium 14/22. */
const V5_BASE =
  'inline-flex h-[38px] select-none items-center justify-center gap-2 rounded-full px-5 text-[14px] font-medium leading-[22px] tracking-[-0.1px] transition focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2 focus-visible:ring-offset-white focus-visible:outline-none'

const v5State = computed(() => {
  if (props.disabled && !props.loading) return 'cursor-not-allowed bg-v5-disabled text-v5-text-disabled'
  // Secondary V5 (Batal, Kembali): isi surface/disabled 12%, teks gelap.
  if (props.variant === 'secondary') {
    return props.loading
      ? 'cursor-progress bg-v5-disabled text-v5-text'
      : 'bg-v5-disabled text-v5-text hover:bg-v5-secondary-hover active:bg-v5-secondary-pressed'
  }
  if (props.loading) return 'cursor-progress bg-v5-primary text-white shadow-v5-button'
  return 'bg-v5-primary text-white shadow-v5-button hover:bg-v5-primary-hover active:bg-v5-primary-pressed'
})

const classes = computed(() =>
  props.appearance === 'v5'
    ? [V5_BASE, v5State.value, props.block ? 'w-full' : '']
    : [
        'inline-flex select-none items-center justify-center font-medium transition',
        'disabled:cursor-not-allowed disabled:opacity-50 aria-disabled:cursor-not-allowed aria-disabled:opacity-50',
        SIZES[props.size],
        { solid: SOLID, outline: OUTLINE, ghost: GHOST, soft: SOFT }[props.appearance][props.variant],
        props.block ? 'w-full' : '',
      ],
)

const inert = computed(() => props.disabled || props.loading)
</script>

<template>
  <RouterLink v-if="to && !inert" :to="to" :class="classes">
    <slot name="icon-left" />
    <slot />
    <slot name="icon-right" />
  </RouterLink>

  <a v-else-if="href && !inert" :href="href" :class="classes">
    <slot name="icon-left" />
    <slot />
    <slot name="icon-right" />
  </a>

  <button v-else :type="type" :class="classes" :disabled="inert" :aria-busy="loading || undefined">
    <svg v-if="loading" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25" />
      <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
    </svg>
    <slot v-else name="icon-left" />
    <slot />
    <slot name="icon-right" />
  </button>
</template>
