<script setup lang="ts">
/**
 * Badge status master (G-TC #7), status legacy: Aktif = hijau, Tidak Aktif = abu, Dihapus = merah.
 * CR-195: pill bertitik V5 lewat UiBadge; label (AGENTS §1.5) dan `data-status` tetap.
 */
import { computed } from 'vue'

import { UiBadge } from '@/shared/ui'

import { MASTER_STATUS_LABELS, type MasterStatus } from '../types'

const props = defineProps<{ status: MasterStatus | number }>()

const value = computed<MasterStatus>(() => {
  const s = String(props.status)
  return s === '2' || s === '10' ? s : '1'
})

const TONES: Record<MasterStatus, 'success' | 'neutral' | 'danger'> = { '1': 'success', '2': 'neutral', '10': 'danger' }
</script>

<template>
  <UiBadge :tone="TONES[value]" dot :data-status="value">{{ MASTER_STATUS_LABELS[value] }}</UiBadge>
</template>
