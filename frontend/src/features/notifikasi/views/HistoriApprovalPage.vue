<script setup lang="ts">
/**
 * Halaman Notifikasi → Histori Approval (`/notifikasi/histori-approval`, CR-240 P5-b): isi `HistoriApprovalTab` tidak
 * berubah (P-23), hanya pindah dari tab ke halaman sendiri di submenu Notifikasi.
 */
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard } from '@/shared/ui'

import HistoriApprovalTab from '../components/HistoriApprovalTab.vue'

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Notifikasi' }, { label: 'Histori Approval' }]
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-265: `page-fill` di pembungkus (bukan di UiCard). -->
    <div class="page-fill flex flex-col">
      <UiCard glass title="Histori Approval" fill data-testid="histori-approval-page">
        <HistoriApprovalTab />
      </UiCard>
    </div>
  </RedesignShell>
</template>
