<script setup lang="ts">
/**
 * Skeleton tabel V5 (CR-195): `rows` × `cols` baris blok teks untuk state memuat daftar (initial loading / table
 * loading). Wadah memberi `aria-busy="true"` + label "Memuat data" (role status), blok-bloknya `aria-hidden`.
 * Lebar blok divariasikan supaya tidak tampak seperti tabel kosong bergaris.
 */
import UiSkeleton from './UiSkeleton.vue'

withDefaults(defineProps<{ rows?: number; cols?: number; label?: string }>(), { rows: 6, cols: 4, label: 'Memuat data' })

const LEBAR = ['70%', '45%', '85%', '55%', '35%', '65%'] as const
</script>

<template>
  <div role="status" aria-busy="true" :aria-label="label" class="w-full" data-ui="table-skeleton">
    <span class="sr-only">{{ label }}</span>
    <div
      v-for="r in rows"
      :key="r"
      class="grid items-center gap-4 border-b border-v5-border-subtle px-5 py-4 last:border-b-0"
      :style="{ gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))` }"
      data-skeleton-row
    >
      <UiSkeleton v-for="c in cols" :key="c" :width="LEBAR[(r + c) % LEBAR.length]" />
    </div>
  </div>
</template>
