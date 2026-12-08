<script setup lang="ts">
/**
 * Slot kop halaman cetak laporan (CR-225, putusan Horii 08-12 Q1 bertahap). Padanan legacy `print/<v>.php:179`
 * `<div class="p-header">{$headerHtml}</div>` (kop yang sama dengan PDF). Endpoint kop menyusul lewat CR-238 BE; selama
 * `kop` null, komponen tidak merender apa pun (halaman cetak tanpa kop). Saat endpoint ada, cukup isi
 * `laporanService.kop()` — tata letak di sini sudah mengikuti kop PDF (logo kiri, teks tengah, logo kanan, garis bawah).
 */
import type { KopLaporan } from '../types'

defineProps<{ kop: KopLaporan | null }>()
</script>

<template>
  <header v-if="kop" class="kop" data-testid="laporan-kop">
    <img v-if="kop.logo_kiri_url" :src="kop.logo_kiri_url" alt="" class="kop-logo" />
    <div class="kop-teks">
      <p class="kop-kementerian">{{ kop.nama_kementerian }}</p>
      <p v-if="kop.nama_unit" class="kop-unit">{{ kop.nama_unit }}</p>
      <p v-if="kop.alamat" class="kop-alamat">{{ kop.alamat }}</p>
    </div>
    <img v-if="kop.logo_kanan_url" :src="kop.logo_kanan_url" alt="" class="kop-logo" />
  </header>
</template>

<style scoped>
.kop {
  display: flex;
  align-items: center;
  gap: 4mm;
  padding-bottom: 3mm;
  margin-bottom: 4mm;
  border-bottom: 2px solid #000;
  font-family: Arial, sans-serif;
}
.kop-logo {
  height: 20mm;
  width: auto;
}
.kop-teks {
  flex: 1;
  text-align: center;
}
.kop-kementerian {
  margin: 0;
  font-size: 12pt;
  font-weight: 700;
  text-transform: uppercase;
}
.kop-unit {
  margin: 0;
  font-size: 11pt;
  font-weight: 700;
  text-transform: uppercase;
}
.kop-alamat {
  margin: 1mm 0 0;
  font-size: 9pt;
}
</style>
