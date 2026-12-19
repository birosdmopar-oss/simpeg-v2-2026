<script setup lang="ts">
/**
 * Gambar popup/banner yang dilindungi (PRD Fase 7 v2.0 Q7-14): berkas privat diambil lewat klien `api` (cookie httpOnly,
 * bukan `<img src>` langsung yang tidak menjangkau API dari origin FE) sebagai blob, lalu ditampilkan lewat object URL
 * yang dilepas saat komponen dilepas/path berganti. `path` = `gambar_url` dari API (relatif terhadap base API).
 * Selama memuat, `<img>` tetap ada (piksel transparan) agar tata letak tidak melompat; gagal → teks pengganti.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { pakaiCacheGambar } from '../cacheGambar'
import { kontenService } from '../services/konten.service'

const props = defineProps<{
  path: string
  alt: string
  /** CR-330: muat malas — berkas baru diunduh saat gambar mendekati area pandang (mis. thumbnail di tabel kelola). */
  malas?: boolean
}>()

// Di bawah carousel/dialog (penyedia cache) gambar per path diunduh sekali dan object URL-nya dilepas oleh penyedia (T-08);
// tanpa penyedia, komponen ini memuat dan melepas object URL sendiri.
const cache = pakaiCacheGambar()

const PIKSEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'

const src = ref<string | null>(null)
const gagal = ref(false)
let urlObjek: string | null = null
let token = 0

function lepas(): void {
  if (urlObjek) URL.revokeObjectURL(urlObjek)
  urlObjek = null
}

async function muat(path: string): Promise<void> {
  const saya = ++token
  gagal.value = false
  try {
    if (cache) {
      const url = await cache.ambil(path)
      if (saya !== token) return
      src.value = url
      return
    }

    const blob = await kontenService.gambarBlob(path)
    if (saya !== token) return
    lepas()
    urlObjek = URL.createObjectURL(blob)
    src.value = urlObjek
  } catch {
    if (saya === token) {
      gagal.value = true
      src.value = null
    }
  }
}

const elemen = ref<HTMLElement | null>(null)
/** Muat malas: false sampai elemen pernah mendekati area pandang. Tanpa `malas` (atau tanpa IntersectionObserver) langsung true. */
const terlihat = ref(!props.malas || typeof IntersectionObserver === 'undefined')
let pengamat: IntersectionObserver | null = null

watch(
  [() => props.path, terlihat],
  ([p, boleh]) => {
    if (boleh) void muat(p)
  },
  { immediate: true },
)
onMounted(() => {
  if (terlihat.value || elemen.value === null) return
  pengamat = new IntersectionObserver(
    (entri) => {
      if (!entri.some((e) => e.isIntersecting)) return
      terlihat.value = true
      pengamat?.disconnect()
      pengamat = null
    },
    { rootMargin: '200px' },
  )
  pengamat.observe(elemen.value)
})
onBeforeUnmount(() => {
  pengamat?.disconnect()
  token++
  lepas()
})
</script>

<template>
  <span v-if="gagal" role="img" :aria-label="alt" class="flex min-h-16 items-center justify-center bg-slate-100 text-sm text-slate-500" data-testid="gambar-konten-gagal">
    Gambar tidak tersedia
  </span>
  <img v-else ref="elemen" :src="src ?? PIKSEL" :alt="alt" :data-gambar="path" />
</template>
