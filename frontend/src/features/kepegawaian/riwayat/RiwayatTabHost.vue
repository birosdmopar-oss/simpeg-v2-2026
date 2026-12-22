<script setup lang="ts">
/**
 * Penampung satu tab riwayat Detail Pegawai (props DIBEKUKAN Sprint 0-2: `nip`, `descriptor`, `config`; pemilik WS-1).
 * Tab engine → RiwayatListSection (data `riwayat/{jenis}`); tab non-engine `lkh` → LkhTab (aditif WS-2 MAKE-014); tab
 * non-engine lain → keterangan "belum tersedia" sampai halamannya dibangun pemiliknya.
 */
import LkhTab from '../components/LkhTab.vue'
import { UiCard } from '@/shared/ui'

import type { RiwayatTabDescriptor } from '../types'

import RiwayatListSection from './RiwayatListSection.vue'
import type { RiwayatJenisConfig } from './riwayat.config'

/** CR-361 (aditif): `muatUlang` naik → daftar dimuat ulang; `berubah` = data jenis ini baru saja ditulis dari sini. */
withDefaults(defineProps<{ nip: string; descriptor: RiwayatTabDescriptor; config: RiwayatJenisConfig; muatUlang?: number }>(), { muatUlang: 0 })
const emit = defineEmits<{ berubah: [] }>()
</script>

<template>
  <RiwayatListSection v-if="config.engine" :nip="nip" :config="config" :descriptor="descriptor" :muat-ulang="muatUlang" @berubah="emit('berubah')" />
  <LkhTab v-else-if="config.jenis === 'lkh'" :nip="nip" :descriptor="descriptor" />
  <UiCard v-else :title="descriptor.label" :subtitle="config.subtitle" :data-testid="`riwayat-section-${config.jenis}`">
    <p class="text-body2 text-slate-600" data-testid="riwayat-belum-tersedia">Data {{ descriptor.label }} belum tersedia.</p>
  </UiCard>
</template>
