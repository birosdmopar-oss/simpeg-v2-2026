<script setup lang="ts">
/**
 * Badge/chip status — memakai warna semantik §3.2.2. Dipakai untuk "Aktif" pada header Detail Pegawai
 * (§4.1.6), jam masuk/pulang pada Riwayat Kehadiran (§4.2.1), dan hitungan menu sidebar.
 *
 * Reusable. Selalu satu baris (CR-054, QA R2-I1): teks panjang tidak terbungkus di dalam pil; bila wadahnya lebih sempit,
 * badge dibatasi lebar wadah (`max-w-full`) dan teksnya dipotong elipsis, jadi pemakai memberi `title` berisi teks penuh.
 * CR-204: `wrap` = teks panjang boleh turun baris di dalam badge (tanpa elipsis), untuk badge berisi teks lengkap yang
 * wajib terbaca utuh di wadah sempit (mis. "Sudah Dibuka (tanggal jam)" di dialog rincian slip).
 */
withDefaults(
  defineProps<{
    tone?: 'neutral' | 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'secondary'
    size?: 'sm' | 'md'
    /** Titik kecil di depan teks (dipakai daftar Kategori Berita §4.2.3). */
    dot?: boolean
    /** CR-204: izinkan teks membungkus ke baris berikutnya (sudut membulat, bukan pil). */
    wrap?: boolean
  }>(),
  { tone: 'neutral', size: 'sm', dot: false, wrap: false },
)

const TONES = {
  neutral: 'bg-v5-disabled text-v5-text-secondary',
  primary: 'bg-brand-tertiary/10 text-brand-tertiary',
  success: 'bg-success-soft text-success-strong',
  warning: 'bg-warning-soft text-warning-strong',
  danger: 'bg-danger-soft text-danger-strong',
  info: 'bg-info-soft text-info-strong',
  secondary: 'bg-v5-warning-subtle text-v5-warning-strong', // CR-194: dulu kuning brand.secondary; nilai = warning
} as const

const DOTS = {
  neutral: 'bg-v5-border-strong',
  primary: 'bg-brand-tertiary',
  success: 'bg-success',
  warning: 'bg-warning',
  danger: 'bg-danger',
  info: 'bg-info',
  secondary: 'bg-v5-warning',
} as const
</script>

<template>
  <span
    class="inline-flex max-w-full items-center gap-1.5 font-medium"
    :class="[
      TONES[tone],
      size === 'sm' ? 'px-2 py-0.5 text-caption' : 'px-2.5 py-1 text-body2',
      wrap ? 'whitespace-normal rounded-xl' : 'whitespace-nowrap rounded-full',
    ]"
  >
    <span v-if="dot" class="h-1.5 w-1.5 shrink-0 rounded-full" :class="DOTS[tone]" aria-hidden="true" />
    <span class="min-w-0" :class="wrap ? 'break-words' : 'truncate'"><slot /></span>
  </span>
</template>
