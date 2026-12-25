<script setup lang="ts">
/**
 * Pencarian pegawai sisi-server untuk pemilih target (PRD Fase 7 v2.0): mengetik ≥ 3 huruf (NIP/nama) memanggil `cari`
 * (debounce 300 ms) dan hasilnya menjadi saran; memilih saran memancarkan `pilih(nip, label)` lalu kolom dikosongkan.
 * Tidak pernah memuat seluruh pegawai sekaligus. Pola sama dengan `PegawaiPicker` Modul C (GET pegawai?search=).
 *
 * CR-234 (audit C B1–B4): memakai `UiPencarianServer` (kotak cari V5 berikon, status petunjuk/memuat/kosong/galat,
 * hasil server tanpa saring ulang, pilih lewat indeks saran).
 */
import { UiPencarianServer, type SaranServer } from '@/shared/ui'

export type HasilPegawai = SaranServer

withDefaults(
  defineProps<{
    cari: (kata: string) => Promise<HasilPegawai[]>
    label: string
    placeholder?: string
    disabled?: boolean
    /** Tandai kotak merah (pesannya ditampilkan pemanggil). */
    invalid?: boolean
  }>(),
  { placeholder: 'Cari NIP atau nama (min. 3 huruf)…', disabled: false, invalid: false },
)

const emit = defineEmits<{ pilih: [nip: string, label: string] }>()
</script>

<template>
  <UiPencarianServer
    :cari="cari"
    :label="label"
    :placeholder="placeholder"
    :disabled="disabled"
    :invalid="invalid"
    kosongkan-setelah-pilih
    teks-petunjuk="Ketik minimal 3 huruf NIP atau nama pegawai."
    teks-memuat="Mencari pegawai..."
    teks-kosong="Pegawai tidak ditemukan."
    teks-galat="Pencarian pegawai gagal. Coba lagi."
    testid="pencarian-pegawai"
    @pilih="(nip, label) => emit('pilih', nip, label)"
  />
</template>
