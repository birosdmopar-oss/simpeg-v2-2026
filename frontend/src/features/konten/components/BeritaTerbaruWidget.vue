<script setup lang="ts">
/**
 * Berita terbaru beranda (F-07, PRD Fase 7 v2.0 §7): daftar ringkas berita yang boleh dilihat aktor. Props: `limit` (5)
 * dan `judul` ("Berita Terbaru"). Tautan "Lihat semua" memakai NAMA route portal berita. Kosong/403/galat → tidak merender.
 *
 * CR-343 (Figma Beranda Opsi 4 `3171:79404` / `3193:213111`): kartu bergambar yang digeser mendatar (3 kartu terlihat),
 * tiap kartu = gambar + chip kategori, judul, tanggal, dan ringkasan bila ada. `pengantar` (Beranda admin) = judul dan
 * "Lihat semua" pindah ke kartu pengantar di kiri deretan; tanpa itu keduanya di baris judul di atas deretan.
 */
import { ArrowRight, Newspaper } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { BERLAKU_BERANDA_MS, simpanSementara } from '@/shared/services/masterOptionsCache'
import { RouterLink } from 'vue-router'

import { ROUTE_DETAIL_BERITA, ROUTE_PORTAL_BERITA } from '../routes'
import { kontenService } from '../services/konten.service'
import type { BeritaRingkas } from '../types'
import GambarKonten from './GambarKonten.vue'

const props = withDefaults(defineProps<{ limit?: number; judul?: string; pengantar?: boolean }>(), { limit: 5, judul: 'Berita Terbaru', pengantar: false })

const daftar = ref<BeritaRingkas[]>([])

function tanggalTampil(iso: string | null): string {
  if (!iso) return ''
  const d = new Date(iso)
  return Number.isNaN(d.getTime())
    ? ''
    : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' })
}

onMounted(async () => {
  try {
    daftar.value = await simpanSementara(`beranda:konten:berita:${props.limit}`, () => kontenService.beritaTerbaru(props.limit), BERLAKU_BERANDA_MS)
  } catch (e) {
    if (import.meta.env.DEV) console.warn('[konten] berita terbaru gagal dimuat', e)
  }
})
</script>

<template>
  <section
    v-if="daftar.length > 0"
    class="flex min-w-0 flex-col gap-4"
    :class="props.pengantar ? 'lg:flex-row' : ''"
    :aria-label="props.judul"
    data-testid="konten-berita-terbaru"
  >
    <div
      :class="
        props.pengantar
          ? 'glass-regular flex shrink-0 flex-col justify-center gap-2 rounded-v5-xl p-6 lg:w-[18.75rem]'
          : 'flex items-center justify-between gap-3'
      "
      data-testid="konten-berita-kepala"
    >
      <h2 class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">{{ props.judul }}</h2>
      <RouterLink
        :to="{ name: ROUTE_PORTAL_BERITA }"
        class="inline-flex items-center gap-1 self-start rounded-v5-sm text-[0.8125rem] font-medium leading-5 tracking-[-0.05px] text-brand-link hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue"
        data-testid="konten-berita-semua"
      >
        Lihat semua
        <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
      </RouterLink>
    </div>

    <ul class="sidebar-scroll flex min-w-0 flex-1 snap-x gap-4 overflow-x-auto pb-1" tabindex="0" :aria-label="`Daftar ${props.judul}`">
      <li v-for="b in daftar" :key="b.id" class="w-[calc((100%-2rem)/3)] min-w-[13.5rem] shrink-0 snap-start">
        <RouterLink
          :to="{ name: ROUTE_DETAIL_BERITA, params: { id: b.id } }"
          class="glass-regular flex h-full flex-col overflow-hidden rounded-v5-xl transition hover:brightness-[0.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue"
          data-testid="konten-berita-item"
        >
          <span class="relative block h-[11rem] w-full shrink-0 bg-brand-secondary">
            <GambarKonten v-if="b.foto_url" :path="b.foto_url" alt="" malas class="h-full w-full object-cover" />
            <span v-else class="flex h-full w-full items-center justify-center text-brand-primary/40" aria-hidden="true">
              <Newspaper class="h-10 w-10" />
            </span>
            <span
              v-if="b.kategori"
              class="absolute left-3 top-3 max-w-[calc(100%-1.5rem)] truncate rounded-full bg-white px-2.5 py-0.5 text-[0.8125rem] font-medium leading-5 tracking-[-0.05px] text-brand-primary"
              >{{ b.kategori }}</span
            >
          </span>
          <span class="flex flex-1 flex-col gap-0.5 p-5">
            <span class="line-clamp-2 text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px] text-v5-text">{{ b.judul }}</span>
            <span v-if="tanggalTampil(b.tanggal)" class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary">{{ tanggalTampil(b.tanggal) }}</span>
            <span v-if="b.ringkasan" class="mt-2 line-clamp-3 text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary">{{ b.ringkasan }}</span>
          </span>
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
