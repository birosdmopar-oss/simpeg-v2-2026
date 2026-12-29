<script setup lang="ts">
/**
 * Sorotan berita bergambar (CR-398, Figma Flow 49): "Hero artikel" di Detail Berita (`3316:314256`, `besar`) dan "Berita
 * utama" di Portal Berita (`3316:314161`). Kategori, judul, ringkasan, dan baris info berada di atas gambar; lapisan gelap
 * menjaga teks tetap terbaca. Tanpa gambar → latar navy polos. Tinggi memakai minimum supaya judul panjang tidak terpotong.
 */
import GambarKonten from './GambarKonten.vue'

withDefaults(
  defineProps<{
    judul: string
    kategori?: string
    ringkasan?: string
    /** Potongan baris info (tanggal, penulis, …); yang kosong dilewati. */
    info: string[]
    fotoUrl: string | null
    besar?: boolean
  }>(),
  { kategori: '', ringkasan: '', besar: false },
)
</script>

<template>
  <div
    class="relative isolate flex flex-col items-start justify-end gap-2.5 overflow-hidden rounded-2xl bg-brand-primary text-white"
    :class="besar ? 'min-h-[18rem] p-5 sm:min-h-[27.5rem] sm:gap-3 sm:px-10 sm:pb-9 sm:pt-10' : 'min-h-[18.75rem] p-5 sm:min-h-[25rem] sm:p-7'"
  >
    <GambarKonten v-if="fotoUrl" :path="fotoUrl" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover" />
    <span
      class="absolute inset-0 -z-10"
      :class="fotoUrl ? 'bg-gradient-to-b from-[#0d142e]/20 via-[#0d142e]/60 to-[#0d142e]/90' : 'bg-gradient-to-b from-transparent to-[#0d142e]/70'"
      aria-hidden="true"
    />
    <span v-if="kategori" class="rounded-full bg-brand-primary px-2.5 py-[0.1875rem] text-[0.75rem] font-semibold leading-4 ring-1 ring-white/20" data-testid="berita-hero-kategori">{{ kategori }}</span>
    <component
      :is="besar ? 'h1' : 'h2'"
      class="max-w-full break-words font-semibold"
      :class="besar ? 'text-[1.5rem] leading-[1.25] tracking-[-0.02em] sm:text-[2rem] sm:leading-[1.2] xl:text-[2.625rem]' : 'text-[1.25rem] leading-7 tracking-[-0.02em] sm:text-[1.375rem] sm:leading-[1.875rem]'"
    >
      {{ judul }}
    </component>
    <p v-if="ringkasan" class="max-w-full break-words text-[#e5ebf5]" :class="besar ? 'line-clamp-3 text-[0.9375rem] leading-[1.5] sm:line-clamp-2 sm:text-[1.25rem]' : 'line-clamp-3 text-[0.875rem] leading-[1.375rem] sm:line-clamp-2'">{{ ringkasan }}</p>
    <p class="text-[0.75rem] leading-4 text-[#ccd6eb]" data-testid="berita-hero-info">{{ info.filter(Boolean).join('  ·  ') }}</p>
  </div>
</template>
