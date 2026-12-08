<script setup lang="ts">
/**
 * 4 kartu pengingat beranda admin (`views/user/dashboard_ad.php:8-37`) [K]: Pensiun, Naik Pangkat, Tanda Jasa, KGB. Tiap
 * kartu menaut ke dokumennya (Q7-37; CR-227 K-8): Pensiun → Proyeksi Pensiun, KP → Daftar KP, TJ → Tanda Jasa,
 * KGB → Daftar KGB. Hak per jenis sama untuk keempatnya (role 1, 3, 4, 5, 8).
 */
import { Award, CalendarClock, TrendingUp, Wallet } from 'lucide-vue-next'
import type { Component } from 'vue'

import { DOKUMEN_LABEL, type DokumenJenis } from '@/features/dokumen/types'
import { UiStatTile } from '@/shared/ui'
import type { StatTone } from '@/shared/ui/UiStatTile.vue'

import type { KartuPengingat } from '../types'

defineProps<{ kartu: KartuPengingat[] }>()

const angka = new Intl.NumberFormat('id-ID')

const GAYA: Record<KartuPengingat['kode'], { icon: Component; tone: StatTone }> = {
  pensiun: { icon: CalendarClock, tone: 'primary' },
  kp: { icon: TrendingUp, tone: 'warning' },
  tj: { icon: Award, tone: 'danger' },
  kgb: { icon: Wallet, tone: 'violet' },
}

/** Kartu → jenis dokumen tujuan (CR-227 K-8). */
const DOKUMEN: Record<KartuPengingat['kode'], DokumenJenis> = { pensiun: 'pensiun', kp: 'kp', tj: 'tanda-jasa', kgb: 'kgb' }
</script>

<template>
  <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-testid="beranda-pengingat">
    <li v-for="k in kartu" :key="k.kode" :data-testid="`beranda-pengingat-${k.kode}`">
      <RouterLink
        :to="{ name: 'dokumen', params: { jenis: DOKUMEN[k.kode] } }"
        class="block rounded-card focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        :aria-label="`${k.label}: ${angka.format(k.jumlah)} — buka ${DOKUMEN_LABEL[DOKUMEN[k.kode]]}`"
      >
        <UiStatTile :label="k.label" :value="angka.format(k.jumlah)" :icon="GAYA[k.kode].icon" :tone="GAYA[k.kode].tone" />
      </RouterLink>
    </li>
  </ul>
</template>
