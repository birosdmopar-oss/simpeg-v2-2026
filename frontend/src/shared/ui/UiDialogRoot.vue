<script setup lang="ts">
/**
 * Akar modal/drawer bersama (CR-295) — pengganti langsung `DialogRoot` radix-vue (`open` + `update:open`, mendukung
 * `v-model:open`) dengan aturan tutup yang seragam untuk semua modal:
 *
 * - Klik di luar modal TIDAK menutup (ditahan `UiDialogContent`).
 * - Tombol × / Batal (`DialogClose` radix, atau `tutup` dari slot) dan Esc menutup. Bila formulir terisi/diubah, permintaan
 *   tutup itu memunculkan konfirmasi "Tutup formulir?" lebih dulu: "Tutup" → modal ditutup; "Lanjut mengisi" atau Esc pada
 *   konfirmasi → kembali ke formulir dengan isian utuh.
 * - Pemanggil yang menutup sendiri lewat `open = false` (mis. setelah simpan berhasil) tidak melewati konfirmasi.
 *
 * "Terisi/diubah" ditentukan otomatis: `UiDialogContent` menandai begitu ada peristiwa `input`/`change` dari isi modal sejak
 * modal dibuka. Prop `dirty` menimpa deteksi itu: `true`/`false` dari pemanggil yang tahu persis keadaan formulirnya
 * (`false` untuk modal informasi/unggah langsung/filter yang tidak punya isian untuk hilang).
 * `bersihkan()` (expose) memulai lagi deteksi otomatis tanpa menutup modal, untuk modal yang menyimpan isian lalu tetap terbuka.
 * `tahan` (mis. sedang memproses): permintaan tutup dari pengguna diabaikan seluruhnya.
 */
import { DialogRoot } from 'radix-vue'
import { computed, provide, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'

import { KUNCI_DIALOG_TUTUP, TEKS_TUTUP_FORMULIR } from './dialogTutup'

const props = withDefaults(defineProps<{ open: boolean; dirty?: boolean; tahan?: boolean }>(), { dirty: undefined, tahan: false })

const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const tersentuh = ref(false)
const konfirmasi = ref(false)

const kotor = computed(() => props.dirty ?? tersentuh.value)

// Setiap kali modal dibuka atau ditutup, penanda isian dan konfirmasi dimulai dari awal.
watch(
  () => props.open,
  () => {
    tersentuh.value = false
    konfirmasi.value = false
  },
)

function tandai(): void {
  if (props.open) tersentuh.value = true
}

function mintaTutup(): void {
  if (props.tahan) return
  if (kotor.value) {
    konfirmasi.value = true
    return
  }
  emit('update:open', false)
}

function setujuTutup(): void {
  konfirmasi.value = false
  emit('update:open', false)
}

function ubahOpen(value: boolean): void {
  if (value) emit('update:open', true)
  else mintaTutup()
}

/** Isian sudah tersimpan/dibuang tanpa menutup modal (mis. modal daftar + form di dalamnya): penanda dimulai lagi. */
function bersihkan(): void {
  tersentuh.value = false
}

provide(KUNCI_DIALOG_TUTUP, { tandai, mintaTutup })
defineExpose({ mintaTutup, bersihkan })
</script>

<template>
  <DialogRoot :open="open" @update:open="ubahOpen">
    <slot :tutup="mintaTutup" />
  </DialogRoot>
  <ConfirmDialog
    :open="konfirmasi"
    :title="TEKS_TUTUP_FORMULIR.judul"
    :description="TEKS_TUTUP_FORMULIR.isi"
    :confirm-label="TEKS_TUTUP_FORMULIR.tutup"
    :cancel-label="TEKS_TUTUP_FORMULIR.lanjut"
    danger
    @update:open="konfirmasi = $event"
    @confirm="setujuTutup"
  />
</template>
