<script setup lang="ts">
/**
 * Toolbar daftar V5 (CR-195, pola G-00): baris di atas tabel dengan slot `left` (mis. chip filter aktif, jumlah data)
 * dan slot `right` (pencarian UiSearchInput, ekspor). Tanpa pemilih jumlah baris (keputusan K5). Di layar sempit kedua
 * sisi bertumpuk dan sisi kanan memakai lebar penuh.
 *
 * `role="group"` + `aria-label` (bawaan "Alat daftar") supaya pembaca layar mengenali kelompok kontrolnya; kontrol di
 * dalamnya tetap urut Tab biasa (bukan pola roving `toolbar`).
 */
withDefaults(defineProps<{ label?: string }>(), { label: 'Alat daftar' })
</script>

<template>
  <div
    role="group"
    :aria-label="label"
    class="flex flex-col gap-3 border-b border-v5-border-subtle px-5 py-3 sm:flex-row sm:items-center sm:justify-between"
    data-ui="table-toolbar"
  >
    <div class="flex min-w-0 flex-wrap items-center gap-2" data-slot="left"><slot name="left" /></div>
    <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end" data-slot="right"><slot name="right" /></div>
  </div>
</template>
