<script setup lang="ts">
/**
 * Kartu prediksi beranda pegawai (`views/user/dashboard_pns.php:40-96`, `dashboard_pppk.php:45-54`) [K]: judul = "Bulan Tahun"
 * atau "-", label kartu, keterangan = sisa waktu atau "-". Naik Pangkat JF: "AK sekarang / target" + "Kurang N AK"; non-JF tanpa
 * tanggal di pangkat puncak: "Sudah di Pangkat Puncak". Angka AK sekarang ikut `decimalToUser` legacy (koma desimal).
 */
import { Award, Banknote, Hourglass, TrendingUp } from 'lucide-vue-next'
import type { Component } from 'vue'

import type { KartuPrediksi } from '../types'

import UbinBeranda, { type NadaUbin } from './UbinBeranda.vue'

/** CR-343 (Figma Opsi 4 `3164:224211`): ubin berwarna per kartu — Pensiun kuning, Naik Pangkat hijau, Tanda Jasa biru, KGB navy. */
const GAYA: Record<KartuPrediksi['kode'], { icon: Component; nada: NadaUbin }> = {
  pensiun: { icon: Hourglass, nada: 'warning' },
  kp: { icon: TrendingUp, nada: 'success' },
  tj: { icon: Award, nada: 'info' },
  kgb: { icon: Banknote, nada: 'primary' },
}

defineProps<{ kartu: KartuPrediksi[] }>()

/** `decimalToUser` legacy: angka apa adanya, titik desimal → koma. */
const desimal = (n: number): string => String(n).replace('.', ',')

function tampil(k: KartuPrediksi): { judul: string; label: string; ket: string } {
  if (k.kode === 'kp' && k.jenis === 'JF' && k.ak) {
    return { judul: `${desimal(k.ak.sekarang)} / ${k.ak.target}`, label: k.label, ket: `Kurang ${desimal(k.ak.kurang)} AK` }
  }
  if (k.kode === 'kp' && !k.teks && k.pangkat_puncak) {
    return { judul: '', label: 'Sudah di Pangkat Puncak', ket: '' }
  }
  return { judul: k.teks ?? '-', label: k.label, ket: k.teks ? (k.sisa ?? '-') || '-' : '-' }
}
</script>

<template>
  <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2" data-testid="beranda-prediksi">
    <li v-for="k in kartu" :key="k.kode" :data-testid="`beranda-prediksi-${k.kode}`">
      <UbinBeranda :label="tampil(k).label" :nilai="tampil(k).judul" :keterangan="tampil(k).ket" :icon="GAYA[k.kode].icon" :nada="GAYA[k.kode].nada" />
    </li>
  </ul>
</template>
