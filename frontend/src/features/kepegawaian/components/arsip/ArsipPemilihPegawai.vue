<script setup lang="ts">
/**
 * Pemilih pegawai halaman Arsip untuk role 1/3/4/5 (F-10, MAKE-091, PRD §9.2): pencarian server `GET pegawai?search=`
 * (min. 3 huruf, debounce 300 ms). Memilih saran memancarkan `pilih(nip)`. Role 3 tersaring lingkup *daftar*; pegawai di
 * luar lingkup detail tetap dijawab 403 oleh halaman Arsip (sama dengan Detail Pegawai, PRD §5.1).
 *
 * CR-234 (audit C B1–B4): memakai `UiPencarianServer` (kotak cari V5 berikon, petunjuk/memuat/tidak ditemukan/galat,
 * hasil server tanpa saring ulang, pilih lewat indeks saran).
 */
import { UiPencarianServer, type SaranServer } from '@/shared/ui'

import { pegawaiService } from '../../services/pegawai.service'

const emit = defineEmits<{ pilih: [nip: string] }>()

function labelPegawai(p: { nip: string; nama: string; glr_awal: string | null; glr_akhir: string | null }): string {
  const nama = [p.glr_awal, p.nama].filter(Boolean).join(' ') + (p.glr_akhir ? `, ${p.glr_akhir}` : '')
  return `${p.nip} — ${nama}`
}

async function cari(kata: string): Promise<SaranServer[]> {
  const hasil = await pegawaiService.list({ page: 1, per_page: 10, search: kata })
  return hasil.items.map((p) => ({ value: p.nip, label: labelPegawai(p) }))
}
</script>

<template>
  <div data-testid="arsip-pemilih-pegawai">
    <UiPencarianServer
      :cari="cari"
      label="Pegawai"
      label-terlihat
      teks-petunjuk="Ketik minimal 3 huruf NIP atau nama pegawai."
      teks-memuat="Mencari pegawai..."
      teks-kosong="Pegawai tidak ditemukan."
      teks-galat="Pencarian pegawai gagal. Coba lagi."
      testid="arsip-pemilih"
      @pilih="(nip) => emit('pilih', nip)"
    />
  </div>
</template>
