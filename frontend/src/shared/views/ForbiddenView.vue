<script setup lang="ts">
/**
 * Halaman 403 (ADR-024): sudah login tapi role tidak berhak — terpisah dari redirect /login.
 * CR-196 (K9): dibungkus RedesignShell (sidebar + topbar tetap) dan memakai State Message V5 tipe no-permission; rute
 * `/403` dan guard router tidak berubah. Teks ikut main: kode "403" tampil besar di atas judul seperti main
 * (text-5xl, tebal, brand-primary; R2 keputusan Horii),
 * judul h1 "Akses ditolak", deskripsi, dan tombol "Kembali ke Beranda".
 */
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiStateMessage } from '@/shared/ui'
</script>

<template>
  <RedesignShell :breadcrumbs="[{ label: 'Beranda', to: { name: 'home' } }, { label: 'Akses ditolak' }]">
    <UiCard glass data-testid="forbidden-page">
      <UiStateMessage
        type="no-permission"
        code="403"
        title="Akses ditolak"
        title-tag="h1"
        description="Role akun Anda tidak memiliki hak akses ke halaman ini."
      >
        <template #actions>
          <UiButton :to="{ name: 'home' }" data-testid="forbidden-home">Kembali ke Beranda</UiButton>
        </template>
      </UiStateMessage>
    </UiCard>
  </RedesignShell>
</template>
