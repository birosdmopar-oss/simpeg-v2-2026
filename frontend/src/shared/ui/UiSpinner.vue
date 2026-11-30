<script setup lang="ts">
/**
 * Spinner V5 (CR-195, spesifikasi §3.3 Spinner): indikator memuat dengan `role="status"` dan label teks tersembunyi
 * (bawaan "Memuat") untuk pembaca layar. Ukuran sm 16 / md 20 / lg 28; nada `primary` (navy), `muted`, `white`, atau
 * `current` (ikut warna teks). Animasi berhenti bila pengguna memilih `prefers-reduced-motion`.
 * `decorative` = hanya gambar (`aria-hidden`, tanpa role/label) — untuk spinner di dalam tombol yang teksnya sudah
 * menyatakan proses (mis. "Memproses..."), supaya nama tombol tidak bertambah.
 */
withDefaults(
  defineProps<{
    size?: 'sm' | 'md' | 'lg'
    tone?: 'primary' | 'muted' | 'white' | 'current'
    label?: string
    decorative?: boolean
  }>(),
  { size: 'md', tone: 'primary', label: 'Memuat', decorative: false },
)

const SIZES = { sm: 'h-4 w-4', md: 'h-5 w-5', lg: 'h-7 w-7' } as const
const TONES = { primary: 'text-brand-primary', muted: 'text-v5-text-muted', white: 'text-white', current: '' } as const
</script>

<template>
  <span
    :role="decorative ? undefined : 'status'"
    :aria-hidden="decorative || undefined"
    class="inline-flex items-center"
    :class="TONES[tone]"
    data-ui="spinner"
  >
    <svg class="motion-safe:animate-spin" :class="SIZES[size]" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25" />
      <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
    </svg>
    <span v-if="!decorative" class="sr-only">{{ label }}</span>
  </span>
</template>
