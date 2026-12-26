<script setup lang="ts">
/**
 * 4 kartu pengingat beranda admin (`views/user/dashboard_ad.php:8-37`) [K]: Pensiun, Naik Pangkat, Tanda Jasa, KGB. Tiap
 * kartu menaut ke dokumennya (Q7-37; CR-227 K-8): Pensiun → Proyeksi Pensiun, KP → Daftar KP, TJ → Tanda Jasa,
 * KGB → Daftar KGB. Slot `tambahan` (CR-400) = satu kartu lagi selebar 2 kolom di baris yang sama. Hak per jenis sama untuk keempatnya (role 1, 3, 4, 5, 8).
 */
import { Award, Banknote, Hourglass, TrendingUp } from 'lucide-vue-next'
import type { Component } from 'vue'

import { DOKUMEN_LABEL, type DokumenJenis } from '@/features/dokumen/types'
import type { KartuPengingat } from '../types'

import UbinBeranda, { type NadaUbin } from './UbinBeranda.vue'

defineProps<{ kartu: KartuPengingat[] }>()

const angka = new Intl.NumberFormat('id-ID')

const GAYA: Record<KartuPengingat['kode'], { icon: Component; nada: NadaUbin }> = {
  // CR-343 (Figma Opsi 4 `3193:212848`): Pensiun kuning, Naik Pangkat hijau, Tanda Jasa biru, KGB navy.
  pensiun: { icon: Hourglass, nada: 'warning' },
  kp: { icon: TrendingUp, nada: 'success' },
  tj: { icon: Award, nada: 'info' },
  kgb: { icon: Banknote, nada: 'primary' },
}

/** Kartu → jenis dokumen tujuan (CR-227 K-8). */
const DOKUMEN: Record<KartuPengingat['kode'], DokumenJenis> = { pensiun: 'pensiun', kp: 'kp', tj: 'tanda-jasa', kgb: 'kgb' }
</script>

<template>
  <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2" :class="$slots.tambahan ? 'xl:grid-cols-6' : 'xl:grid-cols-4'" data-testid="beranda-pengingat">
    <li v-for="k in kartu" :key="k.kode" :data-testid="`beranda-pengingat-${k.kode}`">
      <RouterLink
        :to="{ name: 'dokumen', params: { jenis: DOKUMEN[k.kode] } }"
        class="block h-full rounded-v5-xl transition hover:brightness-[0.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
        :aria-label="`${k.label}: ${angka.format(k.jumlah)} — buka ${DOKUMEN_LABEL[DOKUMEN[k.kode]]}`"
      >
        <UbinBeranda :label="k.label" :nilai="angka.format(k.jumlah)" :icon="GAYA[k.kode].icon" :nada="GAYA[k.kode].nada" />
      </RouterLink>
    </li>
    <li v-if="$slots.tambahan" class="sm:col-span-2" data-testid="beranda-tambahan"><slot name="tambahan" /></li>
  </ul>
</template>
