<script setup lang="ts">
/**
 * Kartu/panel putih — bentuk dasar hampir semua blok konten di bab 4 Laporan Redesign
 * (radius besar, border tipis, bayangan halus). Header opsional: judul + subjudul + aksi di kanan.
 *
 * Reusable.
 */
withDefaults(
  defineProps<{
    title?: string
    subtitle?: string
    /** `flush` = tanpa padding badan, untuk kartu yang isinya tabel penuh lebar. */
    flush?: boolean
    /** Garis aksen tipis di dasar kartu (dipakai kartu "Berulang Tahun" §4.1.1). */
    accent?: 'none' | 'warning' | 'success' | 'primary'
    /** `fill` = kartu mengisi sisa tinggi halaman isi-penuh (CR-069): header di atas, badan menjadi kolom flex yang
     *  menampung `.table-fill` (area gulir tabel). Hanya bermakna di dalam `.page-fill` pada lg ke atas. */
    fill?: boolean
    /** CR-195: kartu kaca V5 (glass-regular, radius 24) untuk halaman V5; tetap cocok dengan `fill`/`page-fill`/`table-fill`. */
    glass?: boolean
    /** CR-269: wadah aksi selebar kartu di bawah `sm`, sehingga isian (mis. kotak cari) turun di bawah judul dengan lebar
     *  penuh; dari `sm` ke atas tetap di kanan judul. */
    actionsFull?: boolean
  }>(),
  { title: '', subtitle: '', flush: false, accent: 'none', fill: false, glass: false, actionsFull: false },
)

const ACCENTS = {
  none: '',
  warning: 'border-b-2 border-b-warning',
  success: 'border-b-2 border-b-success',
  primary: 'border-b-2 border-b-brand-tertiary',
} as const
</script>

<template>
  <section
    class="overflow-hidden"
    :class="[
      glass ? 'glass-regular rounded-v5-xl' : 'rounded-card border border-slate-200 bg-white shadow-card',
      ACCENTS[accent],
      fill ? 'flex min-h-0 flex-1 flex-col' : '',
    ]"
    :data-glass="glass || undefined"
  >
    <header
      v-if="title || $slots.header || $slots.actions"
      class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5"
      :class="flush ? 'pb-4' : ''"
    >
      <div>
        <slot name="header">
          <h2 class="text-h5" :class="glass ? 'font-semibold text-v5-text' : 'text-slate-900'">{{ title }}</h2>
          <p v-if="subtitle" class="mt-0.5 text-body2" :class="glass ? 'text-v5-text-muted' : 'text-slate-500'">{{ subtitle }}</p>
        </slot>
      </div>
      <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2" :class="actionsFull ? 'max-sm:w-full' : ''">
        <slot name="actions" />
      </div>
    </header>

    <div :class="[flush ? '' : 'p-5', fill ? 'flex min-h-0 flex-1 flex-col' : '']">
      <slot />
    </div>

    <footer v-if="$slots.footer" class="border-t border-slate-100 px-5 py-3">
      <slot name="footer" />
    </footer>
  </section>
</template>
