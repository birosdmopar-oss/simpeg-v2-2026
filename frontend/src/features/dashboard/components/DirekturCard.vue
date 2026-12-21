<script setup lang="ts">
/**
 * Tabel "Masa Kerja Direktur Politeknik" (role 1/4; `views/user/dashboard_ad.php:200-232`) [K]: Nama, Politeknik, Masa Kerja.
 * CR-343 (Figma Opsi 4 `3193:213038`): bukan lagi tabel — judul + kontrol di kiri, kartu direktur (inisial, nama,
 * politeknik, masa kerja) per halaman di kanan; tombol sebelumnya/berikutnya + indikator hanya bila lebih dari satu halaman.
 * Memuat sendiri `GET /dashboard/direktur`; galat → pesan di kartu, tidak merusak beranda.
 */
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiAvatar, UiContentSkeleton } from '@/shared/ui'
import { BERLAKU_BERANDA_MS, simpanSementara } from '@/shared/services/masterOptionsCache'

import { berandaService } from '../services/beranda.service'
import type { DirekturPoliteknik } from '../types'

const items = ref<DirekturPoliteknik[]>([])
const loading = ref(true)
const error = ref('')

/** Kartu per halaman (frame: 3). */
const PER_HALAMAN = 3
const halaman = ref(0)
const jumlahHalaman = computed(() => Math.max(1, Math.ceil(items.value.length / PER_HALAMAN)))
const tampil = computed(() => items.value.map((d, i) => ({ d, i })).slice(halaman.value * PER_HALAMAN, (halaman.value + 1) * PER_HALAMAN))

function pindah(selisih: number): void {
  halaman.value = (halaman.value + selisih + jumlahHalaman.value) % jumlahHalaman.value
}

onMounted(async () => {
  try {
    items.value = await simpanSementara('beranda:direktur', () => berandaService.direktur(), BERLAKU_BERANDA_MS)
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal memuat data direktur.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section class="glass-regular flex flex-col gap-4 rounded-v5-xl p-6 lg:flex-row lg:gap-6" aria-labelledby="beranda-direktur-judul" data-testid="beranda-direktur">
    <div class="flex shrink-0 flex-col gap-4 lg:w-60">
      <div>
        <h2 id="beranda-direktur-judul" class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">Masa Kerja Direktur Politeknik</h2>
      </div>
      <div v-if="jumlahHalaman > 1" class="flex items-center gap-2" data-testid="beranda-direktur-kontrol">
        <button
          type="button"
          class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-v5-disabled text-v5-text transition hover:bg-v5-secondary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2"
          aria-label="Direktur sebelumnya"
          data-testid="beranda-direktur-sebelumnya"
          @click="pindah(-1)"
        >
          <ChevronLeft class="h-[1.125rem] w-[1.125rem]" aria-hidden="true" />
        </button>
        <button
          type="button"
          class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-v5-disabled text-v5-text transition hover:bg-v5-secondary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2"
          aria-label="Direktur berikutnya"
          data-testid="beranda-direktur-berikutnya"
          @click="pindah(1)"
        >
          <ChevronRight class="h-[1.125rem] w-[1.125rem]" aria-hidden="true" />
        </button>
        <span class="ml-1 flex items-center gap-1.5" aria-hidden="true">
          <span v-for="n in jumlahHalaman" :key="n" class="h-2 w-2 rounded-full" :class="n - 1 === halaman ? 'bg-brand-primary' : 'bg-v5-border-strong'" />
        </span>
        <span class="sr-only" aria-live="polite">Halaman {{ halaman + 1 }} dari {{ jumlahHalaman }}</span>
      </div>
    </div>

    <div class="min-w-0 flex-1">
      <p v-if="error" class="text-[0.8125rem] leading-5 text-danger" role="alert">{{ error }}</p>
      <UiContentSkeleton v-else-if="loading" varian="daftar" label="Memuat data direktur" />
      <p v-else-if="items.length === 0" class="text-[0.8125rem] leading-5 text-v5-text-muted">Belum ada data direktur politeknik.</p>
      <ul v-else class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <li
          v-for="{ d, i } in tampil"
          :key="i"
          class="flex min-w-0 flex-col gap-1 rounded-v5-lg border border-v5-border-subtle bg-white/60 p-4"
          :data-testid="`beranda-direktur-${i}`"
        >
          <UiAvatar :name="d.nama" size="sm" />
          <p class="mt-1 text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px] text-v5-text" data-kolom="nama">{{ d.nama }}</p>
          <p class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary" data-kolom="politeknik">{{ d.politeknik }}</p>
          <p class="mt-1 text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text" data-kolom="masa-kerja">{{ d.masa_kerja || '—' }}</p>
          <p class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-muted">Masa kerja</p>
        </li>
      </ul>
    </div>
  </section>
</template>
