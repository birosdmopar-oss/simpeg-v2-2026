<script setup lang="ts">
/**
 * Breadcrumb di bawah topbar pada seluruh halaman shell. CR-196 (V5, keputusan K12): pemisah "/", tautan biru
 * `brand-link` (#3D58D8) menggantikan keputusan CR-062 (navy), ruas terakhir = halaman aktif berwarna teks dan ditandai
 * `aria-current="page"`. Ikon rumah pada ruas pertama. Isi (label/tujuan) tetap dari pemanggil.
 *
 * Reusable.
 */
import { House } from 'lucide-vue-next'
import type { RouteLocationRaw } from 'vue-router'

export type Crumb = { label: string; to?: RouteLocationRaw }

defineProps<{ items: Crumb[] }>()

/**
 * Pemisah "/" (K12) sebagai pseudo-elemen `.breadcrumb-pemisah::before` (assets/main.css) dengan teks alternatif kosong
 * (`content: "/" / ""`) sehingga tidak dibacakan pembaca layar dan tidak masuk teks ruas (R1 P1). Peramban lama yang
 * belum mendukung teks alternatif memakai deklarasi cadangan `content: "/"`.
 */
const PEMISAH = 'breadcrumb-pemisah'
</script>

<template>
  <nav aria-label="Jejak halaman">
    <ol class="flex flex-wrap items-center gap-1.5 text-[13px] leading-5">
      <!-- Pemisah "/" = pseudo-elemen CSS ber-alt kosong (lihat PEMISAH); nav + ol sudah bermakna jejak bagi pembaca layar. -->
      <li
        v-for="(item, index) in items"
        :key="index"
        class="flex items-center gap-1.5"
        :class="index > 0 ? PEMISAH : ''"
        :data-sep="index > 0 ? '/' : undefined"
      >
        <RouterLink
          v-if="item.to && index < items.length - 1"
          :to="item.to"
          class="inline-flex items-center gap-1.5 rounded-v5-sm px-0.5 text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        >
          <House v-if="index === 0" class="h-4 w-4" aria-hidden="true" />
          {{ item.label }}
        </RouterLink>
        <span
          v-else
          class="inline-flex items-center gap-1.5 px-0.5"
          :class="index === items.length - 1 ? 'font-medium text-v5-text' : 'text-v5-text-secondary'"
          :aria-current="index === items.length - 1 ? 'page' : undefined"
        >
          <House v-if="index === 0" class="h-4 w-4" aria-hidden="true" />
          {{ item.label }}
        </span>
      </li>
    </ol>
  </nav>
</template>
