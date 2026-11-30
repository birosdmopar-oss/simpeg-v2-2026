<script setup lang="ts">
/**
 * Avatar — Laporan Redesign §3.7. Tiga baris pada gambar: tanpa status, status hijau (online),
 * status merah (offline/tidak aktif); dua bentuk isi: inisial dan foto/ilustrasi.
 *
 * Reusable. Kalau `src` gagal dimuat, otomatis jatuh ke inisial supaya tidak pernah tampil kotak rusak.
 * CR-060: akar `z-10` dan latar inisial OPAK, supaya avatar yang menumpuk pita/latar berwarna (kartu profil Detail Pegawai)
 * tidak tertimpa atau ditembus warna di belakangnya. Jangan menaruh komentar HTML di akar template (membuat akar jamak).
 *
 * ASSET SEMENTARA: foto pegawai belum ada di sistem. Halaman pemanggil boleh mengisi `src` dengan
 * URL placeholder (lihat src/shared/ui/placeholderAssets.ts) — komponen ini sendiri tidak memuat aset apa pun.
 */
import { computed, ref, watch } from 'vue'

import UiTooltip from './UiTooltip.vue'

const props = withDefaults(
  defineProps<{
    name?: string
    src?: string | null
    size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl' | '2xl'
    /** `rounded` = kotak membulat (foto profil pada header Detail Pegawai §4.1.6). */
    shape?: 'circle' | 'rounded'
    status?: 'none' | 'online' | 'offline'
    /** Alt kosong = avatar dekoratif (nama sudah ditulis di sebelahnya). */
    alt?: string
  }>(),
  { name: '', src: null, size: 'md', shape: 'circle', status: 'none', alt: undefined },
)

const SIZES = {
  xs: { box: 'h-7 w-7 text-[0.625rem]', dot: 'h-2 w-2' },
  sm: { box: 'h-9 w-9 text-caption', dot: 'h-2.5 w-2.5' },
  md: { box: 'h-11 w-11 text-body2', dot: 'h-3 w-3' },
  lg: { box: 'h-14 w-14 text-body1', dot: 'h-3.5 w-3.5' },
  xl: { box: 'h-20 w-20 text-h5', dot: 'h-4 w-4' },
  '2xl': { box: 'h-24 w-24 text-h4', dot: 'h-4 w-4' },
} as const

const failed = ref(false)
watch(
  () => props.src,
  () => {
    failed.value = false
  },
)

/**
 * Inisial dari maksimal dua kata pertama yang murni huruf. Gelar ("Dr.", "S.Kom", "(Dr.)") mengandung tanda baca
 * sehingga otomatis dilewati: "Dr. Budi Santoso, M.Si" → "BS".
 */
const initials = computed(
  () =>
    props.name
      .split(/[\s,]+/)
      .filter((part) => /^[A-Za-z][A-Za-z'’-]*$/.test(part))
      .slice(0, 2)
      .map((part) => part[0].toUpperCase())
      .join('') || '?',
)

const radius = computed(() => (props.shape === 'rounded' ? 'rounded-2xl' : 'rounded-full'))
const showImage = computed(() => Boolean(props.src) && !failed.value)
</script>

<template>
  <span class="relative z-10 inline-flex shrink-0">
    <img
      v-if="showImage"
      :src="src ?? undefined"
      :alt="alt ?? name"
      loading="lazy"
      class="bg-slate-100 object-cover ring-2 ring-white"
      :class="[SIZES[size].box, radius]"
      @error="failed = true"
    />
    <span
      v-else
      class="inline-flex items-center justify-center bg-brand-secondary font-semibold text-brand-tertiary ring-2 ring-white"
      :class="[SIZES[size].box, radius]"
      :aria-label="name || undefined"
      role="img"
    >
      {{ initials }}
    </span>

    <UiTooltip v-if="status !== 'none'" :content="status === 'online' ? 'Aktif' : 'Tidak aktif'">
      <span
        class="absolute bottom-0 right-0 rounded-full ring-2 ring-white"
        :class="[SIZES[size].dot, status === 'online' ? 'bg-success' : 'bg-danger']"
        role="img"
        :aria-label="status === 'online' ? 'Aktif' : 'Tidak aktif'"
      />
    </UiTooltip>
  </span>
</template>
