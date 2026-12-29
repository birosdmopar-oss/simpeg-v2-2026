<script setup lang="ts">
/**
 * Kartu "Butuh Approval" beranda (F-13, kontrak Jalur C §7 dari `@/features/notifikasi`): angka `ringkasan.butuh_approval`
 * dari `useRingkasanNotifikasi()` (singleton bersama lonceng topbar), bertautan ke Notifikasi → Butuh Approval (`/notifikasi/butuh-approval`, CR-240).
 * "—" bila ringkasan belum/gagal dimuat (`null`). Dipasang hanya untuk `BUTUH_APPROVAL_ROLES` (pemanggil yang menyaring).
 * Ikut aturan lonceng Jalur C: selama `ACTIVE_PHASE < FASE_LONCENG` kartu tampil "—" tanpa tautan dan tanpa polling.
 */
import { ClipboardCheck } from 'lucide-vue-next'
import { computed } from 'vue'

import { BUTUH_APPROVAL_ROUTE, FASE_LONCENG, useRingkasanNotifikasi } from '@/features/notifikasi'
import { ACTIVE_PHASE } from '@/shared/layouts/nav.config'

import UbinBeranda from './UbinBeranda.vue'

const aktif = ACTIVE_PHASE >= FASE_LONCENG
const sumber = aktif ? useRingkasanNotifikasi() : null
const tujuan = { name: BUTUH_APPROVAL_ROUTE } as const

const nilai = computed(() => {
  const r = sumber?.ringkasan.value
  return r ? new Intl.NumberFormat('id-ID').format(r.butuh_approval) : '—'
})
</script>

<template>
  <div data-testid="beranda-butuh-approval">
    <RouterLink
      v-if="aktif"
      :to="tujuan"
      class="block h-full rounded-v5-xl transition hover:brightness-[0.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
      :aria-label="`Butuh Approval: ${nilai} — buka daftar`"
    >
      <UbinBeranda label="Butuh Approval" :nilai="nilai" :icon="ClipboardCheck" nada="success" />
    </RouterLink>
    <UbinBeranda v-else label="Butuh Approval" :nilai="nilai" :icon="ClipboardCheck" nada="success" />
  </div>
</template>
