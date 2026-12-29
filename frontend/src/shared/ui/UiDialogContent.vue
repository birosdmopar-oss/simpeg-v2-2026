<script setup lang="ts">
/**
 * Isi modal/drawer bersama (CR-295) — pengganti langsung `DialogContent` radix-vue di dalam `UiDialogRoot`: kelas, atribut,
 * dan pendengar pemanggil diteruskan apa adanya. Menambahkan dua hal:
 * - klik / interaksi di luar modal tidak menutup (`pointer-down-outside`, `interact-outside` ditahan);
 * - peristiwa `input` / `change` dari isi modal menandai formulir "terisi/diubah" ke `UiDialogRoot`.
 *
 * Pendengar `input`/`change` dipasang langsung di elemen (fase tangkap) lewat direktif, bukan `@input` Vue: pendengar Vue
 * memberi cap waktu pada peristiwa, dan cap dari leluhur membuat pendengar Vue di isian sendiri terlewat bila jam tidak
 * bergerak (mis. jam tiruan di test).
 */
import { DialogContent } from 'radix-vue'
import { inject, type ObjectDirective } from 'vue'

import { KUNCI_DIALOG_TUTUP } from './dialogTutup'

const konteks = inject(KUNCI_DIALOG_TUTUP, null)

const tahan = (event: Event): void => event.preventDefault()
const tandai = (): void => konteks?.tandai()

const vTandaiIsian: ObjectDirective<HTMLElement> = {
  mounted(el) {
    el.addEventListener('input', tandai, true)
    el.addEventListener('change', tandai, true)
  },
  beforeUnmount(el) {
    el.removeEventListener('input', tandai, true)
    el.removeEventListener('change', tandai, true)
  },
}
</script>

<template>
  <DialogContent v-tandai-isian @pointer-down-outside="tahan" @interact-outside="tahan">
    <slot />
  </DialogContent>
</template>
