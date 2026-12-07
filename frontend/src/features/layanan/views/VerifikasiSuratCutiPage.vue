<script setup lang="ts">
/**
 * Verifikasi QR kaki surat cuti (PRD Fase 6 v1.0f Q6-23, AC-02.8; pola slip D-14 / ADR-032): halaman publik tanpa login &
 * tanpa layout aplikasi; memanggil hanya `GET publik/surat-cuti/{token}` (tanpa jwt). Selama aktif memasang
 * `<meta name="robots" content="noindex, nofollow">`. Keadaan: memuat / "Dokumen Asli" (jenis surat, penanda tangan, tanggal
 * tanda tangan, status TTE "ditandatangani"/"belum" — tanpa NIP dan tanpa unduh PDF) / tidak ditemukan (pesan seragam) /
 * terlalu banyak permintaan (429). Satu-satunya tautan ke halaman berlogin = tombol "Masuk".
 * CR-200 (A): tampilan memakai pola halaman auth V5 (AuthCardLayout, CR-190); judul halaman = h2 di bawah brand h1.
 */
import { BadgeCheck, CircleX, Clock, LoaderCircle, ShieldCheck } from 'lucide-vue-next'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { onBeforeRouteUpdate, useRoute } from 'vue-router'

import { isApiError } from '@/lib/axios'
import AuthCardLayout from '@/features/auth/components/AuthCardLayout.vue'
import { UiButton } from '@/shared/ui'

import { suratCutiPublikService, type VerifikasiSuratCuti } from '../services/suratCutiPublik.service'

const route = useRoute()
const hasil = ref<VerifikasiSuratCuti | null>(null)
const keadaan = ref<'memuat' | 'asli' | 'tidak-ditemukan' | 'terlalu-banyak' | 'galat'>('memuat')
const pesan = ref('')

const TIDAK_DITEMUKAN = 'Dokumen tidak ditemukan atau tidak valid.'
let meta: HTMLMetaElement | null = null
/** Nomor permintaan terakhir: respons permintaan yang sudah digantikan token lain dibuang. */
let urutan = 0

async function verifikasi(token: string): Promise<void> {
  const saya = ++urutan
  keadaan.value = 'memuat'
  try {
    const data = await suratCutiPublikService.verifikasi(token)
    if (saya !== urutan) return
    hasil.value = data
    keadaan.value = 'asli'
  } catch (error) {
    if (saya !== urutan) return
    const status = isApiError(error) ? error.status : null
    if (status === 429) {
      keadaan.value = 'terlalu-banyak'
      pesan.value = isApiError(error) && error.message ? error.message : 'Terlalu banyak permintaan. Coba lagi beberapa saat lagi.'
    } else if (status !== null && status >= 400 && status < 500) {
      keadaan.value = 'tidak-ditemukan'
    } else {
      keadaan.value = 'galat'
      pesan.value = status === null ? 'Tidak dapat terhubung ke server. Periksa koneksi Anda.' : 'Terjadi kesalahan. Coba lagi.'
    }
  }
}

onMounted(() => {
  meta = document.createElement('meta')
  meta.name = 'robots'
  meta.content = 'noindex, nofollow'
  document.head.appendChild(meta)
  void verifikasi(String(route.params.token ?? ''))
})

// CR-082 (T5A-01): token lain pada rute yang sama (navigasi SPA) memuat ulang verifikasi; rute lain tidak memicu muat.
onBeforeRouteUpdate((tujuan, dari) => {
  const token = String(tujuan.params.token ?? '')
  if (token !== String(dari.params.token ?? '')) void verifikasi(token)
})

onBeforeUnmount(() => {
  meta?.remove()
  meta = null
})
</script>

<template>
  <!-- CR-200 (A): pola halaman auth V5 (AuthCardLayout CR-190): latar foto, kartu glass, brand SIMPEG (h1). Figma
       halaman verifikasi belum ada; isi, teks, dan alur tetap seperti sebelumnya. -->
  <AuthCardLayout>
    <div class="flex flex-col gap-5">
      <div class="flex items-start gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-v5-md bg-v5-primary/10 text-v5-primary">
          <ShieldCheck class="h-5 w-5" aria-hidden="true" />
        </span>
        <div class="min-w-0">
          <h2 class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">Verifikasi Surat Cuti</h2>
          <p class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-muted">SIMPEG v2 · Kementerian Pariwisata</p>
        </div>
      </div>

      <section aria-live="polite" data-testid="verifikasi-surat-cuti" :aria-busy="keadaan === 'memuat'">
        <p v-if="keadaan === 'memuat'" class="flex items-center justify-center gap-2 py-6 text-[0.875rem] leading-5 text-v5-text-muted">
          <LoaderCircle class="h-4 w-4 motion-safe:animate-spin" aria-hidden="true" />
          Memeriksa dokumen…
        </p>

        <div v-else-if="keadaan === 'asli' && hasil" class="flex flex-col gap-4" data-testid="verifikasi-asli">
          <div class="flex items-center gap-3 rounded-v5-lg border border-v5-success/25 bg-v5-success-subtle px-4 py-3">
            <BadgeCheck class="h-7 w-7 shrink-0 text-v5-success-strong" aria-hidden="true" />
            <div class="min-w-0">
              <h3 class="text-[0.9375rem] font-semibold leading-[1.375rem] text-v5-success-strong">Dokumen Asli</h3>
              <p class="text-[0.8125rem] leading-5 text-v5-text-secondary">Surat cuti ini diterbitkan oleh SIMPEG.</p>
            </div>
          </div>
          <dl class="grid grid-cols-1 gap-x-3 gap-y-1 rounded-v5-lg border border-v5-border-subtle bg-white/70 px-4 py-3 text-[0.875rem] leading-5 min-[400px]:grid-cols-[8.5rem_minmax(0,1fr)] min-[400px]:gap-y-2.5">
            <dt class="text-[0.8125rem] text-v5-text-muted min-[400px]:text-[0.875rem]">Jenis surat</dt>
            <dd class="mb-1 font-semibold text-v5-text min-[400px]:mb-0" data-testid="verifikasi-jenis">{{ hasil.jenis_surat }}{{ hasil.jenis_cuti ? ` — ${hasil.jenis_cuti}` : '' }}</dd>
            <dt class="text-[0.8125rem] text-v5-text-muted min-[400px]:text-[0.875rem]">Penanda tangan</dt>
            <dd class="mb-1 text-v5-text min-[400px]:mb-0" data-testid="verifikasi-penanda">{{ hasil.penanda_tangan ?? '-' }}</dd>
            <dt class="text-[0.8125rem] text-v5-text-muted min-[400px]:text-[0.875rem]">Tanggal tanda tangan</dt>
            <dd class="mb-1 text-v5-text min-[400px]:mb-0">{{ hasil.tanggal_tanda_tangan ?? '-' }}</dd>
            <dt class="text-[0.8125rem] text-v5-text-muted min-[400px]:text-[0.875rem]">Status</dt>
            <dd class="text-v5-text" data-testid="verifikasi-status-tte">
              <span
                class="inline-flex rounded-full px-2.5 py-0.5 text-[0.75rem] font-semibold leading-5"
                :class="hasil.status_tte === 'ditandatangani' ? 'bg-v5-success-subtle text-v5-success-strong' : 'bg-v5-warning-subtle text-v5-warning-strong'"
              >
                {{ hasil.status_tte === 'ditandatangani' ? 'Ditandatangani elektronik' : 'Belum ditandatangani elektronik' }}
              </span>
            </dd>
          </dl>
        </div>

        <div
          v-else-if="keadaan === 'tidak-ditemukan'"
          class="flex items-center gap-3 rounded-v5-lg border border-v5-error/20 bg-v5-error-subtle px-4 py-3"
          data-testid="verifikasi-tidak-ditemukan"
        >
          <CircleX class="h-7 w-7 shrink-0 text-v5-error-strong" aria-hidden="true" />
          <p class="text-[0.875rem] font-semibold leading-5 text-v5-error-strong">{{ TIDAK_DITEMUKAN }}</p>
        </div>

        <div
          v-else
          class="flex items-center gap-3 rounded-v5-lg border border-v5-warning/25 bg-v5-warning-subtle px-4 py-3"
          :data-testid="keadaan === 'terlalu-banyak' ? 'verifikasi-429' : 'verifikasi-galat'"
        >
          <Clock class="h-7 w-7 shrink-0 text-v5-warning-strong" aria-hidden="true" />
          <p class="text-[0.875rem] leading-5 text-v5-text">{{ pesan }}</p>
        </div>
      </section>

      <div class="border-t border-v5-border-subtle pt-4">
        <UiButton appearance="v5" variant="secondary" block :to="{ name: 'login' }">Masuk</UiButton>
      </div>
    </div>
  </AuthCardLayout>
</template>
