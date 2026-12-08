<script setup lang="ts">
/**
 * Kop halaman cetak laporan = kop seragam CR-191 (`backend/app/Libraries/Pdf/KopResmi.php`), data dari
 * `GET statistik/kop` (CR-238): logo kiri | baris 1 (tebal 12,5 pt) · baris 2 (tebal 11 pt, dihilangkan bila kosong) ·
 * alamat (9 pt, baris demi baris) | logo kanan, lalu satu garis hitam tipis 1 pt. Lebar kolom ikut KopResmi
 * (`KOLOM_POTRET` 15/70/15 %, `KOLOM_LANSKAP` 15,5 pengisi + 10,5/48/10,5 %). Padanan legacy `print/<v>.php:179`.
 * `kop` null (belum dimuat / gagal) → tidak merender apa pun.
 */
import type { KopLaporan } from '../types'

withDefaults(defineProps<{ kop: KopLaporan | null; lanskap?: boolean }>(), { lanskap: false })
</script>

<template>
  <header v-if="kop" class="kop" :class="lanskap ? 'kop-lanskap' : 'kop-potret'" data-testid="laporan-kop">
    <div class="kop-baris">
      <div class="kop-logo kiri">
        <img v-if="kop.logo_kiri" :src="kop.logo_kiri" alt="" data-testid="laporan-kop-logo-kiri" />
      </div>
      <div class="kop-teks">
        <p class="kop-baris1" data-testid="laporan-kop-baris1">{{ kop.baris1 }}</p>
        <p v-if="kop.baris2" class="kop-baris2" data-testid="laporan-kop-baris2">{{ kop.baris2 }}</p>
        <p v-for="(a, i) in kop.alamat" :key="i" class="kop-alamat">{{ a }}</p>
      </div>
      <div class="kop-logo kanan">
        <img v-if="kop.logo_kanan" :src="kop.logo_kanan" alt="" data-testid="laporan-kop-logo-kanan" />
      </div>
    </div>
    <div class="kop-garis" data-testid="laporan-kop-garis" />
  </header>
</template>

<style scoped>
/* Ukuran kertas (pt/mm) ikut KopResmi; di luar penjaga skala px (blok <style>). */
.kop {
  margin-bottom: 4mm;
  font-family: Arial, Helvetica, sans-serif;
  color: #000;
}
.kop-baris {
  display: flex;
  align-items: center;
}
.kop-potret .kop-logo {
  width: 15%;
}
.kop-potret .kop-teks {
  width: 70%;
}
.kop-lanskap .kop-baris {
  padding: 0 15.5%;
}
.kop-lanskap .kop-logo {
  width: 15.2%;
}
.kop-lanskap .kop-teks {
  width: 69.6%;
}
.kop-logo.kiri {
  text-align: left;
}
.kop-logo.kanan {
  text-align: right;
}
.kop-logo img {
  height: 24mm;
  max-width: 100%;
  object-fit: contain;
}
.kop-teks {
  text-align: center;
  line-height: 1.15;
}
.kop-teks p {
  margin: 0;
}
.kop-baris1 {
  font-size: 12.5pt;
  font-weight: 700;
}
.kop-baris2 {
  font-size: 11pt;
  font-weight: 700;
}
.kop-alamat {
  font-size: 9pt;
}
.kop-garis {
  margin-top: 1.4mm;
  border-top: 1pt solid #000;
}
</style>
