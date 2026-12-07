<script setup lang="ts">
/**
 * Blok skeleton V5 (CR-195, spesifikasi §3.3 Skeleton): bentuk `text` | `title` | `circle` | `rect` | `button`.
 * Blok bersifat dekoratif (`aria-hidden`); wadah pemakai (mis. UiTableSkeleton atau kartu) yang memberi `aria-busy`.
 * Denyut hanya berjalan bila pengguna tidak memilih `prefers-reduced-motion` (`motion-safe:`).
 * CR-200 R2: warna blok abu gelap transparan 12% (bukan slate-200/80) agar kontras tetap cukup di atas kaca dan
 * gradien latar; di atas putih setara ±slate-200.
 * `width` opsional (nilai CSS, mis. "60%" atau "8rem") untuk variasi panjang baris.
 */
withDefaults(defineProps<{ shape?: 'text' | 'title' | 'circle' | 'rect' | 'button'; width?: string }>(), {
  shape: 'text',
  width: undefined,
})

const SHAPES = {
  text: 'h-3.5 w-full rounded-full',
  title: 'h-5 w-2/3 rounded-full',
  circle: 'h-10 w-10 rounded-full',
  rect: 'h-24 w-full rounded-v5-md',
  button: 'h-[2.375rem] w-28 rounded-full',
} as const
</script>

<template>
  <span
    class="block bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse"
    :class="SHAPES[shape]"
    :style="width ? { width } : undefined"
    aria-hidden="true"
    data-ui="skeleton"
    :data-shape="shape"
  />
</template>
