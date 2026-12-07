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
 * CR-200 R2: warna blok = abu gelap transparan 12% (sama dengan UiSkeleton) supaya tetap terlihat di atas kaca/gradien.
 * CR-200 R2 (keputusan Horii 01-12) — varian bentuk khusus, ukuran meniru konten asli agar tidak ada lompatan:
 * - `kartu-aksi`: dua kartu Presensi (jam + dua kotak status + dua tombol pill | judul + baris ringkasan);
 * - `grafik`    : diagram batang UiBarChart (tinggi 280, sumbu Y + garis bantu, batang berpasangan, label, legenda);
 * - `pohon`     : bagan struktur organisasi vertikal (judul + simpul akar, garis penghubung, anak dan cucu).
 */
import { computed } from 'vue'

import UiSkeleton from './UiSkeleton.vue'

const props = withDefaults(
  defineProps<{
    varian?: 'baris' | 'daftar' | 'form' | 'detail' | 'statistik' | 'kartu-aksi' | 'grafik' | 'pohon'
    /** Jumlah baris / butir / isian / kotak (default per varian). */
    jumlah?: number
    label?: string
  }>(),
  { varian: 'baris', jumlah: undefined, label: 'Memuat data' },
)

const BAWAAN = { baris: 3, daftar: 3, form: 4, detail: 4, statistik: 4, 'kartu-aksi': 3, grafik: 6, pohon: 3 } as const
/** Blok kustom (bentuk yang tidak ada di UiSkeleton): warna & denyut sama dengan UiSkeleton. */
const BLOK = 'block bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse'
/** Tinggi batang grafik (% area) — pola tetap supaya tidak tampak acak. */
const TINGGI_BATANG = [[62, 44], [80, 58], [48, 36], [70, 52], [38, 28], [56, 40]] as const
const tinggiBatang = (i: number): readonly [number, number] => TINGGI_BATANG[(i - 1) % TINGGI_BATANG.length]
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
        <span class="block h-[2.375rem] w-full rounded-v5-md bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse" aria-hidden="true" />
      </div>
    </div>

    <div v-else-if="varian === 'detail'" class="space-y-4 py-2">
      <UiSkeleton shape="title" />
      <!-- CR-200 R2: <div> (bukan <dl>), karena blok dekoratif tidak boleh menjadi anak langsung <dl>. -->
      <div class="grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)] gap-x-4 gap-y-3" data-skeleton-pasangan>
        <template v-for="i in n" :key="i">
          <UiSkeleton width="80%" />
          <UiSkeleton :width="lebar(i)" />
        </template>
      </div>
      <div class="space-y-2.5">
        <UiSkeleton />
        <UiSkeleton width="70%" />
      </div>
    </div>

    <!-- Presensi: kartu rekam (jam, status masuk/pulang, dua tombol) + kartu status lokasi (judul + ringkasan). -->
    <div v-else-if="varian === 'kartu-aksi'" class="grid gap-4 lg:grid-cols-2" aria-hidden="true">
      <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5" data-skeleton-kartu>
        <div class="flex flex-col items-center gap-2">
          <UiSkeleton width="11rem" />
          <span :class="BLOK" class="h-8 w-36 rounded-lg" />
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div v-for="i in 2" :key="i" class="flex flex-col items-center gap-2 rounded-xl bg-slate-50 p-3">
            <UiSkeleton width="4.5rem" />
            <UiSkeleton shape="title" width="3.5rem" />
          </div>
        </div>
        <div class="space-y-2">
          <span v-for="i in 2" :key="i" :class="BLOK" class="h-10 w-full rounded-full" data-skeleton-tombol />
        </div>
      </div>
      <div class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5" data-skeleton-kartu>
        <UiSkeleton shape="title" width="40%" />
        <UiSkeleton width="90%" />
        <div v-for="i in n" :key="i" class="flex justify-between gap-3" data-skeleton-ringkasan>
          <UiSkeleton width="30%" />
          <UiSkeleton width="25%" />
        </div>
      </div>
    </div>

    <!-- Laporan: pola UiBarChart (area 280 px, pl-10, garis bantu, batang berpasangan per kategori, label, legenda). -->
    <div v-else-if="varian === 'grafik'" aria-hidden="true" data-skeleton-grafik>
      <div class="relative h-[17.5rem] pl-10 pt-6">
        <div v-for="g in 5" :key="g" class="absolute inset-x-0 flex items-center" :style="{ bottom: `${(g - 1) * 25}%` }">
          <span :class="BLOK" class="mr-2 h-2.5 w-6 rounded" />
          <span class="h-px flex-1 bg-[rgb(15_23_42/0.08)]" />
        </div>
        <div class="relative flex h-full items-end">
          <div v-for="i in n" :key="i" class="flex h-full flex-1 items-end justify-center gap-1.5 px-2" data-skeleton-batang>
            <span v-for="(t, si) in tinggiBatang(i)" :key="si" :class="BLOK" class="w-full max-w-9 rounded-t-md" :style="{ height: `${t}%` }" />
          </div>
        </div>
      </div>
      <div class="flex pl-10 pt-3">
        <span v-for="i in n" :key="i" class="flex flex-1 justify-center px-1"><UiSkeleton width="70%" /></span>
      </div>
      <div class="mt-4 flex justify-center gap-3">
        <span v-for="i in 2" :key="i" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5" data-skeleton-legenda>
          <span :class="BLOK" class="h-2.5 w-2.5 rounded-full" />
          <UiSkeleton width="4rem" />
        </span>
      </div>
    </div>

    <!-- Struktur organisasi: judul + periode di tengah, simpul akar, garis penghubung, `jumlah` anak masing-masing 1 cucu. -->
    <div v-else-if="varian === 'pohon'" class="overflow-x-auto pb-4" aria-hidden="true" data-skeleton-pohon>
      <div class="mb-4 flex flex-col items-center gap-2">
        <UiSkeleton shape="title" width="16rem" />
        <UiSkeleton width="12rem" />
      </div>
      <div class="flex min-w-max flex-col items-center">
        <span class="h-20 w-60 rounded-xl border border-slate-200 bg-white p-3" data-skeleton-simpul>
          <span :class="BLOK" class="mb-2 h-3 w-3/4 rounded-full" /><span :class="BLOK" class="h-3 w-1/2 rounded-full" />
        </span>
        <span class="h-6 w-px bg-slate-300" />
        <div class="relative flex gap-6 pt-6">
          <span class="absolute left-[7.5rem] right-[7.5rem] top-0 h-px bg-slate-300" />
          <div v-for="i in n" :key="i" class="relative flex flex-col items-center">
            <span class="absolute -top-6 h-6 w-px bg-slate-300" />
            <span class="h-20 w-60 rounded-xl border border-slate-200 bg-white p-3" data-skeleton-simpul>
              <span :class="BLOK" class="mb-2 h-3 w-3/4 rounded-full" /><span :class="BLOK" class="h-3 w-1/2 rounded-full" />
            </span>
            <span class="h-6 w-px bg-slate-300" />
            <span class="h-16 w-52 rounded-xl border border-slate-200 bg-white p-3" data-skeleton-simpul>
              <span :class="BLOK" class="mb-2 h-3 w-2/3 rounded-full" /><span :class="BLOK" class="h-3 w-1/3 rounded-full" />
            </span>
          </div>
        </div>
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
