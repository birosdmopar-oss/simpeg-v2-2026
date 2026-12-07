<script setup lang="ts">
/**
 * CR-206 (permintaan Horii 02-12): garis progres tipis di tepi atas layar selama perpindahan halaman.
 * - Muncul hanya bila `aktif` bertahan lebih dari `tunda` ms (bawaan 150), supaya perpindahan cepat tidak berkedip.
 * - Hilang seketika saat `aktif` false (selesai, gagal, atau dibatalkan).
 * - Garis dekoratif `aria-hidden`; pembaca layar mendapat status sr-only (`label`, bawaan "Memuat halaman") di wadah
 *   `role="status"` yang selalu ada (hanya teksnya berganti).
 * - Animasi bolak-balik hanya bila pengguna tidak memilih `prefers-reduced-motion`; selain itu garis penuh diam.
 * Warna brand V5 (`bg-brand-primary`), di atas navbar dan drawer (z-[70]), tidak menangkap klik.
 */
import { onBeforeUnmount, ref, watch } from 'vue'

const props = withDefaults(defineProps<{ aktif: boolean; tunda?: number; label?: string }>(), {
  tunda: 150,
  label: 'Memuat halaman',
})

const tampil = ref(false)
let pewaktu: ReturnType<typeof setTimeout> | null = null

function hentikan(): void {
  if (pewaktu !== null) clearTimeout(pewaktu)
  pewaktu = null
}

watch(
  () => props.aktif,
  (aktif) => {
    hentikan()
    if (!aktif) {
      tampil.value = false
      return
    }
    pewaktu = setTimeout(() => {
      pewaktu = null
      tampil.value = true
    }, props.tunda)
  },
  { immediate: true },
)

onBeforeUnmount(hentikan)
</script>

<template>
  <div>
    <div
      v-if="tampil"
      class="pointer-events-none fixed inset-x-0 top-0 z-[70] h-[0.1875rem] overflow-hidden bg-brand-primary/15"
      aria-hidden="true"
      data-ui="nav-progress"
    >
      <span class="nav-progress-garis block h-full w-full bg-brand-primary motion-safe:w-2/5" />
    </div>
    <!-- CR-206 R1 (catatan 2): wadah live region selalu ada; hanya teksnya yang berganti agar dibacakan pembaca layar. -->
    <span role="status" class="sr-only" data-ui="nav-progress-status">{{ tampil ? label : '' }}</span>
  </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
  .nav-progress-garis {
    animation: nav-progress-geser 1.1s ease-in-out infinite;
  }
}

@keyframes nav-progress-geser {
  0% {
    transform: translateX(-100%);
  }
  100% {
    transform: translateX(250%);
  }
}
</style>
