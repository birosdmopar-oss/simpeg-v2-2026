<script setup lang="ts">
/**
 * Skeleton konten non-tabel V5 (CR-200 R1, keputusan Horii 01-12): pengganti teks "Memuat..." / "Memuat…" di luar
 * tabel. Bentuk mengikuti isi yang akan tampil:
 * - `baris`     : beberapa baris teks (paragraf / kartu kecil);
 * - `daftar`    : butir daftar (lingkaran + dua baris), mis. antrean, notifikasi, daftar orang;
 * - `form`      : label + kotak isian (dialog formulir);
 * - `detail`    : judul + pasangan label/nilai + paragraf (halaman/dialog detail, artikel);
 * - `statistik` : kotak angka ringkasan dalam grid.
 *
 * Pola aksesibilitas sama dengan UiTableSkeleton (CR-195): wadah `role="status"` + `aria-busy="true"` dengan label
 * (default "Memuat data") yang dibacakan pembaca layar lewat teks `sr-only`; blok-bloknya `aria-hidden` (UiSkeleton).
 * Denyut hanya bila pengguna tidak memilih `prefers-reduced-motion` (UiSkeleton memakai `motion-safe:`).
 */
import { computed } from 'vue'

import UiSkeleton from './UiSkeleton.vue'

const props = withDefaults(
  defineProps<{
    varian?: 'baris' | 'daftar' | 'form' | 'detail' | 'statistik'
    /** Jumlah baris / butir / isian / kotak (default per varian). */
    jumlah?: number
    label?: string
  }>(),
  { varian: 'baris', jumlah: undefined, label: 'Memuat data' },
)

const BAWAAN = { baris: 3, daftar: 3, form: 4, detail: 4, statistik: 4 } as const
const n = computed(() => props.jumlah ?? BAWAAN[props.varian])
const LEBAR = ['92%', '78%', '64%', '85%', '58%', '72%'] as const
const lebar = (i: number): string => LEBAR[(i - 1) % LEBAR.length]
</script>

<template>
  <div role="status" aria-busy="true" :aria-label="label" class="w-full" data-ui="content-skeleton" :data-varian="varian">
    <span class="sr-only">{{ label }}</span>

    <div v-if="varian === 'baris'" class="space-y-2.5 py-2">
      <UiSkeleton v-for="i in n" :key="i" :width="lebar(i)" />
    </div>

    <ul v-else-if="varian === 'daftar'" class="space-y-3 py-2">
      <li v-for="i in n" :key="i" class="flex items-center gap-3">
        <UiSkeleton shape="circle" />
        <span class="flex min-w-0 flex-1 flex-col gap-2">
          <UiSkeleton :width="lebar(i)" />
          <UiSkeleton :width="lebar(i + 2)" class="max-w-[60%]" />
        </span>
      </li>
    </ul>

    <div v-else-if="varian === 'form'" class="space-y-4 py-2">
      <div v-for="i in n" :key="i" class="space-y-2">
        <UiSkeleton width="8rem" />
        <span class="block h-[38px] w-full rounded-v5-md bg-slate-200/80 motion-safe:animate-pulse" aria-hidden="true" />
      </div>
    </div>

    <div v-else-if="varian === 'detail'" class="space-y-4 py-2">
      <UiSkeleton shape="title" />
      <dl class="grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)] gap-x-4 gap-y-3">
        <template v-for="i in n" :key="i">
          <UiSkeleton width="80%" />
          <UiSkeleton :width="lebar(i)" />
        </template>
      </dl>
      <div class="space-y-2.5">
        <UiSkeleton />
        <UiSkeleton width="70%" />
      </div>
    </div>

    <div v-else class="grid grid-cols-2 gap-3 py-2 sm:grid-cols-4">
      <div v-for="i in n" :key="i" class="space-y-2 rounded-v5-md border border-v5-border-subtle bg-white/70 p-3">
        <UiSkeleton width="60%" />
        <UiSkeleton shape="title" width="40%" />
      </div>
    </div>
  </div>
</template>
